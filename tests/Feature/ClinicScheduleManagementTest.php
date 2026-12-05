<?php

namespace Tests\Feature;

use App\Models\ClinicClosedDate;
use App\Models\User;
use App\Support\BookingRules;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClinicScheduleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_doctor_weekly_days_and_times_and_manage_closed_dates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-24 10:00:00', BookingRules::TIMEZONE));

        try {
            $admin = User::factory()->create([
                'role' => User::ROLE_ADMIN,
                'email_verified_at' => now(),
                'profile_completed_at' => now(),
            ]);

            $doctor = User::factory()->create([
                'role' => User::ROLE_DOCTOR,
                'name' => 'Dr. MOA',
                'email_verified_at' => now(),
                'profile_completed_at' => now(),
            ]);

            $patient = User::factory()->create([
                'role' => User::ROLE_PATIENT,
                'email_verified_at' => now(),
                'profile_completed_at' => now(),
            ]);

            // 1. Open Monday with custom times (09:00, 14:30) and close Tuesday
            $daysPayload = [];
            foreach (array_keys(BookingRules::DAY_NAMES) as $dow) {
                if ($dow === Carbon::MONDAY) {
                    $daysPayload[$dow] = ['is_open' => '1', 'slot_times' => ['09:00:00', '14:30:00']];
                } elseif ($dow === Carbon::TUESDAY) {
                    $daysPayload[$dow] = ['is_open' => '0', 'slot_times' => []];
                } else {
                    $daysPayload[$dow] = ['is_open' => '1', 'slot_times' => ['10:00:00', '13:00:00']];
                }
            }

            $this->actingAs($admin)->post(route('admin.scheduling.weekly.update'), [
                'doctor_id' => $doctor->id,
                'days' => $daysPayload,
            ])->assertRedirect();

            // Monday 2026-12-07 is now open with 9:00 AM and 2:30 PM slots
            $this->actingAs($patient)->getJson('/appointment-slots?date=2026-12-07&doctor_id=' . $doctor->id)
                ->assertOk()
                ->assertJsonPath('data.0.label', '9:00 AM')
                ->assertJsonPath('data.1.label', '2:30 PM');

            // Tuesday 2026-12-08 is now closed
            $this->assertNotNull(BookingRules::unavailableReason('2026-12-08', null, $doctor->id));

            // 2. Add a one-time family gathering closure on 2026-12-07
            $this->actingAs($admin)->post(route('admin.scheduling.closed-dates.store'), [
                'title' => 'MOA Family Gathering',
                'closed_date' => '2026-12-07',
                'recurrence_type' => 'one_time',
            ])->assertRedirect();

            $reason = BookingRules::unavailableReason('2026-12-07', null, $doctor->id);
            $this->assertNotNull($reason);
            $this->assertStringContainsString('MOA Family Gathering', $reason);

            // 3. Add a recurring annual holiday on March 15
            $this->actingAs($admin)->post(route('admin.scheduling.closed-dates.store'), [
                'title' => 'Clinic Founding Anniversary',
                'closed_date' => '2027-03-15',
                'recurrence_type' => 'recurring',
            ])->assertRedirect();

            $anniversary = ClinicClosedDate::where('month_day', '03-15')->firstOrFail();
            $this->assertTrue($anniversary->is_recurring);
            $this->assertStringContainsString('Clinic Founding Anniversary', BookingRules::closedDateReason('2027-03-15', $doctor->id));
            $this->assertStringContainsString('Clinic Founding Anniversary', BookingRules::closedDateReason('2028-03-15', $doctor->id));

            // 4. Delete the one-time family gathering and verify 2026-12-07 reopens
            $gathering = ClinicClosedDate::where('title', 'MOA Family Gathering')->firstOrFail();
            $this->actingAs($admin)->delete(route('admin.scheduling.closed-dates.destroy', $gathering))
                ->assertRedirect();

            $this->assertNull(BookingRules::unavailableReason('2026-12-07', null, $doctor->id));
        } finally {
            Carbon::setTestNow();
        }
    }
}
