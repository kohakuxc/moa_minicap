<?php

namespace Tests\Unit;

use App\Models\Consultation;
use App\Models\User;
use App\Policies\ConsultationPolicy;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class ConsultationPolicyAndModelTest extends TestCase
{
    public function test_consultation_policy_allows_all_staff_to_view_create_update_and_restricts_clinical_completion(): void
    {
        $policy = new ConsultationPolicy();
        $consultation = new Consultation();

        $admin = new User(['role' => User::ROLE_ADMIN]);
        $optometrist = new User(['role' => User::ROLE_OPTOMETRIST]);
        $receptionist = new User(['role' => User::ROLE_RECEPTIONIST]);
        $patient = new User(['role' => User::ROLE_PATIENT]);

        foreach ([$admin, $optometrist] as $clinicalStaff) {
            $this->assertTrue($policy->viewAny($clinicalStaff));
            $this->assertTrue($policy->view($clinicalStaff, $consultation));
            $this->assertTrue($policy->create($clinicalStaff));
            $this->assertTrue($policy->update($clinicalStaff, $consultation));
        }

        $completedConsultation = new Consultation(['status' => Consultation::STATUS_COMPLETED]);
        foreach ([$admin, $optometrist, $receptionist, $patient] as $user) {
            $this->assertFalse($policy->update($user, $completedConsultation));
        }

        foreach ([$receptionist, $patient] as $restricted) {
            $this->assertFalse($policy->viewAny($restricted));
            $this->assertFalse($policy->view($restricted, $consultation));
            $this->assertFalse($policy->create($restricted));
            $this->assertFalse($policy->update($restricted, $consultation));
        }

        $this->assertTrue($policy->completeClinical($admin));
        $this->assertTrue($policy->completeClinical($optometrist));
        $this->assertFalse($policy->completeClinical($receptionist));
        $this->assertFalse($policy->completeClinical($patient));
    }

    public function test_format_eye_rx_and_effective_binocular_pd_helpers(): void
    {
        $consultation = new Consultation([
            'manifest_od_sph' => 0.00,
            'manifest_od_cyl' => -2.25,
            'manifest_od_axis' => 180,
            'manifest_os_sph' => -1.50,
            'manifest_os_cyl' => -0.75,
            'manifest_os_axis' => 90,
            'manifest_od_pd' => 28,
            'manifest_os_pd' => 28,
        ]);

        $this->assertSame('Pl = -2.25 x 180', $consultation->formatEyeRx('manifest', 'od'));
        $this->assertSame('-1.50 = -0.75 x 90', $consultation->formatEyeRx('manifest', 'os'));
        $this->assertSame(56.0, $consultation->effectiveBinocularPd());

        $binocular = new Consultation([
            'manifest_od_pd' => 63.5,
        ]);
        $this->assertSame(63.5, $binocular->effectiveBinocularPd());
    }

    public function test_consultation_views_and_clinical_prefill_render_cleanly(): void
    {
        $this->withViewErrors([]);

        $receptionist = new User(['name' => 'Rec Sarah', 'role' => User::ROLE_RECEPTIONIST]);
        $receptionist->id = 10;

        $optometrist = new User(['name' => 'Dr. Moa', 'role' => User::ROLE_OPTOMETRIST]);
        $optometrist->id = 11;

        $consultation = new Consultation([
            'record_number' => 'CF-2026-0001',
            'consultation_date' => '2026-10-11',
            'patient_type' => 'new',
            'patient_name' => 'Shompo Ysabel Ferrero',
            'address' => '1206 Gumamela Street QC',
            'contact_no' => '09087624558',
            'reason_for_visit' => 'Eye checkup',
            'chief_complaint' => 'Blurry distance vision',
            'ocular_history' => 'Alternate exotropia',
            'medical_history' => 'No DM/HTN',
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
            'status' => Consultation::STATUS_COMPLETED,
        ]);
        $consultation->id = 1;
        $consultation->setRelation('createdBy', $receptionist);
        $consultation->setRelation('optometrist', $optometrist);

        $paginator = new LengthAwarePaginator(collect([$consultation]), 1, 12);

        $viewParams = [
            'consultations' => $paginator,
            'editingConsultation' => $consultation,
            'prefill' => [],
            'filters' => ['q' => '', 'status' => '', 'patient_type' => '', 'date' => ''],
            'stats' => ['total' => 1, 'today' => 1, 'intake' => 0, 'completed' => 1],
            'queuePatients' => collect(),
            'allPatients' => collect(),
        ];

        $intakeConsultation = clone $consultation;
        $intakeConsultation->status = Consultation::STATUS_INTAKE;

        $recIntakeView = $this->actingAs($receptionist)->view('admin.consultations.index', array_merge($viewParams, [
            'editingConsultation' => $intakeConsultation,
        ]));
        $recIntakeView->assertSee('Front-Desk Intake Mode');
        $recIntakeView->assertSee('CF-2026-0001');
        $recIntakeView->assertDontSee('Send to EHR &amp; Refraction', false);

        $optView = $this->actingAs($optometrist)->view('admin.consultations.index', $viewParams);
        $optView->assertDontSee('Front-Desk Intake Mode');
        $optView->assertSee('Send to EHR &amp; Refraction', false);
        $optView->assertSee('Print Consultation Form');
        $optView->assertSee('data-consultation-readonly="1"', false);
        $optView->assertSee('Read-Only');
        $optView->assertDontSee('data-consultation-form', false);
        $optView->assertDontSee('Save &amp; Complete Consultation', false);
        $optView->assertDontSee('Order Frame, Lens &amp; Bill', false);

        $printView = $this->actingAs($optometrist)->view('admin.consultations.print', [
            'consultation' => $consultation,
        ]);
        $printView->assertSee('Optometry Consultation Form');
        $printView->assertSee('CF-2026-0001');
        $printView->assertSee('Shompo Ysabel Ferrero');
        $printView->assertSee('Pl = -2.25 x 180');
        $printView->assertSee('Alternate Exotropia');

        $clinicalView = $this->actingAs($optometrist)->view('admin.clinical', [
            'selectedPatient' => null,
            'selectedAppointment' => null,
            'selectedConsultation' => $consultation,
            'consultations' => $paginator,
            'queuePatients' => collect(),
            'allPatients' => collect(),
            'recentExaminations' => new LengthAwarePaginator(collect(), 0, 10),
        ]);
        $clinicalView->assertSee('Loaded from Consultation CF-2026-0001');
        $clinicalView->assertSee('Pl = -2.25 x 180');
        $clinicalView->assertDontSee('data-ehr-form', false);
        $clinicalView->assertDontSee('Frame &amp; Billing', false);

        // Verify EHR clinical exams view renders archive panels without manual EHR builder form
        $plainClinical = $this->actingAs($optometrist)->view('admin.clinical', [
            'selectedPatient' => null,
            'selectedAppointment' => null,
            'queuePatients' => collect(),
            'allPatients' => collect(),
            'recentExaminations' => new LengthAwarePaginator(collect(), 0, 10),
        ]);
        $plainClinical->assertSee('Consultation records');
        $plainClinical->assertSee('Recent clinical examinations');
        $plainClinical->assertDontSee('data-ehr-form', false);
    }
}
