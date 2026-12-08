<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicalExamination;
use App\Models\Consultation;
use App\Models\Prescription;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ClinicalController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('create', ClinicalExamination::class);

        $selectedPatientId = $request->query('patient_id');
        $selectedPatient = $selectedPatientId ? User::find($selectedPatientId) : null;

        $selectedAppointmentId = $request->query('appointment_id');
        $selectedAppointment = $selectedAppointmentId ? Appointment::with(['user', 'digitalIntake'])->find($selectedAppointmentId) : null;

        $selectedConsultationId = $request->query('consultation_id');
        $selectedConsultation = $selectedConsultationId ? Consultation::with(['patient', 'appointment', 'clinicalExamination'])->find($selectedConsultationId) : null;

        $selectedExamId = $request->query('exam_id');
        $editingExam = $selectedExamId ? ClinicalExamination::with(['patient', 'appointment'])->find($selectedExamId) : null;
        if (! $editingExam && $selectedConsultation?->clinicalExamination) {
            $editingExam = $selectedConsultation->clinicalExamination;
        }

        if ($selectedConsultation) {
            if (! $selectedPatient && $selectedConsultation->patient) {
                $selectedPatient = $selectedConsultation->patient;
            }
            if (! $selectedAppointment && $selectedConsultation->appointment) {
                $selectedAppointment = $selectedConsultation->appointment->load(['user', 'digitalIntake']);
            }
        }

        if ($editingExam && ! $selectedPatient && $editingExam->patient) {
            $selectedPatient = $editingExam->patient;
        }
        if ($editingExam && ! $selectedAppointment && $editingExam->appointment) {
            $selectedAppointment = $editingExam->appointment->load(['user', 'digitalIntake']);
        }

        if ($selectedAppointment && ! $selectedPatient) {
            $selectedPatient = $selectedAppointment->user;
        }

        // Active waiting or in-consultation patients from queue
        $queuePatients = QueueTicket::with(['appointment', 'patient'])
            ->whereDate('check_in_time', now()->toDateString())
            ->whereIn('status', [QueueTicket::STATUS_WAITING, QueueTicket::STATUS_IN_CONSULTATION])
            ->orderBy('check_in_time')
            ->get();

        $allPatients = User::where('role', User::ROLE_PATIENT)->orderBy('name')->get(['id', 'name', 'email', 'phone']);

        $recentExaminations = ClinicalExamination::with(['patient', 'optometrist', 'prescriptions', 'consultation'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(5, ['*'], 'exams_page')
            ->withQueryString();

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
                        ->orWhereRaw("LOWER(COALESCE(contact_no, '')) LIKE ?", [$needle]);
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
            ->paginate(5)
            ->withQueryString();

        return view('admin.clinical', [
            'selectedPatient' => $selectedPatient,
            'selectedAppointment' => $selectedAppointment,
            'selectedConsultation' => $selectedConsultation,
            'editingExam' => $editingExam,
            'queuePatients' => $queuePatients,
            'allPatients' => $allPatients,
            'recentExaminations' => $recentExaminations,
            'consultations' => $consultations,
            'filters' => [
                'q' => $search,
                'status' => $statusFilter,
                'patient_type' => $typeFilter,
                'date' => $dateFilter,
            ],
        ]);
    }

    public function storeExamination(Request $request)
    {
        Gate::authorize('create', ClinicalExamination::class);

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:users,id'],
            'appointment_id' => ['nullable', 'exists:appointments,id'],
            'consultation_id' => ['nullable', 'exists:consultations,id'],
            'exam_id' => ['nullable', 'exists:clinical_examinations,id'],
            'chief_complaint' => ['nullable', 'string', 'max:2000'],
            'visual_acuity_od' => ['nullable', 'string', 'max:50'],
            'visual_acuity_os' => ['nullable', 'string', 'max:50'],
            'sph_od' => ['nullable', 'numeric', 'between:-30,30'],
            'cyl_od' => ['nullable', 'numeric', 'between:-30,0'],
            'axis_od' => ['nullable', 'integer', 'between:0,180'],
            'add_od' => ['nullable', 'numeric', 'between:0,10'],
            'sph_os' => ['nullable', 'numeric', 'between:-30,30'],
            'cyl_os' => ['nullable', 'numeric', 'between:-30,0'],
            'axis_os' => ['nullable', 'integer', 'between:0,180'],
            'add_os' => ['nullable', 'numeric', 'between:0,10'],
            'pd' => ['nullable', 'numeric', 'between:20,100'],
            'iop_od' => ['nullable', 'numeric', 'between:0,80'],
            'iop_os' => ['nullable', 'numeric', 'between:0,80'],
            'slit_lamp_notes' => ['nullable', 'string', 'max:2000'],
            'fundus_notes' => ['nullable', 'string', 'max:2000'],
            'internal_exam' => ['nullable', 'array'],
            'internal_exam.od' => ['nullable', 'array'],
            'internal_exam.od.*' => ['nullable', 'string', 'max:255'],
            'internal_exam.os' => ['nullable', 'array'],
            'internal_exam.os.*' => ['nullable', 'string', 'max:255'],
            'external_exam' => ['nullable', 'array'],
            'external_exam.od' => ['nullable', 'array'],
            'external_exam.od.*' => ['nullable', 'string', 'max:255'],
            'external_exam.os' => ['nullable', 'array'],
            'external_exam.os.*' => ['nullable', 'string', 'max:255'],
            'diagnosis' => ['nullable', 'string', 'max:1000'],
            'management_plan' => ['nullable', 'string', 'max:2000'],
            'issue_prescription' => ['nullable', 'boolean'],
            'rx_type' => ['nullable', 'string', 'in:spectacle,contact_lens'],
        ]);

        $optometrist = $request->user();
        $patient = User::findOrFail($validated['patient_id']);
        $linkedConsultation = ! empty($validated['consultation_id'])
            ? Consultation::find($validated['consultation_id'])
            : null;
        $existingExam = ! empty($validated['exam_id'])
            ? ClinicalExamination::find($validated['exam_id'])
            : $linkedConsultation?->clinicalExamination;

        $internalExam = $this->sanitizeStructuredExam(
            $validated['internal_exam'] ?? [],
            array_keys(ClinicalExamination::INTERNAL_EXAM_FIELDS)
        );
        $externalExam = $this->sanitizeStructuredExam(
            $validated['external_exam'] ?? [],
            array_keys(ClinicalExamination::EXTERNAL_EXAM_FIELDS)
        );

        $internalSummary = ClinicalExamination::formatExamSummary($internalExam, ClinicalExamination::INTERNAL_EXAM_FIELDS);
        $externalSummary = ClinicalExamination::formatExamSummary($externalExam, ClinicalExamination::EXTERNAL_EXAM_FIELDS);

        if (blank($validated['fundus_notes'] ?? null) && $internalSummary !== '') {
            $validated['fundus_notes'] = $internalSummary;
        }
        if (blank($validated['slit_lamp_notes'] ?? null) && $externalSummary !== '') {
            $validated['slit_lamp_notes'] = $externalSummary;
        }

        // Generate tamper-evident cryptographic digital signature token
        $signaturePayload = implode('|', [
            $patient->id,
            $optometrist->id,
            $validated['sph_od'] ?? '0',
            $validated['cyl_od'] ?? '0',
            $validated['sph_os'] ?? '0',
            $validated['cyl_os'] ?? '0',
            now()->timestamp,
            config('app.key'),
        ]);
        $digitalSignature = hash('sha256', $signaturePayload);

        $examData = array_merge($validated, [
            'optometrist_id' => $optometrist->id,
            'digital_signature_token' => $digitalSignature,
            'signed_at' => now(),
        ]);

        if (ClinicalExamination::hasStructuredExamColumns()) {
            $examData['internal_exam'] = $internalExam;
            $examData['external_exam'] = $externalExam;
        } else {
            unset($examData['internal_exam'], $examData['external_exam']);
        }

        unset($examData['issue_prescription'], $examData['rx_type'], $examData['consultation_id'], $examData['exam_id']);

        $exam = DB::transaction(function () use ($examData, $validated, $patient, $optometrist, $digitalSignature, $existingExam, $linkedConsultation) {
            if ($existingExam) {
                $existingExam->update($examData);
                $createdExam = $existingExam->fresh();
                AuditLog::record($optometrist, 'clinical_examination.updated_and_resigned', $createdExam);
            } else {
                $createdExam = ClinicalExamination::create($examData);
                AuditLog::record($optometrist, 'clinical_examination.signed_and_recorded', $createdExam);
            }

            if ($linkedConsultation && ! $linkedConsultation->clinical_examination_id) {
                $linkedConsultation->updateQuietly(['clinical_examination_id' => $createdExam->id]);
            }

            // Issue or update separate OD and OS prescription records if requested
            if (! empty($validated['issue_prescription'])) {
                $rxType = $validated['rx_type'] ?? 'spectacle';
                $validityYears = $rxType === 'contact_lens' ? 1 : 2;

                // OD Prescription
                if (isset($validated['sph_od']) || isset($validated['cyl_od'])) {
                    $rxOd = Prescription::updateOrCreate(
                        [
                            'examination_id' => $createdExam->id,
                            'eye' => 'OD',
                        ],
                        [
                            'user_id' => $patient->id,
                            'doctor_id' => $optometrist->id,
                            'rx_type' => $rxType,
                            'sphere' => $validated['sph_od'] ?? null,
                            'cylinder' => $validated['cyl_od'] ?? null,
                            'axis' => $validated['axis_od'] ?? null,
                            'pd' => $validated['pd'] ?? null,
                            'add' => $validated['add_od'] ?? null,
                            'notes' => 'Right eye prescription from examination #' . $createdExam->id,
                            'signature_token' => $digitalSignature,
                            'is_verified' => true,
                            'issued_at' => now()->toDateString(),
                            'expires_at' => now()->addYears($validityYears)->toDateString(),
                        ]
                    );
                    AuditLog::record($optometrist, 'prescription.od_issued', $rxOd);
                }

                // OS Prescription
                if (isset($validated['sph_os']) || isset($validated['cyl_os'])) {
                    $rxOs = Prescription::updateOrCreate(
                        [
                            'examination_id' => $createdExam->id,
                            'eye' => 'OS',
                        ],
                        [
                            'user_id' => $patient->id,
                            'doctor_id' => $optometrist->id,
                            'rx_type' => $rxType,
                            'sphere' => $validated['sph_os'] ?? null,
                            'cylinder' => $validated['cyl_os'] ?? null,
                            'axis' => $validated['axis_os'] ?? null,
                            'pd' => $validated['pd'] ?? null,
                            'add' => $validated['add_os'] ?? null,
                            'notes' => 'Left eye prescription from examination #' . $createdExam->id,
                            'signature_token' => $digitalSignature,
                            'is_verified' => true,
                            'issued_at' => now()->toDateString(),
                            'expires_at' => now()->addYears($validityYears)->toDateString(),
                        ]
                    );
                    AuditLog::record($optometrist, 'prescription.os_issued', $rxOs);
                }
            }

            // Update linked appointment to completed
            if (! empty($validated['appointment_id'])) {
                $apt = Appointment::find($validated['appointment_id']);
                if ($apt) {
                    $apt->update(['status' => 'completed']);
                    AuditLog::record($optometrist, 'appointment.status_updated:completed', $apt);
                }
            }

            // Update associated queue ticket to dispensing or completed
            $queueTicket = QueueTicket::where('patient_id', $patient->id)
                ->whereIn('status', [QueueTicket::STATUS_WAITING, QueueTicket::STATUS_IN_CONSULTATION])
                ->latest('check_in_time')
                ->first();

            if ($queueTicket) {
                $nextStatus = ! empty($validated['issue_prescription']) ? QueueTicket::STATUS_DISPENSING : QueueTicket::STATUS_COMPLETED;
                $queueTicket->update([
                    'status' => $nextStatus,
                    'completed_at' => now(),
                ]);
                AuditLog::record($optometrist, 'queue_ticket.status_updated:'.$nextStatus, $queueTicket);
            }

            return $createdExam;
        });

        $verb = $existingExam ? 'updated and re-signed' : 'recorded and digitally signed';

        return redirect()->route('admin.clinical')
            ->with('success', "Clinical examination #{$exam->id} {$verb} for {$patient->name}.");
    }

    /**
     * Normalize nested OD/OS structured findings arrays for Figure 6 Ophthalmoscopy and SLE tables.
     *
     * @param  array<string, mixed>  $raw
     * @param  list<string>  $allowedKeys
     * @return array{od: array<string, string>, os: array<string, string>}
     */
    protected function sanitizeStructuredExam(array $raw, array $allowedKeys): array
    {
        $cleaned = ['od' => [], 'os' => []];

        foreach (['od', 'os'] as $eye) {
            foreach ($allowedKeys as $key) {
                $val = trim((string) ($raw[$eye][$key] ?? ''));
                if ($val !== '') {
                    $cleaned[$eye][$key] = $val;
                }
            }
        }

        return $cleaned;
    }
}
