<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClinicClosedDate;
use App\Models\ClinicService;
use App\Models\ClinicSetting;
use App\Models\DoctorAvailability;
use App\Models\DoctorLeaveBlock;
use App\Models\DoctorWeeklySchedule;
use App\Models\User;
use App\Support\BookingRules;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SchedulingController extends Controller
{
    public function index(Request $request)
    {
        $doctors = User::active()->whereIn('role', [User::ROLE_OPTOMETRIST, User::ROLE_DOCTOR])->orderBy('name')->get();
        $selectedDoctorId = $request->query('doctor_id');
        $selectedDoctor = $selectedDoctorId
            ? $doctors->firstWhere('id', (int) $selectedDoctorId)
            : $doctors->first();

        $availabilities = DoctorAvailability::with('doctor')
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->get();
        $leaveBlocks = DoctorLeaveBlock::with('doctor')
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->get();
        $services = ClinicService::orderBy('category')->orderBy('name')->get();

        $weeklySchedule = BookingRules::weeklyScheduleFor($selectedDoctor?->id);
        $closedDates = ClinicClosedDate::orderByDesc('is_recurring')
            ->orderBy('month_day')
            ->orderBy('closed_date')
            ->get();

        return view('admin.scheduling', [
            'doctors' => $doctors,
            'selectedDoctor' => $selectedDoctor,
            'weeklySchedule' => $weeklySchedule,
            'closedDates' => $closedDates,
            'availabilities' => $availabilities,
            'leaveBlocks' => $leaveBlocks,
            'services' => $services,
            'consultationFee' => ClinicSetting::consultationFee(),
        ]);
    }

    public function updateWeeklySchedule(Request $request)
    {
        $validated = $request->validate([
            'doctor_id' => ['nullable', 'exists:users,id'],
            'days' => ['required', 'array'],
            'days.*.is_open' => ['nullable', 'boolean'],
            'days.*.slot_times' => ['nullable', 'array'],
            'days.*.slot_times.*' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
        ]);

        $doctorId = ! empty($validated['doctor_id']) ? (int) $validated['doctor_id'] : null;
        $firstSchedule = null;

        DB::transaction(function () use ($doctorId, $validated, &$firstSchedule): void {
            foreach (array_keys(BookingRules::DAY_NAMES) as $dayOfWeek) {
                $dayInput = $validated['days'][$dayOfWeek] ?? [];
                $isOpen = (bool) ($dayInput['is_open'] ?? false);
                $rawTimes = (array) ($dayInput['slot_times'] ?? []);
                $slotTimes = $isOpen ? BookingRules::normalizeSlotTimes($rawTimes) : [];

                if ($isOpen && $slotTimes === []) {
                    $isOpen = false;
                }

                $schedule = DoctorWeeklySchedule::updateOrCreate(
                    [
                        'doctor_id' => $doctorId,
                        'day_of_week' => $dayOfWeek,
                    ],
                    [
                        'is_open' => $isOpen,
                        'slot_times' => $slotTimes,
                    ]
                );

                $firstSchedule ??= $schedule;
            }
        });

        BookingRules::clearCache();
        $auditSubject = ($doctorId ? User::find($doctorId) : null) ?? $firstSchedule ?? $request->user();
        AuditLog::record($request->user(), 'doctor.weekly_schedule_updated', $auditSubject);

        return redirect()
            ->route('admin.scheduling', $doctorId ? ['doctor_id' => $doctorId] : [])
            ->with('success', 'Doctor weekly schedule and consultation times updated.');
    }

    public function storeClosedDate(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'recurrence_type' => ['required', 'in:recurring,one_time'],
            'closed_date' => ['required', 'date'],
        ]);

        $parsed = Carbon::parse($validated['closed_date'], BookingRules::TIMEZONE)->startOfDay();
        $isRecurring = $validated['recurrence_type'] === 'recurring';

        if ($isRecurring) {
            $monthDay = $parsed->format('m-d');
            $closedDate = ClinicClosedDate::updateOrCreate(
                ['is_recurring' => true, 'month_day' => $monthDay],
                ['title' => trim($validated['title']), 'closed_date' => null]
            );
            $label = $parsed->format('F j') . ' (every year)';
        } else {
            $dateStr = $parsed->toDateString();
            $closedDate = ClinicClosedDate::updateOrCreate(
                ['is_recurring' => false, 'closed_date' => $dateStr],
                ['title' => trim($validated['title']), 'month_day' => null]
            );
            $label = $parsed->format('F j, Y') . ' (one-time)';
        }

        BookingRules::clearCache();
        AuditLog::record($request->user(), 'clinic.closed_date_saved', $closedDate);

        return back()->with('success', "Closed date '{$closedDate->title}' saved for {$label}.");
    }

    public function destroyClosedDate(Request $request, ClinicClosedDate $closedDate)
    {
        AuditLog::record($request->user(), 'clinic.closed_date_removed', $closedDate);
        $closedDate->delete();
        BookingRules::clearCache();

        return back()->with('success', 'Closed date removed.');
    }

    public function storeLeaveBlock(Request $request)
    {
        $validated = $request->validate([
            'doctor_id' => ['required', 'exists:users,id'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $leave = DoctorLeaveBlock::create($validated);
        AuditLog::record($request->user(), 'doctor.leave_block_added', $leave);

        return back()->with('success', 'Doctor leave block registered. Affected appointment slots will be held.');
    }

    public function destroyLeaveBlock(Request $request, DoctorLeaveBlock $leaveBlock)
    {
        AuditLog::record($request->user(), 'doctor.leave_block_removed', $leaveBlock);
        $leaveBlock->delete();

        return back()->with('success', 'Doctor leave block removed.');
    }

    public function updateConsultationFee(Request $request)
    {
        $validated = $request->validate([
            'consultation_fee' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);

        $formatted = number_format((float) $validated['consultation_fee'], 2, '.', '');
        $setting = ClinicSetting::setValue(ClinicSetting::KEY_CONSULTATION_FEE, $formatted);

        AuditLog::record($request->user(), 'clinic_setting.consultation_fee_updated', $setting, [
            'consultation_fee' => $formatted,
        ]);

        return back()->with('success', 'Doctor / Consultation Fee updated to ₱' . number_format((float) $formatted, 2) . '.');
    }

    public function storeService(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'in:clinical,optical,consultation'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $slug = Str::slug($validated['name']);
        $service = ClinicService::updateOrCreate(
            ['slug' => $slug],
            array_merge($validated, [
                'fee' => 0.00,
                'is_active' => true,
            ])
        );

        AuditLog::record($request->user(), 'clinic_service.saved', $service);
        Cache::forget('clinic_services.active');

        return back()->with('success', "Service '{$service->name}' saved.");
    }

    public function toggleService(Request $request, ClinicService $service)
    {
        $service->is_active = ! $service->is_active;
        $service->save();

        AuditLog::record($request->user(), 'clinic_service.toggled:'.$service->id, $service);
        Cache::forget('clinic_services.active');

        return back()->with('success', "Service '{$service->name}' is now " . ($service->is_active ? 'active' : 'inactive') . '.');
    }
}
