<?php

namespace Tests\Feature;

use App\Mail\SupplierLabOrderMail;
use App\Models\Appointment;
use App\Models\ClinicalExamination;
use App\Models\ClinicService;
use App\Models\Consultation;
use App\Models\Frame;
use App\Models\Prescription;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClinicConsultationFlowTest extends TestCase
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

    public function test_full_clinic_flow_from_pending_request_to_permanent_records_and_returning_habitual_rx(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(9, 0));

        $receptionist = $this->createVerifiedUser(User::ROLE_RECEPTIONIST, ['name' => 'Rec Ana']);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST, ['name' => 'Dr. Moa']);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, [
            'name' => 'Juan Dela Cruz',
            'phone' => '+639175550101',
            'date_of_birth' => now()->subYears(30)->toDateString(),
        ]);

        $service = ClinicService::create([
            'name' => 'Comprehensive Eye Exam',
            'slug' => 'comprehensive-eye-exam',
            'category' => 'clinical',
            'duration_minutes' => 30,
            'fee' => 850.00,
            'is_active' => true,
        ]);

        // Step 1: Pending Request -> Approved
        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service_id' => $service->id,
            'service' => $service->name,
            'starts_at' => now()->setTime(10, 0),
            'duration_minutes' => 30,
            'status' => 'requested',
        ]);

        $this->actingAs($receptionist)
            ->patch("/admin/appointments/{$appointment->id}", ['status' => 'confirmed'])
            ->assertRedirect();

        $this->assertSame('confirmed', $appointment->fresh()->status);

        // Step 2: Awaiting Arrivals -> Check In -> Issues Queue Ticket A-001
        $this->actingAs($receptionist)
            ->post("/admin/queue/check-in/{$appointment->id}")
            ->assertRedirect(route('admin.queue'));

        $ticket = QueueTicket::where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertSame('A-001', $ticket->ticket_number);
        $this->assertSame(QueueTicket::STATUS_WAITING, $ticket->status);

        // Step 3: Doctor opens Consultations -> empty form is hidden by default; Waiting for Doctor shows A-001
        $consultIndex = $this->actingAs($doctor)->get('/admin/consultations');
        $consultIndex->assertOk();
        $consultIndex->assertSee('Waiting for Doctor');
        $consultIndex->assertSee('A-001');
        $consultIndex->assertSee('Juan Dela Cruz');
        $consultIndex->assertSee('Start Consultation');
        $consultIndex->assertDontSee('Active Consultation Form');
        $consultIndex->assertDontSee('Consultation records');
        $consultIndex->assertSee(route('admin.clinical', ['status' => 'completed', 'date' => now()->toDateString()]));
        $consultIndex->assertSee(route('admin.clinical'));

        // Doctor clicks Start Consultation -> status changes to in_consultation, form opens prefilled
        $startResponse = $this->actingAs($doctor)->post("/admin/consultations/start/{$ticket->id}");
        $startResponse->assertRedirect();

        $this->assertSame(QueueTicket::STATUS_IN_CONSULTATION, $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->called_at);

        $startedForm = $this->followingRedirects()->actingAs($doctor)->post("/admin/consultations/start/{$ticket->id}");
        $startedForm->assertOk();
        $startedForm->assertSee('Active Consultation Form');
        $startedForm->assertSee('Juan Dela Cruz');
        $startedForm->assertSee('Copy AR');
        $startedForm->assertSee('Copy Old Rx');
        $startedForm->assertSee('Save &amp; Complete Consultation', false);
        $startedForm->assertSee('data-consultation-form', false);
        $startedForm->assertSee('data-con-incomplete-modal', false);
        $startedForm->assertSee('Please fill all boxes');
        $startedForm->assertSee('id="con_leave_confirm_modal"', false);
        $startedForm->assertSee('Leave active consultation?');
        $startedForm->assertSee('Stay on Consultation');
        $startedForm->assertSee('const isActiveConsultation = true;', false);

        // Step 4: Doctor completes consultation -> saves into Consultation, Patients, EHR & Refraction, Prescriptions, and redirects straight to Dispensing & POS
        $completeResponse = $this->actingAs($doctor)->post('/admin/consultations', [
            'consultation_date' => now()->toDateString(),
            'patient_type' => 'new',
            'patient_id' => $patient->id,
            'appointment_id' => $appointment->id,
            'queue_ticket_id' => $ticket->id,
            'patient_name' => $patient->name,
            'birthday' => $patient->date_of_birth->toDateString(),
            'age' => 30,
            'contact_no' => $patient->phone,
            'reason_for_visit' => $service->name,
            'chief_complaint' => 'Blurry distance vision',
            'ocular_history' => 'No prior surgery',
            'medical_history' => 'No DM/HTN',
            'ar_od_sph' => -1.50,
            'ar_od_cyl' => -0.50,
            'ar_od_axis' => 180,
            'ar_os_sph' => -1.75,
            'ar_os_cyl' => -0.75,
            'ar_os_axis' => 175,
            'va_uncorrected_od' => '20/50',
            'va_uncorrected_os' => '20/60',
            'manifest_od_sph' => -1.25,
            'manifest_od_cyl' => -0.50,
            'manifest_od_axis' => 180,
            'manifest_od_add' => 0.00,
            'manifest_od_va' => '20/20',
            'manifest_od_pd' => 31.5,
            'manifest_os_sph' => -1.50,
            'manifest_os_cyl' => -0.75,
            'manifest_os_axis' => 175,
            'manifest_os_add' => 0.00,
            'manifest_os_va' => '20/20',
            'manifest_os_pd' => 31.5,
            'remarks' => 'Myopic astigmatism OU. Anti-reflective lenses advised.',
            'status' => 'completed',
        ]);

        $consultation = Consultation::where('patient_id', $patient->id)->firstOrFail();
        $completeResponse->assertRedirect(route('admin.dispensing', [
            'patient_id' => $patient->id,
            'consultation_id' => $consultation->id,
        ]));

        $this->assertSame(Consultation::STATUS_COMPLETED, $consultation->status);
        $this->assertNotNull($consultation->clinical_examination_id);

        // Dispensing & POS page loads consultation summary, paired OD/OS Rx, and pre-checks service
        $dispensingPage = $this->actingAs($doctor)->get(route('admin.dispensing', [
            'patient_id' => $patient->id,
            'consultation_id' => $consultation->id,
        ]));
        $dispensingPage->assertOk()
            ->assertSee("Loaded from Consultation {$consultation->record_number}")
            ->assertSee('Latest Consultation')
            ->assertSee('OD:')
            ->assertSee('OS:')
            ->assertSee('Myopic astigmatism OU. Anti-reflective lenses advised. — OD: SPH -1.25');

        // QueueTicket and Appointment marked completed
        $this->assertSame(QueueTicket::STATUS_COMPLETED, $ticket->fresh()->status);
        $this->assertSame('completed', $appointment->fresh()->status);

        // EHR & Refraction record created
        $exam = ClinicalExamination::findOrFail($consultation->clinical_examination_id);
        $this->assertSame(-1.25, (float) $exam->sph_od);
        $this->assertSame(-1.50, (float) $exam->sph_os);
        $this->assertSame(63.0, (float) $exam->pd);

        // Prescriptions OD & OS created and verified
        $this->assertDatabaseHas('prescriptions', [
            'user_id' => $patient->id,
            'examination_id' => $exam->id,
            'eye' => 'OD',
            'sphere' => -1.25,
            'cylinder' => -0.50,
            'is_verified' => 1,
        ]);
        $this->assertDatabaseHas('prescriptions', [
            'user_id' => $patient->id,
            'examination_id' => $exam->id,
            'eye' => 'OS',
            'sphere' => -1.50,
            'cylinder' => -0.75,
            'is_verified' => 1,
        ]);

        // Returning (Old) patient visit auto-loads previous Manifest Rx into Habitual Rx!
        $returningForm = $this->actingAs($doctor)->get('/admin/consultations?patient_id=' . $patient->id);
        $returningForm->assertOk();
        $returningForm->assertSee('Old Patient');
        $returningForm->assertSee('Loaded from prior visit');
        $returningForm->assertSee('name="habitual_od_sph" value="-1.25"', false);
        $returningForm->assertSee('name="habitual_os_sph" value="-1.50"', false);

        // Clickable KPI status filters work cleanly; Consultation records live in EHR Clinical Exams
        $this->actingAs($doctor)->get('/admin/consultations?queue_status=waiting')->assertOk();
        $this->actingAs($doctor)->get('/admin/consultations?queue_status=in_consultation')->assertOk();
        $this->actingAs($doctor)->get('/admin/consultations')
            ->assertOk()
            ->assertDontSee('Consultation records');
        $this->actingAs($doctor)->get('/admin/clinical?status=completed&date=' . now()->toDateString())
            ->assertOk()
            ->assertSee('Consultation records')
            ->assertSee($consultation->record_number)
            ->assertSee(route('admin.consultations.show', $consultation), false)
            ->assertSee(route('admin.consultations.print', $consultation), false);

        // Doctor selects Frame + Custom Lens + Custom Supplier in Dispensing & POS -> Supplier email includes BOTH OD and OS Rx + Frame
        Mail::fake();

        $frame = Frame::create([
            'sku' => 'MOA-FIT-01',
            'brand' => 'Komorebi',
            'model_name' => 'Sora',
            'category' => 'spectacle',
            'shape' => 'round',
            'material' => 'titanium',
            'color' => 'gold',
            'gender' => 'unisex',
            'eye_size' => 50,
            'bridge_size' => 20,
            'temple_length' => 145,
            'retail_price' => 3500.00,
            'stock_quantity' => 5,
            'is_active' => true,
        ]);

        $primaryRx = Prescription::where('examination_id', $exam->id)->where('eye', 'OD')->firstOrFail();

        $this->actingAs($doctor)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'prescription_id' => $primaryRx->id,
            'service_ids' => [$service->id],
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.67 High-Index Anti-Reflective',
            'custom_lens_price' => 6500.00,
            'payment_plan' => 'down_payment',
            'payment_method' => 'cash',
            'cash_tendered' => 6500.00,
            'send_to_lab' => '1',
            'lab_vendor' => 'Custom Lens Lab',
            'supplier_email' => 'customlab@example.com',
            'lab_notes' => 'Fit custom AR lens into selected Komorebi Sora frame.',
        ])->assertRedirect();

        Mail::assertSent(SupplierLabOrderMail::class, function (SupplierLabOrderMail $mail): bool {
            $html = $mail->render();

            return $mail->hasTo('customlab@example.com')
                && str_contains($html, 'Komorebi Sora')
                && str_contains($html, 'OD (Spectacle)')
                && str_contains($html, 'OS (Spectacle)')
                && str_contains($html, '-1.25')
                && str_contains($html, '-1.50');
        });
    }
}
