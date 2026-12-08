<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpticalRefractionValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    }

    private function createOptometrist(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_OPTOMETRIST,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);
    }

    private function createPatient(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_PATIENT,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);
    }

    public function test_optical_refraction_and_quick_rx_views_enforce_min_max_input_attributes(): void
    {
        $optometrist = $this->createOptometrist();
        $this->createPatient();

        $clinicalPage = $this->actingAs($optometrist)->get('/admin/clinical');
        $clinicalPage->assertOk();
        $clinicalPage->assertSee('<input type="number" step="0.25" min="-30" max="0" name="cyl_od" placeholder="-0.75">', false);
        $clinicalPage->assertSee('<input type="number" step="0.25" min="-30" max="0" name="cyl_os" placeholder="-0.50">', false);
        $clinicalPage->assertSee('<input type="number" step="0.25" min="0" max="10" name="add_od" placeholder="+1.25">', false);
        $clinicalPage->assertSee('<input type="number" step="0.25" min="0" max="10" name="add_os" placeholder="+1.25">', false);
        $clinicalPage->assertSee('<input type="number" step="0.5" min="20" max="100" name="pd" placeholder="e.g. 63.5"', false);

        $patientsPage = $this->actingAs($optometrist)->get('/admin/patients');
        $patientsPage->assertOk();
        $patientsPage->assertSee('<input type="number" step="0.25" min="-30" max="0" name="cylinder">', false);
        $patientsPage->assertSee('<input type="number" step="0.1" min="20" max="100" name="pd">', false);
    }

    public function test_clinical_examination_rejects_positive_cylinder_negative_add_and_negative_pd(): void
    {
        $optometrist = $this->createOptometrist();
        $patient = $this->createPatient();

        $this->actingAs($optometrist)
            ->post('/admin/clinical/examinations', [
                'patient_id' => $patient->id,
                'cyl_od' => 0.25,
                'cyl_os' => 1.00,
                'add_od' => -0.25,
                'add_os' => -1.00,
                'pd' => -63.5,
            ])
            ->assertSessionHasErrors(['cyl_od', 'cyl_os', 'add_od', 'add_os', 'pd']);

        $this->assertDatabaseCount('clinical_examinations', 0);
    }

    public function test_clinical_examination_accepts_zero_and_negative_cylinder_non_negative_add_and_positive_pd(): void
    {
        $optometrist = $this->createOptometrist();
        $patient = $this->createPatient();

        $this->actingAs($optometrist)
            ->post('/admin/clinical/examinations', [
                'patient_id' => $patient->id,
                'sph_od' => -1.50,
                'cyl_od' => -0.75,
                'axis_od' => 90,
                'add_od' => 1.25,
                'sph_os' => -1.75,
                'cyl_os' => 0,
                'axis_os' => 85,
                'add_os' => 0,
                'pd' => 63.5,
                'rx_type' => 'spectacle',
                'issue_prescription' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('clinical_examinations', [
            'patient_id' => $patient->id,
            'cyl_od' => -0.75,
            'cyl_os' => 0,
            'add_od' => 1.25,
            'add_os' => 0,
            'pd' => 63.5,
        ]);
    }

    public function test_quick_rx_prescription_rejects_positive_cylinder_negative_add_and_negative_pd(): void
    {
        $optometrist = $this->createOptometrist();
        $patient = $this->createPatient();

        $this->actingAs($optometrist)
            ->post("/admin/patients/{$patient->id}/prescriptions", [
                'eye' => 'OD',
                'sphere' => -1.50,
                'cylinder' => 0.25,
                'axis' => 90,
                'add' => -0.25,
                'pd' => -60,
                'issued_at' => now()->toDateString(),
            ])
            ->assertSessionHasErrors(['cylinder', 'add', 'pd']);

        $this->assertDatabaseCount('prescriptions', 0);
    }

    public function test_quick_rx_prescription_accepts_negative_or_zero_cylinder_and_positive_pd(): void
    {
        $optometrist = $this->createOptometrist();
        $patient = $this->createPatient();

        $this->actingAs($optometrist)
            ->post("/admin/patients/{$patient->id}/prescriptions", [
                'eye' => 'OD',
                'sphere' => -1.50,
                'cylinder' => -0.75,
                'axis' => 90,
                'pd' => 63.5,
                'issued_at' => now()->toDateString(),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('prescriptions', [
            'user_id' => $patient->id,
            'cylinder' => -0.75,
            'pd' => 63.5,
        ]);
    }

    public function test_clinical_page_renders_empty_fields_popup_modal_guard(): void
    {
        $optometrist = $this->createOptometrist();

        $response = $this->actingAs($optometrist)->get('/admin/clinical');

        $response->assertOk();
        $response->assertSee('data-ehr-form', false);
        $response->assertSee('data-ehr-incomplete-modal', false);
        $response->assertSee('Please fill all text boxes');
        $response->assertSee('Internal Examination (Direct Ophthalmoscopy)');
        $response->assertSee('External Examination (SLE)');
        $response->assertSee('Meibomian Gland (Orifice)');
    }

    public function test_figure6_ophthalmoscopy_and_sle_findings_save_and_display_in_clinical_and_address_aligns(): void
    {
        $optometrist = $this->createOptometrist();
        $patient = $this->createPatient();

        $this->actingAs($optometrist)
            ->post('/admin/clinical/examinations', [
                'patient_id' => $patient->id,
                'visual_acuity_od' => '20/20',
                'visual_acuity_os' => '20/25',
                'sph_od' => -1.25,
                'cyl_od' => -0.50,
                'axis_od' => 180,
                'sph_os' => -1.50,
                'cyl_os' => -0.25,
                'axis_os' => 175,
                'pd' => 62,
                'chief_complaint' => 'Routine check',
                'diagnosis' => 'Myopic astigmatism',
                'management_plan' => 'Spectacles with AR',
                'issue_prescription' => '1',
                'internal_exam' => [
                    'od' => [
                        'ror' => 'Clear',
                        'cd_ratio' => '0.3',
                        'isnt_rule' => 'Intact',
                        'av_ratio' => '2:3',
                        'av_crossing' => 'None',
                        'venous_pulsation' => 'Present',
                        'foveal_reflex' => 'Good',
                        'macula' => 'Clear',
                        'fundus_background' => 'NSF',
                    ],
                    'os' => [
                        'ror' => 'Clear',
                        'cd_ratio' => '0.3',
                        'isnt_rule' => 'Intact',
                        'av_ratio' => '2:3',
                        'av_crossing' => 'None',
                        'venous_pulsation' => 'Present',
                        'foveal_reflex' => 'Good',
                        'macula' => 'Clear',
                        'fundus_background' => 'NSF',
                    ],
                ],
                'external_exam' => [
                    'od' => [
                        'eyelashes' => 'Clean',
                        'meibomian_gland' => 'Open',
                    ],
                    'os' => [
                        'eyelashes' => 'Clean',
                        'meibomian_gland' => 'NSF',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.clinical'));

        $exam = \App\Models\ClinicalExamination::where('patient_id', $patient->id)->firstOrFail();
        $this->assertSame('0.3', $exam->internal_exam['od']['cd_ratio'] ?? null);
        $this->assertSame('NSF', $exam->internal_exam['os']['fundus_background'] ?? null);
        $this->assertSame('Open', $exam->external_exam['od']['meibomian_gland'] ?? null);
        $this->assertStringContainsString('ROR: OD Clear / OS Clear', (string) $exam->fundus_notes);
        $this->assertStringContainsString('Eyelashes: OD Clean / OS Clean', (string) $exam->slit_lamp_notes);

        $clinicalPage = $this->actingAs($optometrist)->get('/admin/clinical?exam_id=' . $exam->id);
        $clinicalPage->assertOk()
            ->assertSee('Direct Ophthalmoscopy:')
            ->assertSee('External Exam (SLE):')
            ->assertSee('value="0.3"', false)
            ->assertSee('value="Open"', false);

        // Printable prescription reflects Luzon Branch address and clinic contact number
        $rx = \App\Models\Prescription::where('examination_id', $exam->id)->firstOrFail();
        $rxPrint = $this->actingAs($optometrist)->get("/admin/prescriptions/{$rx->id}/print");
        $rxPrint->assertOk()
            ->assertSee('186 Area 1-A Luzon Avenue, Matandang Balara, Quezon City')
            ->assertSee('09088744854')
            ->assertDontSee('High Street Promenade');

        // Landing page footer reflects Luzon Branch address and clinic contact number
        $this->get('/')->assertOk()
            ->assertSee('186 Area 1-A Luzon Ave., Matandang Balara, Quezon City')
            ->assertSee('09088744854');

        // Linked consultation print form renders Figure 6 Ophthalmoscopy and SLE tables
        $consultation = \App\Models\Consultation::create([
            'record_number' => 'CF-2026-9991',
            'consultation_date' => now()->toDateString(),
            'patient_type' => \App\Models\Consultation::PATIENT_TYPE_NEW,
            'patient_id' => $patient->id,
            'optometrist_id' => $optometrist->id,
            'created_by' => $optometrist->id,
            'updated_by' => $optometrist->id,
            'clinical_examination_id' => $exam->id,
            'patient_name' => $patient->name,
            'status' => \App\Models\Consultation::STATUS_COMPLETED,
        ]);

        $this->actingAs($optometrist)->get(route('admin.consultations.print', $consultation))
            ->assertOk()
            ->assertSee('Internal Examination (Direct Ophthalmoscopy)')
            ->assertSee('External Examination (SLE)')
            ->assertSee('Meibomian Gland (Orifice)')
            ->assertSee('09088744854');

        // Official receipt print view renders Luzon Branch address and contact without Walk-In label
        $invoice = \App\Models\Invoice::create([
            'invoice_number' => 'INV-TEST-ADDR-1',
            'patient_id' => $patient->id,
            'subtotal' => 1500.00,
            'discount_amount' => 0.00,
            'patient_payable_amount' => 1500.00,
            'total_paid' => 1500.00,
            'payment_method' => 'cash',
            'payment_status' => \App\Models\Invoice::STATUS_PAID,
            'created_by' => $optometrist->id,
        ]);

        $this->actingAs($optometrist)->get(route('admin.billing.receipt', $invoice))
            ->assertOk()
            ->assertSee('186 Area 1-A Luzon Ave., Matandang Balara, Quezon City')
            ->assertSee('09088744854')
            ->assertSee($patient->name)
            ->assertDontSee('Walk-In Patient');
    }
}
