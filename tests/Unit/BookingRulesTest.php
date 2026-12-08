<?php

namespace Tests\Unit;

use App\Support\BookingRules;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class BookingRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday 24 Nov 2026, clinic time.
        Carbon::setTestNow(Carbon::parse('2026-11-24 10:00:00', BookingRules::TIMEZONE));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_earliest_bookable_date_is_seven_days_from_today(): void
    {
        $this->assertSame('2026-12-01', BookingRules::earliest()->toDateString());
    }

    public function test_dates_beyond_seven_days_remain_open_into_future_months(): void
    {
        $this->assertNull(BookingRules::unavailableReason('2026-12-20')); // Sunday
        $this->assertNull(BookingRules::unavailableReason('2027-01-14')); // Thursday
        $this->assertNull(BookingRules::unavailableReason('2027-01-16')); // Saturday
    }

    public function test_mondays_and_fridays_are_closed_because_doctor_is_not_at_clinic(): void
    {
        // Closed on Mondays and Fridays
        foreach (['2026-12-04', '2026-12-07', '2026-12-14', '2027-01-15'] as $closedDay) {
            $reason = BookingRules::unavailableReason($closedDay);
            $this->assertNotNull($reason, "{$closedDay} should be unavailable");
            $this->assertStringContainsString('Mondays and Fridays', $reason);
        }

        // Open on Tuesday, Wednesday, Thursday, Saturday, Sunday
        foreach (['2026-12-08', '2026-12-09', '2026-12-10', '2026-12-12', '2026-12-13'] as $openDay) {
            $this->assertNull(BookingRules::unavailableReason($openDay), "{$openDay} should be open");
        }
    }

    public function test_constant_clinic_closed_dates_are_blocked_every_year(): void
    {
        $expectedLabels = [
            '2026-12-24' => 'December 24',
            '2026-12-25' => 'December 25',
            '2027-01-01' => 'January 1',
            '2027-01-02' => 'January 2',
            '2027-11-01' => 'November 1',
            '2027-11-02' => 'November 2',
        ];

        foreach ($expectedLabels as $date => $label) {
            $reason = BookingRules::unavailableReason($date);
            $this->assertNotNull($reason, "{$date} should be closed");
            $this->assertStringContainsString('closed', $reason);
            $this->assertStringContainsString($label, $reason);
        }

        // Verify recurrence in subsequent years as well
        Carbon::setTestNow(Carbon::parse('2027-10-15 10:00:00', BookingRules::TIMEZONE));
        foreach (['2027-11-01', '2027-11-02', '2027-12-24', '2027-12-25', '2028-01-01', '2028-01-02'] as $date) {
            $this->assertTrue(BookingRules::isClosedDate($date), "{$date} should be closed every year");
            $this->assertNotNull(BookingRules::unavailableReason($date));
        }

        // Surrounding non-holiday open dates remain open (2027-10-31 Sun, 2027-11-03 Wed)
        $this->assertNull(BookingRules::unavailableReason('2027-10-31'));
        $this->assertNull(BookingRules::unavailableReason('2027-11-03'));
    }

    public function test_earliest_skips_closed_weekdays_and_constant_closed_dates(): void
    {
        // Monday Nov 30 + 7 days = Monday Dec 7 (closed) -> Tuesday Dec 8
        Carbon::setTestNow(Carbon::parse('2026-11-30 10:00:00', BookingRules::TIMEZONE));
        $this->assertSame('2026-12-08', BookingRules::earliest()->toDateString());
        $this->assertStringContainsString('Tuesday, December 8', BookingRules::unavailableReason('2026-12-03'));

        // Thursday Dec 17 + 7 days = Dec 24 (closed) & Dec 25 (closed) -> Saturday Dec 26
        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00:00', BookingRules::TIMEZONE));
        $this->assertSame('2026-12-26', BookingRules::earliest()->toDateString());

        // Friday Dec 25 + 7 days = Jan 1 (closed) & Jan 2 (closed) -> Sunday Jan 3
        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00:00', BookingRules::TIMEZONE));
        $this->assertSame('2027-01-03', BookingRules::earliest()->toDateString());
    }

    public function test_dates_inside_lead_time_explain_the_rule(): void
    {
        $reason = BookingRules::unavailableReason('2026-11-27');

        $this->assertStringContainsString('at least 7 days in advance', $reason);
        $this->assertStringContainsString('December 1', $reason);
    }

    public function test_today_is_blocked_by_lead_time(): void
    {
        $this->assertStringContainsString('in advance', BookingRules::unavailableReason('2026-11-24'));
    }

    public function test_month_calendar_navigates_into_future_months(): void
    {
        $dec = BookingRules::monthCalendar();
        $this->assertSame('2026-12', $dec['month']);
        $this->assertTrue($dec['canPrev']);
        $this->assertSame('2027-01', $dec['nextMonth']);

        $jan = BookingRules::monthCalendar('2027-01');
        $this->assertSame('2027-01', $jan['month']);
        $inMonthDays = array_filter($jan['days'], fn (array $d) => $d['in_month']);
        $this->assertCount(31, $inMonthDays);
        foreach ($inMonthDays as $day) {
            $carbon = Carbon::parse($day['date'], BookingRules::TIMEZONE);
            $expectedClosed = $carbon->isMonday()
                || $carbon->isFriday()
                || in_array($carbon->format('m-d'), ['01-01', '01-02'], true);

            if ($expectedClosed) {
                $this->assertFalse($day['available'], "{$day['date']} should be closed");
                $this->assertSame('closed', $day['status'], "{$day['date']} should have closed status");
            } else {
                $this->assertTrue($day['available'], "{$day['date']} should be available");
                $this->assertSame('available', $day['status'], "{$day['date']} should have available status");
            }
        }
    }

    public function test_month_calendar_does_not_overflow_short_months_on_day_29_to_31(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 21:00:00', BookingRules::TIMEZONE));

        $feb = BookingRules::monthCalendar('2027-02');
        $this->assertSame('2027-02', $feb['month']);
        $this->assertSame('February 2027', $feb['monthLabel']);
        $this->assertSame('2027-01', $feb['prevMonth']);
        $this->assertSame('2027-03', $feb['nextMonth']);

        Carbon::setTestNow(Carbon::parse('2026-12-31 12:00:00', BookingRules::TIMEZONE));

        $apr = BookingRules::monthCalendar('2027-04');
        $this->assertSame('2027-04', $apr['month']);
        $this->assertSame('April 2027', $apr['monthLabel']);
    }

    public function test_allowed_slot_times_are_strictly_10am_1pm_3pm(): void
    {
        $this->assertSame(['10:00:00', '13:00:00', '15:00:00'], BookingRules::ALLOWED_SLOT_TIMES);
        $this->assertTrue(BookingRules::isAllowedSlotTime('2026-12-01 10:00:00'));
        $this->assertTrue(BookingRules::isAllowedSlotTime('2026-12-01 13:00:00'));
        $this->assertTrue(BookingRules::isAllowedSlotTime('2026-12-01 15:00:00'));
        $this->assertFalse(BookingRules::isAllowedSlotTime('2026-12-01 09:00:00'));
        $this->assertFalse(BookingRules::isAllowedSlotTime('2026-12-01 11:00:00'));
        $this->assertFalse(BookingRules::isAllowedSlotTime('2026-12-01 14:00:00'));
    }

    public function test_past_dates_are_reported_as_passed(): void
    {
        $this->assertStringContainsString('already passed', BookingRules::unavailableReason('2026-11-01'));
    }

    public function test_daily_limit_is_two(): void
    {
        $this->assertSame(2, BookingRules::DAILY_LIMIT);
    }

    public function test_one_appointment_policy_mentions_cancellation_and_reason(): void
    {
        $policy = BookingRules::oneAppointmentPolicy();

        $this->assertStringContainsString('one appointment', $policy);
        $this->assertStringContainsString('reason', $policy);
        $this->assertSame(5, BookingRules::CANCELLATION_REASON_MIN);
    }

    public function test_only_open_statuses_count_as_active(): void
    {
        $this->assertSame(['requested', 'confirmed', 'arrived', 'in_progress'], BookingRules::ACTIVE_STATUSES);
    }

    public function test_normalize_slot_times_and_schedule_summary_defaults(): void
    {
        $this->assertSame(
            ['09:00:00', '13:30:00', '15:00:00'],
            BookingRules::normalizeSlotTimes(['15:00', '09:00:00', '13:30', '09:00', 'invalid'])
        );

        $summary = BookingRules::scheduleSummary();
        $this->assertStringContainsString('Mondays and Fridays', $summary['closedWeekdaysText']);
        $this->assertStringContainsString('December 25', $summary['closedDatesText']);
        $this->assertStringContainsString('10:00 AM', $summary['slotTimesSummary']);
    }
}
