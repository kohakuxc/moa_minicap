@extends('auth.layout')

@section('title', 'Create your account')

@section('content')
    <div class="reg-page-head overview-head">
    <div>
        <h1>Create your <em>account</em></h1>
        <p>Set up secure access to appointments, prescriptions, and your care history.</p>
    </div>
    </div>

    @error('rate_limit')
        <div class="auth-form-note" role="alert" style="margin: 0 0 16px; padding: 12px 14px; border: 1px solid #d59b8d; border-radius: 8px; background: #fff6f4; color: #7a2d23;">
            {{ $message }}
        </div>
    @enderror

    @error('duplicate_account')
        <div class="auth-form-note" role="alert" style="margin: 0 0 16px; padding: 12px 14px; border: 1px solid #d59b8d; border-radius: 8px; background: #fff6f4; color: #7a2d23;">
            <strong>Possible existing account:</strong> {{ $message }}
            <div style="margin-top: 8px; display: flex; gap: 14px; flex-wrap: wrap;">
                <a href="{{ route('password.request') }}" style="color: #7a2d23; font-weight: 600; text-decoration: underline;">Reset your password</a>
                <a href="/" style="color: #1b2b73; font-weight: 600; text-decoration: underline;">Sign in instead</a>
            </div>
        </div>
    @enderror

    <form class="auth-flow-form" method="POST" action="{{ route('auth.register') }}" data-password-form novalidate>
        @csrf
        <label>Full name<span class="required"></span><input type="text" name="name" value="{{ old('name') }}" autocomplete="name"
                required>@error('name')<span class="auth-error">{{ $message }}</span>@enderror</label>
        <label>Date of birth<span class="required"></span><input type="date" name="date_of_birth" value="{{ old('date_of_birth') }}"
                max="{{ now()->subDay()->toDateString() }}" min="1900-01-01" autocomplete="bday" required>@error('date_of_birth')<span class="auth-error">{{ $message }}</span>@enderror</label>
        <label>Email address<span class="required"></span><input type="email" name="email" value="{{ old('email') }}" autocomplete="email"
                required>@error('email')<span class="auth-error">{{ $message }}</span>@enderror</label>
        <label>Mobile number<span class="required"></span><input type="tel" name="phone" value="{{ old('phone') }}" inputmode="numeric" minlength="11" maxlength="11" pattern="\d{11}" placeholder="09171234567" autocomplete="tel" data-phone-11
                required>@error('phone')<span class="auth-error">{{ $message }}</span>@enderror</label>
        <label>Password<span class="required"></span><span class="password-field"><input type="password" name="password" autocomplete="new-password"
                    required data-password><button type="button" class="password-toggle password-toggle-icon"
                    data-password-toggle aria-label="Show password" aria-pressed="false"><i class="bx bx-eye-closed" aria-hidden="true"></i></button></span>@error('password')<span
                    class="auth-error">{{ $message }}</span>@enderror</label>
        <div class="password-strength" data-password-strength aria-live="polite"><span>Password must include:</span>
            <ul>
                <li data-rule="length">8 characters</li>
                <li data-rule="uppercase">1 uppercase letter</li>
                <li data-rule="number">1 number</li>
                <li data-rule="special">1 special character</li>
            </ul>
        </div>
        <label><span class="required">Confirm password</span><span class="password-field"><input type="password" name="password_confirmation"
                    autocomplete="new-password" required data-password-confirm><button type="button" class="password-toggle password-toggle-icon"
                    data-password-toggle aria-label="Show password" aria-pressed="false"><i class="bx bx-eye-closed" aria-hidden="true"></i></button></span>@error('password_confirmation')<span
                    class="auth-error">{{ $message }}</span>@enderror</label>
        <label class="terms-field"><input type="checkbox" name="terms" value="1" data-guard-label="Terms of Service &amp; Data Privacy Policy" required @checked(old('terms'))><span>I
                agree to the <a href="#terms">Terms of Service</a> and <a href="#privacy">Data Privacy
                    Policy</a>.</span></label>
        @error('terms')<span class="auth-error">{{ $message }}</span>@enderror

        @if(!empty($turnstileEnabled) && !empty($turnstileSiteKey))
            <div class="turnstile-wrap">
                <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}"></div>
                @error('cf-turnstile-response')<span class="auth-error">{{ $message }}</span>@enderror
            </div>
        @endif

        @if(($errors->has('email') || $errors->has('phone')) && !$errors->has('duplicate_account'))
            <p class="auth-form-note">That email or mobile number may already be registered. Check your details, <a href="{{ route('password.request') }}">reset your password</a>, or <a href="/">sign in instead</a>.</p>
        @endif
        <button class="button button-teal auth-submit" type="submit">Continue to verification</button>
    </form>
    <p class="auth-flow-footer">Already have an account? <a href="/">Log in</a></p>
@endsection

@push('scripts')
    @if(!empty($turnstileEnabled) && !empty($turnstileSiteKey))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
    <script>
        document.querySelectorAll('[data-password-toggle]').forEach((toggle) => toggle.addEventListener('click', () => {
            const input = toggle.parentElement.querySelector('input');
            const willShow = input.type === 'password';
            input.type = willShow ? 'text' : 'password';
            const icon = toggle.querySelector('i.bx');
            if (icon) {
                icon.classList.toggle('bx-eye', willShow);
                icon.classList.toggle('bx-eye-closed', !willShow);
            }
            toggle.setAttribute('aria-label', willShow ? 'Hide password' : 'Show password');
            toggle.setAttribute('aria-pressed', String(willShow));
        }));

        const regForm = document.querySelector('[data-password-form]');
        const password = document.querySelector('[data-password]');
        const passwordConfirm = document.querySelector('[data-password-confirm]');
        const regPhone = document.querySelector('[data-phone-11]');
        regPhone?.addEventListener('input', () => {
            const cleaned = String(regPhone.value || '').replace(/\D+/g, '').slice(0, 11);
            if (regPhone.value !== cleaned) regPhone.value = cleaned;
        });
        const rules = {
            length: (value) => value.length >= 8,
            uppercase: (value) => /[A-Z]/.test(value),
            number: (value) => /[0-9]/.test(value),
            special: (value) => /[^A-Za-z0-9]/.test(value),
        };

        password?.addEventListener('input', () => Object.entries(rules).forEach(([name, check]) => document.querySelector(`[data-rule="${name}"]`)?.classList.toggle('is-valid', check(password.value))));

        if (regForm) {
            const clearMissing = (event) => {
                if (event.target.classList?.contains('is-ehr-missing') && String(event.target.value ?? '').trim() !== '') {
                    event.target.classList.remove('is-ehr-missing');
                }
            };
            regForm.addEventListener('input', clearMissing);
            regForm.addEventListener('change', clearMissing);

            regForm.addEventListener('submit', (event) => {
                if (regForm.dataset.guardConfirmed === '1') {
                    return;
                }
                if (!window.MOAFormGuard) {
                    return;
                }

                event.preventDefault();

                const missing = window.MOAFormGuard.collectMissingFields(regForm);

                if (regPhone) {
                    const phoneDigits = String(regPhone.value || '').replace(/\D+/g, '');
                    if (regPhone.value.trim() !== '' && phoneDigits.length !== 11 && !missing.some((m) => m.el === regPhone)) {
                        regPhone.classList.add('is-ehr-missing');
                        missing.push({ el: regPhone, label: 'Mobile number (must be exactly 11 digits)' });
                    }
                }

                if (password && password.value.trim() !== '') {
                    const passesAllRules = Object.values(rules).every((check) => check(password.value));
                    if (!passesAllRules && !missing.some((m) => m.el === password)) {
                        password.classList.add('is-ehr-missing');
                        missing.push({ el: password, label: 'Password (8+ chars, uppercase, number, special char)' });
                    }
                }

                if (passwordConfirm && passwordConfirm.value.trim() !== '' && password && passwordConfirm.value !== password.value) {
                    passwordConfirm.classList.add('is-ehr-missing');
                    missing.push({ el: passwordConfirm, label: 'Confirm password (must match Password)' });
                }

                if (missing.length > 0) {
                    window.MOAFormGuard.openValidationModal(missing, {
                        kicker: 'Incomplete Account Registration',
                        title: 'Please fill all boxes',
                        subtitle: 'You need to fill these boxes properly before continuing to account verification.',
                    });
                    return;
                }

                window.MOAFormGuard.confirmForm(regForm, {
                    kicker: 'Ready to Create Account',
                    title: 'Confirm your account details',
                    subtitle: 'All required boxes are filled. Please verify your registration details below — are you sure you want to continue to verification?',
                    buttonText: 'Confirm & Continue to Verification',
                });
            });
        }
    </script>
@endpush
