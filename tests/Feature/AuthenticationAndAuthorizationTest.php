<?php

namespace Tests\Feature;

use App\Models\PendingRegistration;
use App\Models\User;
use App\Models\DoctorAvailability;
use App\Notifications\PendingRegistrationVerifyEmail;
use App\Notifications\VerifyEmailWithCode;
use App\Support\BookingRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthenticationAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_can_register_and_password_is_hashed_in_pending_registration(): void
    {
        Notification::fake();

        $response = $this->postJson('/auth/register', [
            'name' => 'Jane Patient',
            'date_of_birth' => '1995-04-12',
            'email' => 'jane@example.com',
            'phone' => '0917-555-0100',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'terms' => '1',
        ]);

        $response->assertStatus(202);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'jane@example.com']);

        $pending = PendingRegistration::where('email', 'jane@example.com')->firstOrFail();
        $this->assertSame('+639175550100', $pending->phone);
        $this->assertTrue(Hash::check('Password123!', $pending->password));
        Notification::assertSentTo(new AnonymousNotifiable, PendingRegistrationVerifyEmail::class);
    }

    public function test_registration_succeeds_gracefully_when_verification_email_fails(): void
    {
        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException('SMTP connection timed out'));

        $response = $this->post('/auth/register', [
            'name' => 'Grace Patient',
            'date_of_birth' => '1994-03-10',
            'email' => 'grace@example.com',
            'phone' => '0917-555-0199',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'terms' => '1',
        ]);

        $response->assertRedirect(route('registration.verify.notice'));
        $response->assertSessionHas('warning');
        $this->assertGuest();
        $this->assertDatabaseHas('pending_registrations', ['email' => 'grace@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'grace@example.com']);
    }

    public function test_resend_verification_returns_503_when_mailer_fails(): void
    {
        $user = User::factory()->unverified()->create();

        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException('Mailer unavailable'));

        $this->actingAs($user)
            ->postJson('/email/verification-notification')
            ->assertStatus(503)
            ->assertJsonStructure(['message']);
    }

    public function test_clicking_verification_link_while_logged_out_verifies_logs_in_and_redirects_to_profile(): void
    {
        $user = User::factory()->unverified()->create([
            'profile_completed_at' => null,
        ]);

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );

        $response = $this->get($verificationUrl);

        $response->assertRedirect(route('profile.create'));
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $this->get('/profile/create')
            ->assertOk()
            ->assertSee('Complete your profile.')
            ->assertSee('Email verified. Please complete your profile.');
    }

    public function test_clicking_verification_link_with_invalid_hash_is_forbidden(): void
    {
        $user = User::factory()->unverified()->create();

        $invalidUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong@example.com')]
        );

        $this->get($invalidUrl)->assertForbidden();
        $this->assertGuest();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_different_authenticated_user_cannot_verify_another_users_link(): void
    {
        $otherUser = User::factory()->create();
        $targetUser = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $targetUser->id, 'hash' => sha1($targetUser->getEmailForVerification())]
        );

        $this->actingAs($otherUser)
            ->get($verificationUrl)
            ->assertForbidden();

        $this->assertAuthenticatedAs($otherUser);
        $this->assertFalse($targetUser->fresh()->hasVerifiedEmail());
    }

    public function test_authenticated_unverified_user_can_verify_email_with_six_digit_otp(): void
    {
        Notification::fake();
        $capturedOtp = null;

        $user = User::factory()->unverified()->create([
            'profile_completed_at' => null,
        ]);

        $this->actingAs($user)
            ->postJson('/email/verification-notification')
            ->assertOk();

        Notification::assertSentTo(
            $user,
            VerifyEmailWithCode::class,
            function (VerifyEmailWithCode $notification) use (&$capturedOtp): bool {
                $capturedOtp = $notification->emailOtp;

                return true;
            }
        );

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $capturedOtp);

        $this->actingAs($user)
            ->post('/email/verify-otp', ['otp' => '000000'])
            ->assertSessionHasErrors(['otp']);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->actingAs($user)
            ->post('/email/verify-otp', ['otp' => $capturedOtp])
            ->assertRedirect(route('profile.create'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_resend_mailer_transport_can_be_resolved(): void
    {
        config([
            'mail.default' => 'resend',
            'services.resend.key' => 're_test_1234567890',
        ]);

        $transport = app('mail.manager')->mailer('resend')->getSymfonyTransport();

        $this->assertInstanceOf(\Illuminate\Mail\Transport\ResendTransport::class, $transport);
    }

    public function test_brevo_mailer_sends_email_via_http_api(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'https://api.brevo.com/v3/smtp/email' => \Illuminate\Support\Facades\Http::response([
                'messageId' => '<brevo-test-123>',
            ], 201),
        ]);

        config([
            'mail.default' => 'brevo',
            'services.brevo.key' => 'xkeysib-test-key',
            'mail.from.address' => 'clinic@example.com',
            'mail.from.name' => 'MOA Optical Clinic',
        ]);

        $transport = app('mail.manager')->mailer('brevo')->getSymfonyTransport();
        $this->assertInstanceOf(\App\Mail\Transport\BrevoTransport::class, $transport);

        \Illuminate\Support\Facades\Mail::mailer('brevo')->raw('Verify your account', function ($message): void {
            $message->to('patient@example.com', 'Patient Name')->subject('Verify Email');
        });

        \Illuminate\Support\Facades\Http::assertSent(function ($request): bool {
            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->header('api-key')[0] === 'xkeysib-test-key'
                && $request['sender']['email'] === 'clinic@example.com'
                && $request['to'][0]['email'] === 'patient@example.com'
                && $request['subject'] === 'Verify Email';
        });
    }

    public function test_brevo_mailer_throws_transport_exception_on_api_error(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'https://api.brevo.com/v3/smtp/email' => \Illuminate\Support\Facades\Http::response([
                'message' => 'Key not found',
            ], 401),
        ]);

        config([
            'mail.default' => 'brevo',
            'services.brevo.key' => 'invalid-key',
            'mail.from.address' => 'clinic@example.com',
        ]);

        $this->expectException(\Symfony\Component\Mailer\Exception\TransportException::class);

        \Illuminate\Support\Facades\Mail::mailer('brevo')->raw('Hello', function ($message): void {
            $message->to('patient@example.com')->subject('Test');
        });
    }

    public function test_registration_requires_terms_and_a_strong_password(): void
    {
        Notification::fake();

        $this->postJson('/auth/register', [
            'name' => 'Jane Patient',
            'date_of_birth' => '1996-05-20',
            'email' => 'jane-weak@example.com',
            'phone' => '0917-555-0101',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password', 'terms']);
    }

    public function test_registration_rejects_a_duplicate_mobile_number(): void
    {
        Notification::fake();
        User::factory()->create(['phone' => '+639175550102']);

        $this->postJson('/auth/register', [
            'name' => 'Another Patient',
            'date_of_birth' => '1992-08-15',
            'email' => 'another@example.com',
            'phone' => ' 0917-555-0102 ',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'terms' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone']);
    }

    public function test_completed_patient_login_goes_to_landing_page(): void
    {
        $user = User::factory()->create([
            'email' => 'complete@example.com',
            'password' => 'Password123!',
            'profile_completed_at' => now(),
        ]);

        $this->postJson('/auth/login', [
            'email' => $user->email,
            'password' => 'Password123!',
        ])->assertOk()->assertJsonPath('redirect', '/');
    }

    public function test_completed_patient_cannot_reopen_profile_setup(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $this->actingAs($user)->get('/profile/create')->assertRedirect('/dashboard');
    }

    public function test_initial_profile_completion_redirects_to_appointment_creation(): void
    {
        $user = User::factory()->create([
            'name' => 'New Patient',
            'date_of_birth' => '1996-06-15',
            'email' => 'newpatient@example.com',
            'phone' => '+639175550188',
            'email_verified_at' => now(),
            'profile_completed_at' => null,
        ]);

        // Missing address is rejected during profile completion
        $this->actingAs($user)->patch('/profile', [
            'name' => 'New Patient',
            'date_of_birth' => '1996-06-15',
            'email' => 'newpatient@example.com',
            'phone' => '0917-555-0188',
        ])->assertSessionHasErrors(['address']);

        $this->actingAs($user)->patch('/profile', [
            'name' => 'New Patient',
            'date_of_birth' => '1996-06-15',
            'email' => 'newpatient@example.com',
            'phone' => '0917-555-0188',
            'address' => '123 Bonifacio St., Quezon City',
        ])->assertRedirect(route('patient.appointments.create'));

        $freshUser = $user->fresh();
        $this->assertNotNull($freshUser->profile_completed_at);
        $this->assertSame('123 Bonifacio St., Quezon City', $freshUser->address);
    }

    public function test_password_reset_request_is_generic(): void
    {
        $this->postJson('/auth/forgot-password', ['email' => 'missing@example.com'])
            ->assertOk()
            ->assertJson(['message' => 'If an account exists with that email, a reset link has been sent.']);
    }

    public function test_failed_password_reset_mail_clears_token_and_does_not_throttle_retry(): void
    {
        $user = User::factory()->create([
            'email' => 'retry-reset@example.com',
            'email_verified_at' => now(),
        ]);

        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException('Mailer unavailable'));

        $this->postJson('/auth/forgot-password', ['email' => $user->email])
            ->assertStatus(503);

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        Notification::fake();

        $this->postJson('/auth/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJson(['message' => 'If an account exists with that email, a reset link has been sent.']);

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        Notification::assertSentTo($user, \Illuminate\Auth\Notifications\ResetPassword::class);
    }

    public function test_patient_cannot_access_admin_area(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'patient', 'email_verified_at' => now()]))
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_patient_records_are_isolated(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $other = User::factory()->create(['email_verified_at' => now()]);
        $appointment = $other->appointments()->create([
            'service' => 'Exam',
            'starts_at' => now()->addDay(),
        ]);

        $this->actingAs($owner)->delete("/appointments/{$appointment->id}")->assertForbidden();
    }

    public function test_verified_patient_can_request_an_appointment(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->postJson('/appointments', [
            'service' => 'Comprehensive eye exam',
            'starts_at' => BookingRules::earliest()->setTime(10, 0)->toDateTimeString(),
        ])->assertCreated();

        $this->assertDatabaseHas('appointments', [
            'user_id' => $user->id,
            'service' => 'Comprehensive eye exam',
            'status' => 'requested',
        ]);
    }

    public function test_doctor_can_publish_availability_and_manage_requests(): void
    {
        $doctor = User::factory()->create([
            'role' => 'doctor',
            'email_verified_at' => now(),
        ]);
        $patient = User::factory()->create(['email_verified_at' => now()]);
        $startsAt = BookingRules::earliest()->setTime(10, 0);
        while ($startsAt->isWeekend() || BookingRules::isClosedDate($startsAt)) {
            $startsAt = $startsAt->copy()->addDay();
        }

        $this->actingAs($doctor)->post('/admin/availability', [
            'starts_at' => $startsAt->toDateTimeString(),
            'ends_at' => $startsAt->copy()->addHours(8)->toDateTimeString(),
        ])->assertRedirect();

        $this->assertDatabaseHas('doctor_availabilities', ['doctor_id' => $doctor->id]);

        $this->actingAs($patient)->postJson('/appointments', [
            'service' => 'Comprehensive eye exam',
            'starts_at' => $startsAt->toDateTimeString(),
        ])->assertCreated();

        $appointment = $patient->appointments()->firstOrFail();
        $this->actingAs($doctor)->patchJson("/admin/appointments/{$appointment->id}", [
            'status' => 'confirmed',
        ])->assertRedirect();

        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'confirmed']);
    }

    public function test_register_and_forgot_password_routes_redirect_to_landing_page_modals(): void
    {
        $this->get('/register')->assertRedirect('/?register=1');
        $this->get('/forgot-password')->assertRedirect('/?forgot-password=1');

        $landing = $this->get('/');
        $landing->assertOk()
            ->assertSee('data-modal="auth"', false)
            ->assertSee('data-modal="staff-auth"', false)
            ->assertSee('data-open-staff-login', false)
            ->assertSee('data-auth-form="staff-login"', false)
            ->assertSee('data-auth-view="login"', false)
            ->assertSee('data-auth-view="register"', false)
            ->assertSee('data-auth-view="forgot"', false)
            ->assertSee('data-password-toggle', false)
            ->assertSee('bx-eye-closed', false)
            ->assertSee('data-phone-11', false)
            ->assertSee('maxlength="11"', false)
            ->assertSee('id="shared_form_validation_modal"', false)
            ->assertSee('id="shared_form_confirm_modal"', false);
    }

    public function test_patient_and_staff_login_modals_enforce_portal_roles(): void
    {
        $patient = User::factory()->create([
            'role' => 'patient',
            'email' => 'patient-portal@example.com',
            'password' => 'Password123!',
            'profile_completed_at' => now(),
        ]);

        $staff = User::factory()->create([
            'role' => 'doctor',
            'email' => 'doctor-portal@example.com',
            'password' => 'Password123!',
        ]);

        $this->postJson('/auth/login', [
            'email' => $staff->email,
            'password' => 'Password123!',
            'login_portal' => 'patient',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->assertGuest();

        $this->postJson('/auth/login', [
            'email' => $patient->email,
            'password' => 'Password123!',
            'login_portal' => 'staff',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->assertGuest();

        $this->postJson('/auth/login', [
            'email' => $staff->email,
            'password' => 'Password123!',
            'login_portal' => 'staff',
        ])->assertOk()->assertJsonPath('redirect', '/admin/appointments?range=today');
        $this->assertAuthenticatedAs($staff);

        $this->postJson('/auth/logout')->assertOk();

        $admin = User::factory()->create([
            'role' => 'admin',
            'email' => 'admin-portal@example.com',
            'password' => 'Password123!',
        ]);

        $this->postJson('/auth/login', [
            'email' => $admin->email,
            'password' => 'Password123!',
            'login_portal' => 'staff',
        ])->assertOk()->assertJsonPath('redirect', '/admin');
        $this->assertAuthenticatedAs($admin);

        $this->postJson('/auth/logout')->assertOk();

        $this->postJson('/auth/login', [
            'email' => $patient->email,
            'password' => 'Password123!',
            'login_portal' => 'patient',
        ])->assertOk()->assertJsonPath('redirect', '/');
        $this->assertAuthenticatedAs($patient);

        $this->postJson('/auth/logout')->assertOk();

        $receptionist = User::factory()->create([
            'role' => 'receptionist',
            'email' => 'receptionist-portal@example.com',
            'password' => 'Password123!',
        ]);

        $this->postJson('/auth/login', [
            'email' => $receptionist->email,
            'password' => 'Password123!',
            'login_portal' => 'staff',
        ])->assertOk()->assertJsonPath('redirect', '/admin/appointments?range=today');
        $this->assertAuthenticatedAs($receptionist);
    }

    public function test_registration_requires_exact_eleven_digit_mobile_number(): void
    {
        Notification::fake();

        $basePayload = [
            'name' => 'Elena Cruz',
            'date_of_birth' => '1997-08-15',
            'email' => 'elena@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'terms' => '1',
        ];

        $this->postJson('/auth/register', array_merge($basePayload, ['phone' => '0917123456']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);

        $this->postJson('/auth/register', array_merge($basePayload, ['phone' => '091712345678']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);

        $this->postJson('/auth/register', array_merge($basePayload, ['phone' => '09171234567']))
            ->assertStatus(202);
    }
}
