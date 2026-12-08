<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AwaitingArrivalsTest extends TestCase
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

    public function test_awaiting_arrivals_shows_only_accepted_un_checked_in_appointments_grouped_by_date(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(9, 0));

        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST, ['name' => 'Dr. Elena Cruz']);

        $todayPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Today Confirmed Patient']);
        $tomorrowPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Tomorrow Rescheduled Patient']);
        $upcomingPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Upcoming Confirmed Patient']);

        $requestedPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Pending Request Patient']);
        $cancelledPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Cancelled Visit Patient']);
        $completedPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Completed Visit Patient']);
        $checkedInPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Already CheckedIn Patient']);

        Appointment::create([
            'user_id' => $todayPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Comprehensive Eye Exam',
            'starts_at' => now()->setTime(14, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        Appointment::create([
            'user_id' => $tomorrowPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Contact Lens Fitting',
            'starts_at' => now()->addDay()->setTime(9, 30),
            'duration_minutes' => 45,
            'status' => 'rescheduled',
            'reason' => 'Moved to morning slot',
        ]);

        Appointment::create([
            'user_id' => $upcomingPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Pediatric Vision Check',
            'starts_at' => now()->addDays(5)->setTime(11, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        // Excluded statuses / checked-in
        Appointment::create([
            'user_id' => $requestedPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Eye Exam',
            'starts_at' => now()->addDays(2)->setTime(10, 0),
            'duration_minutes' => 30,
            'status' => 'requested',
        ]);

        Appointment::create([
            'user_id' => $cancelledPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Eye Exam',
            'starts_at' => now()->addDays(2)->setTime(11, 0),
            'duration_minutes' => 30,
            'status' => 'cancelled',
            'reason' => 'Cancelled by patient',
        ]);

        Appointment::create([
            'user_id' => $completedPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Eye Exam',
            'starts_at' => now()->subDay()->setTime(11, 0),
            'duration_minutes' => 30,
            'status' => 'completed',
        ]);

        Appointment::create([
            'user_id' => $checkedInPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Eye Exam',
            'starts_at' => now()->setTime(15, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
            'checked_in_at' => now(),
            'check_in_token' => 'A-001',
        ]);

        $response = $this->actingAs($admin)->get('/admin/appointments');
        $response->assertOk();
        $response->assertSee('Awaiting');
        $response->assertSee('Today Confirmed Patient');
        $response->assertSee('Tomorrow Rescheduled Patient');
        $response->assertSee('Upcoming Confirmed Patient');

        // Excluded entries should not render
        $response->assertDontSee('Pending Request Patient');
        $response->assertDontSee('Cancelled Visit Patient');
        $response->assertDontSee('Completed Visit Patient');
        $response->assertDontSee('Already CheckedIn Patient');

        // Section headings appear in chronological order: Today -> Tomorrow -> Upcoming Scheduled
        $response->assertSeeInOrder([
            'Today',
            'Today Confirmed Patient',
            'Tomorrow',
            'Tomorrow Rescheduled Patient',
            'Upcoming Scheduled',
            'Upcoming Confirmed Patient',
        ]);
    }

    public function test_awaiting_arrivals_supports_range_status_and_date_filters(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(9, 0));

        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST);

        $todayPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Alpha Today']);
        $tomorrowPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Beta Tomorrow']);

        Appointment::create([
            'user_id' => $todayPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Refraction Test',
            'starts_at' => now()->setTime(10, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        Appointment::create([
            'user_id' => $tomorrowPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Frame Styling',
            'starts_at' => now()->addDay()->setTime(13, 0),
            'duration_minutes' => 30,
            'status' => 'rescheduled',
        ]);

        $todayOnly = $this->actingAs($admin)->get('/admin/appointments?range=today');
        $todayOnly->assertOk();
        $todayOnly->assertSee('Alpha Today');
        $todayOnly->assertDontSee('Beta Tomorrow');

        $rescheduledOnly = $this->actingAs($admin)->get('/admin/appointments?status=rescheduled');
        $rescheduledOnly->assertOk();
        $rescheduledOnly->assertSee('Beta Tomorrow');
        $rescheduledOnly->assertDontSee('Alpha Today');

        $tomorrowDate = now()->addDay()->toDateString();
        $byDate = $this->actingAs($admin)->get('/admin/appointments?date=' . $tomorrowDate);
        $byDate->assertOk();
        $byDate->assertSee('Beta Tomorrow');
        $byDate->assertDontSee('Alpha Today');
    }

    public function test_checking_in_an_accepted_appointment_removes_it_from_awaiting_arrivals(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(9, 0));

        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'CheckIn Ready Patient']);

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Comprehensive Eye Exam',
            'starts_at' => now()->setTime(11, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        $this->actingAs($admin)->get('/admin/appointments')
            ->assertOk()
            ->assertSee('CheckIn Ready Patient')
            ->assertSee('Booked ' . $appointment->created_at->copy()->timezone(\App\Support\BookingRules::TIMEZONE)->format('M j, Y · g:i A'));

        $checkInResponse = $this->actingAs($admin)->post("/admin/queue/check-in/{$appointment->id}");
        $ticket = QueueTicket::where('appointment_id', $appointment->id)->firstOrFail();

        $checkInResponse
            ->assertRedirect(route('admin.consultations.index', [
                'queue_ticket_id' => $ticket->id,
                'patient_id' => $patient->id,
                'appointment_id' => $appointment->id,
            ]))
            ->assertSessionHas('success');

        $this->assertSame(QueueTicket::STATUS_IN_CONSULTATION, $ticket->status);
        $this->assertNotNull($appointment->fresh()->checked_in_at);
        $this->assertSame('in_progress', $appointment->fresh()->status);

        $afterCheckIn = $this->actingAs($admin)->get('/admin/appointments');
        $afterCheckIn->assertOk()
            ->assertSee('No awaiting arrivals found')
            ->assertDontSee('Comprehensive Eye Exam');
    }

    public function test_receptionist_check_in_marks_arrived_to_waiting_room_and_optometrist_check_in_starts_consultation(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(9, 0));

        $receptionist = $this->createVerifiedUser(User::ROLE_RECEPTIONIST);
        $optometrist = $this->createVerifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Johnmar Canido']);

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $optometrist->id,
            'service' => 'Color Vision',
            'starts_at' => now()->setTime(13, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        // Receptionist Check In -> marks Arrived in Waiting Room and opens Front-Desk & Queue
        $this->actingAs($receptionist)->post("/admin/queue/check-in/{$appointment->id}")
            ->assertRedirect(route('admin.queue'))
            ->assertSessionHas('success');

        $appointment->refresh();
        $ticket = $appointment->queueTicket;
        $this->assertNotNull($ticket);
        $this->assertSame('arrived', $appointment->status);
        $this->assertNull($appointment->checked_in_at);
        $this->assertSame(QueueTicket::STATUS_WAITING, $ticket->status);

        // Patient remains branded as Arrived · Waiting Room on Awaiting Arrivals until doctor checks them in
        $this->actingAs($optometrist)->get('/admin/appointments')
            ->assertOk()
            ->assertSee('Arrived · In Waiting Room')
            ->assertSee('Johnmar Canido');

        // Optometrist Check In -> moves from Waiting Room to In Consultation and routes to Consultation
        $this->actingAs($optometrist)->post("/admin/queue/check-in/{$appointment->id}")
            ->assertRedirect(route('admin.consultations.index', [
                'queue_ticket_id' => $ticket->id,
                'patient_id' => $patient->id,
                'appointment_id' => $appointment->id,
            ]))
            ->assertSessionHas('success');

        $this->assertSame(QueueTicket::STATUS_IN_CONSULTATION, $ticket->fresh()->status);
        $this->assertSame('in_progress', $appointment->fresh()->status);
        $this->assertNotNull($appointment->fresh()->checked_in_at);
    }

    public function test_mark_arrived_puts_patient_in_waiting_room_for_any_staff_before_check_in(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(9, 0));

        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Arrived Patient']);

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Low Vision',
            'starts_at' => now()->setTime(11, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        $this->actingAs($admin)->post("/admin/queue/arrive/{$appointment->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $appointment->refresh();
        $ticket = $appointment->queueTicket;
        $this->assertNotNull($ticket);
        $this->assertSame('arrived', $appointment->status);
        $this->assertSame(QueueTicket::STATUS_WAITING, $ticket->status);
        $this->assertNull($appointment->checked_in_at);

        $this->actingAs($admin)->get('/admin/appointments')
            ->assertOk()
            ->assertSee('Arrived Patient')
            ->assertSee('Arrived &middot; Waiting Room', false);
    }

    public function test_check_in_and_walk_in_avoid_duplicate_ticket_numbers_from_previous_days(): void
    {
        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Next Day Patient']);

        // Simulate tickets created on an earlier date that already used A-001 and W-001
        QueueTicket::create([
            'ticket_number' => 'A-001',
            'patient_name' => 'Yesterday Appointment',
            'status' => QueueTicket::STATUS_COMPLETED,
            'check_in_time' => now()->subDays(2),
            'completed_at' => now()->subDays(2),
        ]);

        QueueTicket::create([
            'ticket_number' => 'W-001',
            'patient_name' => 'Yesterday Walk-In',
            'status' => QueueTicket::STATUS_COMPLETED,
            'check_in_time' => now()->subDays(2),
            'completed_at' => now()->subDays(2),
        ]);

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Comprehensive Eye Exam',
            'starts_at' => now()->setTime(14, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        $this->actingAs($admin)->post("/admin/queue/check-in/{$appointment->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('A-002', $appointment->fresh()->check_in_token);

        $this->actingAs($admin)->post('/admin/queue/walk-in', [
            'patient_name' => 'Today Walk-In',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('queue_tickets', [
            'ticket_number' => 'W-002',
            'patient_name' => 'Today Walk-In',
        ]);
    }

    public function test_appointments_are_automatically_marked_no_show_exactly_one_hour_after_scheduled_time(): void
    {
        $baseDay = now()->startOfDay();
        $this->travelTo($baseDay->copy()->setTime(11, 59));

        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST);

        $gracePatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Grace Period Patient']);
        $expiredSameDayPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Expired Same Day Patient']);
        $earlierDatePatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Earlier Date Patient']);
        $checkedInPatient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Already Arrived Patient']);

        // 59 minutes past 11:00 AM -> still within grace period
        $graceAppointment = Appointment::create([
            'user_id' => $gracePatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Comprehensive Eye Exam',
            'starts_at' => $baseDay->copy()->setTime(11, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        // 1 hour and 0 minutes past 10:59 AM -> overdue
        $expiredSameDay = Appointment::create([
            'user_id' => $expiredSameDayPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Contact Lens Fitting',
            'starts_at' => $baseDay->copy()->setTime(10, 59),
            'duration_minutes' => 30,
            'status' => 'rescheduled',
        ]);

        // Earlier date (e.g. a month ago) -> overdue
        $earlierDate = Appointment::create([
            'user_id' => $earlierDatePatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Pediatric Vision Check',
            'starts_at' => $baseDay->copy()->subDays(10)->setTime(23, 3),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        // Already checked in -> never marked no_show
        $checkedIn = Appointment::create([
            'user_id' => $checkedInPatient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Frame Styling',
            'starts_at' => $baseDay->copy()->setTime(9, 0),
            'duration_minutes' => 30,
            'status' => 'confirmed',
            'checked_in_at' => $baseDay->copy()->setTime(9, 5),
        ]);

        $response = $this->actingAs($admin)->get('/admin/appointments');
        $response->assertOk();
        $response->assertSee('Grace Period Patient');
        $response->assertDontSee('Expired Same Day Patient');
        $response->assertDontSee('Earlier Date Patient');

        $this->assertSame('confirmed', $graceAppointment->fresh()->status);
        $this->assertSame('no_show', $expiredSameDay->fresh()->status);
        $this->assertSame('no_show', $earlierDate->fresh()->status);
        $this->assertSame('confirmed', $checkedIn->fresh()->status);

        // Advance 1 minute to 12:00 PM (exactly 1 hour after 11:00 AM) -> graceAppointment is now marked no_show
        $this->travelTo($baseDay->copy()->setTime(12, 0));
        $this->artisan('appointments:mark-no-shows')->assertExitCode(0);

        $this->assertSame('no_show', $graceAppointment->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'appointment.auto_marked_no_show',
            'subject_id' => $graceAppointment->id,
        ]);
    }
}
