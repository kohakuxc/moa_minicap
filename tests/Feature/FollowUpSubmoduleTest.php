<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Frame;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\RecallAlert;
use App\Models\User;
use App\Notifications\FollowUpReminderNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FollowUpSubmoduleTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedUser(string $role, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ], $overrides));
    }

    public function test_follow_up_submodule_is_accessible_only_to_optometrist_and_admin(): void
    {
        $admin = $this->verifiedUser(User::ROLE_ADMIN);
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $receptionist = $this->verifiedUser(User::ROLE_RECEPTIONIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT);

        $this->actingAs($admin)
            ->get('/admin/appointments/follow-ups')
            ->assertOk()
            ->assertSee('3-Month')
            ->assertSee('href="' . route('admin.appointments.follow-ups') . '"', false);

        $this->actingAs($optometrist)
            ->get('/admin/appointments/follow-ups')
            ->assertOk()
            ->assertSee('3-Month')
            ->assertSee('href="' . route('admin.appointments.follow-ups') . '"', false);

        $this->actingAs($receptionist)->get('/admin/appointments/follow-ups')->assertForbidden();
        $this->actingAs($patient)->get('/admin/appointments/follow-ups')->assertForbidden();

        // Sidebar link must be hidden for receptionists
        $this->actingAs($receptionist)
            ->get('/admin/appointments/requests')
            ->assertOk()
            ->assertDontSee(route('admin.appointments.follow-ups'), false);
    }

    public function test_completed_consultation_generates_three_month_followup_and_patient_can_one_click_book(): void
    {
        Notification::fake();

        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT, ['phone' => '+639171234567']);

        $consultDate = now('Asia/Manila')->toDateString();
        $expectedDue = Carbon::parse($consultDate, 'Asia/Manila')->addMonthsNoOverflow(3)->toDateString();

        $this->actingAs($optometrist)
            ->post('/admin/consultations', [
                'consultation_date' => $consultDate,
                'patient_id' => $patient->id,
                'patient_name' => $patient->name,
                'reason_for_visit' => 'Comprehensive Eye Exam',
                'manifest_od_sph' => -1.25,
                'manifest_od_cyl' => -0.50,
                'manifest_od_axis' => 180,
                'manifest_os_sph' => -1.50,
                'manifest_os_cyl' => -0.25,
                'manifest_os_axis' => 175,
                'remarks' => 'Advised 3-month progressive wear review.',
                'status' => Consultation::STATUS_COMPLETED,
            ])
            ->assertRedirect();

        $recall = RecallAlert::where('patient_id', $patient->id)
            ->where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
            ->firstOrFail();

        $this->assertSame(RecallAlert::SOURCE_CONSULTATION, $recall->source);
        $this->assertSame(RecallAlert::STATUS_PENDING, $recall->status);
        $this->assertSame($expectedDue, $recall->due_date->toDateString());
        $this->assertNull($recall->appointment_id);

        // Patient sees follow-up notice + 1-click booking button on Patient Portal
        $this->actingAs($patient)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('3-Month Follow-Up Due')
            ->assertSee('Book 3-Month Follow-Up');

        // 1-click book on Patient Portal confirms an open appointment >= due date & sends email/portal notification
        $this->actingAs($patient)
            ->post(route('patient.follow-ups.book', $recall))
            ->assertRedirect()
            ->assertSessionHas('success');

        $recall->refresh();
        $this->assertSame(RecallAlert::STATUS_BOOKED, $recall->status);
        $this->assertNotNull($recall->appointment_id);

        $bookedAppointment = Appointment::findOrFail($recall->appointment_id);
        $this->assertSame($patient->id, $bookedAppointment->user_id);
        $this->assertSame('confirmed', $bookedAppointment->status);
        $this->assertTrue($bookedAppointment->starts_at->toDateString() >= $expectedDue);

        Notification::assertSentTo($patient, FollowUpReminderNotification::class);
    }

    public function test_glasses_dispensed_auto_books_three_month_followup_appointment_and_notifies_patient(): void
    {
        Notification::fake();

        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT, ['phone' => '+639179876543']);

        $frame = Frame::create([
            'sku' => 'FRM-FU-001',
            'brand' => 'MOA Classic',
            'model_name' => 'Aviator Lite',
            'retail_price' => 3500,
            'cost_price' => 1500,
            'stock_quantity' => 5,
            'reorder_threshold' => 1,
            'is_active' => true,
        ]);

        $labOrder = LabOrder::create([
            'order_number' => 'LAB-FU-1001',
            'patient_id' => $patient->id,
            'optician_id' => $optometrist->id,
            'frame_id' => $frame->id,
            'status' => LabOrder::STATUS_READY_FOR_PICKUP,
        ]);

        // Paid-in-full invoice so pickup balance is 0
        Invoice::create([
            'invoice_number' => 'INV-FU-1001',
            'patient_id' => $patient->id,
            'lab_order_id' => $labOrder->id,
            'created_by' => $optometrist->id,
            'subtotal' => 3500,
            'total_amount' => 3500,
            'amount_paid' => 3500,
            'payment_status' => Invoice::STATUS_PAID,
        ]);

        $this->actingAs($optometrist)
            ->patch("/admin/lab-orders/{$labOrder->id}/status", [
                'status' => LabOrder::STATUS_DISPENSED,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $recall = RecallAlert::where('patient_id', $patient->id)
            ->where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
            ->where('lab_order_id', $labOrder->id)
            ->firstOrFail();

        $this->assertSame(RecallAlert::SOURCE_GLASSES_DISPENSED, $recall->source);
        $this->assertSame(RecallAlert::STATUS_BOOKED, $recall->status);
        $this->assertNotNull($recall->appointment_id);
        $this->assertNotNull($recall->last_notified_at);

        $expectedTarget = now('Asia/Manila')->startOfDay()->addMonthsNoOverflow(3)->toDateString();
        $appointment = Appointment::findOrFail($recall->appointment_id);
        $this->assertSame('confirmed', $appointment->status);
        $this->assertSame($patient->id, $appointment->user_id);
        $this->assertTrue($appointment->starts_at->toDateString() >= $expectedTarget);

        Notification::assertSentTo($patient, FollowUpReminderNotification::class, function (FollowUpReminderNotification $notification) {
            return $notification->isAutoBooked === true && $notification->appointment !== null;
        });

        // Optometrist can view it under Appointments -> Follow-Ups -> Scheduled Visits
        $this->actingAs($optometrist)
            ->get('/admin/appointments/follow-ups?filter=booked')
            ->assertOk()
            ->assertSee($patient->name)
            ->assertSee('After Glasses Dispensed');

        // Patient Portal shows the scheduled 3-month follow-up visit
        $this->actingAs($patient)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('3-Month Follow-Up Scheduled')
            ->assertSee('View Scheduled Visit');
    }

    public function test_staff_can_manually_create_adjust_remind_and_recall_command_notifies_due_followups(): void
    {
        Notification::fake();

        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT);

        $dueIn5Days = now('Asia/Manila')->startOfDay()->addDays(5)->toDateString();
        $adjustedDate = now('Asia/Manila')->startOfDay()->addDays(10)->toDateString();

        $this->actingAs($optometrist)
            ->post('/admin/appointments/follow-ups', [
                'patient_id' => $patient->id,
                'due_date' => $dueIn5Days,
                'interval_months' => 3,
                'service_name' => '3-Month Eyewear Fit Check',
                'notes' => 'Check nosepad comfort.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $recall = RecallAlert::where('patient_id', $patient->id)
            ->where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
            ->firstOrFail();

        // Adjust date & notes
        $this->actingAs($optometrist)
            ->patch("/admin/appointments/follow-ups/{$recall->id}", [
                'due_date' => $adjustedDate,
                'notes' => 'Adjusted to follow next week.',
                'status' => RecallAlert::STATUS_PENDING,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($adjustedDate, $recall->fresh()->due_date->toDateString());

        // Manual Send Reminder button dispatches email/portal alert
        $this->actingAs($optometrist)
            ->post("/admin/appointments/follow-ups/{$recall->id}/remind")
            ->assertRedirect()
            ->assertSessionHas('success');

        Notification::assertSentToTimes($patient, FollowUpReminderNotification::class, 1);
        $this->assertSame(RecallAlert::STATUS_NOTIFIED, $recall->fresh()->status);

        // Automated clinic:send-recalls command notifies another due pending follow-up
        $secondPatient = $this->verifiedUser(User::ROLE_PATIENT);
        RecallAlert::create([
            'patient_id' => $secondPatient->id,
            'recall_type' => RecallAlert::TYPE_FOLLOW_UP,
            'source' => RecallAlert::SOURCE_CONSULTATION,
            'due_date' => now()->addDays(3)->toDateString(),
            'status' => RecallAlert::STATUS_PENDING,
        ]);

        Artisan::call('clinic:send-recalls');

        Notification::assertSentTo($secondPatient, FollowUpReminderNotification::class);
    }
}
