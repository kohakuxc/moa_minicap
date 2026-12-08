<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicService;
use App\Models\ClinicSetting;
use App\Models\Frame;
use App\Models\LabOrder;
use App\Models\Prescription;
use App\Models\RecallAlert;
use App\Models\User;
use App\Services\FollowUpService;
use App\Support\BookingRules;
use App\Support\IdentityNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PatientController extends Controller
{
    public function dashboard(Request $request)
    {
        $user = $request->user();
        if ($user->isStaff()) {
            return redirect($user->staffHomeRoute());
        }

        if (! $user->profile_completed_at) {
            return redirect()->route('profile.create');
        }

        Appointment::markExpiredAsNoShow();

        // Active Lab Orders for Eyewear Tracker
        $activeLabOrders = LabOrder::with(['frame', 'lensCatalog', 'prescription', 'invoices'])
            ->where('patient_id', $user->id)
            ->whereIn('status', [
                LabOrder::STATUS_ORDERED,
                LabOrder::STATUS_IN_EDGING_COATING,
                LabOrder::STATUS_QUALITY_CHECK,
                LabOrder::STATUS_READY_FOR_PICKUP,
            ])
            ->latest('created_at')
            ->get();

        $appointments = $user->appointments()->orderBy('starts_at')->get();
        $upcoming = $appointments->filter(
            fn ($a) => $a->starts_at >= now() && in_array($a->status, BookingRules::ACTIVE_STATUSES, true)
        );
        $pastAppointments = $appointments->filter(
            fn ($a) => $a->starts_at < now() || $a->status === 'completed'
        );

        $followUpRelations = RecallAlert::hasExtendedColumns()
            ? ['appointment', 'consultation', 'labOrder.frame']
            : [];

        $followUps = RecallAlert::with($followUpRelations)
            ->where('patient_id', $user->id)
            ->where('recall_type', RecallAlert::TYPE_FOLLOW_UP)
            ->whereIn('status', [
                RecallAlert::STATUS_PENDING,
                RecallAlert::STATUS_NOTIFIED,
                RecallAlert::STATUS_BOOKED,
            ])
            ->orderBy('due_date')
            ->get()
            ->filter(function (RecallAlert $alert): bool {
                if ($alert->status === RecallAlert::STATUS_BOOKED) {
                    if (RecallAlert::hasExtendedColumns() && $alert->appointment) {
                        return in_array($alert->appointment->status, BookingRules::ACTIVE_STATUSES, true)
                            && $alert->appointment->starts_at?->gte(now()->startOfDay());
                    }

                    return false;
                }

                return true;
            })
            ->values();

        return view('patient.dashboard', [
            'user' => $user,
            'upcomingCount' => $upcoming->count(),
            'prescriptionCount' => $user->prescriptions()->count(),
            'visitCount' => $pastAppointments->count(),
            'latestPastVisit' => $pastAppointments->sortByDesc('starts_at')->first(),
            'nextAppointment' => $upcoming->first(),
            'activeLabOrders' => $activeLabOrders,
            'followUps' => $followUps,
        ]);
    }

    public function createAppointment(Request $request)
    {
        $services = Cache::remember('clinic_services.active', 60, fn () => ClinicService::where('is_active', true)->orderBy('name')->get());
        $doctors = Cache::remember('doctors.active', 60, fn () => User::active()->whereIn('role', [User::ROLE_OPTOMETRIST, User::ROLE_DOCTOR])->orderBy('name')->get());

        return view('patient.appointments.create', [
            'user' => $request->user(),
            'services' => $services,
            'doctors' => $doctors,
            'consultationFee' => ClinicSetting::consultationFee(),
            'activeAppointment' => BookingRules::activeAppointmentFor($request->user()),
        ]);
    }

    public function eyewear(Request $request)
    {
        $query = Frame::where('is_active', true);

        if ($shape = $request->query('shape')) {
            $query->where('shape', $shape);
        }

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        if ($material = $request->query('material')) {
            $query->where('material', $material);
        }

        if ($gender = $request->query('gender')) {
            $query->where('gender', $gender);
        }

        if ($search = $request->query('q')) {
            $likeOperator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where(function ($q) use ($search, $likeOperator) {
                $q->where('brand', $likeOperator, "%{$search}%")
                  ->orWhere('model_name', $likeOperator, "%{$search}%")
                  ->orWhere('color', $likeOperator, "%{$search}%");
            });
        }

        $frames = $query->orderBy('stock_quantity', 'desc')->paginate(9)->withQueryString();

        return view('patient.eyewear', [
            'user' => $request->user(),
            'frames' => $frames,
            'filters' => $request->only(['shape', 'category', 'material', 'gender', 'q']),
        ]);
    }

    public function careServices(Request $request)
    {
        $services = Cache::remember('clinic_services.active', 60, fn () => ClinicService::where('is_active', true)->orderBy('name')->get());

        return view('patient.care-services', [
            'user' => $request->user(),
            'services' => $services,
            'consultationFee' => ClinicSetting::consultationFee(),
        ]);
    }

    public function upcomingAppointments(Request $request)
    {
        Appointment::markExpiredAsNoShow();

        return view('patient.appointments.upcoming', [
            'user' => $request->user(),
            'appointments' => $request->user()->appointments()
                ->where('starts_at', '>=', now())
                ->whereIn('status', BookingRules::ACTIVE_STATUSES)
                ->orderBy('starts_at')
                ->get(),
        ]);
    }

    public function prescriptions(Request $request)
    {
        return view('patient.prescriptions', [
            'user' => $request->user(),
            'prescriptions' => $request->user()->prescriptions()->latest('issued_at')->get(),
        ]);
    }

    public function printPrescription(Request $request, Prescription $prescription)
    {
        Gate::authorize('view', $prescription);

        // Record sensitive patient health view in audit log
        AuditLog::record($request->user(), 'prescription.viewed_or_printed', $prescription);

        // Also fetch counterpart eye if exists from same date/examination
        $counterpart = Prescription::where('user_id', $prescription->user_id)
            ->where('id', '!=', $prescription->id)
            ->where('issued_at', $prescription->issued_at)
            ->first();

        $odPrescription = $prescription->eye === 'OD' ? $prescription : $counterpart;
        $osPrescription = $prescription->eye === 'OS' ? $prescription : $counterpart;

        return view('patient.prescriptions.print', [
            'user' => $request->user(),
            'patient' => $prescription->user,
            'prescription' => $prescription,
            'odPrescription' => $odPrescription,
            'osPrescription' => $osPrescription,
        ]);
    }

    public function visitHistory(Request $request)
    {
        Appointment::markExpiredAsNoShow();

        $appointments = $request->user()->appointments()
            ->with(['clinicService', 'invoices.items'])
            ->where(function ($query) {
                $query->where('starts_at', '<', now())
                    ->orWhere('status', 'completed');
            })
            ->latest('starts_at')
            ->get();

        return view('patient.appointments.history', [
            'user' => $request->user(),
            'appointments' => $appointments,
        ]);
    }

    public function createProfile(Request $request)
    {
        if ($request->user()->profile_completed_at) {
            return redirect()->route('dashboard');
        }

        return view('profile.create', ['user' => $request->user(), 'editing' => false]);
    }

    public function profile(Request $request)
    {
        return view('profile.create', ['user' => $request->user(), 'editing' => true]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $wasCompleted = (bool) $user->profile_completed_at;

        $normalizedName = IdentityNormalizer::normalizeName($request->string('name')->toString());
        $normalizedEmail = IdentityNormalizer::normalizeEmail($request->string('email')->toString());
        $normalizedPhone = IdentityNormalizer::normalizePhone($request->string('phone')->toString());

        $request->merge([
            'name' => $normalizedName,
            'email' => $normalizedEmail,
            'phone' => $normalizedPhone,
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'phone' => ['nullable', 'string', 'min:7', 'max:30', Rule::unique('users', 'phone')->whereNotNull('phone')->ignore($user->id)],
            'address' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $canonicalEmail = IdentityNormalizer::canonicalEmail($validated['email']);
        $dob = date('Y-m-d', strtotime($validated['date_of_birth']));

        if (User::where('canonical_email', $canonicalEmail)->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'An account with this email address already exists.',
            ]);
        }

        $duplicateIdentity = User::query()
            ->where('id', '!=', $user->id)
            ->whereRaw('LOWER(name) = ?', [Str::lower($validated['name'])])
            ->where(function ($query) use ($dob, $validated): void {
                $query->whereDate('date_of_birth', $dob);
                if (! empty($validated['phone'])) {
                    $query->orWhere('phone', $validated['phone']);
                }
            })
            ->exists();

        if ($duplicateIdentity) {
            throw ValidationException::withMessages([
                'name' => 'Another patient account already matches this name and date of birth or mobile number. Please contact clinic support if you believe this is an error.',
            ]);
        }

        if ($validated['email'] !== $user->email) {
            $user->forceFill(['email' => $validated['email'], 'email_verified_at' => null]);
        }

        if (($validated['phone'] ?? null) !== $user->phone) {
            $user->forceFill(['phone_verified_at' => null]);
        }

        $profileData = [
            'name' => $validated['name'],
            'date_of_birth' => $dob,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'],
            'canonical_email' => $canonicalEmail,
        ];
        if (User::hasAddressColumn()) {
            $profileData['address'] = trim($validated['address']);
        }

        $user->fill($profileData)->forceFill(['profile_completed_at' => now()])->save();

        return redirect()
            ->route($wasCompleted ? 'patient.profile' : 'patient.appointments.create')
            ->with('success', $wasCompleted ? 'Profile saved.' : 'Profile saved! You can now schedule your appointment.');
    }

    public function cancelAppointment(Request $request, Appointment $appointment)
    {
        Gate::authorize('delete', $appointment);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:'.BookingRules::CANCELLATION_REASON_MIN, 'max:500'],
        ], [
            'reason.required' => 'Please tell us why you are cancelling this appointment.',
            'reason.min' => 'Please give a little more detail about why you are cancelling (at least '.BookingRules::CANCELLATION_REASON_MIN.' characters).',
        ]);

        if (! in_array($appointment->status, BookingRules::ACTIVE_STATUSES, true)) {
            return back()->withErrors(['reason' => 'Only active appointments can be cancelled.']);
        }

        $appointment->update([
            'status' => 'cancelled',
            'reason' => trim($validated['reason']),
        ]);

        RecallAlert::releaseBookedAppointment($appointment->id);
        AuditLog::record($request->user(), 'appointment.cancelled_by_patient', $appointment);

        return back()->with('success', 'Appointment cancelled.');
    }

    public function bookFollowUp(Request $request, RecallAlert $recallAlert, FollowUpService $followUpService)
    {
        $user = $request->user();
        if ($recallAlert->patient_id !== $user->id || $recallAlert->recall_type !== RecallAlert::TYPE_FOLLOW_UP) {
            abort(403);
        }

        $result = $followUpService->bookFollowUpAppointment(
            recallAlert: $recallAlert,
            targetDate: null,
            preferredTime: null,
            actor: $user,
            doctorId: null,
            notifyPatient: true,
            isAutoBooked: false,
        );

        if ($result['error']) {
            return back()->withErrors(['follow_up' => $result['error']]);
        }

        $scheduleLabel = $result['appointment']?->starts_at?->format('M j, Y · g:i A') ?? 'your due date';

        return back()->with('success', "Your 3-month follow-up appointment has been confirmed for {$scheduleLabel}. A confirmation email has been sent to {$user->email}.");
    }

    public function markNotificationRead(Request $request, string $notification)
    {
        $request->user()
            ->unreadNotifications()
            ->where('id', $notification)
            ->first()
            ?->markAsRead();

        if ($request->expectsJson()) {
            return response()->json([
                'unread_count' => $request->user()->unreadNotifications()->count(),
            ]);
        }

        return back();
    }

    public function markAllNotificationsRead(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
