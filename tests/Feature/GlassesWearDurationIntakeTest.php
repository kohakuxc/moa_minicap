<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\DigitalIntake;
use App\Models\User;
use App\Support\BookingRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GlassesWearDurationIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    }

    public function test_digital_intakes_uses_glasses_wear_duration_column(): void
    {
        $this->assertTrue(Schema::hasColumn('digital_intakes', 'glasses_wear_duration'));
        $this->assertFalse(Schema::hasColumn('digital_intakes', 'preferred_eyewear'));
    }

    public function test_booking_form_displays_glasses_wear_duration_field(): void
    {
        $patient = User::factory()->create([
            'role' => User::ROLE_PATIENT,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $response = $this->actingAs($patient)->get('/appointments/create');

        $response->assertOk();
        $response->assertSee('How Long Have You Been Wearing Glasses?');
        $response->assertSee('name="glasses_wear_duration"', false);
        $response->assertSee('More than 5 years');
        $response->assertDontSee('Preferred Eyewear Interest');
        $response->assertDontSee('preferred_eyewear');
    }

    public function test_booking_saves_glasses_wear_duration_and_clinical_page_displays_label(): void
    {
        $patient = User::factory()->create([
            'role' => User::ROLE_PATIENT,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $doctor = User::factory()->create([
            'role' => User::ROLE_DOCTOR,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $startsAt = BookingRules::earliest()->setTime(10, 0)->toDateTimeString();

        $this->actingAs($patient)->postJson('/appointments', [
            'service' => 'Comprehensive Eye Exam',
            'starts_at' => $startsAt,
            'glasses_wear_duration' => '3_to_5_years',
        ])->assertCreated();

        $appointment = Appointment::where('user_id', $patient->id)->firstOrFail();

        $this->assertDatabaseHas('digital_intakes', [
            'appointment_id' => $appointment->id,
            'patient_id' => $patient->id,
            'glasses_wear_duration' => '3_to_5_years',
        ]);

        $clinicalPage = $this->actingAs($doctor)->get('/admin/clinical?appointment_id='.$appointment->id);
        $clinicalPage->assertOk();
        $clinicalPage->assertSee('Glasses Wear Duration:');
        $clinicalPage->assertSee('3 – 5 years');
    }

    public function test_booking_rejects_invalid_glasses_wear_duration(): void
    {
        $patient = User::factory()->create([
            'role' => User::ROLE_PATIENT,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $this->actingAs($patient)->postJson('/appointments', [
            'service' => 'Comprehensive Eye Exam',
            'starts_at' => now()->addWeek()->setTime(10, 0)->toDateTimeString(),
            'glasses_wear_duration' => 'invalid_option',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('glasses_wear_duration');
    }
}
