<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Support\BookingRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AdminAppointmentController extends Controller
{
    public function index(Request $request)
    {
        return $this->renderAppointments($request, 'all');
    }

    public function requests(Request $request)
    {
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
            ->orderByRaw("CASE WHEN status = 'requested' THEN 0 ELSE 1 END")
            ->latest('starts_at');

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

    public function update(Request $request, Appointment $appointment)
    {
        Gate::authorize('update', $appointment);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['requested', 'confirmed', 'in_progress', 'completed', 'rejected', 'cancelled', 'rescheduled', 'no_show'])],
            'starts_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if (in_array($validated['status'], ['rejected', 'cancelled', 'rescheduled'], true)
            && mb_strlen(trim((string) ($validated['reason'] ?? ''))) < BookingRules::CANCELLATION_REASON_MIN) {
            return back()->withErrors([
                'reason' => 'A reason (at least ' . BookingRules::CANCELLATION_REASON_MIN . ' characters) is required to cancel, reject or reschedule an appointment.',
            ]);
        }

        $appointment->update(array_filter([
            'status' => $validated['status'],
            'starts_at' => $validated['starts_at'] ?? null,
            'reason' => $validated['reason'] ?? null,
        ], fn ($value) => $value !== null));

        AuditLog::record($request->user(), 'appointment.status_updated:' . $validated['status'], $appointment);
        Cache::forget('admin.dashboard.kpis.' . now()->toDateString());

        return back()->with('success', 'Appointment updated successfully.');
    }
}
