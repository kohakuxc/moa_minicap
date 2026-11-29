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
        $this->assertNull(BookingRules::unavailableReason('2026-12-20'));
        $this->assertNull(BookingRules::unavailableReason('2027-01-15'));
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
            $this->assertTrue($day['available']);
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
        $this->assertSame(['requested', 'confirmed', 'in_progress'], BookingRules::ACTIVE_STATUSES);
    }}
