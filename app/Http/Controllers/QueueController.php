<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicService;
use App\Models\Consultation;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class QueueController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', QueueTicket::class);

        Appointment::markExpiredAsNoShow();

        $today = now()->toDateString();

        // Today's tickets separated by status
        $waitingTickets = QueueTicket::with(['appointment', 'patient', 'clinicService'])
            ->whereDate('check_in_time', $today)
            ->where('status', QueueTicket::STATUS_WAITING)
            ->orderBy('check_in_time')
            ->get();

        $inConsultationTickets = QueueTicket::with(['appointment', 'patient', 'clinicService'])
            ->whereDate('check_in_time', $today)
            ->where('status', QueueTicket::STATUS_IN_CONSULTATION)
            ->orderBy('called_at', 'desc')
            ->get();

        $dispensingTickets = QueueTicket::with(['appointment', 'patient', 'clinicService'])
            ->whereDate('check_in_time', $today)
            ->where('status', QueueTicket::STATUS_DISPENSING)
            ->orderBy('updated_at', 'desc')
            ->get();

        $completedTickets = QueueTicket::with(['appointment', 'patient', 'clinicService'])
            ->whereDate('check_in_time', $today)
            ->whereIn('status', [QueueTicket::STATUS_COMPLETED, QueueTicket::STATUS_NO_SHOW])
            ->latest('completed_at')
            ->take(15)
            ->get();

        // Today's appointments available for check-in
        $todayAppointments = Appointment::with(['user', 'clinicService', 'queueTicket'])
            ->whereDate('starts_at', $today)
            ->whereNotIn('status', ['cancelled', 'rejected', 'no_show', 'completed'])
            ->orderBy('starts_at')
            ->get();

        $services = ClinicService::where('is_active', true)->orderBy('name')->get();
        $patients = User::where('role', User::ROLE_PATIENT)
            ->whereNotNull('email_verified_at')
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        return view('admin.queue', [
            'waitingTickets' => $waitingTickets,
            'inConsultationTickets' => $inConsultationTickets,
            'dispensingTickets' => $dispensingTickets,
            'completedTickets' => $completedTickets,
            'todayAppointments' => $todayAppointments,
            'services' => $services,
            'patients' => $patients,
        ]);
    }

    public function generateWalkIn(Request $request)
    {
        Gate::authorize('manage', QueueTicket::class);

        $validated = $request->validate([
            'patient_name' => ['required', 'string', 'max:150'],
            'patient_id' => ['nullable', 'exists:users,id'],
            'service_id' => ['nullable', 'exists:clinic_services,id'],
        ]);

        $ticket = $this->runWithUniqueTicket('W', fn (string $ticketNumber): QueueTicket => QueueTicket::create([
            'ticket_number' => $ticketNumber,
            'patient_id' => $validated['patient_id'] ?? null,
            'patient_name' => $validated['patient_name'],
            'service_id' => $validated['service_id'] ?? null,
            'status' => QueueTicket::STATUS_WAITING,
            'check_in_time' => now(),
        ]));

        AuditLog::record($request->user(), 'queue_ticket.walk_in_generated', $ticket);

        return back()->with('success', "Walk-in ticket {$ticket->ticket_number} created for {$ticket->patient_name}.");
    }

    public function markArrived(Request $request, Appointment $appointment)
    {
        Gate::authorize('checkIn', QueueTicket::class);

        $patientName = $appointment->user?->name ?? 'Patient';
        $ticket = $appointment->queueTicket;

        if (! $ticket) {
            $ticket = $this->runWithUniqueTicket('A', function (string $ticketNumber) use ($appointment, $patientName): QueueTicket {
                return QueueTicket::create([
                    'ticket_number' => $ticketNumber,
                    'appointment_id' => $appointment->id,
                    'patient_id' => $appointment->user_id,
                    'patient_name' => $patientName,
                    'service_id' => $appointment->service_id,
                    'status' => QueueTicket::STATUS_WAITING,
                    'check_in_time' => now(),
                ]);
            });
        }

        if (! in_array($appointment->status, ['in_progress', 'completed'], true)) {
            $appointment->update([
                'status' => 'arrived',
                'check_in_token' => $ticket->ticket_number,
            ]);
        }

        AuditLog::record($request->user(), 'appointment.marked_arrived', $appointment);

        return back()->with('success', "{$patientName} marked as Arrived and placed in the Waiting Room ({$ticket->ticket_number}).");
    }

    public function checkInAppointment(Request $request, Appointment $appointment)
    {
        Gate::authorize('checkIn', QueueTicket::class);

        $patientName = $appointment->user?->name ?? 'Patient';
        $startsConsultation = $request->user()->isOptometrist();
        $now = now();

        $ticket = $appointment->queueTicket;

        if (! $ticket) {
            $ticket = $this->runWithUniqueTicket('A', function (string $ticketNumber) use ($appointment, $patientName, $startsConsultation, $now): QueueTicket {
                return QueueTicket::create([
                    'ticket_number' => $ticketNumber,
                    'appointment_id' => $appointment->id,
                    'patient_id' => $appointment->user_id,
                    'patient_name' => $patientName,
                    'service_id' => $appointment->service_id,
                    'status' => $startsConsultation ? QueueTicket::STATUS_IN_CONSULTATION : QueueTicket::STATUS_WAITING,
                    'check_in_time' => $now,
                    'called_at' => $startsConsultation ? $now : null,
                ]);
            });
        } elseif ($startsConsultation && $ticket->status === QueueTicket::STATUS_WAITING) {
            $ticket->update([
                'status' => QueueTicket::STATUS_IN_CONSULTATION,
                'called_at' => $ticket->called_at ?? $now,
            ]);
        }

        if ($startsConsultation) {
            $appointment->update([
                'status' => 'in_progress',
                'checked_in_at' => $appointment->checked_in_at ?? $now,
                'check_in_token' => $ticket->ticket_number,
            ]);

            AuditLog::record($request->user(), 'appointment.checked_in', $appointment);

            $existingConsultation = Consultation::query()
                ->where(function ($query) use ($ticket): void {
                    $query->where('queue_ticket_id', $ticket->id);
                    if ($ticket->appointment_id) {
                        $query->orWhere('appointment_id', $ticket->appointment_id);
                    }
                })
                ->latest('id')
                ->first();

            if ($existingConsultation) {
                return redirect()
                    ->route('admin.consultations.show', $existingConsultation)
                    ->with('success', "Checked in {$patientName} ({$ticket->ticket_number}) — resumed consultation.");
            }

            return redirect()
                ->route('admin.consultations.index', array_filter([
                    'queue_ticket_id' => $ticket->id,
                    'patient_id' => $ticket->patient_id,
                    'appointment_id' => $ticket->appointment_id,
                ]))
                ->with('success', "Checked in {$patientName} ({$ticket->ticket_number}) — moved from Waiting Room to In Consultation.");
        }

        if (! in_array($appointment->status, ['in_progress', 'completed'], true)) {
            $appointment->update([
                'status' => 'arrived',
                'check_in_token' => $ticket->ticket_number,
            ]);
        }

        AuditLog::record($request->user(), 'appointment.marked_arrived', $appointment);

        return redirect()
            ->route('admin.queue')
            ->with('success', "{$patientName} branded as Arrived and added to Waiting Room ({$ticket->ticket_number}).");
    }

    /**
     * Allocate a globally unique sequential ticket number and execute ticket creation safely.
     */
    protected function runWithUniqueTicket(string $prefix, callable $callback): QueueTicket
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return DB::transaction(function () use ($prefix, $callback): QueueTicket {
                    return $callback($this->nextTicketNumber($prefix));
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 4) {
                    throw $exception;
                }
            }
        }

        throw new \RuntimeException('Unable to allocate a unique queue ticket number.');
    }

    protected function nextTicketNumber(string $prefix): string
    {
        $maxSeq = QueueTicket::where('ticket_number', 'LIKE', $prefix . '-%')
            ->pluck('ticket_number')
            ->map(function (string $ticketNumber) use ($prefix): int {
                if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/', $ticketNumber, $matches) === 1) {
                    return (int) $matches[1];
                }

                return 0;
            })
            ->max() ?? 0;

        $next = $maxSeq + 1;
        $candidate = sprintf('%s-%03d', $prefix, $next);

        while (QueueTicket::where('ticket_number', $candidate)->exists()) {
            $next++;
            $candidate = sprintf('%s-%03d', $prefix, $next);
        }

        return $candidate;
    }

    public function updateTicketStatus(Request $request, QueueTicket $ticket)
    {
        Gate::authorize('manage', QueueTicket::class);

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                QueueTicket::STATUS_WAITING,
                QueueTicket::STATUS_IN_CONSULTATION,
                QueueTicket::STATUS_DISPENSING,
                QueueTicket::STATUS_COMPLETED,
                QueueTicket::STATUS_NO_SHOW,
                QueueTicket::STATUS_CANCELLED,
            ])],
        ]);

        $updates = ['status' => $validated['status']];

        if ($validated['status'] === QueueTicket::STATUS_IN_CONSULTATION && ! $ticket->called_at) {
            $updates['called_at'] = now();
        }

        if (in_array($validated['status'], [QueueTicket::STATUS_COMPLETED, QueueTicket::STATUS_NO_SHOW], true)) {
            $updates['completed_at'] = now();
            if ($ticket->appointment_id) {
                $aptStatus = $validated['status'] === QueueTicket::STATUS_NO_SHOW ? 'no_show' : 'completed';
                $ticket->appointment?->update(['status' => $aptStatus]);
            }
        }

        $ticket->update($updates);
        AuditLog::record($request->user(), 'queue_ticket.status_updated:'.$validated['status'], $ticket);

        return back()->with('success', "Ticket {$ticket->ticket_number} moved to " . ucfirst(str_replace('_', ' ', $validated['status'])) . ".");
    }

    public function liveBoard()
    {
        Gate::authorize('viewAny', QueueTicket::class);

        $today = now()->toDateString();
        $inConsultation = QueueTicket::whereDate('check_in_time', $today)
            ->where('status', QueueTicket::STATUS_IN_CONSULTATION)
            ->orderBy('called_at', 'desc')
            ->get(['ticket_number', 'patient_name', 'called_at']);

        $waiting = QueueTicket::whereDate('check_in_time', $today)
            ->where('status', QueueTicket::STATUS_WAITING)
            ->orderBy('check_in_time')
            ->take(10)
            ->get(['ticket_number', 'patient_name', 'check_in_time']);

        $dispensing = QueueTicket::whereDate('check_in_time', $today)
            ->where('status', QueueTicket::STATUS_DISPENSING)
            ->orderBy('updated_at', 'desc')
            ->take(6)
            ->get(['ticket_number', 'patient_name']);

        return view('admin.live-queue', [
            'inConsultation' => $inConsultation,
            'waiting' => $waiting,
            'dispensing' => $dispensing,
        ]);
    }
}
