<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use App\Notifications\AppointmentStatusNotification;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PendingRequestsFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    }

    private function createVerifiedUser(string $role, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ], $overrides));
    }

    public function test_pending_requests_page_uses_accept_and_cancel_flow_without_dropdown_or_date_editor(): void
    {
        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST, ['name' => 'Dr. Elena Cruz']);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Pending Flow Patient']);

        Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Comprehensive Eye Exam',
            'starts_at' => now()->addDays(2)->setTime(10, 0),
            'duration_minutes' => 30,
            'status' => 'requested',
        ]);

        $response = $this->actingAs($patient)->get('/dashboard');
        $response->assertOk();
        $response->assertSee('Appointment Request · Pending Approval');
        $response->assertSee('Waiting for doctor approval:');
        $response->assertDontSee('Add to calendar');

        $upcoming = $this->actingAs($patient)->get('/appointments/upcoming');
        $upcoming->assertOk();
        $upcoming->assertSee('Pending Approval');
        $upcoming->assertSee('Pending doctor approval');

        $response = $this->actingAs($admin)->get('/admin/appointments/requests');
        $response->assertOk();
        $response->assertSee('Pending Flow Patient');
        $response->assertSee('Accept');
        $response->assertSee('Cancel');
        $response->assertSee('data-open-accept-modal', false);
        $response->assertSee('data-accept-request-modal', false);
        $response->assertSee('Appointment Accepted');
        $response->assertSee('Confirm');

        $html = $response->getContent();
        $this->assertStringNotContainsString('<select name="status"', $html);
        $this->assertStringNotContainsString('type="datetime-local"', $html);
        $this->assertStringNotContainsString('Save Update', $html);
    }

    public function test_accepting_pending_request_approves_transfers_to_awaiting_arrivals_and_notifies_patient(): void
    {
        Notification::fake();

        $smsMessages = [];
        $this->app->instance(SmsService::class, new class($smsMessages) extends SmsService
        {
            public function __construct(public array &$captured) {}

            public function send(string $recipient, string $content): void
            {
                $this->captured[] = ['recipient' => $recipient, 'content' => $content];
            }
        });

        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, [
            'name' => 'Approved Flow Patient',
            'phone' => '+639171112233',
        ]);

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Contact Lens Fitting',
            'starts_at' => now()->addDays(1)->setTime(14, 0),
            'duration_minutes' => 30,
            'status' => 'requested',
        ]);

        $this->actingAs($admin)
            ->patch("/admin/appointments/{$appointment->id}", [
                'status' => 'confirmed',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Appointment approved for Approved Flow Patient and transferred to Awaiting Arrivals.');

        $this->assertSame('confirmed', $appointment->fresh()->status);

        // Removed from Pending Requests, present in Awaiting Arrivals
        $this->actingAs($admin)->get('/admin/appointments/requests')
            ->assertOk()
            ->assertSee('No pending appointment requests')
            ->assertDontSee('Contact Lens Fitting');

        $this->actingAs($admin)->get('/admin/appointments')
            ->assertOk()
            ->assertSee('Approved Flow Patient');

        Notification::assertSentTo(
            $patient,
            AppointmentStatusNotification::class,
            fn (AppointmentStatusNotification $notification, array $channels): bool =>
                $notification->outcome === 'confirmed'
                && in_array('database', $channels, true)
                && in_array('mail', $channels, true)
        );

        $this->assertCount(1, $smsMessages);
        $this->assertSame('+639171112233', $smsMessages[0]['recipient']);
        $this->assertStringContainsString('approved', $smsMessages[0]['content']);
    }

    public function test_cancelling_pending_request_requires_reason_notifies_patient_and_shows_portal_alert(): void
    {
        $smsMessages = [];
        $this->app->instance(SmsService::class, new class($smsMessages) extends SmsService
        {
            public function __construct(public array &$captured) {}

            public function send(string $recipient, string $content): void
            {
                $this->captured[] = ['recipient' => $recipient, 'content' => $content];
            }
        });

        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, [
            'name' => 'Cancelled Flow Patient',
            'phone' => '+639179998877',
        ]);

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Pediatric Vision Check',
            'starts_at' => now()->addDays(3)->setTime(11, 0),
            'duration_minutes' => 30,
            'status' => 'requested',
        ]);

        // Short reason fails validation
        $this->actingAs($admin)
            ->patch("/admin/appointments/{$appointment->id}", [
                'status' => 'cancelled',
                'appointment_id' => $appointment->id,
                'reason' => 'No',
            ])
            ->assertSessionHasErrors('reason');

        $this->assertSame('requested', $appointment->fresh()->status);

        // Valid cancellation reason
        $reasonText = 'Optometrist is unavailable due to an emergency clinic conference.';
        $this->actingAs($admin)
            ->patch("/admin/appointments/{$appointment->id}", [
                'status' => 'cancelled',
                'appointment_id' => $appointment->id,
                'reason' => $reasonText,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Appointment cancelled for Cancelled Flow Patient. The patient has been notified.');

        $fresh = $appointment->fresh();
        $this->assertSame('cancelled', $fresh->status);
        $this->assertSame($reasonText, $fresh->reason);

        // Not in Pending Requests and not in Awaiting Arrivals
        $this->actingAs($admin)->get('/admin/appointments/requests')
            ->assertOk()
            ->assertSee('No pending appointment requests')
            ->assertDontSee('Pediatric Vision Check');
        $this->actingAs($admin)->get('/admin/appointments')
            ->assertOk()
            ->assertDontSee('Cancelled Flow Patient');

        // SMS sent
        $this->assertCount(1, $smsMessages);
        $this->assertSame('+639179998877', $smsMessages[0]['recipient']);
        $this->assertStringContainsString($reasonText, $smsMessages[0]['content']);

        // Patient portal keeps alerts inside the topbar notification bell dropdown with a red unread dot (not inline dashboard toasts)
        $portal = $this->actingAs($patient)->get('/dashboard');
        $portal->assertOk();
        $portal->assertSee('data-notif-menu', false);
        $portal->assertSee('data-notif-unread-dot', false);
        $portal->assertSee('data-notif-trigger', false);
        $portal->assertSee('data-patient-notif-modal', false);
        $portal->assertDontSee('class="patient-alerts-stack"', false);
        $portal->assertSee('Appointment Request Cancelled');
        $portal->assertSee($reasonText);

        $notification = $patient->fresh()->unreadNotifications()->firstOrFail();
        $this->actingAs($patient)
            ->postJson("/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJson(['unread_count' => 0]);

        $this->assertCount(0, $patient->fresh()->unreadNotifications);

        // Once read, the red unread dot element is gone while notifications remain viewable in the bell menu
        $this->actingAs($patient)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('class="notif-unread-dot"', false)
            ->assertSee('Appointment Request Cancelled');
    }
}
