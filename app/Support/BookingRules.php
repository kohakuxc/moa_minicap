<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\ClinicClosedDate;
use App\Models\DoctorWeeklySchedule;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Central place for the clinic's appointment booking rules.
 *
 *  - Appointments must be booked at least LEAD_DAYS days in advance.
 *  - Weekly doctor days & consultation times are configurable in Admin Scheduling
 *    (defaulting to closed on Mondays & Fridays, and 10:00 AM / 1:00 PM / 3:00 PM).
 *  - Constantly closed dates (recurring annual holidays/gatherings and one-time closures)
 *    are configurable in Admin Scheduling (defaulting to Nov 1–2, Dec 24–25, and Jan 1–2).
 *  - The clinic accepts at most DAILY_LIMIT appointments per calendar day.
 */
class BookingRules
{
    public const LEAD_DAYS = 7;

    public const DAILY_LIMIT = 2;

    public const TIMEZONE = 'Asia/Manila';

    /** Default days of the week when the doctor does not hold clinic (Monday & Friday). */
    public const CLOSED_WEEKDAYS = [
        CarbonInterface::MONDAY,
        CarbonInterface::FRIDAY,
    ];

    /** Default recurring annual clinic closure dates (MM-DD => human-readable date). */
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

    public const DAY_NAMES = [
        CarbonInterface::SUNDAY => 'Sunday',
        CarbonInterface::MONDAY => 'Monday',
        CarbonInterface::TUESDAY => 'Tuesday',
        CarbonInterface::WEDNESDAY => 'Wednesday',
        CarbonInterface::THURSDAY => 'Thursday',
        CarbonInterface::FRIDAY => 'Friday',
        CarbonInterface::SATURDAY => 'Saturday',
    ];

    public const DAY_PLURALS = [
        CarbonInterface::SUNDAY => 'Sundays',
        CarbonInterface::MONDAY => 'Mondays',
        CarbonInterface::TUESDAY => 'Tuesdays',
        CarbonInterface::WEDNESDAY => 'Wednesdays',
        CarbonInterface::THURSDAY => 'Thursdays',
        CarbonInterface::FRIDAY => 'Fridays',
        CarbonInterface::SATURDAY => 'Saturdays',
    ];

    /** Statuses that occupy one of the daily appointment slots. */
    public const ACTIVE_STATUSES = ['requested', 'confirmed', 'arrived', 'in_progress'];

    public const CACHE_WEEKLY_KEY = 'clinic_schedule.weekly';

    public const CACHE_CLOSED_DATES_KEY = 'clinic_schedule.closed_dates';

    public static function today(): Carbon
    {
        return Carbon::now(self::TIMEZONE)->startOfDay();
    }

    public const CANCELLATION_REASON_MIN = 5;

    public static function clearCache(): void
    {
        if (self::hasCache()) {
            Cache::forget(self::CACHE_WEEKLY_KEY);
            Cache::forget(self::CACHE_CLOSED_DATES_KEY);
        }
    }

    protected static function hasCache(): bool
    {
        $app = Container::getInstance();

        return $app !== null && $app->bound('cache');
    }

    protected static function hasTable(string $table): bool
    {
        if (Appointment::getConnectionResolver() === null) {
            return false;
        }

        try {
            return Schema::hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<int, array{day_of_week:int,label:string,is_open:bool,slot_times:array<int, string>}>
     */
    public static function defaultWeeklySchedule(): array
    {
        $schedule = [];
        foreach (self::DAY_NAMES as $day => $label) {
            $isOpen = ! in_array($day, self::CLOSED_WEEKDAYS, true);
            $schedule[$day] = [
                'day_of_week' => $day,
                'label' => $label,
                'is_open' => $isOpen,
                'slot_times' => $isOpen ? self::ALLOWED_SLOT_TIMES : [],
            ];
        }

        return $schedule;
    }

    /**
     * @param  array<int, string>  $times
     * @return array<int, string>
     */
    public static function normalizeSlotTimes(array $times): array
    {
        $normalized = [];
        foreach ($times as $time) {
            $trimmed = trim((string) $time);
            if ($trimmed === '') {
                continue;
            }
            if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $trimmed, $m)) {
                $normalized[] = sprintf('%02d:%02d:%02d', (int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : 0);
            }
        }

        $normalized = array_values(array_unique($normalized));
        sort($normalized);

        return $normalized;
    }

    /**
     * Returns a 0..6 keyed weekly schedule for the given doctor (or clinic default).
     *
     * @return array<int, array{day_of_week:int,label:string,is_open:bool,slot_times:array<int, string>}>
     */
    public static function weeklyScheduleFor(?int $doctorId = null): array
    {
        if (! self::hasTable('doctor_weekly_schedules')) {
            return self::defaultWeeklySchedule();
        }

        $fetch = static fn () => DoctorWeeklySchedule::orderBy('day_of_week')
            ->get(['doctor_id', 'day_of_week', 'is_open', 'slot_times'])
            ->map(fn (DoctorWeeklySchedule $row) => [
                'doctor_id' => $row->doctor_id,
                'day_of_week' => (int) $row->day_of_week,
                'is_open' => (bool) $row->is_open,
                'slot_times' => self::normalizeSlotTimes((array) ($row->slot_times ?? [])),
            ])
            ->all();

        $allRows = self::hasCache()
            ? Cache::remember(self::CACHE_WEEKLY_KEY, 60, $fetch)
            : $fetch();

        if ($allRows === []) {
            return self::defaultWeeklySchedule();
        }

        $rows = [];
        if ($doctorId !== null) {
            $rows = array_values(array_filter($allRows, fn (array $r) => (int) $r['doctor_id'] === $doctorId));
        }

        if ($rows === []) {
            $firstDoctorId = $allRows[0]['doctor_id'];
            $rows = array_values(array_filter($allRows, fn (array $r) => $r['doctor_id'] === $firstDoctorId));
        }

        $schedule = self::defaultWeeklySchedule();
        foreach ($rows as $row) {
            $day = (int) $row['day_of_week'];
            if (! isset($schedule[$day])) {
                continue;
            }
            $isOpen = (bool) $row['is_open'];
            $times = $isOpen ? $row['slot_times'] : [];
            $schedule[$day] = [
                'day_of_week' => $day,
                'label' => self::DAY_NAMES[$day],
                'is_open' => $isOpen && $times !== [],
                'slot_times' => $times,
            ];
        }

        return $schedule;
    }

    /**
     * @return array{
     *   recurring:array<string, array{label:string,title:?string}>,
     *   one_time:array<string, array{label:string,title:?string}>
     * }
     */
    public static function closedDatesConfig(): array
    {
        if (! self::hasTable('clinic_closed_dates')) {
            $recurring = [];
            foreach (self::CLOSED_DATES as $mmdd => $label) {
                $recurring[$mmdd] = ['label' => $label, 'title' => null];
            }

            return ['recurring' => $recurring, 'one_time' => []];
        }

        $fetch = static function (): array {
            $recurring = [];
            $oneTime = [];

            foreach (ClinicClosedDate::orderBy('month_day')->orderBy('closed_date')->get() as $item) {
                if ($item->is_recurring && $item->month_day) {
                    $dt = Carbon::createFromFormat('!m-d', $item->month_day, self::TIMEZONE);
                    $recurring[$item->month_day] = [
                        'label' => $dt ? $dt->format('F j') : $item->month_day,
                        'title' => $item->title,
                    ];
                } elseif (! $item->is_recurring && $item->closed_date) {
                    $dateStr = $item->closed_date->toDateString();
                    $oneTime[$dateStr] = [
                        'label' => $item->closed_date->format('F j, Y'),
                        'title' => $item->title,
                    ];
                }
            }

            return ['recurring' => $recurring, 'one_time' => $oneTime];
        };

        return self::hasCache()
            ? Cache::remember(self::CACHE_CLOSED_DATES_KEY, 60, $fetch)
            : $fetch();
    }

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

    public static function earliest(?int $doctorId = null): Carbon
    {
        $date = self::leadCutoff();

        for ($i = 0; $i < 400; $i++) {
            if (! self::isClosedDate($date, $doctorId)) {
                return $date;
            }
            $date = $date->copy()->addDay();
        }

        return $date;
    }

    /**
     * @param  array<int, string>  $items
     */
    protected static function joinNaturalList(array $items): string
    {
        $count = count($items);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $items[0];
        }
        if ($count === 2) {
            return "{$items[0]} and {$items[1]}";
        }

        $last = array_pop($items);

        return implode(', ', $items) . ", and {$last}";
    }

    /**
     * Returns a human-readable closure reason when the clinic is closed or the doctor is not on duty, or null when open.
     */
    public static function closedDateReason(CarbonInterface|string $date, ?int $doctorId = null): ?string
    {
        $day = $date instanceof CarbonInterface
            ? $date->copy()->setTimezone(self::TIMEZONE)->startOfDay()
            : Carbon::parse($date, self::TIMEZONE)->startOfDay();

        $closedConfig = self::closedDatesConfig();
        $dateString = $day->toDateString();

        if (isset($closedConfig['one_time'][$dateString])) {
            $entry = $closedConfig['one_time'][$dateString];
            $titleSuffix = ! empty($entry['title']) ? " ({$entry['title']})" : '';

            return "The clinic is closed on {$entry['label']}{$titleSuffix}. Please choose another date.";
        }

        $monthDay = $day->format('m-d');
        if (isset($closedConfig['recurring'][$monthDay])) {
            $entry = $closedConfig['recurring'][$monthDay];
            $titleSuffix = ! empty($entry['title']) ? " ({$entry['title']})" : '';

            return "The clinic is closed on {$entry['label']}{$titleSuffix}. Please choose another date.";
        }

        $schedule = self::weeklyScheduleFor($doctorId);
        $daySchedule = $schedule[$day->dayOfWeek] ?? null;

        if (! $daySchedule || ! $daySchedule['is_open'] || empty($daySchedule['slot_times'])) {
            $closedPlurals = [];
            foreach ($schedule as $dow => $cfg) {
                if (! $cfg['is_open'] || empty($cfg['slot_times'])) {
                    $closedPlurals[] = self::DAY_PLURALS[$dow];
                }
            }

            if (count($closedPlurals) >= 7) {
                return 'The doctor currently has no open clinic days scheduled. Please check back later.';
            }

            return sprintf(
                'The doctor is not at the clinic on %s. Please choose another date.',
                self::joinNaturalList($closedPlurals),
            );
        }

        return null;
    }

    public static function isClosedDate(CarbonInterface|string $date, ?int $doctorId = null): bool
    {
        return self::closedDateReason($date, $doctorId) !== null;
    }

    /**
     * @return array<int, string>
     */
    public static function slotTimesForDate(CarbonInterface|string $date, ?int $doctorId = null): array
    {
        $day = $date instanceof CarbonInterface
            ? $date->copy()->setTimezone(self::TIMEZONE)->startOfDay()
            : Carbon::parse($date, self::TIMEZONE)->startOfDay();

        $schedule = self::weeklyScheduleFor($doctorId);
        $dayConfig = $schedule[$day->dayOfWeek] ?? null;

        if (! $dayConfig || ! $dayConfig['is_open']) {
            return [];
        }

        return $dayConfig['slot_times'];
    }

    public static function isAllowedSlotTime(CarbonInterface|string $dateTime, ?int $doctorId = null): bool
    {
        $dt = $dateTime instanceof CarbonInterface
            ? $dateTime
            : Carbon::parse($dateTime, self::TIMEZONE);

        return in_array($dt->format('H:i:s'), self::slotTimesForDate($dt, $doctorId), true);
    }

    /**
     * @return array<int, array{time:string,value:string,label:string}>
     */
    public static function slotDefinitions(): array
    {
        return self::formatSlotTimes(self::ALLOWED_SLOT_TIMES);
    }

    /**
     * @return array<int, array{time:string,value:string,label:string}>
     */
    public static function slotDefinitionsForDate(CarbonInterface|string $date, ?int $doctorId = null): array
    {
        return self::formatSlotTimes(self::slotTimesForDate($date, $doctorId));
    }

    /**
     * @param  array<int, string>  $times
     * @return array<int, array{time:string,value:string,label:string}>
     */
    protected static function formatSlotTimes(array $times): array
    {
        return collect($times)->map(function (string $time) {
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
    public static function unavailableReason(CarbonInterface|string $date, ?int $bookedCount = null, ?int $doctorId = null): ?string
    {
        $day = Carbon::parse($date, self::TIMEZONE)->startOfDay();
        $leadCutoff = self::leadCutoff();

        if ($day->lt(self::today())) {
            return 'This date has already passed.';
        }

        if ($day->lt($leadCutoff)) {
            $earliest = self::earliest($doctorId);

            return sprintf(
                'Appointments must be booked at least %d days in advance. The earliest available date is %s.',
                self::LEAD_DAYS,
                $earliest->format('l, F j'),
            );
        }

        if ($closedReason = self::closedDateReason($day, $doctorId)) {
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
     * Human-readable summary of the active schedule & closures for patient booking hints.
     *
     * @return array{closedWeekdaysText:string,closedDatesText:string,slotTimesSummary:string}
     */
    public static function scheduleSummary(?int $doctorId = null): array
    {
        $schedule = self::weeklyScheduleFor($doctorId);
        $closedPlurals = [];
        $allTimes = [];

        foreach ($schedule as $dow => $cfg) {
            if (! $cfg['is_open'] || empty($cfg['slot_times'])) {
                $closedPlurals[] = self::DAY_PLURALS[$dow];
            } else {
                foreach ($cfg['slot_times'] as $t) {
                    $allTimes[$t] = Carbon::createFromFormat('H:i:s', $t, self::TIMEZONE)->format('g:i A');
                }
            }
        }
        ksort($allTimes);

        $closedConfig = self::closedDatesConfig();
        $dateLabels = [];
        foreach ($closedConfig['recurring'] as $entry) {
            $dateLabels[] = $entry['label'];
        }
        foreach ($closedConfig['one_time'] as $dateStr => $entry) {
            if ($dateStr >= self::today()->toDateString()) {
                $dateLabels[] = $entry['label'];
            }
        }

        return [
            'closedWeekdaysText' => $closedPlurals !== []
                ? 'The doctor is not at the clinic on ' . self::joinNaturalList($closedPlurals) . '.'
                : 'The clinic accepts appointments every day of the week unless marked closed.',
            'closedDatesText' => $dateLabels !== []
                ? 'Closed dates: ' . self::joinNaturalList($dateLabels) . '.'
                : '',
            'slotTimesSummary' => $allTimes !== []
                ? 'Available times vary by day (' . self::joinNaturalList(array_values($allTimes)) . ') and update automatically when you pick a date.'
                : 'Available times update automatically when you pick a date.',
        ];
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
    public static function monthCalendar(?string $yearMonth = null, ?int $doctorId = null): array
    {
        $today = self::today();
        $leadCutoff = self::leadCutoff();
        $earliest = self::earliest($doctorId);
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
            $reason = self::unavailableReason($cursor, $count, $doctorId);

            $status = 'available';
            if ($cursor->lt($today)) {
                $status = 'past';
            } elseif ($cursor->lt($leadCutoff)) {
                $status = 'lead_time';
            } elseif (self::isClosedDate($cursor, $doctorId)) {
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
