<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ClinicService;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientCompletedAppointmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    }

    private function createVerifiedUser(string $role = User::ROLE_PATIENT): User
    {
        return User::factory()->create([
            'role' => $role,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);
    }

    public function test_completed_future_appointment_is_excluded_from_upcoming_and_counted_in_visits(): void
    {
        $patient = $this->createVerifiedUser();
        $futureStart = now()->addDays(8)->setTime(10, 0);

        Appointment::create([
            'user_id' => $patient->id,
            'service' => 'Comprehensive Eye Exam',
            'specialist' => 'Dr. Admin',
            'starts_at' => $futureStart,
            'duration_minutes' => 30,
            'status' => 'completed',
        ]);

        $dashboard = $this->actingAs($patient)->get('/dashboard');
        $dashboard->assertOk();
        $dashboard->assertSee('Nothing scheduled yet');
        $dashboard->assertDontSee($futureStart->format('l, M j'));
        $dashboard->assertSee('You have 0 upcoming appointments,');
        $dashboard->assertSee('1 past visit.');

        $upcoming = $this->actingAs($patient)->get('/appointments/upcoming');
        $upcoming->assertOk();
        $upcoming->assertSee('Your calendar is clear.');
        $upcoming->assertDontSee('Comprehensive Eye Exam');

        $history = $this->actingAs($patient)->get('/appointments/history');
        $history->assertOk();
        $history->assertSee('Comprehensive Eye Exam');
        $history->assertSee('Completed');
    }

    public function test_active_future_appointment_still_appears_as_upcoming(): void
    {
        $patient = $this->createVerifiedUser();
        $futureStart = now()->addDays(8)->setTime(10, 0);

        Appointment::create([
            'user_id' => $patient->id,
            'service' => 'Comprehensive Eye Exam',
            'specialist' => 'Dr. Admin',
            'starts_at' => $futureStart,
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        $dashboard = $this->actingAs($patient)->get('/dashboard');
        $dashboard->assertOk();
        $dashboard->assertSee($futureStart->format('l, M j'));
        $dashboard->assertSee('You have 1 upcoming appointment,');

        $upcoming = $this->actingAs($patient)->get('/appointments/upcoming');
        $upcoming->assertOk();
        $upcoming->assertSee('Comprehensive Eye Exam');
        $upcoming->assertSee('Cancel');
    }

    public function test_dispensing_checkout_marks_linked_appointment_as_completed(): void
    {
        $receptionist = $this->createVerifiedUser(User::ROLE_RECEPTIONIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT);

        $service = ClinicService::create([
            'name' => 'Comprehensive Eye Exam',
            'slug' => 'comprehensive-eye-exam-dispense-test',
            'category' => 'clinical',
            'duration_minutes' => 30,
            'fee' => 850.00,
            'is_active' => true,
        ]);

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'service_id' => $service->id,
            'service' => $service->name,
            'specialist' => 'Dr. Admin',
            'starts_at' => now()->addDays(5)->setTime(10, 0),
            'duration_minutes' => 30,
            'status' => 'in_progress',
        ]);

        $ticket = QueueTicket::create([
            'ticket_number' => 'A-001',
            'appointment_id' => $appointment->id,
            'patient_id' => $patient->id,
            'patient_name' => $patient->name,
            'service_id' => $service->id,
            'status' => QueueTicket::STATUS_DISPENSING,
            'check_in_time' => now(),
        ]);

        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'service_ids' => [$service->id],
            'payment_method' => 'cash',
            'cash_tendered' => 1000.00,
        ])->assertRedirect();

        $this->assertSame(QueueTicket::STATUS_COMPLETED, $ticket->fresh()->status);
        $this->assertSame('completed', $appointment->fresh()->status);

        $dashboard = $this->actingAs($patient)->get('/dashboard');
        $dashboard->assertOk();
        $dashboard->assertSee('Nothing scheduled yet');
        $dashboard->assertSee('You have 0 upcoming appointments,');
    }
}
