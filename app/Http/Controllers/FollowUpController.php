<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\RecallAlert;
use App\Models\User;
use App\Services\FollowUpService;
use App\Support\BookingRules;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FollowUpController extends Controller
{
    public function index(Request $request)
    {
        $filter = trim((string) $request->query('filter', 'open'));
        $search = trim((string) $request->query('q', ''));
        $hasExtended = RecallAlert::hasExtendedColumns();

        $relations = ['patient'];
        if ($hasExtended) {
            $relations = ['patient', 'consultation', 'labOrder.frame', 'appointment'];
        }

        $query = RecallAlert::with($relations)
            ->where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
            ->orderBy('due_date', 'asc')
            ->orderBy('id', 'desc');

        match ($filter) {
            'due' => $query->whereIn('status', [RecallAlert::STATUS_PENDING, RecallAlert::STATUS_NOTIFIED])
                ->whereDate('due_date', '<=', BookingRules::today()->addDays(14)->toDateString()),
            'booked' => $query->where('status', RecallAlert::STATUS_BOOKED),
            'consultation' => $hasExtended ? $query->where('source', RecallAlert::SOURCE_CONSULTATION) : $query,
            'glasses' => $hasExtended ? $query->where('source', RecallAlert::SOURCE_GLASSES_DISPENSED) : $query,
            'dismissed' => $query->where('status', RecallAlert::STATUS_DISMISSED),
            'all' => null,
            default => $query->whereIn('status', [RecallAlert::STATUS_PENDING, RecallAlert::STATUS_NOTIFIED]),
        };

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($builder) use ($pattern, $hasExtended): void {
                $builder->whereRaw("LOWER(COALESCE(notes, '')) LIKE ?", [$pattern])
                    ->orWhereHas('patient', function ($patientQuery) use ($pattern): void {
                        $patientQuery->whereRaw('LOWER(name) LIKE ?', [$pattern])
                            ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$pattern])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
                    });
                if ($hasExtended) {
                    $builder->orWhereRaw("LOWER(COALESCE(service_name, '')) LIKE ?", [$pattern]);
                }
            });
        }

        $followUps = $query->paginate(15)->withQueryString();

        $counts = [
            'open' => RecallAlert::where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
                ->whereIn('status', [RecallAlert::STATUS_PENDING, RecallAlert::STATUS_NOTIFIED])
                ->count(),
            'due' => RecallAlert::where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
                ->whereIn('status', [RecallAlert::STATUS_PENDING, RecallAlert::STATUS_NOTIFIED])
                ->whereDate('due_date', '<=', BookingRules::today()->addDays(14)->toDateString())
                ->count(),
            'booked' => RecallAlert::where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
                ->where('status', RecallAlert::STATUS_BOOKED)
                ->count(),
            'glasses' => $hasExtended
                ? RecallAlert::where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
                    ->where('source', RecallAlert::SOURCE_GLASSES_DISPENSED)
                    ->count()
                : 0,
        ];

        $patients = User::active()
            ->where('role', User::ROLE_PATIENT)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone']);

        return view('admin.follow-ups', [
            'followUps' => $followUps,
            'counts' => $counts,
            'filter' => $filter,
            'search' => $search,
            'patients' => $patients,
            'defaultDueDate' => BookingRules::today()->addMonthsNoOverflow(FollowUpService::DEFAULT_INTERVAL_MONTHS)->toDateString(),
            'slotOptions' => BookingRules::slotDefinitions(),
            'minBookingDate' => BookingRules::earliest()->toDateString(),
        ]);
    }

    public function store(Request $request, FollowUpService $followUpService)
    {
        $validated = $request->validate([
            'patient_id' => [
                'required',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', User::ROLE_PATIENT)),
            ],
            'due_date' => ['required', 'date', 'after_or_equal:today'],
            'service_name' => ['nullable', 'string', 'max:120'],
            'interval_months' => ['nullable', 'integer', 'between:1,24'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'auto_book' => ['nullable', 'boolean'],
        ]);

        $payload = [
            'patient_id' => $validated['patient_id'],
            'recall_type' => RecallAlert::TYPE_FOLLOW_UP,
            'due_date' => $validated['due_date'],
            'status' => RecallAlert::STATUS_PENDING,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: 'Manual 3-month optometric & eyewear follow-up scheduled by clinic staff.',
        ];

        if (RecallAlert::hasExtendedColumns()) {
            $payload['source'] = RecallAlert::SOURCE_MANUAL;
            $payload['service_name'] = trim((string) ($validated['service_name'] ?? '')) ?: FollowUpService::DEFAULT_SERVICE_NAME;
            $payload['interval_months'] = (int) ($validated['interval_months'] ?? FollowUpService::DEFAULT_INTERVAL_MONTHS);
        }

        $alert = RecallAlert::create($payload);
        AuditLog::record($request->user(), 'followup.created_manual', $alert);

        $extraNote = '';
        if ($request->boolean('auto_book')) {
            $result = $followUpService->bookFollowUpAppointment(
                recallAlert: $alert,
                targetDate: Carbon::parse($validated['due_date'], BookingRules::TIMEZONE),
                preferredTime: null,
                actor: $request->user(),
                doctorId: null,
                notifyPatient: true,
                isAutoBooked: true,
            );

            if ($result['error']) {
                return back()->with('success', 'Follow-up recall created, though appointment could not be auto-booked yet: ' . $result['error']);
            }

            $extraNote = $result['note'];
        }

        return back()->with('success', 'Follow-up recall created.' . $extraNote);
    }

    public function update(Request $request, RecallAlert $recallAlert)
    {
        if ($recallAlert->recall_type !== RecallAlert::TYPE_FOLLOW_UP) {
            abort(404);
        }

        $validated = $request->validate([
            'due_date' => ['sometimes', 'required', 'date'],
            'service_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'required', Rule::in([
                RecallAlert::STATUS_PENDING,
                RecallAlert::STATUS_NOTIFIED,
                RecallAlert::STATUS_DISMISSED,
            ])],
        ]);

        $updates = array_filter([
            'due_date' => $validated['due_date'] ?? null,
            'notes' => array_key_exists('notes', $validated) ? trim((string) $validated['notes']) : null,
            'status' => $validated['status'] ?? null,
        ], fn ($val) => $val !== null);

        if (RecallAlert::hasExtendedColumns() && array_key_exists('service_name', $validated) && filled($validated['service_name'])) {
            $updates['service_name'] = trim((string) $validated['service_name']);
        }

        $recallAlert->update($updates);
        AuditLog::record($request->user(), 'followup.updated', $recallAlert);

        return back()->with('success', 'Follow-up details updated.');
    }

    public function schedule(Request $request, RecallAlert $recallAlert, FollowUpService $followUpService)
    {
        if ($recallAlert->recall_type !== RecallAlert::TYPE_FOLLOW_UP) {
            abort(404);
        }

        $validated = $request->validate([
            'mode' => ['required', Rule::in(['auto', 'custom'])],
            'appointment_date' => ['nullable', 'required_if:mode,custom', 'date'],
            'appointment_time' => ['nullable', 'required_if:mode,custom', 'string', 'max:20'],
        ]);

        $targetDate = ! empty($validated['appointment_date'])
            ? Carbon::parse($validated['appointment_date'], BookingRules::TIMEZONE)
            : null;
        $preferredTime = $validated['mode'] === 'custom'
            ? ($validated['appointment_time'] ?? null)
            : null;

        $result = $followUpService->bookFollowUpAppointment(
            recallAlert: $recallAlert,
            targetDate: $targetDate,
            preferredTime: $preferredTime,
            actor: $request->user(),
            doctorId: null,
            notifyPatient: true,
            isAutoBooked: $validated['mode'] === 'auto',
        );

        if ($result['error']) {
            return back()->withInput()->withErrors(['follow_up' => $result['error']]);
        }

        return back()->with('success', 'Follow-up appointment confirmed!' . $result['note']);
    }

    public function remind(Request $request, RecallAlert $recallAlert, FollowUpService $followUpService)
    {
        if ($recallAlert->recall_type !== RecallAlert::TYPE_FOLLOW_UP) {
            abort(404);
        }

        $note = $followUpService->sendReminder($recallAlert, $request->user());
        $patientName = $recallAlert->patient?->name ?? 'Patient';

        return back()->with('success', "Follow-up reminder dispatched to {$patientName}.{$note}");
    }
}
