<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicService;
use App\Models\DoctorAvailability;
use App\Models\DoctorLeaveBlock;
use App\Models\Frame;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\LabOrder;
use App\Models\Prescription;
use App\Models\QueueTicket;
use App\Models\User;
use App\Support\BookingRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function index(Request $request)
    {
        Appointment::markExpiredAsNoShow();

        $today = now()->toDateString();

        $lowStockFramesCount = Frame::where('is_active', true)
            ->whereColumn('stock_quantity', '<=', 'reorder_threshold')
            ->count();

        $lowStockItemsCount = InventoryItem::where('is_active', true)
            ->whereColumn('stock_quantity', '<=', 'reorder_threshold')
            ->count();

        $expiringBatchesCount = InventoryBatch::where('quantity_remaining', '>', 0)
            ->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<=', now()->addDays(60)->toDateString())
            ->count();

        // Cached KPIs (30 seconds)
        $kpis = Cache::remember('admin.dashboard.kpis.' . $today, 30, function () use ($today) {
            $todayAppointments = Appointment::whereDate('starts_at', $today)->count();
            $todayCompleted = Appointment::whereDate('starts_at', $today)
                ->where('status', 'completed')
                ->count();
            $pendingRequests = Appointment::where('status', 'requested')->count();

            $totalPast = Appointment::where('starts_at', '<', now())->count();
            $totalNoShows = Appointment::where('starts_at', '<', now())
                ->whereIn('status', ['cancelled', 'rejected', 'no_show'])
                ->count();
            $noShowRate = $totalPast > 0 ? round(($totalNoShows / $totalPast) * 100, 1) : 0.0;

            $pendingLabOrders = LabOrder::whereIn('status', [
                LabOrder::STATUS_ORDERED,
                LabOrder::STATUS_IN_EDGING_COATING,
                LabOrder::STATUS_QUALITY_CHECK,
            ])->count();

            $activeQueueCount = QueueTicket::whereDate('check_in_time', $today)
                ->whereIn('status', [QueueTicket::STATUS_WAITING, QueueTicket::STATUS_IN_CONSULTATION, QueueTicket::STATUS_DISPENSING])
                ->count();

            return [
                'today_appointments' => $todayAppointments,
                'today_completed' => $todayCompleted,
                'pending_requests' => $pendingRequests,
                'no_show_rate' => $noShowRate,
                'total_past' => $totalPast,
                'pending_lab_orders' => $pendingLabOrders,
                'active_queue_count' => $activeQueueCount,
            ];
        });

        $kpis['low_stock_count'] = $lowStockFramesCount + $lowStockItemsCount;
        $kpis['expiring_batches_count'] = $expiringBatchesCount;

        $isAdmin = $request->user()?->isAdmin() ?? false;

        $summaryCounts = [
            'patients' => User::where('role', User::ROLE_PATIENT)->count(),
            'prescriptions' => Prescription::count(),
            'audit_logs' => $isAdmin ? AuditLog::count() : 0,
        ];

        $upcomingToday = Appointment::with(['user', 'doctor', 'clinicService'])
            ->whereDate('starts_at', $today)
            ->whereIn('status', ['requested', 'confirmed', 'arrived', 'in_progress'])
            ->orderBy('starts_at')
            ->take(5)
            ->get();

        $recentAuditLogs = $isAdmin
            ? AuditLog::with('actor')->latest('created_at')->take(5)->get()
            : collect();

        return view('dashboard.admin', [
            'kpis' => $kpis,
            'summaryCounts' => $summaryCounts,
            'upcomingToday' => $upcomingToday,
            'recentAuditLogs' => $recentAuditLogs,
        ]);
    }

    public function updateAppointment(Request $request, Appointment $appointment)
    {
        Gate::authorize('update', $appointment);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['requested', 'confirmed', 'arrived', 'in_progress', 'completed', 'rejected', 'cancelled', 'rescheduled', 'no_show'])],
            'starts_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if (in_array($validated['status'], ['rejected', 'cancelled', 'rescheduled'], true)
            && mb_strlen(trim((string) ($validated['reason'] ?? ''))) < BookingRules::CANCELLATION_REASON_MIN) {
            return back()->withErrors(['reason' => 'A reason (at least '.BookingRules::CANCELLATION_REASON_MIN.' characters) is required to cancel, reject or reschedule an appointment.']);
        }

        $appointment->update(array_filter([
            'status' => $validated['status'],
            'starts_at' => $validated['starts_at'] ?? null,
            'reason' => $validated['reason'] ?? null,
        ], fn ($value) => $value !== null));

        AuditLog::record($request->user(), 'appointment.status_updated:'.$validated['status'], $appointment);

        return back()->with('success', 'Appointment updated successfully.');
    }

    public function storeAvailability(Request $request)
    {
        $validated = $request->validate([
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);

        $startsAt = now()->parse($validated['starts_at']);
        abort_if($startsAt->isWeekend(), 422, 'Doctor availability must be on a weekday.');
        if ($closedReason = BookingRules::closedDateReason($startsAt->toDateString())) {
            abort(422, $closedReason);
        }

        $slot = $request->user()->availabilities()->create($validated);
        AuditLog::record($request->user(), 'doctor.availability_added', $slot);

        return back()->with('success', 'Doctor availability published.');
    }

    public function storePrescription(Request $request, User $user)
    {
        Gate::authorize('create', Prescription::class);

        $validated = $request->validate([
            'eye' => ['required', 'in:OD,OS'],
            'rx_type' => ['nullable', 'string', 'in:spectacle,contact_lens'],
            'sphere' => ['nullable', 'numeric', 'between:-30,30'],
            'cylinder' => ['nullable', 'numeric', 'between:-30,0'],
            'axis' => ['nullable', 'integer', 'between:0,180'],
            'add' => ['nullable', 'numeric', 'between:0,10'],
            'pd' => ['nullable', 'numeric', 'between:20,100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'issued_at' => ['required', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
        ]);

        $validated['doctor_id'] = $request->user()->id;
        $validated['signature_token'] = hash('sha256', $user->id . $request->user()->id . now()->toIso8601String() . ($validated['sphere'] ?? '0'));
        $validated['is_verified'] = true;

        $prescription = $user->prescriptions()->create($validated);
        AuditLog::record($request->user(), 'prescription.created', $prescription);

        return back()->with('success', 'Prescription signed and recorded.');
    }
}
