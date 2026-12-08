<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicService;
use App\Models\Consultation;
use App\Models\LabOrder;
use App\Models\RecallAlert;
use App\Models\User;
use App\Notifications\FollowUpReminderNotification;
use App\Support\BookingRules;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FollowUpService
{
    public const DEFAULT_INTERVAL_MONTHS = 3;
    public const DEFAULT_SERVICE_NAME = '3-Month Eyewear & Vision Follow-Up';

    public function __construct(
        protected SmsService $smsService
    ) {}

    /**
     * Create or update a 3-month follow-up recall after a Consultation is completed.
     */
    public function scheduleFromConsultation(Consultation $consultation, ?User $actor = null): ?RecallAlert
    {
        if (! $consultation->patient_id || $consultation->status !== Consultation::STATUS_COMPLETED) {
            return null;
        }

        $baseDate = $consultation->consultation_date
            ? Carbon::parse($consultation->consultation_date, BookingRules::TIMEZONE)->startOfDay()
            : BookingRules::today();
        $dueDate = $baseDate->copy()->addMonthsNoOverflow(self::DEFAULT_INTERVAL_MONTHS)->toDateString();

        $hasExtended = RecallAlert::hasExtendedColumns();
        $reasonLabel = $consultation->reason_for_visit ?: 'Eye Consultation';

        if ($hasExtended) {
            $existing = RecallAlert::where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
                ->where('consultation_id', $consultation->id)
                ->latest('id')
                ->first();

            if ($existing) {
                if ($existing->status !== RecallAlert::STATUS_BOOKED && ! $existing->appointment_id) {
                    $existing->update([
                        'notes' => $existing->notes ?: "3-month post-consultation follow-up ({$reasonLabel}, {$consultation->record_number}).",
                    ]);
                }

                return $existing;
            }

            $alert = RecallAlert::create([
                'patient_id' => $consultation->patient_id,
                'consultation_id' => $consultation->id,
                'recall_type' => RecallAlert::TYPE_FOLLOW_UP,
                'source' => RecallAlert::SOURCE_CONSULTATION,
                'service_name' => self::DEFAULT_SERVICE_NAME,
                'interval_months' => self::DEFAULT_INTERVAL_MONTHS,
                'due_date' => $dueDate,
                'status' => RecallAlert::STATUS_PENDING,
                'notes' => "3-month post-consultation follow-up ({$reasonLabel}, {$consultation->record_number}).",
            ]);
        } else {
            $alert = RecallAlert::create([
                'patient_id' => $consultation->patient_id,
                'recall_type' => RecallAlert::TYPE_FOLLOW_UP,
                'due_date' => $dueDate,
                'status' => RecallAlert::STATUS_PENDING,
                'notes' => "3-month post-consultation follow-up ({$reasonLabel}, {$consultation->record_number}).",
            ]);
        }

        AuditLog::record($actor, 'followup.created_from_consultation', $alert);

        return $alert;
    }

    /**
     * Create/update a 3-month follow-up when glasses are dispensed and automatically
     * book a confirmed appointment ~3 months ahead so the patient returns for eyewear check.
     *
     * @return array{recall_alert:?RecallAlert,appointment:?Appointment,already_had_active:bool,note:string}
     */
    public function scheduleFromGlassesDispensed(LabOrder $labOrder, ?User $actor = null): array
    {
        $labOrder->loadMissing(['patient', 'frame', 'lensCatalog', 'prescription.examination.consultation']);
        $patient = $labOrder->patient;

        if (! $patient) {
            return ['recall_alert' => null, 'appointment' => null, 'already_had_active' => false, 'note' => ''];
        }

        $dueDate = BookingRules::today()->addMonthsNoOverflow(self::DEFAULT_INTERVAL_MONTHS)->toDateString();
        $frameText = $labOrder->frame ? "{$labOrder->frame->brand} {$labOrder->frame->model_name}" : 'prescribed eyewear';
        $notes = "3-month eyewear wearing & prescription adaptation check after dispensing Order #{$labOrder->order_number} ({$frameText}).";
        $consultationId = $labOrder->prescription?->examination?->consultation?->id;

        $hasExtended = RecallAlert::hasExtendedColumns();

        if ($hasExtended) {
            $existingForOrder = RecallAlert::where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
                ->where('lab_order_id', $labOrder->id)
                ->latest('id')
                ->first();

            if ($existingForOrder && $existingForOrder->status === RecallAlert::STATUS_BOOKED && $existingForOrder->appointment) {
                return [
                    'recall_alert' => $existingForOrder,
                    'appointment' => $existingForOrder->appointment,
                    'already_had_active' => false,
                    'note' => ' 3-month follow-up already scheduled for ' . $existingForOrder->appointment->starts_at?->format('M j, Y · g:i A') . '.',
                ];
            }

            // Upgrade recent open consultation follow-up for this patient rather than leaving duplicates
            $openRecall = $existingForOrder ?: RecallAlert::where('patient_id', $patient->id)
                ->where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
                ->whereIn('status', [RecallAlert::STATUS_PENDING, RecallAlert::STATUS_NOTIFIED])
                ->whereNull('appointment_id')
                ->latest('id')
                ->first();

            if ($openRecall) {
                $openRecall->update([
                    'lab_order_id' => $labOrder->id,
                    'consultation_id' => $openRecall->consultation_id ?: $consultationId,
                    'source' => RecallAlert::SOURCE_GLASSES_DISPENSED,
                    'service_name' => self::DEFAULT_SERVICE_NAME,
                    'interval_months' => self::DEFAULT_INTERVAL_MONTHS,
                    'due_date' => $dueDate,
                    'notes' => $notes,
                ]);
                $recallAlert = $openRecall->fresh();
            } else {
                $recallAlert = RecallAlert::create([
                    'patient_id' => $patient->id,
                    'consultation_id' => $consultationId,
                    'lab_order_id' => $labOrder->id,
                    'recall_type' => RecallAlert::TYPE_FOLLOW_UP,
                    'source' => RecallAlert::SOURCE_GLASSES_DISPENSED,
                    'service_name' => self::DEFAULT_SERVICE_NAME,
                    'interval_months' => self::DEFAULT_INTERVAL_MONTHS,
                    'due_date' => $dueDate,
                    'status' => RecallAlert::STATUS_PENDING,
                    'notes' => $notes,
                ]);
            }
        } else {
            $recallAlert = RecallAlert::create([
                'patient_id' => $patient->id,
                'recall_type' => RecallAlert::TYPE_FOLLOW_UP,
                'due_date' => $dueDate,
                'status' => RecallAlert::STATUS_PENDING,
                'notes' => $notes,
            ]);
        }

        $doctorId = $labOrder->prescription?->doctor_id
            ?: $labOrder->optician_id;

        $booking = $this->bookFollowUpAppointment(
            recallAlert: $recallAlert,
            targetDate: Carbon::parse($dueDate, BookingRules::TIMEZONE),
            preferredTime: null,
            actor: $actor,
            doctorId: $doctorId,
            notifyPatient: true,
            isAutoBooked: true,
        );

        return [
            'recall_alert' => $recallAlert->fresh(),
            'appointment' => $booking['appointment'],
            'already_had_active' => $booking['already_had_active'],
            'note' => $booking['note'],
        ];
    }

    /**
     * Find an open clinic date/slot and create a confirmed follow-up appointment.
     *
     * @return array{appointment:?Appointment,already_had_active:bool,error:?string,note:string}
     */
    public function bookFollowUpAppointment(
        RecallAlert $recallAlert,
        ?CarbonInterface $targetDate = null,
        ?string $preferredTime = null,
        ?User $actor = null,
        ?int $doctorId = null,
        bool $notifyPatient = true,
        bool $isAutoBooked = false,
    ): array {
        $recallAlert->loadMissing(['patient', 'consultation', 'labOrder', 'appointment']);
        $patient = $recallAlert->patient;

        if (! $patient) {
            return ['appointment' => null, 'already_had_active' => false, 'error' => 'Patient record not found.', 'note' => ''];
        }

        if (RecallAlert::hasExtendedColumns() && $recallAlert->appointment && in_array($recallAlert->appointment->status, BookingRules::ACTIVE_STATUSES, true)) {
            return [
                'appointment' => $recallAlert->appointment,
                'already_had_active' => true,
                'error' => null,
                'note' => ' Follow-up visit already scheduled for ' . $recallAlert->appointment->starts_at?->format('M j, Y · g:i A') . '.',
            ];
        }

        $activeAppt = BookingRules::activeAppointmentFor($patient);
        if ($activeAppt) {
            return [
                'appointment' => $activeAppt,
                'already_had_active' => true,
                'error' => 'Patient already has an active upcoming appointment on ' . $activeAppt->starts_at?->format('M j, Y · g:i A') . '. Keep this follow-up reminder queued until that visit completes.',
                'note' => ' Patient already has an active visit on ' . $activeAppt->starts_at?->format('M j, Y · g:i A') . ', so the 3-month follow-up reminder remains queued.',
            ];
        }

        $doctor = $this->resolveDoctor($doctorId, $recallAlert);
        $resolvedDoctorId = $doctor?->id;

        if ($targetDate !== null && $preferredTime !== null) {
            $chosenDay = Carbon::parse($targetDate->toDateString(), BookingRules::TIMEZONE)->startOfDay();
            $normalizedTime = BookingRules::normalizeSlotTimes([$preferredTime])[0] ?? null;

            if (! $normalizedTime) {
                return ['appointment' => null, 'already_had_active' => false, 'error' => 'Invalid clinic slot time selected.', 'note' => ''];
            }

            $reason = BookingRules::unavailableReason($chosenDay, null, $resolvedDoctorId);
            if ($reason !== null) {
                return ['appointment' => null, 'already_had_active' => false, 'error' => $reason, 'note' => ''];
            }

            $allowedTimes = BookingRules::slotTimesForDate($chosenDay, $resolvedDoctorId);
            if (! in_array($normalizedTime, $allowedTimes, true)) {
                return ['appointment' => null, 'already_had_active' => false, 'error' => 'The selected time slot is not offered on that clinic day.', 'note' => ''];
            }

            $slotDateTime = Carbon::parse($chosenDay->toDateString() . ' ' . $normalizedTime, BookingRules::TIMEZONE);
            $slotTaken = Appointment::whereIn('status', BookingRules::ACTIVE_STATUSES)
                ->where('starts_at', $slotDateTime->toDateTimeString())
                ->exists();

            if ($slotTaken) {
                return ['appointment' => null, 'already_had_active' => false, 'error' => 'That time slot is already reserved. Please pick another slot.', 'note' => ''];
            }
        } else {
            $startFrom = $targetDate
                ? Carbon::parse($targetDate->toDateString(), BookingRules::TIMEZONE)->startOfDay()
                : ($recallAlert->due_date
                    ? Carbon::parse($recallAlert->due_date->toDateString(), BookingRules::TIMEZONE)->startOfDay()
                    : BookingRules::today()->addMonthsNoOverflow(self::DEFAULT_INTERVAL_MONTHS));

            $earliest = BookingRules::earliest($resolvedDoctorId);
            if ($startFrom->lt($earliest)) {
                $startFrom = $earliest->copy();
            }

            $slotDateTime = $this->findFirstAvailableSlot($startFrom, $resolvedDoctorId);
            if (! $slotDateTime) {
                return [
                    'appointment' => null,
                    'already_had_active' => false,
                    'error' => 'No open clinic time slot was found within the next 90 days after the due date.',
                    'note' => ' Could not auto-book an open slot within 90 days; saved as pending follow-up.',
                ];
            }
        }

        $clinicService = ClinicService::where('is_active', true)
            ->orderByRaw("CASE WHEN LOWER(name) LIKE '%comprehensive%' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->first();

        $serviceTitle = $recallAlert->service_name ?: self::DEFAULT_SERVICE_NAME;

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $resolvedDoctorId,
            'service_id' => $clinicService?->id,
            'service' => $serviceTitle,
            'specialist' => $doctor ? 'Dr./Opt. ' . $doctor->name : 'Clinic Optometrist',
            'exam_room' => 'Room 1 · Main Refraction Suite',
            'starts_at' => $slotDateTime,
            'duration_minutes' => 30,
            'status' => 'confirmed',
            'check_in_token' => strtoupper(Str::random(8)),
            'notes' => $recallAlert->notes ?: 'Scheduled 3-month vision & eyewear follow-up.',
        ]);

        $updatePayload = [
            'due_date' => $slotDateTime->toDateString(),
            'status' => RecallAlert::STATUS_BOOKED,
        ];
        if (RecallAlert::hasExtendedColumns()) {
            $updatePayload['appointment_id'] = $appointment->id;
        }
        if ($notifyPatient) {
            $updatePayload['last_notified_at'] = now();
        }
        $recallAlert->update($updatePayload);

        Cache::forget('admin.dashboard.kpis.' . now()->toDateString());
        AuditLog::record($actor, $isAutoBooked ? 'followup.auto_booked' : 'followup.booked', $appointment);

        $emailStatusNote = '';
        if ($notifyPatient) {
            $emailStatusNote = $this->dispatchNotifications($recallAlert->fresh(), $appointment, $isAutoBooked);
        }

        return [
            'appointment' => $appointment,
            'already_had_active' => false,
            'error' => null,
            'note' => ' 3-month follow-up automatically scheduled for ' . $appointment->starts_at->format('M j, Y · g:i A') . '.' . $emailStatusNote,
        ];
    }

    /**
     * Dispatch email, portal database alert, and SMS reminder for a follow-up.
     */
    public function sendReminder(RecallAlert $recallAlert, ?User $actor = null): string
    {
        $recallAlert->loadMissing(['patient', 'appointment']);
        $note = $this->dispatchNotifications(
            $recallAlert,
            $recallAlert->appointment,
            $recallAlert->status === RecallAlert::STATUS_BOOKED
        );

        $nextStatus = $recallAlert->status === RecallAlert::STATUS_PENDING
            ? RecallAlert::STATUS_NOTIFIED
            : $recallAlert->status;

        $recallAlert->update([
            'status' => $nextStatus,
            'last_notified_at' => now(),
        ]);

        AuditLog::record($actor, 'followup.reminder_sent', $recallAlert);

        return $note;
    }

    protected function dispatchNotifications(RecallAlert $recallAlert, ?Appointment $appointment, bool $isAutoBooked): string
    {
        $patient = $recallAlert->patient;
        if (! $patient) {
            return '';
        }

        $note = '';
        try {
            $patient->notify(new FollowUpReminderNotification($recallAlert, $appointment, $isAutoBooked));
            $note = ' Patient notified via email & portal alert.';
        } catch (\Throwable $e) {
            Log::warning('Failed sending 3-month follow-up notification.', [
                'recall_alert_id' => $recallAlert->id,
                'error' => $e->getMessage(),
            ]);
            $note = ' Follow-up saved, though email delivery failed (' . $e->getMessage() . ').';
        }

        if (filled($patient->phone)) {
            $smsText = $appointment?->starts_at
                ? "M.O.A Optical Clinic: Your 3-month eyewear follow-up is scheduled for {$appointment->starts_at->format('M j, Y g:i A')}. See you then!"
                : "M.O.A Optical Clinic: Reminder — your 3-month eyewear & vision follow-up is due on " . ($recallAlert->due_date?->format('M j, Y') ?? 'soon') . '. Visit your portal to confirm a slot.';
            try {
                $this->smsService->send($patient->phone, $smsText);
            } catch (\Throwable $e) {
                Log::warning('Failed sending 3-month follow-up SMS.', [
                    'recall_alert_id' => $recallAlert->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $note;
    }

    protected function resolveDoctor(?int $preferredDoctorId, RecallAlert $recallAlert): ?User
    {
        $candidateId = $preferredDoctorId ?: $recallAlert->consultation?->optometrist_id;
        if ($candidateId) {
            $candidate = User::active()->find($candidateId);
            if ($candidate && $candidate->isOptometrist()) {
                return $candidate;
            }
        }

        return User::active()
            ->whereIn('role', [User::ROLE_OPTOMETRIST, User::ROLE_DOCTOR])
            ->orderBy('id')
            ->first();
    }

    protected function findFirstAvailableSlot(CarbonInterface $startFrom, ?int $doctorId): ?Carbon
    {
        $cursor = Carbon::parse($startFrom->toDateString(), BookingRules::TIMEZONE)->startOfDay();

        for ($offset = 0; $offset < 90; $offset++) {
            $day = $cursor->copy()->addDays($offset);
            if (BookingRules::unavailableReason($day, null, $doctorId) !== null) {
                continue;
            }

            $slotTimes = BookingRules::slotTimesForDate($day, $doctorId);
            if ($slotTimes === []) {
                continue;
            }

            $takenTimes = Appointment::whereIn('status', BookingRules::ACTIVE_STATUSES)
                ->whereDate('starts_at', $day->toDateString())
                ->get(['starts_at'])
                ->map(fn (Appointment $a) => Carbon::parse($a->starts_at, BookingRules::TIMEZONE)->format('H:i:s'))
                ->all();

            foreach ($slotTimes as $time) {
                if (! in_array($time, $takenTimes, true)) {
                    return Carbon::parse($day->toDateString() . ' ' . $time, BookingRules::TIMEZONE);
                }
            }
        }

        return null;
    }
}
