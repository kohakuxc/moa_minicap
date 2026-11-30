<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Central place for the clinic's appointment booking rules.
 *
 *  - Appointments must be booked at least LEAD_DAYS days in advance.
 *  - The doctor does not go to the clinic every Monday and Friday.
 *  - The clinic is closed annually on Nov 1–2, Dec 24–25, and Jan 1–2.
 *  - Patients may book any open date from the earliest bookable date onward.
 *  - The clinic accepts at most DAILY_LIMIT appointments per calendar day.
 *  - Consultations are strictly offered at ALLOWED_SLOT_TIMES (10:00 AM, 1:00 PM, 3:00 PM).
 */
class BookingRules
{
    public const LEAD_DAYS = 7;

    public const DAILY_LIMIT = 2;

    public const TIMEZONE = 'Asia/Manila';

    /** Days of the week when the doctor does not hold clinic (Monday & Friday). */
    public const CLOSED_WEEKDAYS = [
        CarbonInterface::MONDAY,
        CarbonInterface::FRIDAY,
    ];

    /** Recurring annual clinic closure dates (MM-DD => human-readable date). */
    public const CLOSED_DATES = [
        '11-01' => 'November 1',
        '11-02' => 'November 2',
        '12-24' => 'December 24',
        '12-25' => 'December 25',
        '01-01' => 'January 1',
        '01-02' => 'January 2',
    ];

    /** @var array<int, string> */
    public const ALLOWED_SLOT_TIMES = ['10:00:00', '13:00:00', '15:00:00'];

    /** Statuses that occupy one of the daily appointment slots. */
    public const ACTIVE_STATUSES = ['requested', 'confirmed', 'in_progress'];

    public static function today(): Carbon
    {
        return Carbon::now(self::TIMEZONE)->startOfDay();
    }

    public const CANCELLATION_REASON_MIN = 5;

    /**
     * One active appointment per patient account. An appointment is "active" while it is
     * requested, confirmed or in progress and has not already passed.
     */
    public static function activeAppointmentFor(User $user): ?Appointment
    {
        return Appointment::where('user_id', $user->id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->where('starts_at', '>=', self::today()->toDateTimeString())
            ->orderBy('starts_at')
            ->first();
    }

    public static function oneAppointmentPolicy(): string
    {
        return 'Each patient account may only hold one appointment at a time. To book a different date, your current appointment must first be cancelled, and a reason for the cancellation is required.';
    }

    public static function leadCutoff(): Carbon
    {
        return self::today()->addDays(self::LEAD_DAYS);
    }

    public static function earliest(): Carbon
    {
        $date = self::leadCutoff();

        while (self::isClosedDate($date)) {
            $date = $date->copy()->addDay();
        }

        return $date;
    }

    /**
     * Returns a human-readable closure reason when the clinic is closed or the doctor is not on duty, or null when open.
     */
    public static function closedDateReason(CarbonInterface|string $date): ?string
    {
        $day = $date instanceof CarbonInterface
            ? $date->copy()->setTimezone(self::TIMEZONE)->startOfDay()
            : Carbon::parse($date, self::TIMEZONE)->startOfDay();

        $monthDay = $day->format('m-d');
        if (isset(self::CLOSED_DATES[$monthDay])) {
            return sprintf(
                'The clinic is closed on %s. Please choose another date.',
                self::CLOSED_DATES[$monthDay],
            );
        }

        if (in_array($day->dayOfWeek, self::CLOSED_WEEKDAYS, true)) {
            return 'The doctor is not at the clinic on Mondays and Fridays. Please choose another date.';
        }

        return null;
    }

    public static function isClosedDate(CarbonInterface|string $date): bool
    {
        return self::closedDateReason($date) !== null;
    }

    public static function isAllowedSlotTime(CarbonInterface|string $dateTime): bool
    {
        $dt = $dateTime instanceof CarbonInterface
            ? $dateTime
            : Carbon::parse($dateTime, self::TIMEZONE);

        return in_array($dt->format('H:i:s'), self::ALLOWED_SLOT_TIMES, true);
    }

    /**
     * @return array<int, array{time:string,value:string,label:string}>
     */
    public static function slotDefinitions(): array
    {
        return collect(self::ALLOWED_SLOT_TIMES)->map(function (string $time) {
            $dt = Carbon::createFromFormat('H:i:s', $time, self::TIMEZONE);

            return [
                'time' => $dt->format('H:i'),
                'value' => $time,
                'label' => $dt->format('g:i A'),
            ];
        })->all();
    }

    public static function bookedCount(CarbonInterface|string $date): int
    {
        if (Appointment::getConnectionResolver() === null) {
            return 0;
        }

        $day = Carbon::parse($date)->toDateString();

        return Appointment::whereIn('status', self::ACTIVE_STATUSES)
            ->whereDate('starts_at', $day)
            ->count();
    }

    /**
     * Fetch active appointment counts keyed by YYYY-MM-DD in a single query.
     *
     * @return array<string, int>
     */
    public static function bookedCountsBetween(CarbonInterface $start, CarbonInterface $end): array
    {
        if (Appointment::getConnectionResolver() === null) {
            return [];
        }

        return Appointment::whereIn('status', self::ACTIVE_STATUSES)
            ->whereBetween('starts_at', [
                $start->copy()->startOfDay()->toDateTimeString(),
                $end->copy()->endOfDay()->toDateTimeString(),
            ])
            ->get(['starts_at'])
            ->countBy(fn (Appointment $appointment) => Carbon::parse($appointment->starts_at)->toDateString())
            ->all();
    }

    /**
     * Returns a human-readable reason why the date cannot be booked, or null when it can.
     */
    public static function unavailableReason(CarbonInterface|string $date, ?int $bookedCount = null): ?string
    {
        $day = Carbon::parse($date, self::TIMEZONE)->startOfDay();
        $leadCutoff = self::leadCutoff();

        if ($day->lt(self::today())) {
            return 'This date has already passed.';
        }

        if ($day->lt($leadCutoff)) {
            $earliest = self::earliest();

            return sprintf(
                'Appointments must be booked at least %d days in advance. The earliest available date is %s.',
                self::LEAD_DAYS,
                $earliest->format('l, F j'),
            );
        }

        if ($closedReason = self::closedDateReason($day)) {
            return $closedReason;
        }

        $count = $bookedCount ?? self::bookedCount($day);
        if ($count >= self::DAILY_LIMIT) {
            return sprintf(
                'Fully booked. The clinic accepts only %d appointments per day and this date is already full. Please choose another date.',
                self::DAILY_LIMIT,
            );
        }

        return null;
    }

    /**
     * Build a Sunday-to-Saturday monthly calendar grid with availability metadata.
     *
     * @return array{
     *     month:string,
     *     monthLabel:string,
     *     prevMonth:string,
     *     nextMonth:string,
     *     canPrev:bool,
     *     earliest:string,
     *     days:array<int, array{date:string,weekday:string,day:string,month:string,in_month:bool,is_today:bool,reason:?string,available:bool,status:string}>
     * }
     */
    public static function monthCalendar(?string $yearMonth = null): array
    {
        $today = self::today();
        $leadCutoff = self::leadCutoff();
        $earliest = self::earliest();
        $minMonth = $today->copy()->startOfMonth();

        if ($yearMonth && preg_match('/^\d{4}-\d{2}$/', $yearMonth)) {
            $targetMonth = Carbon::createFromFormat('!Y-m', $yearMonth, self::TIMEZONE)->startOfMonth();
            if ($targetMonth->lt($minMonth)) {
                $targetMonth = $minMonth->copy();
            }
        } else {
            $targetMonth = $earliest->copy()->startOfMonth();
        }

        $gridStart = $targetMonth->copy()->startOfMonth()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $targetMonth->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);
        $bookedCounts = self::bookedCountsBetween($gridStart, $gridEnd);

        $days = [];
        $cursor = $gridStart->copy();

        while ($cursor->lte($gridEnd)) {
            $dateString = $cursor->toDateString();
            $count = $bookedCounts[$dateString] ?? 0;
            $reason = self::unavailableReason($cursor, $count);

            $status = 'available';
            if ($cursor->lt($today)) {
                $status = 'past';
            } elseif ($cursor->lt($leadCutoff)) {
                $status = 'lead_time';
            } elseif (self::isClosedDate($cursor)) {
                $status = 'closed';
            } elseif ($count >= self::DAILY_LIMIT) {
                $status = 'full';
            }

            $days[] = [
                'date' => $dateString,
                'weekday' => $cursor->format('D'),
                'day' => $cursor->format('j'),
                'month' => $cursor->format('M'),
                'in_month' => $cursor->month === $targetMonth->month,
                'is_today' => $cursor->isSameDay($today),
                'reason' => $reason,
                'available' => $reason === null,
                'status' => $status,
            ];

            $cursor = $cursor->copy()->addDay();
        }

        return [
            'month' => $targetMonth->format('Y-m'),
            'monthLabel' => $targetMonth->format('F Y'),
            'prevMonth' => $targetMonth->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $targetMonth->copy()->addMonth()->format('Y-m'),
            'canPrev' => $targetMonth->gt($minMonth),
            'earliest' => $earliest->toDateString(),
            'days' => $days,
        ];
    }
}
