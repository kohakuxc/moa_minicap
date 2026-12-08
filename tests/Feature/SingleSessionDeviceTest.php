<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceSingleSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SingleSessionDeviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_stamps_active_session_id_and_displaced_patient_is_logged_out_and_notified(): void
    {
        $patient = User::factory()->create([
            'role' => User::ROLE_PATIENT,
            'email' => 'single-patient@example.com',
            'password' => Hash::make('StrongPass1!'),
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        // Log in on Device 1
        $this->postJson('/auth/login', [
            'email' => $patient->email,
            'password' => 'StrongPass1!',
            'login_portal' => 'patient',
        ])->assertOk();

        $patient->refresh();
        $this->assertNotEmpty($patient->active_session_id);
        $this->assertSame(session('moa_device_token'), $patient->active_session_id);

        // Authenticated portal includes real-time single-session displaced guard
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('single_session_displaced_modal', false)
            ->assertSee('/auth/session-status', false);

        // Simulate Device 2 logging in with a different session ID
        $patient->forceFill(['active_session_id' => 'device-2-active-session-id'])->saveQuietly();

        // Device 1 idle poll detects displacement immediately and logs out with message
        $this->getJson('/auth/session-status')
            ->assertStatus(401)
            ->assertJson([
                'active' => false,
                'replaced' => true,
                'message' => EnforceSingleSession::DISPLACED_MESSAGE,
                'redirect' => '/?login=1&session_replaced=1',
            ]);

        $this->assertGuest();
    }

    public function test_displaced_staff_navigation_logs_out_redirects_to_staff_login_and_shows_notice(): void
    {
        $optometrist = User::factory()->create([
            'role' => User::ROLE_OPTOMETRIST,
            'email' => 'single-doc@example.com',
            'password' => Hash::make('StrongPass1!'),
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        // Log in on Staff Device 1
        $this->postJson('/auth/login', [
            'email' => $optometrist->email,
            'password' => 'StrongPass1!',
            'login_portal' => 'staff',
        ])->assertOk();

        // Device 2 signs into the same account
        $optometrist->forceFill(['active_session_id' => 'second-staff-device-session'])->saveQuietly();

        // Device 1 attempts to navigate inside the staff portal
        $response = $this->get('/admin/appointments/requests');
        $response->assertRedirect('/?staff-login=1&session_replaced=1');
        $response->assertSessionHas('session_replaced_notice', EnforceSingleSession::DISPLACED_MESSAGE);
        $this->assertGuest();

        // Following redirect displays the displaced-session notice on the landing login modal
        $this->get('/?staff-login=1&session_replaced=1')
            ->assertOk()
            ->assertSee(EnforceSingleSession::DISPLACED_MESSAGE);
    }

    public function test_normal_logout_clears_active_session_id_and_matching_device_stays_active(): void
    {
        $patient = User::factory()->create([
            'role' => User::ROLE_PATIENT,
            'email' => 'logout-clear@example.com',
            'password' => Hash::make('StrongPass1!'),
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $this->postJson('/auth/login', [
            'email' => $patient->email,
            'password' => 'StrongPass1!',
            'login_portal' => 'patient',
        ])->assertOk();

        $this->getJson('/auth/session-status')
            ->assertOk()
            ->assertJson(['active' => true]);

        $this->post('/auth/logout')->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($patient->fresh()->active_session_id);
    }
}
