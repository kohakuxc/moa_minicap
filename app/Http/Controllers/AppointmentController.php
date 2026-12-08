<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicService;
use App\Models\DigitalIntake;
use App\Models\DoctorAvailability;
use App\Models\DoctorLeaveBlock;
use App\Models\User;
use App\Support\BookingRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public function store(Request $request)
    {
        abort_unless($request->user()->profile_completed_at, 403, 'Complete your profile before booking an appointment.');

        $validated = $request->validate([
            'service' => ['nullable', 'string', 'max:100'],
            'service_id' => ['nullable', 'exists:clinic_services,id'],
            'doctor_id' => ['nullable', 'exists:users,id'],
            'starts_at' => ['required', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:2000'],
            // Digital Pre-Visit Intake fields
            'symptoms' => ['nullable', 'string', 'max:1000'],
            'medical_history' => ['nullable', 'string', 'max:1000'],
            'ocular_history' => ['nullable', 'string', 'max:1000'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'glasses_wear_duration' => ['nullable', 'string', Rule::in(array_keys(DigitalIntake::GLASSES_WEAR_DURATIONS))],
            // One-appointment policy: the patient agrees to cancel the previous booking.
            'replace_existing' => ['nullable', 'boolean'],
            'cancellation_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $doctor = ! empty($validated['doctor_id'])
            ? User::active()->find($validated['doctor_id'])
            : User::active()->whereIn('role', [User::ROLE_OPTOMETRIST, User::ROLE_DOCTOR])->orderBy('name')->first();

        $startsAt = now()->parse($validated['starts_at']);
        $reason = BookingRules::unavailableReason($startsAt->copy()->setTimezone(config('app.timezone'))->toDateString(), null, $doctor?->id);
        if ($reason) {
            throw ValidationException::withMessages(['starts_at' => $reason]);
        }
        if (! BookingRules::isAllowedSlotTime($startsAt, $doctor?->id)) {
            $daySlots = collect(BookingRules::slotDefinitionsForDate($startsAt, $doctor?->id))->pluck('label')->all();
            $slotMsg = $daySlots !== []
                ? 'Please choose one of the available consultation times for this date: ' . implode(', ', $daySlots) . '.'
                : 'No consultation times are available for the selected date.';

            throw ValidationException::withMessages([
                'starts_at' => $slotMsg,
            ]);
        }

        // One active appointment per account.
        Appointment::markExpiredAsNoShow();
        $existing = BookingRules::activeAppointmentFor($request->user());
        $cancelReason = trim((string) ($validated['cancellation_reason'] ?? ''));
        if ($existing) {
            if (! $request->boolean('replace_existing')) {
                $message = BookingRules::oneAppointmentPolicy();

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => $message,
                        'code' => 'existing_appointment',
                        'appointment' => [
                            'id' => $existing->id,
                            'service' => $existing->service,
                            'when' => $existing->starts_at->format('l, F j, Y \a\t g:i A'),
                        ],
                    ], 409);
                }

                return back()->withInput()->with('existing_appointment', true)->withErrors(['starts_at' => $message]);
            }

            if (mb_strlen($cancelReason) < BookingRules::CANCELLATION_REASON_MIN) {
                throw ValidationException::withMessages(['cancellation_reason' => 'Please tell us why you are cancelling your previous appointment (at least '.BookingRules::CANCELLATION_REASON_MIN.' characters).']);
            }
        }

        $clinicService = ! empty($validated['service_id'])
            ? ClinicService::find($validated['service_id'])
            : null;

        $serviceName = $clinicService ? $clinicService->name : ($validated['service'] ?? 'Pediatric, Strabismus & Vision Therapy');

        // Check if doctor has a leave block
        if ($doctor) {
            $onLeave = DoctorLeaveBlock::where('doctor_id', $doctor->id)
                ->where('starts_at', '<=', $startsAt)
                ->where('ends_at', '>=', $startsAt)
                ->exists();
            abort_if($onLeave, 422, 'The selected specialist is on approved leave at that time. Please pick another date or specialist.');
        }

        $appointment = DB::transaction(function () use ($request, $validated, $startsAt, $doctor, $clinicService, $serviceName, $existing, $cancelReason) {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['patient-appointment-'.$request->user()->id]);
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['booking-day-'.$startsAt->toDateString()]);
            }

            // Re-check inside the lock so a double-click cannot create two active appointments.
            $stillActive = BookingRules::activeAppointmentFor($request->user());
            if ($stillActive && ! $existing) {
                throw ValidationException::withMessages(['starts_at' => BookingRules::oneAppointmentPolicy()]);
            }

            if ($existing && $stillActive) {
                $stillActive->update(['status' => 'cancelled', 'reason' => $cancelReason]);
                AuditLog::record($request->user(), 'appointment.cancelled_by_patient_to_rebook', $stillActive);
            }

            // Re-check the daily cap inside the lock so two simultaneous requests cannot exceed it.
            if (BookingRules::bookedCount($startsAt) >= BookingRules::DAILY_LIMIT) {
                throw ValidationException::withMessages(['starts_at' => BookingRules::unavailableReason($startsAt->toDateString()) ?? 'This date is fully booked.']);
            }

            $conflict = Appointment::whereIn('status', BookingRules::ACTIVE_STATUSES)
                ->where(function ($q) use ($doctor) {
                    if ($doctor) {
                        $q->where('doctor_id', $doctor->id);
                    }
                })
                ->where('starts_at', $startsAt->toDateTimeString())
                ->lockForUpdate()
                ->exists();

            if ($conflict) {
                throw ValidationException::withMessages(['starts_at' => 'That time is already reserved. Please choose another time.']);
            }

            $apt = $request->user()->appointments()->create([
                'doctor_id' => $doctor?->id,
                'service_id' => $clinicService?->id,
                'service' => $serviceName,
                'specialist' => $doctor?->name,
                'starts_at' => $startsAt,
                'notes' => $validated['notes'] ?? null,
                'status' => 'requested',
            ]);

            // Create Digital Intake record if patient supplied symptoms/history
            if (
                ! empty($validated['symptoms'])
                || ! empty($validated['medical_history'])
                || ! empty($validated['ocular_history'])
                || ! empty($validated['allergies'])
                || ! empty($validated['glasses_wear_duration'])
            ) {
                DigitalIntake::create([
                    'appointment_id' => $apt->id,
                    'patient_id' => $request->user()->id,
                    'medical_history' => $validated['medical_history'] ?? null,
                    'symptoms' => $validated['symptoms'] ?? null,
                    'ocular_history' => $validated['ocular_history'] ?? null,
                    'allergies' => $validated['allergies'] ?? null,
                    'glasses_wear_duration' => $validated['glasses_wear_duration'] ?? null,
                    'submitted_at' => now(),
                ]);
            }

            AuditLog::record($request->user(), 'appointment.booked_with_intake', $apt);

            return $apt;
        });

        return $request->expectsJson()
            ? response()->json(['message' => 'Appointment request received. It is pending approval and you will be notified once the doctor accepts it.', 'id' => $appointment->id], 201)
            : redirect()->route('dashboard')->with('success', 'Appointment request submitted! Your appointment is currently pending approval — you will be notified as soon as the doctor accepts it.');
    }

    public function calendar(Request $request)
    {
        $validated = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'doctor_id' => ['nullable', 'exists:users,id'],
        ]);

        return response()->json(BookingRules::monthCalendar(
            $validated['month'] ?? null,
            ! empty($validated['doctor_id']) ? (int) $validated['doctor_id'] : null,
        ));
    }

    public function slots(Request $request)
    {
        $validated = $request->validate([
            'date' => ['required', 'date'],
            'doctor_id' => ['nullable', 'exists:users,id'],
        ]);

        $date = now()->parse($validated['date'])->toDateString();
        $doctorId = $validated['doctor_id'] ?? null;

        $doctor = $doctorId
            ? User::active()->find($doctorId)
            : User::active()->whereIn('role', [User::ROLE_OPTOMETRIST, User::ROLE_DOCTOR])->orderBy('name')->first();

        if ($reason = BookingRules::unavailableReason($date, null, $doctor?->id)) {
            return response()->json(['data' => [], 'reason' => $reason]);
        }

        $slots = collect(BookingRules::slotDefinitionsForDate($date, $doctor?->id))
            ->map(function (array $slotDef) use ($date) {
                $dt = now()->parse("{$date} {$slotDef['value']}");

                return [
                    'dt' => $dt,
                    'value' => $dt->toDateTimeString(),
                    'label' => $slotDef['label'],
                ];
            })
            ->filter(function (array $slot) use ($doctor, $doctorId) {
                $startsAt = $slot['dt'];

                $isBooked = Appointment::whereIn('status', BookingRules::ACTIVE_STATUSES)
                    ->where('starts_at', $startsAt->toDateTimeString())
                    ->when($doctorId && $doctor, fn ($q) => $q->where('doctor_id', $doctor->id))
                    ->exists();

                if ($isBooked) {
                    return false;
                }

                if ($doctor) {
                    $onLeave = DoctorLeaveBlock::where('doctor_id', $doctor->id)
                        ->where('starts_at', '<=', $startsAt)
                        ->where('ends_at', '>=', $startsAt)
                        ->exists();

                    if ($onLeave) {
                        return false;
                    }
                }

                return true;
            })
            ->map(fn (array $slot) => [
                'value' => $slot['value'],
                'label' => $slot['label'],
            ])
            ->values();

        return response()->json(['data' => $slots]);
    }
}
