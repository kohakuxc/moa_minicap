<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Consultation;
use App\Models\QueueTicket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
            $editingConsultation = Consultation::with(['patient', 'appointment', 'queueTicket', 'optometrist', 'createdBy'])
                ->find($consultationId);
        }

        $prefill = $this->buildPrefill($request, $editingConsultation);
        $formData = $this->sharedFormData();

        return view('admin.consultations.index', array_merge($formData, [
            'consultations' => $consultations,
            'editingConsultation' => $editingConsultation,
            'prefill' => $prefill,
            'filters' => [
                'q' => $search,
                'status' => $statusFilter,
                'patient_type' => $typeFilter,
                'date' => $dateFilter,
            ],
            'stats' => [
                'total' => Consultation::count(),
                'today' => Consultation::whereDate('consultation_date', now()->toDateString())->count(),
                'intake' => Consultation::where('status', Consultation::STATUS_INTAKE)->count(),
                'completed' => Consultation::where('status', Consultation::STATUS_COMPLETED)->count(),
            ],
        ]));
    }

    public function show(Request $request, Consultation $consultation)
    {
        Gate::authorize('view', $consultation);

        $consultation->load(['patient', 'appointment.digitalIntake', 'queueTicket', 'createdBy', 'updatedBy', 'optometrist']);
        $formData = $this->sharedFormData();

        return view('admin.consultations.index', array_merge($formData, [
            'consultations' => Consultation::with(['patient', 'createdBy', 'optometrist'])
                ->latest('consultation_date')
                ->latest('id')
                ->paginate(12),
            'editingConsultation' => $consultation,
            'prefill' => $this->buildPrefill($request, $consultation),
            'filters' => ['q' => '', 'status' => '', 'patient_type' => '', 'date' => ''],
            'stats' => [
                'total' => Consultation::count(),
                'today' => Consultation::whereDate('consultation_date', now()->toDateString())->count(),
                'intake' => Consultation::where('status', Consultation::STATUS_INTAKE)->count(),
                'completed' => Consultation::where('status', Consultation::STATUS_COMPLETED)->count(),
            ],
        ]));
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Consultation::class);

        $user = $request->user();
        $canEditClinical = $user->isOptometrist();
        $validated = $this->validateConsultation($request, null, $canEditClinical);

        $payload = $this->preparePayload($validated, $user, $canEditClinical, null);
        $consultation = Consultation::create($payload);

        AuditLog::record($user, 'consultation.created', $consultation);

        return redirect()
            ->route('admin.consultations.show', $consultation)
            ->with('success', "Consultation {$consultation->record_number} saved for {$consultation->patient_name}.");
    }

    public function update(Request $request, Consultation $consultation)
    {
        Gate::authorize('update', $consultation);

        $user = $request->user();
        $canEditClinical = $user->isOptometrist();
        $validated = $this->validateConsultation($request, $consultation, $canEditClinical);

        $payload = $this->preparePayload($validated, $user, $canEditClinical, $consultation);
        $consultation->update($payload);

        AuditLog::record($user, 'consultation.updated', $consultation);

        return redirect()
            ->route('admin.consultations.show', $consultation)
            ->with('success', "Consultation {$consultation->record_number} updated.");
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
            'patient_type' => ['required', Rule::in([Consultation::PATIENT_TYPE_OLD, Consultation::PATIENT_TYPE_NEW])],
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

    private function sharedFormData(): array
    {
        $queuePatients = QueueTicket::with(['appointment', 'patient', 'clinicService'])
            ->whereDate('check_in_time', now()->toDateString())
            ->whereIn('status', [QueueTicket::STATUS_WAITING, QueueTicket::STATUS_IN_CONSULTATION])
            ->orderBy('check_in_time')
            ->get();

        $allPatients = User::where('role', User::ROLE_PATIENT)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'date_of_birth']);

        return [
            'queuePatients' => $queuePatients,
            'allPatients' => $allPatients,
        ];
    }

    private function buildPrefill(Request $request, ?Consultation $editing): array
    {
        if ($editing) {
            return [
                'patient_id' => $editing->patient_id,
                'appointment_id' => $editing->appointment_id,
                'queue_ticket_id' => $editing->queue_ticket_id,
                'record_number' => $editing->record_number,
                'consultation_date' => $editing->consultation_date?->toDateString(),
                'patient_type' => $editing->patient_type,
                'patient_name' => $editing->patient_name,
                'address' => $editing->address,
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
        $queueTicket = $queueTicketId ? QueueTicket::with(['patient', 'clinicService'])->find($queueTicketId) : null;

        if (! $patient && $appointment?->user) {
            $patient = $appointment->user;
        }
        if (! $patient && $queueTicket?->patient) {
            $patient = $queueTicket->patient;
        }

        $previous = $patient
            ? Consultation::where('patient_id', $patient->id)->latest('consultation_date')->latest('id')->first()
            : null;

        $intake = $appointment?->digitalIntake;
        $birthday = $patient?->date_of_birth ?? $previous?->birthday;

        return [
            'patient_id' => $patient?->id,
            'appointment_id' => $appointment?->id,
            'queue_ticket_id' => $queueTicket?->id,
            'record_number' => Consultation::generateRecordNumber(),
            'consultation_date' => now()->toDateString(),
            'patient_type' => $previous ? Consultation::PATIENT_TYPE_OLD : Consultation::PATIENT_TYPE_NEW,
            'patient_name' => $patient?->name ?? $queueTicket?->patient_name ?? $request->query('patient_name', ''),
            'address' => $previous?->address ?? '',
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
        ];
    }
}
