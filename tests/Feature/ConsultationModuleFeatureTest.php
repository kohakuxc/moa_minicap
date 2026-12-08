<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsultationModuleFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedUser(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);
    }

    public function test_consultation_rbac_and_receptionist_intake_vs_optometrist_refraction(): void
    {
        $receptionist = $this->verifiedUser(User::ROLE_RECEPTIONIST);
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT);

        $this->get('/admin/consultations')->assertRedirect('/login');
        $this->actingAs($patient)->get('/admin/consultations')->assertForbidden();
        $this->actingAs($receptionist)->get('/admin/consultations')->assertForbidden();

        // Optometrist creates consultation with intake + optical data
        $samplePatient = $this->verifiedUser(User::ROLE_PATIENT);
        $recPage = $this->actingAs($optometrist)->get('/admin/consultations?patient_id=' . $samplePatient->id);
        $recPage->assertOk();

        // Optometrist creates consultation; receptionists cannot submit consultations
        $this->actingAs($receptionist)->post('/admin/consultations', [
            'consultation_date' => '2026-10-11',
            'patient_type' => 'new',
            'patient_name' => 'Blocked Walk-In',
        ])->assertForbidden();

        $this->actingAs($optometrist)->post('/admin/consultations', [
            'consultation_date' => '2026-10-11',
            'patient_type' => 'new',
            'patient_name' => 'Shompo Ysabel Ferrero',
            'address' => '1206 Gumamela Street QC',
            'birthday' => '2018-08-15',
            'contact_no' => '09087624558',
            'reason_for_visit' => 'Eye checkup',
            'chief_complaint' => 'Blurry distance vision',
            'manifest_od_sph' => -2.25,
            'status' => 'intake',
        ])->assertRedirect();

        $consultation = Consultation::where('patient_name', 'Shompo Ysabel Ferrero')->firstOrFail();
        $this->assertSame(Consultation::STATUS_INTAKE, $consultation->status);

        // Optometrist completes optical measurements and marks completed
        $this->actingAs($optometrist)->patch("/admin/consultations/{$consultation->id}", [
            'consultation_date' => '2026-10-11',
            'patient_type' => 'new',
            'patient_name' => 'Shompo Ysabel Ferrero',
            'va_uncorrected_od' => '20/40',
            'va_uncorrected_os' => '20/40',
            'manifest_od_sph' => 0.00,
            'manifest_od_cyl' => -2.25,
            'manifest_od_axis' => 180,
            'manifest_od_pd' => 28,
            'manifest_os_sph' => 0.00,
            'manifest_os_cyl' => -2.25,
            'manifest_os_axis' => 180,
            'manifest_os_pd' => 28,
            'remarks' => 'Alternate Exotropia',
            'status' => 'completed',
        ])->assertRedirect();

        $consultation->refresh();
        $this->assertSame(Consultation::STATUS_COMPLETED, $consultation->status);
        $this->assertSame($optometrist->id, $consultation->optometrist_id);
        $this->assertSame(-2.25, (float) $consultation->manifest_od_cyl);
        $this->assertSame('Alternate Exotropia', $consultation->remarks);

        // Printable form renders faithfully for optometrist and is blocked for receptionist
        $this->actingAs($receptionist)->get("/admin/consultations/{$consultation->id}/print")->assertForbidden();
        $print = $this->actingAs($optometrist)->get("/admin/consultations/{$consultation->id}/print");
        $print->assertOk();
        $print->assertSee('Optometry Consultation Form');
        $print->assertSee('Shompo Ysabel Ferrero');
        $print->assertSee('Alternate Exotropia');

        // Optometrist can view Consultation Records (and send consultation into EHR Clinical Exams)
        $consultIndex = $this->actingAs($optometrist)->get('/admin/consultations');
        $consultIndex->assertOk()->assertDontSee('Consultation records');

        $clinical = $this->actingAs($optometrist)->get("/admin/clinical?consultation_id={$consultation->id}");
        $clinical->assertOk();
        $clinical->assertSee("Loaded from Consultation {$consultation->record_number}");
        $clinical->assertSee('Consultation records');
        $clinical->assertSee('Alternate Exotropia');
        $clinical->assertSee(route('admin.consultations.show', $consultation), false);
        $clinical->assertSee(route('admin.consultations.print', $consultation), false);
        $clinical->assertDontSee('Frame &amp; Billing', false);

        // Opening a completed consultation is strictly read-only and cannot be edited via UI or PATCH
        $openedReadOnly = $this->actingAs($optometrist)->get(route('admin.consultations.show', $consultation));
        $openedReadOnly->assertOk()
            ->assertSee('data-consultation-readonly="1"', false)
            ->assertSee('Read-Only Archived Consultation')
            ->assertSee('Shompo Ysabel Ferrero')
            ->assertSee('Alternate Exotropia')
            ->assertDontSee('data-consultation-form', false)
            ->assertDontSee('Save &amp; Complete Consultation', false)
            ->assertDontSee('Order Frame, Lens &amp; Bill', false)
            ->assertDontSee('Copy AR')
            ->assertDontSee('Copy Old Rx')
            ->assertDontSee('name="_method" value="PATCH"', false);

        $this->actingAs($optometrist)
            ->get(route('admin.consultations.index', ['edit' => $consultation->id]))
            ->assertOk()
            ->assertSee('data-consultation-readonly="1"', false)
            ->assertDontSee('data-consultation-form', false);

        $this->actingAs($optometrist)
            ->patch(route('admin.consultations.update', $consultation), [
                'consultation_date' => '2026-10-12',
                'patient_name' => 'Tampered Name',
                'remarks' => 'Tampered Remarks',
                'status' => 'completed',
            ])
            ->assertForbidden();

        $consultation->refresh();
        $this->assertSame('Shompo Ysabel Ferrero', $consultation->patient_name);
        $this->assertSame('Alternate Exotropia', $consultation->remarks);

        // Search and filters in EHR Clinical Exams filter Consultation Records accurately
        $this->actingAs($optometrist)->get('/admin/clinical?q=Shompo&status=completed&patient_type=new&date=2026-10-11')
            ->assertOk()
            ->assertSee($consultation->record_number)
            ->assertSee('Shompo Ysabel Ferrero')
            ->assertSee(route('admin.clinical'), false);

        $this->actingAs($optometrist)->get('/admin/clinical?q=NonExistentPatientXYZ')
            ->assertOk()
            ->assertDontSee($consultation->record_number)
            ->assertSee('No consultation records match your filters yet.');

        // Patient directory and detail pages link consultation search to EHR Clinical Exams
        $this->actingAs($optometrist)->get('/admin/patients')
            ->assertOk()
            ->assertSee(route('admin.clinical', ['q' => $samplePatient->name]));

        $this->actingAs($optometrist)->get("/admin/patients/{$samplePatient->id}")
            ->assertOk()
            ->assertSee(route('admin.clinical', ['q' => $samplePatient->name]));
    }

    public function test_patient_status_is_not_selectable_and_automatically_determined_from_clinic_records(): void
    {
        $receptionist = $this->verifiedUser(User::ROLE_RECEPTIONIST);
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $freshPatient = $this->verifiedUser(User::ROLE_PATIENT);

        // Form renders read-only Patient Status ("New" / "No prior record") with no radio buttons
        $formPage = $this->actingAs($optometrist)->get('/admin/consultations?patient_id=' . $freshPatient->id);
        $formPage->assertOk()
            ->assertDontSee('type="radio" name="patient_type"', false)
            ->assertSee('No prior record');

        // Even if a request attempts to pass patient_type=old for a patient with no clinic records, backend marks it 'new'
        $this->actingAs($optometrist)->post('/admin/consultations', [
            'consultation_date' => '2026-10-12',
            'patient_id' => $freshPatient->id,
            'patient_type' => 'old',
            'patient_name' => $freshPatient->name,
        ])->assertRedirect();

        $firstVisit = Consultation::where('patient_id', $freshPatient->id)->firstOrFail();
        $this->assertSame(Consultation::PATIENT_TYPE_NEW, $firstVisit->patient_type);

        // Updating the same first visit keeps it 'new'
        $this->actingAs($optometrist)->patch("/admin/consultations/{$firstVisit->id}", [
            'consultation_date' => '2026-10-12',
            'patient_id' => $freshPatient->id,
            'patient_type' => 'old',
            'patient_name' => $freshPatient->name,
            'remarks' => 'First visit completed',
            'status' => 'completed',
        ])->assertRedirect();

        $this->assertSame(Consultation::PATIENT_TYPE_NEW, $firstVisit->fresh()->patient_type);

        // Next visit for the same patient automatically displays 'Old' / 'Existing clinic record' and saves as 'old'
        $returningPage = $this->actingAs($optometrist)->get('/admin/consultations?patient_id=' . $freshPatient->id);
        $returningPage->assertOk()
            ->assertSee('Existing clinic record')
            ->assertDontSee('type="radio" name="patient_type"', false);

        $this->actingAs($optometrist)->post('/admin/consultations', [
            'consultation_date' => '2026-11-01',
            'patient_id' => $freshPatient->id,
            'patient_type' => 'new',
            'patient_name' => $freshPatient->name,
        ])->assertRedirect();

        $secondVisit = Consultation::where('patient_id', $freshPatient->id)->latest('id')->firstOrFail();
        $this->assertNotSame($firstVisit->id, $secondVisit->id);
        $this->assertSame(Consultation::PATIENT_TYPE_OLD, $secondVisit->patient_type);
    }

    public function test_screening_services_make_refraction_optional_and_prosthetic_eye_is_removed(): void
    {
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT);

        $this->get('/care-services')
            ->assertOk()
            ->assertDontSee('Prosthetic/Artificial Eye');

        $formPage = $this->actingAs($optometrist)->get('/admin/consultations?patient_id=' . $patient->id);
        $formPage->assertOk()
            ->assertSee('id="con_screening_notice"', false)
            ->assertSee('data-optical-section="ar"', false)
            ->assertSee('data-optical-section="manifest"', false)
            ->assertSee('data-toggle-optical="ar"', false)
            ->assertSee('data-toggle-optical="manifest"', false);

        // Optometrist completes a Color Vision consultation with only remarks (no AR/VA/Habitual/Manifest fields)
        $this->actingAs($optometrist)->post('/admin/consultations', [
            'consultation_date' => '2026-12-08',
            'patient_id' => $patient->id,
            'patient_name' => $patient->name,
            'reason_for_visit' => 'Color Vision',
            'remarks' => 'Ishihara 14/14 OU — Normal Color Vision',
            'status' => 'completed',
        ])->assertRedirect();

        $consultation = Consultation::where('patient_id', $patient->id)->firstOrFail();
        $this->assertSame(Consultation::STATUS_COMPLETED, $consultation->status);
        $this->assertSame('Color Vision', $consultation->reason_for_visit);
        $this->assertNull($consultation->manifest_od_sph);
        $this->assertSame(0, \App\Models\Prescription::where('user_id', $patient->id)->count());
    }

    public function test_consultation_numerical_textboxes_enforce_allowed_ranges_on_view_and_submit(): void
    {
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT);

        $formPage = $this->actingAs($optometrist)->get('/admin/consultations?patient_id=' . $patient->id);
        $formPage->assertOk()
            ->assertSee('clampBoundedNumberInput', false)
            ->assertSee('min="-30" max="30" name="ar_od_sph"', false)
            ->assertSee('min="-30" max="0" name="ar_od_cyl"', false)
            ->assertSee('min="0" max="180" name="ar_od_axis"', false)
            ->assertSee('min="0" max="10" name="habitual_od_add"', false)
            ->assertSee('min="15" max="100" name="habitual_od_pd"', false)
            ->assertSee('min="0" max="130"', false);

        $patientsPage = $this->actingAs($optometrist)->get('/admin/patients');
        $patientsPage->assertOk()
            ->assertSee('<input type="number" step="0.25" min="-30" max="30" name="sphere">', false);

        $this->actingAs($optometrist)
            ->post('/admin/consultations', [
                'consultation_date' => '2026-12-09',
                'patient_id' => $patient->id,
                'patient_name' => $patient->name,
                'age' => 999,
                'ar_od_sph' => 3213123123,
                'ar_od_cyl' => 1323123123,
                'ar_od_axis' => 123123,
                'habitual_od_axis' => 1812,
                'habitual_os_cyl' => -1233,
                'manifest_od_add' => 12312,
                'manifest_od_pd' => 1323,
                'manifest_add' => 312313,
            ])
            ->assertSessionHasErrors([
                'age',
                'ar_od_sph',
                'ar_od_cyl',
                'ar_od_axis',
                'habitual_od_axis',
                'habitual_os_cyl',
                'manifest_od_add',
                'manifest_od_pd',
                'manifest_add',
            ]);

        $this->assertDatabaseCount('consultations', 0);
    }

    public function test_consultation_autofills_address_from_patient_profile(): void
    {
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $patient = User::factory()->create([
            'role' => User::ROLE_PATIENT,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
            'address' => '789 Katipunan Ave., Quezon City',
        ]);

        $profilePage = $this->actingAs($patient)->get('/profile');
        $profilePage->assertOk()
            ->assertSee('name="address"', false)
            ->assertSee('789 Katipunan Ave., Quezon City');

        $consultationPage = $this->actingAs($optometrist)->get('/admin/consultations?patient_id=' . $patient->id);
        $consultationPage->assertOk()
            ->assertSee('value="789 Katipunan Ave., Quezon City"', false);
    }

    public function test_ehr_clinical_exams_paginates_consultation_records_and_recent_examinations_after_five_rows(): void
    {
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT, ['name' => 'Paginated Patient']);

        // Create 5 consultations and 5 clinical examinations: no pagination links should render
        for ($i = 1; $i <= 5; $i++) {
            Consultation::create([
                'record_number' => sprintf('CF-2026-%04d', $i),
                'consultation_date' => now()->subDays(10 - $i)->toDateString(),
                'patient_type' => Consultation::PATIENT_TYPE_NEW,
                'patient_id' => $patient->id,
                'optometrist_id' => $optometrist->id,
                'created_by' => $optometrist->id,
                'updated_by' => $optometrist->id,
                'patient_name' => "Consult Patient {$i}",
                'status' => Consultation::STATUS_COMPLETED,
            ]);

            \App\Models\ClinicalExamination::create([
                'patient_id' => $patient->id,
                'optometrist_id' => $optometrist->id,
                'diagnosis' => "Diagnosis Entry {$i}",
                'digital_signature_token' => hash('sha256', "sig-{$i}"),
                'signed_at' => now()->subDays(10 - $i),
            ]);
        }

        $fiveRowsPage = $this->actingAs($optometrist)->get('/admin/clinical');
        $fiveRowsPage->assertOk()
            ->assertSee('CF-2026-0001')
            ->assertSee('CF-2026-0005')
            ->assertSee('Diagnosis Entry 1')
            ->assertSee('Diagnosis Entry 5')
            ->assertDontSee('page=2')
            ->assertDontSee('exams_page=2');

        // Add a 6th consultation and a 6th clinical examination: pagination appears for both sections
        Consultation::create([
            'record_number' => 'CF-2026-0006',
            'consultation_date' => now()->toDateString(),
            'patient_type' => Consultation::PATIENT_TYPE_OLD,
            'patient_id' => $patient->id,
            'optometrist_id' => $optometrist->id,
            'created_by' => $optometrist->id,
            'updated_by' => $optometrist->id,
            'patient_name' => 'Consult Patient 6',
            'status' => Consultation::STATUS_COMPLETED,
        ]);

        \App\Models\ClinicalExamination::create([
            'patient_id' => $patient->id,
            'optometrist_id' => $optometrist->id,
            'diagnosis' => 'Diagnosis Entry 6',
            'digital_signature_token' => hash('sha256', 'sig-6'),
            'signed_at' => now(),
        ]);

        $pageOne = $this->actingAs($optometrist)->get('/admin/clinical');
        $pageOne->assertOk()
            ->assertSee('CF-2026-0006')
            ->assertSee('CF-2026-0002')
            ->assertDontSee('CF-2026-0001')
            ->assertSee('Diagnosis Entry 6')
            ->assertSee('Diagnosis Entry 2')
            ->assertDontSee('Diagnosis Entry 1')
            ->assertSee('page=2')
            ->assertSee('exams_page=2');

        // Navigating Consultation records page=2 keeps Recent clinical examinations on page 1
        $consultPageTwo = $this->actingAs($optometrist)->get('/admin/clinical?page=2');
        $consultPageTwo->assertOk()
            ->assertSee('CF-2026-0001')
            ->assertDontSee('CF-2026-0006')
            ->assertSee('Diagnosis Entry 6')
            ->assertDontSee('Diagnosis Entry 1');

        // Navigating Recent clinical examinations exams_page=2 keeps Consultation records on page 1
        $examsPageTwo = $this->actingAs($optometrist)->get('/admin/clinical?exams_page=2');
        $examsPageTwo->assertOk()
            ->assertSee('Diagnosis Entry 1')
            ->assertDontSee('Diagnosis Entry 6')
            ->assertSee('CF-2026-0006')
            ->assertDontSee('CF-2026-0001');
    }

    public function test_recent_clinical_examinations_displays_va_habitual_rx_and_non_redundant_doctor_name(): void
    {
        $optometrist = User::factory()->create([
            'name' => 'Dr. MOA',
            'role' => User::ROLE_OPTOMETRIST,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);
        $patient = $this->verifiedUser(User::ROLE_PATIENT);

        $this->actingAs($optometrist)->post('/admin/consultations', [
            'record_number' => 'CF-2026-0077',
            'consultation_date' => now()->toDateString(),
            'patient_id' => $patient->id,
            'patient_name' => $patient->name,
            'address' => '186 Luzon Ave, QC',
            'age' => 30,
            'contact_no' => '+639171234567',
            'occupation' => 'Engineer',
            'civil_status' => 'Single',
            'reason_for_visit' => 'Color Vision',
            'chief_complaint' => 'Difficulty with red-green plates',
            'va_uncorrected_ph' => '20/30',
            'va_uncorrected_od' => '20/40',
            'va_uncorrected_os' => '20/40',
            'habitual_od_sph' => 2.00,
            'habitual_od_cyl' => -1.25,
            'habitual_od_axis' => 7,
            'habitual_od_add' => 1.25,
            'habitual_od_va' => '20/20',
            'habitual_od_pd' => 15.00,
            'habitual_os_sph' => 2.00,
            'habitual_os_cyl' => -1.00,
            'habitual_os_axis' => 6,
            'habitual_os_add' => 1.50,
            'habitual_os_va' => '20/20',
            'habitual_os_pd' => 16.00,
            'remarks' => 'Ishihara 9/14',
            'status' => Consultation::STATUS_COMPLETED,
        ])->assertRedirect();

        $ticket = \App\Models\QueueTicket::create([
            'ticket_number' => 'A-009',
            'patient_id' => $patient->id,
            'patient_name' => $patient->name,
            'status' => \App\Models\QueueTicket::STATUS_WAITING,
            'check_in_time' => now(),
        ]);

        $clinicalPage = $this->actingAs($optometrist)->get('/admin/clinical');
        $clinicalPage->assertOk()
            ->assertSee('CF-2026-0077')
            ->assertSee('by Dr. MOA')
            ->assertDontSee('by Dr. Dr. MOA')
            ->assertSee('VA:')
            ->assertSee('OD 20/40')
            ->assertSee('PH 20/30')
            ->assertSee('Habitual Rx:')
            ->assertSee('+2.00 = -1.25 x 7')
            ->assertSee('PD:')
            ->assertSee('15.00/16.00 mm')
            ->assertSee('action="' . route('admin.consultations.start', $ticket) . '"', false)
            ->assertDontSee(route('admin.clinical', ['patient_id' => $patient->id]), false);
    }
}
