<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicalExamination;
use App\Models\Consultation;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\Prescription;
use App\Models\QueueTicket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ConsultationController extends Controller
{
    private const CLINICAL_FIELDS = [
        'ar_od_sph',
        'ar_od_cyl',
        'ar_od_axis',
        'ar_od_notes',
        'ar_os_sph',
        'ar_os_cyl',
        'ar_os_axis',
        'ar_os_notes',
        'va_uncorrected_ph',
        'va_uncorrected_od',
        'va_uncorrected_os',
        'habitual_od_sph',
        'habitual_od_cyl',
        'habitual_od_axis',
        'habitual_od_add',
        'habitual_od_va',
        'habitual_od_pd',
        'habitual_os_sph',
        'habitual_os_cyl',
        'habitual_os_axis',
        'habitual_os_add',
        'habitual_os_va',
        'habitual_os_pd',
        'manifest_od_sph',
        'manifest_od_cyl',
        'manifest_od_axis',
        'manifest_od_add',
        'manifest_od_va',
        'manifest_od_pd',
        'manifest_os_sph',
        'manifest_os_cyl',
        'manifest_os_axis',
        'manifest_os_add',
        'manifest_os_va',
        'manifest_os_pd',
        'manifest_add',
        'remarks',
    ];

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Consultation::class);

        $search = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $typeFilter = trim((string) $request->query('patient_type', ''));
        $dateFilter = trim((string) $request->query('date', ''));
        $queueFilter = trim((string) $request->query('queue_status', ''));
        if (! in_array($queueFilter, [QueueTicket::STATUS_WAITING, QueueTicket::STATUS_IN_CONSULTATION], true)) {
            $queueFilter = '';
        }

        $consultations = Consultation::with(['patient', 'createdBy', 'optometrist'])
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%' . mb_strtolower($search) . '%';
                $query->where(function ($sub) use ($needle): void {
                    $sub->whereRaw('LOWER(patient_name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(record_number) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(COALESCE(contact_no, \'\')) LIKE ?', [$needle]);
                });
            })
            ->when(in_array($statusFilter, [Consultation::STATUS_INTAKE, Consultation::STATUS_COMPLETED], true), function ($query) use ($statusFilter): void {
                $query->where('status', $statusFilter);
            })
            ->when(in_array($typeFilter, [Consultation::PATIENT_TYPE_OLD, Consultation::PATIENT_TYPE_NEW], true), function ($query) use ($typeFilter): void {
                $query->where('patient_type', $typeFilter);
            })
            ->when($dateFilter !== '', function ($query) use ($dateFilter): void {
                $query->whereDate('consultation_date', $dateFilter);
            })
            ->latest('consultation_date')
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        $editingConsultation = null;
        if ($consultationId = $request->query('edit')) {
            $editingConsultation = Consultation::with(['patient', 'appointment', 'queueTicket', 'optometrist', 'createdBy', 'clinicalExamination'])
                ->find($consultationId);
        }

        $prefill = $this->buildPrefill($request, $editingConsultation);
        $formData = $this->sharedFormData($queueFilter);

        $hasSelectedPatientContext = $editingConsultation !== null
            || $request->filled('queue_ticket_id')
            || $request->filled('patient_id')
            || $request->filled('appointment_id')
            || old('patient_name') !== null;

        return view('admin.consultations.index', array_merge($formData, [
            'consultations' => $consultations,
            'editingConsultation' => $editingConsultation,
            'prefill' => $prefill,
            'showForm' => $hasSelectedPatientContext,
            'queueFilter' => $queueFilter,
            'filters' => [
                'q' => $search,
                'status' => $statusFilter,
                'patient_type' => $typeFilter,
                'date' => $dateFilter,
            ],
            'stats' => $this->consultationStats(),
        ]));
    }

    public function start(Request $request, QueueTicket $queueTicket)
    {
        Gate::authorize('create', Consultation::class);

        if ($queueTicket->status === QueueTicket::STATUS_WAITING) {
            $queueTicket->update([
                'status' => QueueTicket::STATUS_IN_CONSULTATION,
                'called_at' => $queueTicket->called_at ?? now(),
            ]);

            AuditLog::record($request->user(), 'queue_ticket.status_updated:in_consultation', $queueTicket);
        }

        $existing = Consultation::query()
            ->where(function ($query) use ($queueTicket): void {
                $query->where('queue_ticket_id', $queueTicket->id);
                if ($queueTicket->appointment_id) {
                    $query->orWhere('appointment_id', $queueTicket->appointment_id);
                }
            })
            ->latest('id')
            ->first();

        if ($existing) {
            return redirect()
                ->route('admin.consultations.show', $existing)
                ->with('success', "Consultation resumed for {$queueTicket->patient_name} ({$queueTicket->ticket_number}).");
        }

        return redirect()
            ->route('admin.consultations.index', array_filter([
                'queue_ticket_id' => $queueTicket->id,
                'patient_id' => $queueTicket->patient_id,
                'appointment_id' => $queueTicket->appointment_id,
            ]))
            ->with('success', "Consultation started for {$queueTicket->patient_name} ({$queueTicket->ticket_number}). Status changed to In Consultation.");
    }

    public function show(Request $request, Consultation $consultation)
    {
        Gate::authorize('view', $consultation);

        $consultation->load(['patient', 'appointment.digitalIntake', 'queueTicket', 'createdBy', 'updatedBy', 'optometrist', 'clinicalExamination']);
        $formData = $this->sharedFormData('');

        return view('admin.consultations.index', array_merge($formData, [
            'consultations' => Consultation::with(['patient', 'createdBy', 'optometrist'])
                ->latest('consultation_date')
                ->latest('id')
                ->paginate(12),
            'editingConsultation' => $consultation,
            'prefill' => $this->buildPrefill($request, $consultation),
            'showForm' => true,
            'queueFilter' => '',
            'filters' => ['q' => '', 'status' => '', 'patient_type' => '', 'date' => ''],
            'stats' => $this->consultationStats(),
        ]));
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Consultation::class);

        $user = $request->user();
        $canEditClinical = $user->isOptometrist();
        $validated = $this->validateConsultation($request, null, $canEditClinical);

        $consultation = DB::transaction(function () use ($validated, $user, $canEditClinical): Consultation {
            $payload = $this->preparePayload($validated, $user, $canEditClinical, null);
            $consultation = Consultation::create($payload);

            AuditLog::record($user, 'consultation.created', $consultation);

            if ($canEditClinical && $consultation->status === Consultation::STATUS_COMPLETED) {
                $this->syncCompletedConsultationRecords($consultation, $user);
            }

            return $consultation;
        });

        $msg = $consultation->status === Consultation::STATUS_COMPLETED
            ? "Consultation {$consultation->record_number} completed and saved. Proceed with frame, supplier lens order, and payment below."
            : "Consultation {$consultation->record_number} saved for {$consultation->patient_name}.";

        if ($canEditClinical && $consultation->status === Consultation::STATUS_COMPLETED) {
            return redirect()
                ->route('admin.dispensing', array_filter([
                    'patient_id' => $consultation->patient_id,
                    'consultation_id' => $consultation->id,
                ]))
                ->with('success', $msg);
        }

        return redirect()
            ->route('admin.consultations.show', $consultation)
            ->with('success', $msg);
    }

    public function update(Request $request, Consultation $consultation)
    {
        Gate::authorize('update', $consultation);

        $user = $request->user();
        $canEditClinical = $user->isOptometrist();
        $validated = $this->validateConsultation($request, $consultation, $canEditClinical);

        DB::transaction(function () use ($validated, $user, $canEditClinical, $consultation): void {
            $payload = $this->preparePayload($validated, $user, $canEditClinical, $consultation);
            $consultation->update($payload);

            AuditLog::record($user, 'consultation.updated', $consultation);

            if ($canEditClinical && $consultation->status === Consultation::STATUS_COMPLETED) {
                $this->syncCompletedConsultationRecords($consultation, $user);
            }
        });

        $freshStatus = $consultation->fresh()->status;
        $msg = $freshStatus === Consultation::STATUS_COMPLETED
            ? "Consultation {$consultation->record_number} completed and saved to Patients, EHR & Refraction, and Prescriptions. Proceed with frame, supplier lens order, and payment below."
            : "Consultation {$consultation->record_number} updated.";

        if ($canEditClinical && $freshStatus === Consultation::STATUS_COMPLETED) {
            return redirect()
                ->route('admin.dispensing', array_filter([
                    'patient_id' => $consultation->patient_id,
                    'consultation_id' => $consultation->id,
                ]))
                ->with('success', $msg);
        }

        return redirect()
            ->route('admin.consultations.show', $consultation)
            ->with('success', $msg);
    }

    public function print(Consultation $consultation)
    {
        Gate::authorize('view', $consultation);

        $consultation->load(['patient', 'optometrist', 'createdBy']);

        return view('admin.consultations.print', [
            'consultation' => $consultation,
        ]);
    }

    private function validateConsultation(Request $request, ?Consultation $consultation, bool $canEditClinical): array
    {
        $rules = [
            'record_number' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('consultations', 'record_number')->ignore($consultation?->id),
            ],
            'consultation_date' => ['required', 'date'],
            'patient_type' => ['nullable', Rule::in([Consultation::PATIENT_TYPE_OLD, Consultation::PATIENT_TYPE_NEW])],
            'patient_id' => ['nullable', 'exists:users,id'],
            'appointment_id' => ['nullable', 'exists:appointments,id'],
            'queue_ticket_id' => ['nullable', 'exists:queue_tickets,id'],
            'patient_name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'birthday' => ['nullable', 'date', 'before_or_equal:today'],
            'age' => ['nullable', 'integer', 'between:0,130'],
            'contact_no' => ['nullable', 'string', 'max:40'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'civil_status' => ['nullable', 'string', 'max:40'],
            'facebook' => ['nullable', 'string', 'max:150'],
            'reason_for_visit' => ['nullable', 'string', 'max:2000'],
            'chief_complaint' => ['nullable', 'string', 'max:2000'],
            'associated_complaint' => ['nullable', 'string', 'max:2000'],
            'ocular_history' => ['nullable', 'string', 'max:2000'],
            'medication' => ['nullable', 'string', 'max:2000'],
            'medical_history' => ['nullable', 'string', 'max:2000'],
        ];

        if ($canEditClinical) {
            $rules = array_merge($rules, [
                'ar_od_sph' => ['nullable', 'numeric', 'between:-30,30'],
                'ar_od_cyl' => ['nullable', 'numeric', 'between:-30,0'],
                'ar_od_axis' => ['nullable', 'integer', 'between:0,180'],
                'ar_od_notes' => ['nullable', 'string', 'max:120'],
                'ar_os_sph' => ['nullable', 'numeric', 'between:-30,30'],
                'ar_os_cyl' => ['nullable', 'numeric', 'between:-30,0'],
                'ar_os_axis' => ['nullable', 'integer', 'between:0,180'],
                'ar_os_notes' => ['nullable', 'string', 'max:120'],
                'va_uncorrected_ph' => ['nullable', 'string', 'max:40'],
                'va_uncorrected_od' => ['nullable', 'string', 'max:40'],
                'va_uncorrected_os' => ['nullable', 'string', 'max:40'],
                'habitual_od_sph' => ['nullable', 'numeric', 'between:-30,30'],
                'habitual_od_cyl' => ['nullable', 'numeric', 'between:-30,0'],
                'habitual_od_axis' => ['nullable', 'integer', 'between:0,180'],
                'habitual_od_add' => ['nullable', 'numeric', 'between:0,10'],
                'habitual_od_va' => ['nullable', 'string', 'max:40'],
                'habitual_od_pd' => ['nullable', 'numeric', 'between:15,100'],
                'habitual_os_sph' => ['nullable', 'numeric', 'between:-30,30'],
                'habitual_os_cyl' => ['nullable', 'numeric', 'between:-30,0'],
                'habitual_os_axis' => ['nullable', 'integer', 'between:0,180'],
                'habitual_os_add' => ['nullable', 'numeric', 'between:0,10'],
                'habitual_os_va' => ['nullable', 'string', 'max:40'],
                'habitual_os_pd' => ['nullable', 'numeric', 'between:15,100'],
                'manifest_od_sph' => ['nullable', 'numeric', 'between:-30,30'],
                'manifest_od_cyl' => ['nullable', 'numeric', 'between:-30,0'],
                'manifest_od_axis' => ['nullable', 'integer', 'between:0,180'],
                'manifest_od_add' => ['nullable', 'numeric', 'between:0,10'],
                'manifest_od_va' => ['nullable', 'string', 'max:40'],
                'manifest_od_pd' => ['nullable', 'numeric', 'between:15,100'],
                'manifest_os_sph' => ['nullable', 'numeric', 'between:-30,30'],
                'manifest_os_cyl' => ['nullable', 'numeric', 'between:-30,0'],
                'manifest_os_axis' => ['nullable', 'integer', 'between:0,180'],
                'manifest_os_add' => ['nullable', 'numeric', 'between:0,10'],
                'manifest_os_va' => ['nullable', 'string', 'max:40'],
                'manifest_os_pd' => ['nullable', 'numeric', 'between:15,100'],
                'manifest_add' => ['nullable', 'numeric', 'between:0,10'],
                'remarks' => ['nullable', 'string', 'max:2000'],
                'status' => ['nullable', Rule::in([Consultation::STATUS_INTAKE, Consultation::STATUS_COMPLETED])],
            ]);
        }

        return $request->validate($rules);
    }

    private function preparePayload(array $validated, User $user, bool $canEditClinical, ?Consultation $existing): array
    {
        $resolvedPatientId = isset($validated['patient_id']) && $validated['patient_id'] !== ''
            ? (int) $validated['patient_id']
            : null;
        $resolvedAppointmentId = isset($validated['appointment_id']) && $validated['appointment_id'] !== ''
            ? (int) $validated['appointment_id']
            : $existing?->appointment_id;

        $validated['patient_type'] = $this->resolvePatientType(
            patientId: $resolvedPatientId,
            patientName: $validated['patient_name'] ?? null,
            existing: $existing,
            excludeAppointmentId: $resolvedAppointmentId,
        );

        if (empty($validated['record_number'])) {
            $year = Carbon::parse($validated['consultation_date'])->year;
            $validated['record_number'] = $existing?->record_number ?? Consultation::generateRecordNumber($year);
        }

        if (($validated['age'] ?? null) === null && ! empty($validated['birthday'])) {
            $validated['age'] = Carbon::parse($validated['birthday'])->age;
        }

        if (! $canEditClinical) {
            foreach (self::CLINICAL_FIELDS as $field) {
                unset($validated[$field]);
            }
            $validated['status'] = $existing?->status ?? Consultation::STATUS_INTAKE;
        } else {
            $hasClinicalInput = collect(self::CLINICAL_FIELDS)->contains(
                fn (string $field): bool => array_key_exists($field, $validated) && $validated[$field] !== null && $validated[$field] !== ''
            );

            if ($hasClinicalInput && ! $existing?->optometrist_id) {
                $validated['optometrist_id'] = $user->id;
            } elseif ($hasClinicalInput) {
                $validated['optometrist_id'] = $existing->optometrist_id ?: $user->id;
            }

            if (empty($validated['status'])) {
                $validated['status'] = $hasClinicalInput
                    ? Consultation::STATUS_COMPLETED
                    : ($existing?->status ?? Consultation::STATUS_INTAKE);
            }
        }

        if (! $existing) {
            $validated['created_by'] = $user->id;
        }
        $validated['updated_by'] = $user->id;

        return $validated;
    }

    private function consultationStats(): array
    {
        $today = now()->toDateString();

        return [
            'waiting' => QueueTicket::whereDate('check_in_time', $today)
                ->where('status', QueueTicket::STATUS_WAITING)
                ->count(),
            'in_consultation' => QueueTicket::whereDate('check_in_time', $today)
                ->where('status', QueueTicket::STATUS_IN_CONSULTATION)
                ->count(),
            'completed_today' => Consultation::whereDate('consultation_date', $today)
                ->where('status', Consultation::STATUS_COMPLETED)
                ->count(),
            'total' => Consultation::count(),
            'today' => Consultation::whereDate('consultation_date', $today)->count(),
            'intake' => Consultation::where('status', Consultation::STATUS_INTAKE)->count(),
            'completed' => Consultation::where('status', Consultation::STATUS_COMPLETED)->count(),
        ];
    }

    private function sharedFormData(string $queueFilter = ''): array
    {
        $statuses = $queueFilter !== ''
            ? [$queueFilter]
            : [QueueTicket::STATUS_WAITING, QueueTicket::STATUS_IN_CONSULTATION];

        $queuePatients = QueueTicket::with(['appointment.digitalIntake', 'patient', 'clinicService'])
            ->whereDate('check_in_time', now()->toDateString())
            ->whereIn('status', $statuses)
            ->orderByRaw("CASE WHEN status = 'waiting' THEN 0 ELSE 1 END")
            ->orderBy('check_in_time')
            ->get();

        $patientColumns = User::hasAddressColumn()
            ? ['id', 'name', 'email', 'phone', 'address', 'date_of_birth']
            : ['id', 'name', 'email', 'phone', 'date_of_birth'];

        $allPatients = User::where('role', User::ROLE_PATIENT)
            ->orderBy('name')
            ->get($patientColumns);

        $returningPatientIds = collect()
            ->merge(Consultation::whereNotNull('patient_id')->pluck('patient_id'))
            ->merge(ClinicalExamination::whereNotNull('patient_id')->pluck('patient_id'))
            ->merge(Prescription::whereNotNull('user_id')->pluck('user_id'))
            ->merge(Invoice::whereNotNull('patient_id')->pluck('patient_id'))
            ->merge(LabOrder::whereNotNull('patient_id')->pluck('patient_id'))
            ->merge(Appointment::whereNotNull('user_id')->where('status', 'completed')->pluck('user_id'))
            ->unique()
            ->flip()
            ->all();

        return [
            'queuePatients' => $queuePatients,
            'allPatients' => $allPatients,
            'returningPatientIds' => $returningPatientIds,
        ];
    }

    private function buildPrefill(Request $request, ?Consultation $editing): array
    {
        if ($editing) {
            $resolvedType = $this->resolvePatientType(
                patientId: $editing->patient_id,
                patientName: $editing->patient_name,
                existing: $editing,
                excludeAppointmentId: $editing->appointment_id,
            );

            return [
                'patient_id' => $editing->patient_id,
                'appointment_id' => $editing->appointment_id,
                'queue_ticket_id' => $editing->queue_ticket_id,
                'record_number' => $editing->record_number,
                'consultation_date' => $editing->consultation_date?->toDateString(),
                'patient_type' => $resolvedType,
                'patient_name' => $editing->patient_name,
                'address' => filled($editing->address) ? $editing->address : ($editing->patient?->address ?? ''),
                'birthday' => $editing->birthday?->toDateString(),
                'age' => $editing->age,
                'contact_no' => $editing->contact_no,
                'occupation' => $editing->occupation,
                'civil_status' => $editing->civil_status,
                'facebook' => $editing->facebook,
                'reason_for_visit' => $editing->reason_for_visit,
                'chief_complaint' => $editing->chief_complaint,
                'associated_complaint' => $editing->associated_complaint,
                'ocular_history' => $editing->ocular_history,
                'medication' => $editing->medication,
                'medical_history' => $editing->medical_history,
            ];
        }

        $patientId = $request->query('patient_id');
        $appointmentId = $request->query('appointment_id');
        $queueTicketId = $request->query('queue_ticket_id');

        $patient = $patientId ? User::find($patientId) : null;
        $appointment = $appointmentId ? Appointment::with(['user', 'digitalIntake'])->find($appointmentId) : null;
        $queueTicket = $queueTicketId ? QueueTicket::with(['patient', 'clinicService', 'appointment.digitalIntake', 'appointment.user'])->find($queueTicketId) : null;

        if (! $appointment && $queueTicket?->appointment) {
            $appointment = $queueTicket->appointment;
        }
        if (! $patient && $appointment?->user) {
            $patient = $appointment->user;
        }
        if (! $patient && $queueTicket?->patient) {
            $patient = $queueTicket->patient;
        }

        $previous = $patient
            ? Consultation::where('patient_id', $patient->id)->latest('consultation_date')->latest('id')->first()
            : null;
        $previousExam = $patient
            ? ClinicalExamination::where('patient_id', $patient->id)->latest('created_at')->latest('id')->first()
            : null;
        $previousRxOd = $patient
            ? Prescription::where('user_id', $patient->id)->where('eye', 'OD')->latest('issued_at')->latest('id')->first()
            : null;
        $previousRxOs = $patient
            ? Prescription::where('user_id', $patient->id)->where('eye', 'OS')->latest('issued_at')->latest('id')->first()
            : null;

        $patientType = $this->resolvePatientType(
            patientId: $patient?->id,
            patientName: $patient?->name ?? $queueTicket?->patient_name ?? $request->query('patient_name', ''),
            existing: null,
            excludeAppointmentId: $appointment?->id,
        );

        $habitualPrefill = $this->resolveHabitualRxPrefill($previous, $previousExam, $previousRxOd, $previousRxOs);

        $intake = $appointment?->digitalIntake;
        $birthday = $patient?->date_of_birth ?? $previous?->birthday;

        return array_merge([
            'patient_id' => $patient?->id,
            'appointment_id' => $appointment?->id,
            'queue_ticket_id' => $queueTicket?->id,
            'record_number' => Consultation::generateRecordNumber(),
            'consultation_date' => now()->toDateString(),
            'patient_type' => $patientType,
            'patient_name' => $patient?->name ?? $queueTicket?->patient_name ?? $request->query('patient_name', ''),
            'address' => filled($patient?->address) ? $patient->address : ($previous?->address ?? ''),
            'birthday' => $birthday?->toDateString() ?? '',
            'age' => $birthday ? $birthday->age : ($previous?->age ?? ''),
            'contact_no' => $patient?->phone ?? $previous?->contact_no ?? '',
            'occupation' => $previous?->occupation ?? '',
            'civil_status' => $previous?->civil_status ?? '',
            'facebook' => $previous?->facebook ?? '',
            'reason_for_visit' => $appointment?->service ?? $queueTicket?->clinicService?->name ?? '',
            'chief_complaint' => $intake?->symptoms ?? '',
            'associated_complaint' => '',
            'ocular_history' => $intake?->ocular_history ?? $previous?->ocular_history ?? '',
            'medication' => $intake?->current_medications ?? $previous?->medication ?? '',
            'medical_history' => $intake?->medical_history ?? $previous?->medical_history ?? '',
        ], $habitualPrefill);
    }

    /**
     * Load a returning patient's previous eye grade into Habitual Rx fields.
     *
     * @return array<string, mixed>
     */
    private function resolveHabitualRxPrefill(
        ?Consultation $previous,
        ?ClinicalExamination $previousExam,
        ?Prescription $previousRxOd,
        ?Prescription $previousRxOs
    ): array {
        if ($previous && ($previous->manifest_od_sph !== null || $previous->manifest_os_sph !== null || $previous->manifest_od_cyl !== null || $previous->manifest_os_cyl !== null)) {
            return [
                'habitual_od_sph' => $previous->manifest_od_sph,
                'habitual_od_cyl' => $previous->manifest_od_cyl,
                'habitual_od_axis' => $previous->manifest_od_axis,
                'habitual_od_add' => $previous->manifest_od_add ?? $previous->manifest_add,
                'habitual_od_va' => $previous->manifest_od_va,
                'habitual_od_pd' => $previous->manifest_od_pd,
                'habitual_os_sph' => $previous->manifest_os_sph,
                'habitual_os_cyl' => $previous->manifest_os_cyl,
                'habitual_os_axis' => $previous->manifest_os_axis,
                'habitual_os_add' => $previous->manifest_os_add ?? $previous->manifest_add,
                'habitual_os_va' => $previous->manifest_os_va,
                'habitual_os_pd' => $previous->manifest_os_pd,
            ];
        }

        if ($previousExam && ($previousExam->sph_od !== null || $previousExam->sph_os !== null || $previousExam->cyl_od !== null || $previousExam->cyl_os !== null)) {
            return [
                'habitual_od_sph' => $previousExam->sph_od,
                'habitual_od_cyl' => $previousExam->cyl_od,
                'habitual_od_axis' => $previousExam->axis_od,
                'habitual_od_add' => $previousExam->add_od,
                'habitual_od_va' => $previousExam->visual_acuity_od,
                'habitual_od_pd' => $previousExam->pd,
                'habitual_os_sph' => $previousExam->sph_os,
                'habitual_os_cyl' => $previousExam->cyl_os,
                'habitual_os_axis' => $previousExam->axis_os,
                'habitual_os_add' => $previousExam->add_os,
                'habitual_os_va' => $previousExam->visual_acuity_os,
                'habitual_os_pd' => $previousExam->pd,
            ];
        }

        if ($previousRxOd || $previousRxOs) {
            return [
                'habitual_od_sph' => $previousRxOd?->sphere,
                'habitual_od_cyl' => $previousRxOd?->cylinder,
                'habitual_od_axis' => $previousRxOd?->axis,
                'habitual_od_add' => $previousRxOd?->add,
                'habitual_od_pd' => $previousRxOd?->pd,
                'habitual_os_sph' => $previousRxOs?->sphere,
                'habitual_os_cyl' => $previousRxOs?->cylinder,
                'habitual_os_axis' => $previousRxOs?->axis,
                'habitual_os_add' => $previousRxOs?->add,
                'habitual_os_pd' => $previousRxOs?->pd,
            ];
        }

        if ($previous) {
            return [
                'habitual_od_sph' => $previous->habitual_od_sph,
                'habitual_od_cyl' => $previous->habitual_od_cyl,
                'habitual_od_axis' => $previous->habitual_od_axis,
                'habitual_od_add' => $previous->habitual_od_add,
                'habitual_od_va' => $previous->habitual_od_va,
                'habitual_od_pd' => $previous->habitual_od_pd,
                'habitual_os_sph' => $previous->habitual_os_sph,
                'habitual_os_cyl' => $previous->habitual_os_cyl,
                'habitual_os_axis' => $previous->habitual_os_axis,
                'habitual_os_add' => $previous->habitual_os_add,
                'habitual_os_va' => $previous->habitual_os_va,
                'habitual_os_pd' => $previous->habitual_os_pd,
            ];
        }

        return [];
    }

    private function resolvePatientType(
        ?int $patientId,
        ?string $patientName = null,
        ?Consultation $existing = null,
        ?int $excludeAppointmentId = null,
    ): string {
        $excludeConsultationId = $existing?->id;
        $excludeExamId = $existing?->clinical_examination_id;

        if ($patientId) {
            $hasPriorConsultation = Consultation::where('patient_id', $patientId)
                ->when($excludeConsultationId, fn ($q) => $q->where('id', '!=', $excludeConsultationId))
                ->exists();
            $hasPriorExam = ClinicalExamination::where('patient_id', $patientId)
                ->when($excludeExamId, fn ($q) => $q->where('id', '!=', $excludeExamId))
                ->exists();
            $hasPriorPrescription = Prescription::where('user_id', $patientId)
                ->when($excludeExamId, fn ($q) => $q->where(function ($sub) use ($excludeExamId): void {
                    $sub->whereNull('examination_id')->orWhere('examination_id', '!=', $excludeExamId);
                }))
                ->exists();
            $hasPriorInvoice = Invoice::where('patient_id', $patientId)->exists();
            $hasPriorLabOrder = LabOrder::where('patient_id', $patientId)->exists();
            $hasPriorCompletedAppt = Appointment::where('user_id', $patientId)
                ->where('status', 'completed')
                ->when($excludeAppointmentId, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
                ->exists();

            return ($hasPriorConsultation || $hasPriorExam || $hasPriorPrescription || $hasPriorInvoice || $hasPriorLabOrder || $hasPriorCompletedAppt)
                ? Consultation::PATIENT_TYPE_OLD
                : Consultation::PATIENT_TYPE_NEW;
        }

        $cleanName = trim((string) $patientName);
        if ($cleanName !== '') {
            $hasPriorWalkIn = Consultation::whereRaw('LOWER(patient_name) = ?', [Str::lower($cleanName)])
                ->when($excludeConsultationId, fn ($q) => $q->where('id', '!=', $excludeConsultationId))
                ->exists();

            if ($hasPriorWalkIn) {
                return Consultation::PATIENT_TYPE_OLD;
            }
        }

        return Consultation::PATIENT_TYPE_NEW;
    }

    /**
     * Save a completed consultation into Patients, EHR & Refraction, and Prescriptions,
     * and mark linked queue tickets and appointments completed.
     */
    private function syncCompletedConsultationRecords(Consultation $consultation, User $optometrist): void
    {
        $consultation->loadMissing(['patient', 'appointment', 'queueTicket', 'clinicalExamination']);

        // 1. Patients: update missing profile attributes & complete visit history
        if ($consultation->patient) {
            $patient = $consultation->patient;
            $profileUpdates = [];

            if (! $patient->date_of_birth && $consultation->birthday) {
                $profileUpdates['date_of_birth'] = $consultation->birthday->toDateString();
            }

            if (blank($patient->phone) && filled($consultation->contact_no)) {
                $phoneTaken = User::where('phone', $consultation->contact_no)
                    ->where('id', '!=', $patient->id)
                    ->exists();
                if (! $phoneTaken) {
                    $profileUpdates['phone'] = $consultation->contact_no;
                }
            }

            if (User::hasAddressColumn() && blank($patient->address) && filled($consultation->address)) {
                $profileUpdates['address'] = $consultation->address;
            }

            if ($profileUpdates !== []) {
                $patient->update($profileUpdates);
            }
        }

        if ($consultation->appointment && ! in_array($consultation->appointment->status, ['cancelled', 'rejected'], true)) {
            $consultation->appointment->update(['status' => 'completed']);
        }

        $ticket = $consultation->queueTicket;
        if (! $ticket && $consultation->appointment_id) {
            $ticket = QueueTicket::where('appointment_id', $consultation->appointment_id)->latest('id')->first();
        }
        if ($ticket && ! in_array($ticket->status, [QueueTicket::STATUS_CANCELLED, QueueTicket::STATUS_NO_SHOW], true)) {
            $ticket->update([
                'status' => QueueTicket::STATUS_COMPLETED,
                'completed_at' => $ticket->completed_at ?? now(),
            ]);
        }

        Cache::forget('admin.dashboard.kpis.' . now()->toDateString());

        if (! $consultation->patient_id) {
            return;
        }

        // 2. EHR & Refraction: create or update ClinicalExamination
        $exam = $consultation->clinicalExamination;
        $signatureToken = $exam?->digital_signature_token ?: hash('sha256', implode('|', [
            $consultation->patient_id,
            $optometrist->id,
            $consultation->manifest_od_sph ?? '0',
            $consultation->manifest_od_cyl ?? '0',
            $consultation->manifest_os_sph ?? '0',
            $consultation->manifest_os_cyl ?? '0',
            $consultation->record_number,
            config('app.key'),
        ]));

        $examPayload = [
            'patient_id' => $consultation->patient_id,
            'optometrist_id' => $consultation->optometrist_id ?: $optometrist->id,
            'appointment_id' => $consultation->appointment_id,
            'chief_complaint' => $consultation->chief_complaint ?: $consultation->reason_for_visit,
            'visual_acuity_od' => $consultation->manifest_od_va ?: $consultation->va_uncorrected_od,
            'visual_acuity_os' => $consultation->manifest_os_va ?: $consultation->va_uncorrected_os,
            'sph_od' => $consultation->manifest_od_sph,
            'cyl_od' => $consultation->manifest_od_cyl,
            'axis_od' => $consultation->manifest_od_axis,
            'add_od' => $consultation->manifest_od_add ?? $consultation->manifest_add,
            'sph_os' => $consultation->manifest_os_sph,
            'cyl_os' => $consultation->manifest_os_cyl,
            'axis_os' => $consultation->manifest_os_axis,
            'add_os' => $consultation->manifest_os_add ?? $consultation->manifest_add,
            'pd' => $consultation->effectiveBinocularPd(),
            'slit_lamp_notes' => $consultation->ocular_history,
            'diagnosis' => $consultation->remarks ?: $consultation->reason_for_visit,
            'management_plan' => $consultation->remarks,
            'digital_signature_token' => $signatureToken,
            'signed_at' => $exam?->signed_at ?? now(),
        ];

        if ($exam) {
            $exam->update($examPayload);
        } else {
            $exam = ClinicalExamination::create($examPayload);
            $consultation->updateQuietly(['clinical_examination_id' => $exam->id]);
            AuditLog::record($optometrist, 'clinical_examination.signed_and_recorded', $exam);
        }

        // 3. Prescriptions: create or update verified OD / OS Prescription records
        $issuedDate = ($consultation->consultation_date ?? now())->toDateString();
        $expiresDate = ($consultation->consultation_date ?? now())->copy()->addYears(2)->toDateString();
        $rxNotes = "Consultation {$consultation->record_number}" . ($consultation->remarks ? " — {$consultation->remarks}" : '');

        $eyes = [
            'OD' => [
                'sphere' => $consultation->manifest_od_sph,
                'cylinder' => $consultation->manifest_od_cyl,
                'axis' => $consultation->manifest_od_axis,
                'add' => $consultation->manifest_od_add ?? $consultation->manifest_add,
                'pd' => $consultation->manifest_od_pd ?? $consultation->effectiveBinocularPd(),
            ],
            'OS' => [
                'sphere' => $consultation->manifest_os_sph,
                'cylinder' => $consultation->manifest_os_cyl,
                'axis' => $consultation->manifest_os_axis,
                'add' => $consultation->manifest_os_add ?? $consultation->manifest_add,
                'pd' => $consultation->manifest_os_pd ?? $consultation->effectiveBinocularPd(),
            ],
        ];

        foreach ($eyes as $eye => $rx) {
            if ($rx['sphere'] === null && $rx['cylinder'] === null) {
                continue;
            }

            $prescription = Prescription::updateOrCreate(
                [
                    'examination_id' => $exam->id,
                    'eye' => $eye,
                ],
                [
                    'user_id' => $consultation->patient_id,
                    'doctor_id' => $consultation->optometrist_id ?: $optometrist->id,
                    'rx_type' => 'spectacle',
                    'sphere' => $rx['sphere'],
                    'cylinder' => $rx['cylinder'],
                    'axis' => $rx['axis'],
                    'add' => $rx['add'],
                    'pd' => $rx['pd'],
                    'notes' => $rxNotes,
                    'signature_token' => $signatureToken,
                    'is_verified' => true,
                    'issued_at' => $issuedDate,
                    'expires_at' => $expiresDate,
                ]
            );

            AuditLog::record($optometrist, 'prescription.' . strtolower($eye) . '_issued', $prescription);
        }

        if ($consultation->status === Consultation::STATUS_COMPLETED) {
            app(\App\Services\FollowUpService::class)->scheduleFromConsultation($consultation, $optometrist);
        }
    }
}
