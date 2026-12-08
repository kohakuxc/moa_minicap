<?php

namespace App\Http\Controllers;

use App\Models\PendingRegistration;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\PendingRegistrationVerifyEmail;
use App\Services\SmsService;
use App\Services\TurnstileService;
use App\Support\IdentityNormalizer;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showRegister(TurnstileService $turnstile)
    {
        return view('auth.register', [
            'turnstileEnabled' => $turnstile->isEnabled(),
            'turnstileSiteKey' => $turnstile->siteKey(),
        ]);
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function showResetPassword(string $token, Request $request)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', old('email')),
        ]);
    }

    public function register(Request $request, TurnstileService $turnstile, SmsService $sms)
    {
        $registrationKey = 'registration|'.$request->ip();
        if (RateLimiter::tooManyAttempts($registrationKey, 15)) {
            $seconds = RateLimiter::availableIn($registrationKey);
            $msg = "Too many registration attempts. Please try again in {$seconds} seconds.";

            if ($request->expectsJson()) {
                return response()->json(['message' => $msg, 'retry_after' => $seconds], 429);
            }

            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['rate_limit' => $msg]);
        }
        RateLimiter::hit($registrationKey, 600);

        if (! $turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => 'Please complete the security verification check and try again.',
            ]);
        }

        $normalizedName = IdentityNormalizer::normalizeName($request->string('name')->toString());
        $normalizedEmail = IdentityNormalizer::normalizeEmail($request->string('email')->toString());
        $rawPhoneInput = trim($request->string('phone')->toString());
        $rawPhoneDigits = preg_replace('/\D+/', '', $rawPhoneInput) ?? '';
        $isCanonicalE164 = preg_match('/^\+639\d{9}$/', $rawPhoneInput) === 1;

        if ($rawPhoneInput !== '' && strlen($rawPhoneDigits) !== 11 && ! $isCanonicalE164) {
            throw ValidationException::withMessages([
                'phone' => 'The mobile number must be exactly 11 digits.',
            ]);
        }

        $normalizedPhone = IdentityNormalizer::normalizePhone($rawPhoneInput);

        $request->merge([
            'name' => $normalizedName,
            'email' => $normalizedEmail,
            'phone' => $normalizedPhone ?? '',
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'password' => $this->strongPasswordRules(),
            'terms' => ['accepted'],
        ]);

        $canonicalEmail = IdentityNormalizer::canonicalEmail($validated['email']);
        $dob = date('Y-m-d', strtotime($validated['date_of_birth']));

        // 1. Check direct uniqueness in verified users (canonical email + normalized phone)
        if (User::where('email', $validated['email'])->orWhere('canonical_email', $canonicalEmail)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'An account with this email address already exists.',
            ]);
        }

        if (User::where('phone', $validated['phone'])->exists()) {
            throw ValidationException::withMessages([
                'phone' => 'An account with this mobile number already exists.',
            ]);
        }

        // 2. Duplicate patient identity check: (LOWER(name), date_of_birth) or (LOWER(name), normalized_phone)
        $duplicateIdentityExists = User::query()
            ->whereRaw('LOWER(name) = ?', [Str::lower($validated['name'])])
            ->where(function ($query) use ($dob, $validated): void {
                $query->whereDate('date_of_birth', $dob)
                    ->orWhere('phone', $validated['phone']);
            })
            ->exists();

        if ($duplicateIdentityExists) {
            throw ValidationException::withMessages([
                'duplicate_account' => 'An account matching your name and date of birth or mobile number may already exist. Please sign in or reset your password instead of creating another account.',
            ]);
        }

        // 3. Purge expired pending signups and ensure no conflicting active pending registration holds this phone/email
        PendingRegistration::where('expires_at', '<', now())->delete();

        $conflictingPhonePending = PendingRegistration::where('phone', $validated['phone'])
            ->where('canonical_email', '!=', $canonicalEmail)
            ->exists();

        if ($conflictingPhonePending) {
            throw ValidationException::withMessages([
                'phone' => 'A verification is already in progress for this mobile number. Please wait for it to finish or expire.',
            ]);
        }

        $conflictingEmailPending = PendingRegistration::where('canonical_email', $canonicalEmail)
            ->where('phone', '!=', $validated['phone'])
            ->exists();

        if ($conflictingEmailPending) {
            throw ValidationException::withMessages([
                'email' => 'A verification is already in progress for this email address. Please wait for it to finish or expire.',
            ]);
        }

        $plainEmailToken = Str::random(40);
        $emailOtp = (string) random_int(100000, 999999);
        $smsOtpEnabled = (bool) config('services.sms.otp_enabled', false);
        $otp = $smsOtpEnabled ? (string) random_int(100000, 999999) : null;
        $now = now();

        $pending = PendingRegistration::updateOrCreate(
            [
                'canonical_email' => $canonicalEmail,
                'phone' => $validated['phone'],
            ],
            [
                'token' => Str::random(64),
                'name' => $validated['name'],
                'email' => $validated['email'],
                'date_of_birth' => $dob,
                'password' => Hash::make($validated['password']),
                'email_token_hash' => hash('sha256', $plainEmailToken),
                'email_otp_hash' => Hash::make($emailOtp),
                'email_otp_expires_at' => $now->copy()->addMinutes(15),
                'email_otp_attempts' => 0,
                'email_verified_at' => null,
                'phone_otp_hash' => $otp !== null ? Hash::make($otp) : '',
                'phone_otp_expires_at' => $smsOtpEnabled ? $now->copy()->addMinutes(10) : $now,
                'phone_otp_attempts' => 0,
                'phone_verified_at' => null,
                'last_sms_sent_at' => $smsOtpEnabled ? $now : null,
                'last_email_sent_at' => $now,
                'expires_at' => $now->copy()->addMinutes(60),
            ]
        );

        $desktopSecret = Str::random(40);
        Cache::put("pending_desktop:{$pending->token}", hash('sha256', $desktopSecret), $pending->expires_at);

        $request->session()->put('pending_registration_token', $pending->token);
        $request->session()->put('pending_desktop_secret', $desktopSecret);

        $verificationUrl = $this->pendingEmailVerificationUrl($pending, $plainEmailToken);

        $mailSent = $this->attemptMail(
            fn () => Notification::route('mail', $pending->email)
                ->notify(new PendingRegistrationVerifyEmail($pending->name, $verificationUrl, 60, $emailOtp, 15)),
            'Failed to send pending registration verification email.',
            ['pending_registration_id' => $pending->id],
            warning: true,
        );

        $smsSent = false;
        if ($smsOtpEnabled && $otp !== null) {
            $smsSent = $this->attemptSms(
                fn () => $sms->sendOtp($pending->phone, $otp, 10),
                'Failed to send pending registration SMS OTP.',
                ['pending_registration_id' => $pending->id],
            );
        }

        if ($smsOtpEnabled) {
            $message = match (true) {
                $mailSent && $smsSent => 'Verification steps sent! Please enter the 6-digit email code (or click the link) and the 6-digit SMS code sent to your mobile number.',
                ! $mailSent && $smsSent => 'SMS verification code sent, but we could not send the verification email yet. Try resending the email below.',
                $mailSent && ! $smsSent => 'Verification email sent, but we could not send the SMS code right now. Try resending the SMS code below.',
                default => 'Pending registration saved, but we could not send your verification email or SMS code yet. Try resending below.',
            };
            $allSent = $mailSent && $smsSent;
        } else {
            $message = $mailSent
                ? 'Verification code sent! Please check your email and enter the 6-digit code to activate your account.'
                : 'Pending registration saved, but we could not send the verification email yet. Try resending below.';
            $allSent = $mailSent;
        }

        $response = [
            'message' => $message,
            'pending_token' => $pending->token,
            'mail_sent' => $mailSent,
            'sms_sent' => $smsSent,
            'sms_otp_enabled' => $smsOtpEnabled,
            'redirect' => route('registration.verify.notice', [], false),
        ];

        return $request->expectsJson()
            ? response()->json($response, 202)
            : redirect()->route('registration.verify.notice')
                ->with($allSent ? 'success' : 'warning', $message);
    }

    public function showPendingVerification(Request $request)
    {
        $pending = $this->resolvePendingRegistration($request);

        if (! $pending) {
            return redirect()->route('register')
                ->withErrors(['email' => 'Your registration session expired or was not found. Please start again.']);
        }

        return view('auth.verify-registration', [
            'pending' => $pending,
            'maskedEmail' => $this->maskEmail($pending->email),
            'maskedPhone' => $this->maskPhone($pending->phone),
            'smsOtpEnabled' => (bool) config('services.sms.otp_enabled', false),
            'smsCooldown' => $this->cooldownRemaining($pending->last_sms_sent_at),
            'emailCooldown' => $this->cooldownRemaining($pending->last_email_sent_at),
        ]);
    }

    public function verifyPendingEmail(Request $request, string $token, string $emailToken)
    {
        $pending = PendingRegistration::where('token', $token)->first();

        if (! $pending || $pending->isExpired()) {
            if ($pending) {
                $pending->delete();
            }
            abort(403, 'This registration verification link has expired.');
        }

        if (! hash_equals($pending->email_token_hash, hash('sha256', $emailToken))) {
            abort(403, 'Invalid verification link.');
        }

        if (! $pending->hasVerifiedEmail()) {
            $pending->forceFill(['email_verified_at' => now()])->save();
        }

        $request->session()->put('pending_registration_token', $pending->token);

        if ($pending->isFullyVerified()) {
            return $this->finalizePendingRegistration($pending, $request);
        }

        return redirect()->route('registration.verify.notice')
            ->with('success', 'Email verified! Now enter the 6-digit SMS code sent to your mobile number to create your account.');
    }

    public function verifyPendingEmailOtp(Request $request)
    {
        $validated = $request->validate([
            'email_otp' => ['required', 'digits:6'],
            'token' => ['nullable', 'string', 'max:64'],
        ]);

        $pending = $this->resolvePendingRegistration($request, $validated['token'] ?? null);

        if (! $pending) {
            $msg = 'Your registration session has expired. Please register again.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 410)
                : redirect()->route('register')->withErrors(['email' => $msg]);
        }

        if ($pending->hasVerifiedEmail()) {
            if ($pending->isFullyVerified()) {
                return $this->finalizePendingRegistration($pending, $request);
            }

            $msg = 'Email is already verified. Now enter the 6-digit SMS code sent to your mobile number.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg, 'completed' => false])
                : redirect()->route('registration.verify.notice')->with('success', $msg);
        }

        if ($pending->email_otp_attempts >= 5) {
            throw ValidationException::withMessages([
                'email_otp' => 'Too many incorrect email verification attempts. Please request a new verification email.',
            ]);
        }

        if ($pending->isEmailOtpExpired() || empty($pending->email_otp_hash)) {
            throw ValidationException::withMessages([
                'email_otp' => 'This email verification code has expired. Please request a new verification email.',
            ]);
        }

        if (! Hash::check($validated['email_otp'], (string) $pending->email_otp_hash)) {
            $pending->increment('email_otp_attempts');

            throw ValidationException::withMessages([
                'email_otp' => 'The email verification code is incorrect.',
            ]);
        }

        $pending->forceFill(['email_verified_at' => now()])->save();

        if ($pending->isFullyVerified()) {
            return $this->finalizePendingRegistration($pending, $request);
        }

        $msg = 'Email verified! Now enter the 6-digit SMS code sent to your mobile number to create your account.';

        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'completed' => false, 'email_verified' => true, 'phone_verified' => false])
            : redirect()->route('registration.verify.notice')->with('success', $msg);
    }

    public function verifyPendingOtp(Request $request)
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
            'token' => ['nullable', 'string', 'max:64'],
        ]);

        $pending = $this->resolvePendingRegistration($request, $validated['token'] ?? null);

        if (! $pending) {
            $msg = 'Your registration session has expired. Please register again.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 410)
                : redirect()->route('register')->withErrors(['email' => $msg]);
        }

        if ($pending->hasVerifiedPhone()) {
            if ($pending->isFullyVerified()) {
                return $this->finalizePendingRegistration($pending, $request);
            }

            $msg = 'Mobile number is already verified. Please enter the 6-digit verification code sent to your email.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg, 'completed' => false])
                : redirect()->route('registration.verify.notice')->with('success', $msg);
        }

        if ($pending->phone_otp_attempts >= 5) {
            throw ValidationException::withMessages([
                'otp' => 'Too many incorrect SMS attempts. Please request a new verification code.',
            ]);
        }

        if ($pending->isPhoneOtpExpired()) {
            throw ValidationException::withMessages([
                'otp' => 'This SMS code has expired. Please request a new code.',
            ]);
        }

        if (! Hash::check($validated['otp'], $pending->phone_otp_hash)) {
            $pending->increment('phone_otp_attempts');

            throw ValidationException::withMessages([
                'otp' => 'The SMS verification code is incorrect.',
            ]);
        }

        $pending->forceFill(['phone_verified_at' => now()])->save();

        if ($pending->isFullyVerified()) {
            return $this->finalizePendingRegistration($pending, $request);
        }

        $msg = 'Mobile number verified! Please enter the 6-digit verification code sent to your email to finish creating your account.';

        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'completed' => false, 'phone_verified' => true, 'email_verified' => false])
            : redirect()->route('registration.verify.notice')->with('success', $msg);
    }

    public function resendPendingOtp(Request $request, SmsService $sms)
    {
        $pending = $this->resolvePendingRegistration($request, $request->input('token'));
        if (! $pending) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Your registration session has expired. Please register again.'], 410)
                : redirect()->route('register')->withErrors(['email' => 'Your registration session has expired. Please register again.']);
        }

        if ($pending->hasVerifiedPhone()) {
            $msg = 'Your mobile number is already verified.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 400)
                : back()->with('success', $msg);
        }

        if (($wait = $this->cooldownRemaining($pending->last_sms_sent_at)) > 0) {
            $unit = $wait === 1 ? 'second' : 'seconds';
            $msg = "Please wait {$wait} {$unit} before requesting a new SMS code.";

            return $request->expectsJson()
                ? response()->json(['message' => $msg, 'retry_after' => $wait], 429)
                : back()->with('warning', $msg)->with('cooldown_type', 'sms');
        }

        $otp = (string) random_int(100000, 999999);
        $pending->forceFill([
            'phone_otp_hash' => Hash::make($otp),
            'phone_otp_expires_at' => now()->addMinutes(10),
            'phone_otp_attempts' => 0,
            'last_sms_sent_at' => now(),
        ])->save();

        if (! $this->attemptSms(
            fn () => $sms->sendOtp($pending->phone, $otp, 10),
            'Failed to resend registration SMS OTP.',
            ['pending_registration_id' => $pending->id],
        )) {
            $msg = 'We could not send the SMS code right now. Please try again later.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 503)
                : back()->with('warning', $msg);
        }

        $msg = 'A new 6-digit SMS code has been sent to your mobile number.';

        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : back()->with('success', $msg);
    }

    public function resendPendingEmail(Request $request)
    {
        $pending = $this->resolvePendingRegistration($request, $request->input('token'));
        if (! $pending) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Your registration session has expired. Please register again.'], 410)
                : redirect()->route('register')->withErrors(['email' => 'Your registration session has expired. Please register again.']);
        }

        if ($pending->hasVerifiedEmail()) {
            $msg = 'Your email address is already verified.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 400)
                : back()->with('success', $msg);
        }

        if (($wait = $this->cooldownRemaining($pending->last_email_sent_at)) > 0) {
            $unit = $wait === 1 ? 'second' : 'seconds';
            $msg = "Please wait {$wait} {$unit} before requesting a new verification email.";

            return $request->expectsJson()
                ? response()->json(['message' => $msg, 'retry_after' => $wait], 429)
                : back()->with('warning', $msg)->with('cooldown_type', 'email');
        }

        $plainEmailToken = Str::random(40);
        $emailOtp = (string) random_int(100000, 999999);
        $pending->forceFill([
            'email_token_hash' => hash('sha256', $plainEmailToken),
            'email_otp_hash' => Hash::make($emailOtp),
            'email_otp_expires_at' => now()->addMinutes(15),
            'email_otp_attempts' => 0,
            'last_email_sent_at' => now(),
        ])->save();

        $verificationUrl = $this->pendingEmailVerificationUrl($pending, $plainEmailToken);

        if (! $this->attemptMail(
            fn () => Notification::route('mail', $pending->email)
                ->notify(new PendingRegistrationVerifyEmail($pending->name, $verificationUrl, 60, $emailOtp, 15)),
            'Failed to resend pending registration verification email.',
            ['pending_registration_id' => $pending->id],
        )) {
            $msg = 'We could not send the verification email right now. Please try again later.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 503)
                : back()->with('warning', $msg);
        }

        $msg = 'A new 6-digit verification code has been sent to your email address.';

        return $request->expectsJson()
            ? response()->json(['message' => $msg])
            : back()->with('success', $msg);
    }

    public function cancelPendingRegistration(Request $request)
    {
        if ($pending = $this->resolvePendingRegistration($request, $request->input('token'))) {
            Cache::forget("pending_desktop:{$pending->token}");
            Cache::forget("pending_handoff:{$pending->token}");
            $pending->delete();
        }

        $request->session()->forget(['pending_registration_token', 'pending_desktop_secret']);

        return redirect()->route('register');
    }

    public function registrationStatus(Request $request): JsonResponse
    {
        if (Auth::check()) {
            $user = $request->user();

            return response()->json([
                'status' => 'completed',
                'redirect' => $user->staffHomeRoute(),
            ]);
        }

        $token = $request->query('token') ?: $request->session()->get('pending_registration_token');
        if (! is_string($token) || trim($token) === '') {
            return response()->json([
                'status' => 'expired',
                'redirect' => route('register', [], false),
            ]);
        }

        $token = trim($token);
        $pending = PendingRegistration::where('token', $token)->first();

        if ($pending && ! $pending->isExpired()) {
            return response()->json([
                'status' => 'pending',
                'email_verified' => $pending->hasVerifiedEmail(),
                'phone_verified' => $pending->hasVerifiedPhone(),
            ]);
        }

        if ($pending) {
            $pending->delete();
        }

        $handoff = Cache::get("pending_handoff:{$token}");
        $desktopSecret = (string) $request->session()->get('pending_desktop_secret', '');

        if (
            is_array($handoff)
            && ! empty($handoff['user_id'])
            && ! empty($handoff['secret_hash'])
            && $desktopSecret !== ''
            && hash_equals((string) $handoff['secret_hash'], hash('sha256', $desktopSecret))
        ) {
            if ($user = User::find($handoff['user_id'])) {
                Cache::forget("pending_handoff:{$token}");
                Auth::login($user);
                $request->session()->regenerate();
                $this->stampActiveSession($request, $user);
                $request->session()->forget(['pending_registration_token', 'pending_desktop_secret']);

                return response()->json([
                    'status' => 'completed',
                    'redirect' => $user->profile_completed_at
                        ? route('dashboard', [], false)
                        : route('profile.create', [], false),
                ]);
            }
        }

        $request->session()->forget(['pending_registration_token', 'pending_desktop_secret']);

        return response()->json([
            'status' => 'expired',
            'redirect' => route('register', [], false),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
            'login_portal' => ['sometimes', 'nullable', 'in:patient,staff'],
        ]);

        $email = Str::lower($validated['email']);
        $key = Str::transliterate(Str::lower($email).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        $provider = Auth::getProvider();
        $candidate = $provider->retrieveByCredentials(['email' => $email]);

        if (! $candidate || ! $provider->validateCredentials($candidate, ['password' => $validated['password']])) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => 'The email or password is incorrect.',
            ]);
        }

        if ($candidate->isArchived()) {
            throw ValidationException::withMessages([
                'email' => 'This account has been archived. Please contact the clinic administrator.',
            ]);
        }

        $portal = $validated['login_portal'] ?? null;
        if ($portal === 'patient' && $candidate->isStaff()) {
            throw ValidationException::withMessages([
                'email' => 'This login is for patients only. Please use the Staff only button below.',
            ]);
        }
        if ($portal === 'staff' && ! $candidate->isStaff()) {
            throw ValidationException::withMessages([
                'email' => 'This login is for clinic staff only. Please use the patient login.',
            ]);
        }

        $remember = (bool) ($validated['remember'] ?? false);
        Auth::login($candidate, $remember);
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $this->stampActiveSession($request, $candidate, $remember);

        $redirect = $request->user()->isStaff()
            ? $request->user()->staffHomeRoute()
            : ($request->user()->profile_completed_at ? '/' : '/profile/create');

        return response()->json([
            'message' => 'You are now logged in.',
            'user' => $request->user()->only(['id', 'name', 'email', 'phone', 'role']),
            'redirect' => $redirect,
        ]);
    }

    public function logout(Request $request)
    {
        $user = Auth::user();
        if ($user instanceof User && User::hasActiveSessionColumn()) {
            $currentToken = (string) $request->session()->get('moa_device_token', '');
            if ($currentToken !== '' && hash_equals((string) ($user->active_session_id ?? ''), $currentToken)) {
                $user->forceFill(['active_session_id' => null])->saveQuietly();
            }
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson()
            ? response()->json(['message' => 'You have been logged out.'])
            : redirect('/');
    }

    public function sessionStatus(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json([
                'active' => false,
                'replaced' => false,
                'redirect' => '/?login=1',
                'message' => 'Your session has ended. Please log in again.',
            ], 401);
        }

        return response()->json(['active' => true]);
    }

    public function sendVerification(Request $request): JsonResponse
    {
        abort_if($request->user()->hasVerifiedEmail(), 400, 'Email is already verified.');

        if (! $this->attemptMail(
            fn () => $request->user()->sendEmailVerificationNotification(),
            'Failed to resend verification email.',
            ['user_id' => $request->user()->id],
        )) {
            return response()->json([
                'message' => 'We could not send the verification email right now. Please try again later or contact clinic support.',
            ], 503);
        }

        return response()->json(['message' => 'Verification code sent to your email address.']);
    }

    public function verifyEmailOtp(Request $request)
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return $this->verifiedUserResponse($user, $request, 'Email is already verified.');
        }

        $cacheKey = $user->emailOtpCacheKey();
        $cached = Cache::get($cacheKey);

        if (
            ! is_array($cached)
            || ($cached['email'] ?? null) !== $user->getEmailForVerification()
            || empty($cached['hash'])
        ) {
            throw ValidationException::withMessages([
                'otp' => 'This verification code has expired or is invalid. Please request a new code.',
            ]);
        }

        $attempts = (int) ($cached['attempts'] ?? 0);
        if ($attempts >= 5) {
            throw ValidationException::withMessages([
                'otp' => 'Too many incorrect verification attempts. Please request a new code.',
            ]);
        }

        if (! Hash::check($validated['otp'], (string) $cached['hash'])) {
            $cached['attempts'] = $attempts + 1;
            Cache::put($cacheKey, $cached, now()->addMinutes(15));

            throw ValidationException::withMessages([
                'otp' => 'The verification code is incorrect.',
            ]);
        }

        Cache::forget($cacheKey);
        $user->markEmailAsVerified();
        event(new Verified($user));

        return $this->verifiedUserResponse($user, $request);
    }

    public function verifyEmail(Request $request, string $id, string $hash)
    {
        $user = User::findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), (string) $hash)) {
            abort(403, 'Invalid verification link.');
        }

        if (Auth::check() && (string) Auth::id() !== (string) $user->getKey()) {
            abort(403, 'This verification link belongs to a different account.');
        }

        if (! $user->hasVerifiedEmail()) {
            Cache::forget($user->emailOtpCacheKey());
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        if (! Auth::check()) {
            Auth::login($user);
            $request->session()->regenerate();
            $this->stampActiveSession($request, $user);
        }

        return $this->verifiedUserResponse($user, $request);
    }

    private function verifiedUserResponse(User $user, Request $request, ?string $customMessage = null)
    {
        if ($user->isStaff()) {
            $message = $customMessage ?? 'Email verified.';
            $target = $user->staffHomeRoute();

            return $request->expectsJson()
                ? response()->json(['message' => $message, 'redirect' => $target])
                : redirect($target)->with('success', $message);
        }

        $targetRoute = $user->profile_completed_at ? 'dashboard' : 'profile.create';
        $message = $customMessage ?? ($user->profile_completed_at
            ? 'Email verified.'
            : 'Email verified. Please complete your profile.');

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'redirect' => route($targetRoute, [], false)])
            : redirect()->route($targetRoute)->with('success', $message);
    }

    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => ['required', 'email:rfc']]);
        $email = Str::lower(trim($request->string('email')->toString()));
        $key = 'password-reset|'.$request->ip().'|'.$email;
        $message = 'If an account exists with that email, a reset link has been sent.';

        if (! RateLimiter::tooManyAttempts($key, 3)) {
            if (! $this->attemptMail(
                fn () => Password::sendResetLink(['email' => $email]),
                'Failed to send password reset email.',
                ['email' => $email],
            )) {
                $tokenTable = (string) config('auth.passwords.users.table', 'password_reset_tokens');
                DB::table($tokenTable)->where('email', $email)->delete();

                $errorMsg = 'We could not send the reset email right now. Please try again later.';

                return $request->expectsJson()
                    ? response()->json(['message' => $errorMsg], 503)
                    : back()->withErrors(['email' => $errorMsg]);
            }

            RateLimiter::hit($key, 900);
        }

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('status', $message);
    }

    public function resetPassword(Request $request)
    {
        $request->merge([
            'email' => Str::lower(trim($request->string('email')->toString())),
        ]);
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc'],
            'password' => $this->strongPasswordRules(),
        ]);

        $status = Password::reset($validated, function (User $user, string $password): void {
            $user->forceFill(['password' => Hash::make($password)])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $this->attemptMail(
                fn () => $user->notify(new PasswordChangedNotification()),
                'Failed to send password changed notification.',
                ['user_id' => $user->id],
                warning: true,
            );
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Password reset successfully.', 'redirect' => '/'])
            : redirect('/')->with('success', 'Password reset successfully. Please log in.');
    }

    private function attemptMail(callable $send, string $errorMessage, array $context = [], bool $warning = false): bool
    {
        try {
            $send();

            return true;
        } catch (\Throwable $e) {
            $logContext = array_merge($context, ['error' => $e->getMessage()]);
            if ($warning) {
                Log::warning($errorMessage, $logContext);
            } else {
                Log::error($errorMessage, $logContext);
            }

            return false;
        }
    }

    private function cooldownRemaining(?\Carbon\CarbonInterface $lastSentAt, int $cooldownSeconds = 60): int
    {
        if (! $lastSentAt) {
            return 0;
        }

        $expiresAt = $lastSentAt->copy()->addSeconds($cooldownSeconds);
        if ($expiresAt->lte(now())) {
            return 0;
        }

        return max(1, (int) ceil(now()->diffInSeconds($expiresAt)));
    }

    private function attemptSms(callable $send, string $errorMessage, array $context = []): bool
    {
        try {
            $send();

            return true;
        } catch (\Throwable $e) {
            Log::warning($errorMessage, array_merge($context, ['error' => $e->getMessage()]));

            return false;
        }
    }

    private function finalizePendingRegistration(PendingRegistration $pending, Request $request)
    {
        $desktopSecretHash = Cache::pull("pending_desktop:{$pending->token}");
        $pendingToken = $pending->token;

        $user = DB::transaction(function () use ($pending): ?User {
            $dob = $pending->date_of_birth->format('Y-m-d');

            $conflict = User::where('email', $pending->email)
                ->orWhere('canonical_email', $pending->canonical_email)
                ->orWhere('phone', $pending->phone)
                ->orWhere(function ($query) use ($pending, $dob): void {
                    $query->whereRaw('LOWER(name) = ?', [Str::lower($pending->name)])
                        ->where(function ($sub) use ($pending, $dob): void {
                            $sub->whereDate('date_of_birth', $dob)
                                ->orWhere('phone', $pending->phone);
                        });
                })
                ->exists();

            if ($conflict) {
                $pending->delete();

                return null;
            }

            $user = User::create([
                'name' => $pending->name,
                'email' => $pending->email,
                'canonical_email' => $pending->canonical_email,
                'phone' => $pending->phone,
                'date_of_birth' => $dob,
                'password' => $pending->password,
                'email_verified_at' => $pending->email_verified_at,
                'phone_verified_at' => $pending->phone_verified_at,
            ]);

            $pending->delete();

            return $user;
        });

        $request->session()->forget(['pending_registration_token', 'pending_desktop_secret']);

        if (! $user) {
            $msg = 'An account matching your details was already created. Please sign in or reset your password.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 409)
                : redirect()->route('register')->withErrors(['duplicate_account' => $msg]);
        }

        if (is_string($desktopSecretHash) && $desktopSecretHash !== '') {
            Cache::put("pending_handoff:{$pendingToken}", [
                'user_id' => $user->id,
                'secret_hash' => $desktopSecretHash,
            ], now()->addMinutes(10));
        }

        event(new Verified($user));
        Auth::login($user);
        $request->session()->regenerate();
        $this->stampActiveSession($request, $user);

        $message = config('services.sms.otp_enabled', false)
            ? 'Email and mobile number verified! Please complete your profile.'
            : 'Email verified! Please complete your profile.';

        return $request->expectsJson()
            ? response()->json([
                'message' => $message,
                'completed' => true,
                'redirect' => route('profile.create', [], false),
                'user' => $user->only(['id', 'name', 'email', 'phone', 'date_of_birth']),
            ], 201)
            : redirect()->route('profile.create')->with('success', $message);
    }

    private function resolvePendingRegistration(Request $request, ?string $token = null): ?PendingRegistration
    {
        $token = $token ?: $request->query('token') ?: $request->session()->get('pending_registration_token');
        if (! is_string($token) || trim($token) === '') {
            return null;
        }

        $pending = PendingRegistration::where('token', trim($token))->first();
        if (! $pending || $pending->isExpired()) {
            if ($pending) {
                $pending->delete();
            }
            $request->session()->forget(['pending_registration_token', 'pending_desktop_secret']);

            return null;
        }

        $request->session()->put('pending_registration_token', $pending->token);

        return $pending;
    }

    private function pendingEmailVerificationUrl(PendingRegistration $pending, string $plainEmailToken): string
    {
        return URL::temporarySignedRoute(
            'registration.verify-email',
            $pending->expires_at,
            ['token' => $pending->token, 'emailToken' => $plainEmailToken]
        );
    }

    private function maskEmail(string $email): string
    {
        if (! str_contains($email, '@')) {
            return '***';
        }
        [$local, $domain] = explode('@', $email, 2);
        $visible = substr($local, 0, min(2, strlen($local)));

        return $visible.str_repeat('*', max(3, strlen($local) - strlen($visible))).'@'.$domain;
    }

    private function stampActiveSession(Request $request, User $user, bool $keepRememberToken = false): void
    {
        if (! User::hasActiveSessionColumn()) {
            return;
        }

        $deviceToken = Str::random(64);
        $request->session()->put('moa_device_token', $deviceToken);

        $attributes = [
            'active_session_id' => $deviceToken,
        ];

        if (! $keepRememberToken && $user->getRememberToken() !== null) {
            $attributes['remember_token'] = null;
        }

        $user->forceFill($attributes)->saveQuietly();
    }

    private function maskPhone(string $phone): string
    {
        $len = strlen($phone);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - 4).substr($phone, -4);
    }

    private function strongPasswordRules(): array
    {
        return [
            'required',
            'string',
            'min:8',
            'confirmed',
            'regex:/[A-Z]/',
            'regex:/[0-9]/',
            'regex:/[^A-Za-z0-9]/',
        ];
    }
}
