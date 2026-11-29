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

        $dashboardHtml = $this->actingAs($optometrist)->view('dashboard.admin', [
            'patients' => User::where('role', User::ROLE_PATIENT)->latest()->paginate(10, ['*'], 'patients'),
            'appointments' => \App\Models\Appointment::latest('starts_at')->paginate(10, ['*'], 'appointments'),
            'availability' => collect(),
            'prescriptions' => \App\Models\Prescription::latest('issued_at')->paginate(10, ['*'], 'prescriptions'),
            'kpis' => [
                'today_appointments' => 0,
                'today_completed' => 0,
                'no_show_rate' => 0.0,
                'total_past' => 0,
                'pending_lab_orders' => 0,
                'active_queue_count' => 0,
                'low_stock_count' => 0,
            ],
            'lowStockFrames' => collect(),
            'recentAuditLogs' => collect(),
        ]);
        $dashboardHtml->assertSee('<input type="number" step="0.25" min="-30" max="0" name="cylinder">', false);
        $dashboardHtml->assertSee('<input type="number" step="0.1" min="20" max="100" name="pd">', false);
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
}
