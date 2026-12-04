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

        // Receptionist sees intake mode banner and disabled clinical inputs when opening a patient's form
        $samplePatient = $this->verifiedUser(User::ROLE_PATIENT);
        $recPage = $this->actingAs($receptionist)->get('/admin/consultations?patient_id=' . $samplePatient->id);
        $recPage->assertOk();
        $recPage->assertSee('Front-Desk Intake Mode');

        // Receptionist submits walk-in consultation; clinical optical fields must not be saved by receptionist
        $this->actingAs($receptionist)->post('/admin/consultations', [
            'consultation_date' => '2026-10-11',
            'patient_type' => 'new',
            'patient_name' => 'Shompo Ysabel Ferrero',
            'address' => '1206 Gumamela Street QC',
            'birthday' => '2018-08-15',
            'contact_no' => '09087624558',
            'reason_for_visit' => 'Eye checkup',
            'chief_complaint' => 'Blurry distance vision',
            'manifest_od_sph' => -2.25,
            'status' => 'completed',
        ])->assertRedirect();

        $consultation = Consultation::where('patient_name', 'Shompo Ysabel Ferrero')->firstOrFail();
        $this->assertSame(Consultation::STATUS_INTAKE, $consultation->status);
        $this->assertNull($consultation->manifest_od_sph);
        $this->assertNull($consultation->optometrist_id);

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

        // Printable form renders faithfully
        $print = $this->actingAs($receptionist)->get("/admin/consultations/{$consultation->id}/print");
        $print->assertOk();
        $print->assertSee('Optometry Consultation Form');
        $print->assertSee('Shompo Ysabel Ferrero');
        $print->assertSee('Alternate Exotropia');

        // Optometrist can send consultation into EHR & Refraction
        $clinical = $this->actingAs($optometrist)->get("/admin/clinical?consultation_id={$consultation->id}");
        $clinical->assertOk();
        $clinical->assertSee("Loaded from Consultation {$consultation->record_number}");
        $clinical->assertSee('Alternate Exotropia');
    }
}
