<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\RecallAlert;
use App\Notifications\AppointmentStatusNotification;
use App\Services\SmsService;
use App\Support\BookingRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class AdminAppointmentController extends Controller
{
    public function index(Request $request)
    {
        Appointment::markExpiredAsNoShow();

        $acceptedStatuses = ['confirmed', 'rescheduled', 'arrived'];
        $statusFilter = trim((string) $request->query('status', ''));
        if (! in_array($statusFilter, $acceptedStatuses, true)) {
            $statusFilter = '';
        }

        $rangeFilter = trim((string) $request->query('range', 'all'));
        if (! in_array($rangeFilter, ['all', 'today', 'tomorrow', 'upcoming'], true)) {
            $rangeFilter = 'all';
        }

        $dateFilter = trim((string) $request->query('date', ''));
        $search = trim((string) $request->query('q', ''));

        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $tomorrowStart = now()->addDay()->startOfDay();
        $tomorrowEnd = now()->addDay()->endOfDay();

        $query = Appointment::with(['user', 'doctor', 'clinicService', 'digitalIntake', 'queueTicket'])
            ->whereIn('status', $acceptedStatuses)
            ->whereNotNull('starts_at')
            ->whereNull('checked_in_at')
            ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END', [$todayStart])
            ->orderBy('starts_at', 'asc');

        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        if ($dateFilter !== '') {
            $query->whereDate('starts_at', $dateFilter);
        } elseif ($rangeFilter === 'today') {
            $query->whereBetween('starts_at', [$todayStart, $todayEnd]);
        } elseif ($rangeFilter === 'tomorrow') {
            $query->whereBetween('starts_at', [$tomorrowStart, $tomorrowEnd]);
        } elseif ($rangeFilter === 'upcoming') {
            $query->where('starts_at', '>', $tomorrowEnd);
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($builder) use ($pattern): void {
                $builder->whereRaw('LOWER(service) LIKE ?', [$pattern])
                    ->orWhereHas('user', function ($userQuery) use ($pattern): void {
                        $userQuery->whereRaw('LOWER(name) LIKE ?', [$pattern])
                            ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$pattern])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
                    });
            });
        }

        $appointments = $query->paginate(20)->withQueryString();

        $collection = $appointments->getCollection();
        $arrivedItems = $collection->filter(fn (Appointment $apt) => $apt->status === 'arrived')->values();
        $unarrivedItems = $collection->reject(fn (Appointment $apt) => $apt->status === 'arrived')->values();

        $groups = collect([
            [
                'key' => 'arrived',
                'label' => 'Arrived · In Waiting Room',
                'meta' => 'Already in the clinic waiting room for doctor consultation',
                'items' => $arrivedItems,
            ],
            [
                'key' => 'today',
                'label' => 'Today',
                'meta' => $todayStart->format('l, M j, Y'),
                'items' => $unarrivedItems->filter(fn (Appointment $apt) => $apt->starts_at->between($todayStart, $todayEnd))->values(),
            ],
            [
                'key' => 'tomorrow',
                'label' => 'Tomorrow',
                'meta' => $tomorrowStart->format('l, M j, Y'),
                'items' => $unarrivedItems->filter(fn (Appointment $apt) => $apt->starts_at->between($tomorrowStart, $tomorrowEnd))->values(),
            ],
            [
                'key' => 'upcoming',
                'label' => 'Upcoming Scheduled',
                'meta' => 'Future confirmed visits',
                'items' => $unarrivedItems->filter(fn (Appointment $apt) => $apt->starts_at->gt($tomorrowEnd))->values(),
            ],
            [
                'key' => 'earlier',
                'label' => 'Earlier Scheduled',
                'meta' => 'Past dates awaiting resolution',
                'items' => $unarrivedItems->filter(fn (Appointment $apt) => $apt->starts_at->lt($todayStart))->values(),
            ],
        ])->filter(fn (array $group) => $group['items']->isNotEmpty())->values();

        $baseAwaiting = Appointment::whereIn('status', $acceptedStatuses)
            ->whereNotNull('starts_at')
            ->whereNull('checked_in_at');

        $counts = [
            'awaiting_total' => (clone $baseAwaiting)->count(),
            'arrived' => (clone $baseAwaiting)->where('status', 'arrived')->count(),
            'today' => (clone $baseAwaiting)->whereBetween('starts_at', [$todayStart, $todayEnd])->count(),
            'tomorrow' => (clone $baseAwaiting)->whereBetween('starts_at', [$tomorrowStart, $tomorrowEnd])->count(),
            'upcoming' => (clone $baseAwaiting)->where('starts_at', '>', $tomorrowEnd)->count(),
            'checked_in_today' => Appointment::whereDate('checked_in_at', $todayStart->toDateString())->count(),
            'requested' => Appointment::where('status', 'requested')->count(),
        ];

        return view('admin.awaiting-arrivals', [
            'appointments' => $appointments,
            'groups' => $groups,
            'counts' => $counts,
            'statusFilter' => $statusFilter,
            'rangeFilter' => $rangeFilter,
            'dateFilter' => $dateFilter,
            'search' => $search,
        ]);
    }

    public function requests(Request $request)
    {
        Appointment::markExpiredAsNoShow();

        return $this->renderAppointments($request, 'requests');
    }

    protected function renderAppointments(Request $request, string $mode)
    {
        $statusFilter = $mode === 'requests'
            ? 'requested'
            : trim((string) $request->query('status', ''));
        $dateFilter = trim((string) $request->query('date', ''));
        $search = trim((string) $request->query('q', ''));

        $query = Appointment::with(['user', 'doctor', 'clinicService', 'digitalIntake'])
            ->orderBy('starts_at', 'asc');

        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        if ($dateFilter !== '') {
            $query->whereDate('starts_at', $dateFilter);
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($builder) use ($pattern): void {
                $builder->whereRaw('LOWER(service) LIKE ?', [$pattern])
                    ->orWhereHas('user', function ($userQuery) use ($pattern): void {
                        $userQuery->whereRaw('LOWER(name) LIKE ?', [$pattern])
                            ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$pattern])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
                    });
            });
        }

        $appointments = $query->paginate(12)->withQueryString();

        $counts = [
            'requested' => Appointment::where('status', 'requested')->count(),
            'confirmed' => Appointment::where('status', 'confirmed')->count(),
            'awaiting' => Appointment::whereIn('status', ['confirmed', 'rescheduled', 'arrived'])
                ->whereNotNull('starts_at')
                ->whereNull('checked_in_at')
                ->count(),
            'today' => Appointment::whereDate('starts_at', now()->toDateString())->count(),
            'completed' => Appointment::where('status', 'completed')->count(),
            'cancelled' => Appointment::whereIn('status', ['cancelled', 'rejected', 'no_show'])->count(),
        ];

        return view('admin.appointments', [
            'appointments' => $appointments,
            'counts' => $counts,
            'mode' => $mode,
            'statusFilter' => $statusFilter,
            'dateFilter' => $dateFilter,
            'search' => $search,
        ]);
    }

    public function update(Request $request, Appointment $appointment, SmsService $smsService)
    {
        Gate::authorize('update', $appointment);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['requested', 'confirmed', 'arrived', 'in_progress', 'completed', 'rejected', 'cancelled', 'rescheduled', 'no_show'])],
            'starts_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $trimmedReason = isset($validated['reason']) ? trim($validated['reason']) : null;

        if (in_array($validated['status'], ['rejected', 'cancelled', 'rescheduled'], true)
            && mb_strlen((string) ($trimmedReason ?? '')) < BookingRules::CANCELLATION_REASON_MIN) {
            return back()->withInput()->withErrors([
                'reason' => 'A reason (at least ' . BookingRules::CANCELLATION_REASON_MIN . ' characters) is required to cancel, reject or reschedule an appointment.',
            ]);
        }

        $previousStatus = $appointment->status;

        $appointment->update(array_filter([
            'status' => $validated['status'],
            'starts_at' => $validated['starts_at'] ?? null,
            'reason' => $trimmedReason,
        ], fn ($value) => $value !== null));

        $appointment->refresh()->loadMissing('user');

        if (in_array($validated['status'], ['cancelled', 'rejected', 'no_show'], true)) {
            RecallAlert::releaseBookedAppointment($appointment->id);
        }

        if ($previousStatus !== $validated['status']
            && in_array($validated['status'], ['confirmed', 'cancelled', 'rejected'], true)) {
            $this->notifyPatientOfDecision($appointment, $validated['status'], $trimmedReason, $smsService);
        }

        AuditLog::record($request->user(), 'appointment.status_updated:' . $validated['status'], $appointment);
        Cache::forget('admin.dashboard.kpis.' . now()->toDateString());

        $patientName = $appointment->user?->name ?? 'Patient';
        $message = match (true) {
            $previousStatus === 'requested' && $validated['status'] === 'confirmed' =>
                "Appointment approved for {$patientName} and transferred to Awaiting Arrivals.",
            $previousStatus === 'requested' && in_array($validated['status'], ['cancelled', 'rejected'], true) =>
                "Appointment cancelled for {$patientName}. The patient has been notified.",
            default => 'Appointment updated successfully.',
        };

        return back()->with('success', $message);
    }

    protected function notifyPatientOfDecision(
        Appointment $appointment,
        string $newStatus,
        ?string $reason,
        SmsService $smsService
    ): void {
        $patient = $appointment->user;
        if (! $patient) {
            return;
        }

        $outcome = $newStatus === 'confirmed' ? 'confirmed' : 'cancelled';

        try {
            $patient->notify(new AppointmentStatusNotification($appointment, $outcome, $reason));
        } catch (Throwable $exception) {
            Log::warning('Failed to dispatch appointment status notification.', [
                'appointment_id' => $appointment->id,
                'user_id' => $patient->id,
                'outcome' => $outcome,
                'error' => $exception->getMessage(),
            ]);
        }

        if (filled($patient->phone)) {
            $schedule = $appointment->starts_at
                ? $appointment->starts_at->format('M j, Y g:i A')
                : 'your scheduled date';

            $smsBody = $outcome === 'confirmed'
                ? "M.O.A Optical Clinic: Your {$appointment->service} appointment on {$schedule} has been approved. Please arrive 10 mins early for check-in."
                : "M.O.A Optical Clinic: Your {$appointment->service} request for {$schedule} was cancelled." . (filled($reason) ? " Reason: {$reason}" : '');

            try {
                $smsService->send($patient->phone, $smsBody);
            } catch (Throwable $exception) {
                Log::warning('Failed to dispatch appointment SMS notification.', [
                    'appointment_id' => $appointment->id,
                    'user_id' => $patient->id,
                    'outcome' => $outcome,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
