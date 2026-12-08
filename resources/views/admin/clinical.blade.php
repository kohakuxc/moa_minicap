@extends('admin.layout')

@section('title', 'EHR & Digital Refraction Builder')

@section('content')
@php
    $selectedConsultation = $selectedConsultation ?? null;
    $editingExam = $editingExam ?? null;
    $consultations = $consultations ?? new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 5);
    $filters = array_merge([
        'q' => '',
        'patient_type' => '',
        'status' => '',
        'date' => '',
    ], $filters ?? []);

    $preValue = function (string $oldKey, mixed $examVal = null, mixed $consultVal = null, mixed $intakeVal = null) {
        $oldVal = old($oldKey);
        if ($oldVal !== null) {
            return $oldVal;
        }
        foreach ([$examVal, $consultVal, $intakeVal] as $candidate) {
            if ($candidate !== null && $candidate !== '') {
                return $candidate;
            }
        }
        return null;
    };

    $cVaOd = $preValue('visual_acuity_od', $editingExam?->visual_acuity_od, $selectedConsultation?->manifest_od_va ?: $selectedConsultation?->va_uncorrected_od);
    $cVaOs = $preValue('visual_acuity_os', $editingExam?->visual_acuity_os, $selectedConsultation?->manifest_os_va ?: $selectedConsultation?->va_uncorrected_os);
    $cSphOd = $preValue('sph_od', $editingExam?->sph_od, $selectedConsultation?->manifest_od_sph);
    $cCylOd = $preValue('cyl_od', $editingExam?->cyl_od, $selectedConsultation?->manifest_od_cyl);
    $cAxisOd = $preValue('axis_od', $editingExam?->axis_od, $selectedConsultation?->manifest_od_axis);
    $cAddOd = $preValue('add_od', $editingExam?->add_od, $selectedConsultation?->manifest_od_add ?? $selectedConsultation?->manifest_add);
    $cSphOs = $preValue('sph_os', $editingExam?->sph_os, $selectedConsultation?->manifest_os_sph);
    $cCylOs = $preValue('cyl_os', $editingExam?->cyl_os, $selectedConsultation?->manifest_os_cyl);
    $cAxisOs = $preValue('axis_os', $editingExam?->axis_os, $selectedConsultation?->manifest_os_axis);
    $cAddOs = $preValue('add_os', $editingExam?->add_os, $selectedConsultation?->manifest_os_add ?? $selectedConsultation?->manifest_add);
    $cPd = $preValue('pd', $editingExam?->pd, $selectedConsultation?->effectiveBinocularPd());
    $cIopOd = $preValue('iop_od', $editingExam?->iop_od);
    $cIopOs = $preValue('iop_os', $editingExam?->iop_os);
    $cChiefComplaint = $preValue(
        'chief_complaint',
        $editingExam?->chief_complaint,
        $selectedConsultation?->chief_complaint ?: $selectedConsultation?->reason_for_visit,
        $selectedAppointment?->digitalIntake?->symptoms
    );
    $cDiagnosis = $preValue('diagnosis', $editingExam?->diagnosis, $selectedConsultation?->remarks ?: $selectedConsultation?->reason_for_visit);
    $cManagementPlan = $preValue('management_plan', $editingExam?->management_plan, $selectedConsultation?->remarks);

    $internalExamData = old('internal_exam', $editingExam?->internal_exam ?? []);
    $externalExamData = old('external_exam', $editingExam?->external_exam ?? []);
@endphp

<style>
    .ehr-fig6-card {
        border: 1px solid #DFD7CD;
        border-radius: 12px;
        padding: 16px;
        background: #FCFBF9;
    }
    .ehr-fig6-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        margin-bottom: 10px;
        flex-wrap: wrap;
    }
    .ehr-fig6-head h3 {
        margin: 0;
        font-size: 13px;
        font-weight: 800;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        color: #164e63;
    }
    .ehr-fig6-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12.5px;
        background: #fff;
    }
    .ehr-fig6-table th,
    .ehr-fig6-table td {
        border: 1px solid #DCD4CA;
        padding: 6px 8px;
        vertical-align: middle;
    }
    .ehr-fig6-table th {
        background: #F3ECE4;
        color: #3D342C;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        text-align: center;
    }
    .ehr-fig6-table td.ehr-param-cell {
        text-align: center;
        font-weight: 600;
        color: #3D342C;
        background: #FAF7F2;
        width: 28%;
    }
    .ehr-fig6-table td input {
        width: 100%;
        box-sizing: border-box;
        padding: 6px 8px;
        border: 1px solid #DDD4CA;
        border-radius: 6px;
        font-size: 12.5px;
        font-family: inherit;
        background: #fff;
    }
    .ehr-fig6-table td input:focus {
        outline: none;
        border-color: var(--moa-teal);
        box-shadow: 0 0 0 2px rgba(100, 188, 180, 0.2);
    }
</style>

<div class="admin-page-head arrivals-head">
    <div>
        <h1>EHR clinical exams</h1>
        <p>Consultation records archive, comprehensive patient visual assessment, binocular refraction, tonometry, fundus observations, and tamper-evident digital prescriptions.</p>
    </div>
    <div class="arrivals-head-actions">
        <a href="{{ route('admin.consultations.index') }}" class="button button-teal arrivals-btn-solid">
            <i class="bx bx-clipboard"></i> Consultations
        </a>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Please check clinical inputs:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Queue Patient Quick Picker -->
@if($queuePatients->isNotEmpty())
<div style="background: rgba(240, 186, 127, 0.18); border: 1px solid var(--moa-gold); border-radius: 12px; padding: 14px 18px; margin-bottom: 22px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
    <div>
        <strong style="color: var(--moa-bronze);">Patients In Queue Awaiting Exam:</strong>
        <span style="font-size: 13px; color: #555; margin-left: 6px;">Select to load patient chart into the clinical builder:</span>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        @foreach($queuePatients as $qp)
        <a href="{{ route('admin.clinical', ['patient_id' => $qp->patient_id, 'appointment_id' => $qp->appointment_id]) }}" class="button button-quiet" style="font-size: 12px; padding: 5px 12px; background: #fff; border-color: var(--moa-gold); {{ $selectedPatient && $selectedPatient->id == $qp->patient_id ? 'font-weight: bold; border-color: var(--moa-bronze); color: var(--moa-bronze);' : '' }}">
            <span class="ticket-badge" style="font-size: 11px; padding: 2px 5px; margin-right: 4px;">{{ $qp->ticket_number }}</span>
            {{ $qp->patient_name }}
        </a>
        @endforeach
    </div>
</div>
@endif

@if($selectedConsultation)
<section class="admin-panel" style="margin-top: 0; margin-bottom: 22px; border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.08);">
    <div class="admin-section-head" style="margin-bottom: 10px;">
        <div>
            <h2 style="font-size: 18px; margin: 0;">Loaded from Consultation {{ $selectedConsultation->record_number }}</h2>
            <p style="margin: 2px 0 0;">
                {{ $selectedConsultation->patient_name }} ({{ ucfirst($selectedConsultation->patient_type) }})
                @if($selectedConsultation->consultation_date) · {{ $selectedConsultation->consultation_date->format('M d, Y') }} @endif
            </p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('admin.consultations.show', $selectedConsultation) }}" class="button button-quiet" style="font-size: 12px; padding: 6px 12px;">
                <i class="bx bx-edit-alt"></i> Open Form
            </a>
            <a href="{{ route('admin.consultations.print', $selectedConsultation) }}" target="_blank" class="button button-quiet" style="font-size: 12px; padding: 6px 12px;">
                <i class="bx bx-printer"></i> Print
            </a>
        </div>
    </div>
    <div style="font-size: 12.5px; color: #3D342C; display: grid; gap: 4px;">
        <div><strong>AR Reading:</strong> OD {{ $selectedConsultation->formatEyeRx('ar', 'od') }} · OS {{ $selectedConsultation->formatEyeRx('ar', 'os') }}</div>
        <div><strong>Manifest Rx:</strong> OD {{ $selectedConsultation->formatEyeRx('manifest', 'od') }} · OS {{ $selectedConsultation->formatEyeRx('manifest', 'os') }}</div>
        @if($selectedConsultation->remarks)
            <div><strong>Remarks:</strong> {{ $selectedConsultation->remarks }}</div>
        @endif
    </div>
</section>
@endif

<!-- EHR Examination, Ophthalmoscopy & SLE Form -->
<section class="admin-panel" style="margin-top: 0; margin-bottom: 24px;">
    <div class="admin-section-head" style="flex-wrap: wrap; gap: 12px;">
        <div>
            <h2>{{ $editingExam ? "EHR Examination #{$editingExam->id} — Ophthalmoscopy & SLE" : 'EHR Examination — Direct Ophthalmoscopy & SLE' }}</h2>
            <p>Record refractive measurements, Internal Examination (Direct Ophthalmoscopy), External Examination (SLE), and digitally signed findings.</p>
        </div>
        @if($editingExam || $selectedConsultation || $selectedPatient)
            <a href="{{ route('admin.clinical') }}" class="button button-quiet" style="font-size: 12px; padding: 6px 12px;">
                <i class="bx bx-reset"></i> Clear Selection
            </a>
        @endif
    </div>

    <form method="POST" action="{{ route('admin.examinations.store') }}" data-admin-form data-ehr-form novalidate>
        @csrf
        @if($selectedAppointment)
            <input type="hidden" name="appointment_id" value="{{ $selectedAppointment->id }}">
        @endif
        @if($selectedConsultation)
            <input type="hidden" name="consultation_id" value="{{ $selectedConsultation->id }}">
        @endif
        @if($editingExam)
            <input type="hidden" name="exam_id" value="{{ $editingExam->id }}">
        @endif

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 18px; margin-bottom: 18px;">
            <!-- Left: Patient, VA, IOP & Assessment -->
            <div class="con-box" style="display: flex; flex-direction: column; gap: 12px;">
                <h3 class="con-box-title">Patient Chart &amp; Clinical Findings</h3>

                <label class="con-field">
                    <span class="required">Patient</span>
                    <select name="patient_id" class="con-select" required>
                        <option value="">-- Choose Patient --</option>
                        @foreach($allPatients as $pat)
                            <option value="{{ $pat->id }}" @selected((string) old('patient_id', $selectedPatient?->id) === (string) $pat->id)>
                                {{ $pat->name }} ({{ $pat->email }}{{ $pat->phone ? ' · ' . $pat->phone : '' }})
                            </option>
                        @endforeach
                    </select>
                </label>

                @if($selectedAppointment)
                    <div style="background: #F8F5F0; border: 1px solid #E5DFD7; border-radius: 8px; padding: 10px 12px; font-size: 12.5px;">
                        <strong>Linked Appointment:</strong> {{ $selectedAppointment->service }} with {{ $selectedAppointment->specialist ?: 'Optometry Team' }}
                        <br><small style="color: var(--moa-slate);">Scheduled: {{ $selectedAppointment->starts_at->format('M d, Y · g:i A') }}</small>
                        @if($selectedAppointment->digitalIntake)
                            <div style="margin-top: 6px; padding-top: 6px; border-top: 1px dashed #D8CFC4; display: grid; gap: 2px;">
                                <strong>Pre-Visit Intake:</strong>
                                <small>Symptoms: {{ $selectedAppointment->digitalIntake->symptoms ?: 'None recorded' }}</small>
                                <small>Medical History: {{ $selectedAppointment->digitalIntake->medical_history ?: 'None' }}</small>
                                <small>Glasses Wear Duration: {{ $selectedAppointment->digitalIntake->glassesWearDurationLabel() ?: 'Not specified' }}</small>
                            </div>
                        @endif
                    </div>
                @endif

                <label class="con-field">
                    Chief Complaint
                    <textarea name="chief_complaint" rows="2" data-auto-grow class="con-textarea" placeholder="e.g. Blurry distance vision, eye strain">{{ $cChiefComplaint }}</textarea>
                </label>

                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px;">
                    <label class="con-field">
                        OD Visual Acuity
                        <input type="text" maxlength="50" name="visual_acuity_od" class="con-input" placeholder="e.g. 20/20"@if($cVaOd !== null) value="{{ $cVaOd }}"@endif>
                    </label>
                    <label class="con-field">
                        OS Visual Acuity
                        <input type="text" maxlength="50" name="visual_acuity_os" class="con-input" placeholder="e.g. 20/20"@if($cVaOs !== null) value="{{ $cVaOs }}"@endif>
                    </label>
                </div>

                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px;">
                    <label class="con-field">
                        IOP OD (mmHg) <small style="font-weight: 400; color: var(--moa-slate);">(optional)</small>
                        <input type="number" step="0.5" min="0" max="80" name="iop_od" class="con-input" placeholder="e.g. 15"@if($cIopOd !== null) value="{{ $cIopOd }}"@endif>
                    </label>
                    <label class="con-field">
                        IOP OS (mmHg) <small style="font-weight: 400; color: var(--moa-slate);">(optional)</small>
                        <input type="number" step="0.5" min="0" max="80" name="iop_os" class="con-input" placeholder="e.g. 15"@if($cIopOs !== null) value="{{ $cIopOs }}"@endif>
                    </label>
                </div>

                <label class="con-field">
                    Clinical Assessment &amp; Diagnosis
                    <textarea name="diagnosis" rows="2" data-auto-grow class="con-textarea" placeholder="e.g. Compound Myopic Astigmatism OU">{{ $cDiagnosis }}</textarea>
                </label>

                <label class="con-field">
                    Management Plan &amp; Instructions
                    <textarea name="management_plan" rows="2" data-auto-grow class="con-textarea" placeholder="e.g. Prescribe corrective lenses with anti-reflective coating; follow up in 3 months.">{{ $cManagementPlan }}</textarea>
                </label>
            </div>

            <!-- Right: Refraction Values -->
            <div class="con-box" style="display: flex; flex-direction: column; gap: 14px;">
                <h3 class="con-box-title">Objective &amp; Manifest Refraction</h3>

                <table class="con-rx-table">
                    <thead>
                        <tr>
                            <th style="width: 72px;">Eye</th>
                            <th>SPH</th>
                            <th>CYL</th>
                            <th>AXIS</th>
                            <th>ADD</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>OD (Right)</strong></td>
                            <td><input type="number" step="0.25" min="-30" max="30" name="sph_od" placeholder="-1.50"@if($cSphOd !== null) value="{{ $cSphOd }}"@endif></td>
                            <td><input type="number" step="0.25" min="-30" max="0" name="cyl_od" placeholder="-0.75"@if($cCylOd !== null) value="{{ $cCylOd }}"@endif></td>
                            <td><input type="number" name="axis_od" min="0" max="180" placeholder="90"@if($cAxisOd !== null) value="{{ $cAxisOd }}"@endif></td>
                            <td><input type="number" step="0.25" min="0" max="10" name="add_od" placeholder="+1.25"@if($cAddOd !== null) value="{{ $cAddOd }}"@endif></td>
                        </tr>
                        <tr>
                            <td><strong>OS (Left)</strong></td>
                            <td><input type="number" step="0.25" min="-30" max="30" name="sph_os" placeholder="-1.75"@if($cSphOs !== null) value="{{ $cSphOs }}"@endif></td>
                            <td><input type="number" step="0.25" min="-30" max="0" name="cyl_os" placeholder="-0.50"@if($cCylOs !== null) value="{{ $cCylOs }}"@endif></td>
                            <td><input type="number" name="axis_os" min="0" max="180" placeholder="85"@if($cAxisOs !== null) value="{{ $cAxisOs }}"@endif></td>
                            <td><input type="number" step="0.25" min="0" max="10" name="add_os" placeholder="+1.25"@if($cAddOs !== null) value="{{ $cAddOs }}"@endif></td>
                        </tr>
                    </tbody>
                </table>

                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px;">
                    <label class="con-field">
                        Pupillary Distance (PD mm)
                        <input type="number" step="0.5" min="20" max="100" name="pd" placeholder="e.g. 63.5"@if($cPd !== null) value="{{ $cPd }}"@endif class="con-input">
                    </label>
                    <label class="con-field">
                        Rx Modality
                        <select name="rx_type" class="con-select">
                            <option value="spectacle" @selected(old('rx_type', 'spectacle') === 'spectacle')>Spectacle Lenses</option>
                            <option value="contact_lens" @selected(old('rx_type') === 'contact_lens')>Contact Lens Fitting</option>
                        </select>
                    </label>
                </div>

                <div style="background: rgba(100, 188, 180, 0.12); border: 1px solid rgba(100, 188, 180, 0.35); border-radius: 10px; padding: 12px 14px; font-size: 12px; color: #164e63; line-height: 1.5; margin-top: auto;">
                    <div style="font-weight: 700; margin-bottom: 3px;"><i class="bx bx-check-shield"></i> Digital Clinical Signature &amp; Tamper-Evident Seal</div>
                    Signed by <strong>{{ auth()->user()->name }}</strong>. Submitting generates a SHA-256 cryptographic signature recorded in the clinic audit trail.
                </div>
            </div>
        </div>

        <!-- Figure 6 Tables: Internal Examination (Direct Ophthalmoscopy) & External Examination (SLE) -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 18px; margin-bottom: 18px;">
            <div class="ehr-fig6-card" data-fig6-section="internal">
                <div class="ehr-fig6-head">
                    <h3>Internal Examination (Direct Ophthalmoscopy)</h3>
                    <button type="button" class="con-copy-btn" data-fill-nsf="internal">
                        <i class="bx bx-check-double"></i> Mark All NSF
                    </button>
                </div>
                <table class="ehr-fig6-table">
                    <thead>
                        <tr>
                            <th>OD (Right Eye)</th>
                            <th>Finding</th>
                            <th>OS (Left Eye)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(\App\Models\ClinicalExamination::INTERNAL_EXAM_FIELDS as $fieldKey => $fieldLabel)
                            <tr>
                                <td>
                                    <input type="text"
                                           maxlength="255"
                                           name="internal_exam[od][{{ $fieldKey }}]"
                                           value="{{ $internalExamData['od'][$fieldKey] ?? '' }}"
                                           placeholder="e.g. NSF / Normal"
                                           data-fig6-group="internal"
                                           aria-label="Internal Examination OD {{ $fieldLabel }}">
                                </td>
                                <td class="ehr-param-cell">{{ $fieldLabel }}</td>
                                <td>
                                    <input type="text"
                                           maxlength="255"
                                           name="internal_exam[os][{{ $fieldKey }}]"
                                           value="{{ $internalExamData['os'][$fieldKey] ?? '' }}"
                                           placeholder="e.g. NSF / Normal"
                                           data-fig6-group="internal"
                                           aria-label="Internal Examination OS {{ $fieldLabel }}">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="ehr-fig6-card" data-fig6-section="external" style="display: flex; flex-direction: column; justify-content: space-between; gap: 12px;">
                <div>
                    <div class="ehr-fig6-head">
                        <h3>External Examination (SLE)</h3>
                        <button type="button" class="con-copy-btn" data-fill-nsf="external">
                            <i class="bx bx-check-double"></i> Mark All NSF
                        </button>
                    </div>
                    <table class="ehr-fig6-table">
                        <thead>
                            <tr>
                                <th>OD (Right Eye)</th>
                                <th>Finding</th>
                                <th>OS (Left Eye)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(\App\Models\ClinicalExamination::EXTERNAL_EXAM_FIELDS as $fieldKey => $fieldLabel)
                                <tr>
                                    <td>
                                        <input type="text"
                                               maxlength="255"
                                               name="external_exam[od][{{ $fieldKey }}]"
                                               value="{{ $externalExamData['od'][$fieldKey] ?? '' }}"
                                               placeholder="e.g. NSF / Clear"
                                               data-fig6-group="external"
                                               aria-label="External Examination OD {{ $fieldLabel }}">
                                    </td>
                                    <td class="ehr-param-cell">{{ $fieldLabel }}</td>
                                    <td>
                                        <input type="text"
                                               maxlength="255"
                                               name="external_exam[os][{{ $fieldKey }}]"
                                               value="{{ $externalExamData['os'][$fieldKey] ?? '' }}"
                                               placeholder="e.g. NSF / Clear"
                                               data-fig6-group="external"
                                               aria-label="External Examination OS {{ $fieldLabel }}">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div style="border-top: 1px dashed #DFD7CD; padding-top: 12px; font-size: 12px; color: var(--moa-slate);">
                    <strong>Tip:</strong> All 9 Direct Ophthalmoscopy rows (<code>ROR</code> through <code>Fundus Background</code>) and both External SLE rows (<code>Eyelashes</code> and <code>Meibomian Gland (Orifice)</code>) match the clinic's paper Optometry Consultation Form.
                </div>
            </div>
        </div>

        <div style="padding-top: 14px; border-top: 1px solid #EBE4DC; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">
                <input type="checkbox" name="issue_prescription" value="1" @checked(old('issue_prescription', true)) style="width: 17px; height: 17px;">
                Sign &amp; issue prescription to patient vault
            </label>
            <button type="submit" class="button button-teal arrivals-btn-solid" data-admin-submit style="padding: 10px 22px;">
                <i class="bx bx-check-shield"></i>
                <span>{{ $editingExam ? 'Update & Re-Sign Examination' : 'Sign & Record Examination' }}</span>
            </button>
        </div>
    </form>
</section>

<!-- Consultation Records Archive & Search -->
<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head">
        <div>
            <h2>Consultation records</h2>
            <p>Search completed and active consultation records by patient name, record number, or contact number.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.clinical') }}" class="con-filter-form">
        <input type="text" name="q" class="con-input" value="{{ $filters['q'] }}" placeholder="Search patient name, record no., contact no.">
        <select name="patient_type" class="con-select">
            <option value="">All Types</option>
            <option value="new" @selected($filters['patient_type'] === 'new')>New Patients</option>
            <option value="old" @selected($filters['patient_type'] === 'old')>Old Patients</option>
        </select>
        <select name="status" class="con-select">
            <option value="">All Statuses</option>
            <option value="intake" @selected($filters['status'] === 'intake')>Intake / Pending</option>
            <option value="completed" @selected($filters['status'] === 'completed')>Completed</option>
        </select>
        <input type="date" name="date" class="con-input" value="{{ $filters['date'] }}">
        <div style="display: flex; gap: 6px;">
            <button type="submit" class="button button-quiet">Filter</button>
            @if(array_filter($filters))
                <a href="{{ route('admin.clinical') }}" class="button button-quiet">Reset</a>
            @endif
        </div>
    </form>

    <div class="admin-record-list">
        @forelse($consultations as $item)
            <div class="admin-record" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap;">
                <div style="flex: 1; min-width: 260px;">
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <strong style="font-size: 15px;">{{ $item->patient_name }}</strong>
                        <span class="staff-role-badge">{{ $item->record_number }}</span>
                        <span class="con-pill {{ $item->patient_type === 'old' ? 'con-pill-old' : 'con-pill-new' }}">
                            {{ ucfirst($item->patient_type) }}
                        </span>
                        <span class="con-pill {{ $item->status === 'completed' ? 'con-pill-completed' : 'con-pill-intake' }}">
                            {{ $item->status === 'completed' ? 'Completed' : 'Intake' }}
                        </span>
                        <span style="font-size: 12px; color: var(--moa-slate);">
                            {{ $item->consultation_date?->format('M d, Y') }}
                            @if($item->contact_no) · {{ $item->contact_no }} @endif
                        </span>
                    </div>
                    @if($item->reason_for_visit || $item->chief_complaint)
                        <p style="margin: 6px 0 4px; font-size: 13px; color: #3D342C;">
                            @if($item->reason_for_visit) <strong>Visit:</strong> {{ $item->reason_for_visit }} @endif
                            @if($item->chief_complaint) · <strong>CC:</strong> {{ \Illuminate\Support\Str::limit($item->chief_complaint, 90) }} @endif
                        </p>
                    @endif
                    <div style="font-size: 12px; color: var(--moa-slate);">
                        <strong>Manifest OD:</strong> {{ $item->formatEyeRx('manifest', 'od') }}
                        · <strong>OS:</strong> {{ $item->formatEyeRx('manifest', 'os') }}
                        @if($item->manifest_add) · <strong>ADD:</strong> +{{ number_format((float) $item->manifest_add, 2) }} @endif
                        @if($item->remarks) · <em>{{ \Illuminate\Support\Str::limit($item->remarks, 60) }}</em> @endif
                    </div>
                </div>
                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                    @if($item->patient_id)
                        <a href="{{ route('admin.dispensing', ['patient_id' => $item->patient_id]) }}" class="button button-quiet" style="font-size: 12px; padding: 6px 12px;">
                            <i class="bx bx-cart"></i> Frame &amp; Billing
                        </a>
                    @endif
                    <a href="{{ route('admin.consultations.show', $item) }}" class="button button-quiet" style="font-size: 12px; padding: 6px 12px;">
                        <i class="bx bx-edit-alt"></i> Open
                    </a>
                    <a href="{{ route('admin.consultations.print', $item) }}" target="_blank" class="button button-quiet" style="font-size: 12px; padding: 6px 12px;">
                        <i class="bx bx-printer"></i> Print
                    </a>
                </div>
            </div>
        @empty
            <div class="admin-empty">No consultation records match your filters yet.</div>
        @endforelse
    </div>

    @if($consultations->hasPages())
        <div style="margin-top: 14px;">
            {{ $consultations->links() }}
        </div>
    @endif
</section>

<!-- Recent Examinations Log -->
<section class="admin-panel" style="margin-top: 24px;">
    <div class="admin-section-head">
        <div>
            <h2>Recent clinical examinations</h2>
            <p>Archived examination records and digitally signed refractive data.</p>
        </div>
    </div>

    <div class="admin-record-list">
        @forelse($recentExaminations as $exam)
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: flex-start;">
            <div style="flex: 1;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <strong style="font-size: 15px;">{{ $exam->patient->name }}</strong>
                    <span class="staff-role-badge">Exam #{{ $exam->id }}</span>
                    <span style="font-size: 12px; color: var(--moa-slate);">
                        by Dr. {{ $exam->optometrist->name }} on {{ $exam->created_at->format('M d, Y · g:i A') }}
                    </span>
                </div>
                <p style="margin: 6px 0 4px; font-size: 13px;">
                    <strong>OD:</strong> SPH {{ $exam->sph_od ?? '—' }} · CYL {{ $exam->cyl_od ?? '—' }} · AXIS {{ $exam->axis_od ?? '—' }} | 
                    <strong>OS:</strong> SPH {{ $exam->sph_os ?? '—' }} · CYL {{ $exam->cyl_os ?? '—' }} · AXIS {{ $exam->axis_os ?? '—' }} | 
                    <strong>PD:</strong> {{ $exam->pd ?? '—' }} mm | 
                    <strong>IOP:</strong> {{ $exam->iop_od ?? '—' }}/{{ $exam->iop_os ?? '—' }} mmHg
                </p>
                @if($exam->diagnosis)
                    <div style="font-size: 12px; color: #555;"><em>Diagnosis: {{ $exam->diagnosis }}</em></div>
                @endif
                @php
                    $intSummary = \App\Models\ClinicalExamination::formatExamSummary($exam->internal_exam, \App\Models\ClinicalExamination::INTERNAL_EXAM_FIELDS);
                    $extSummary = \App\Models\ClinicalExamination::formatExamSummary($exam->external_exam, \App\Models\ClinicalExamination::EXTERNAL_EXAM_FIELDS);
                @endphp
                @if($intSummary !== '')
                    <div style="font-size: 11.5px; color: #3D342C; margin-top: 3px;"><strong>Direct Ophthalmoscopy:</strong> {{ \Illuminate\Support\Str::limit($intSummary, 140) }}</div>
                @endif
                @if($extSummary !== '')
                    <div style="font-size: 11.5px; color: #3D342C; margin-top: 2px;"><strong>External Exam (SLE):</strong> {{ $extSummary }}</div>
                @endif
                @if($exam->digital_signature_token)
                    <small style="color: var(--moa-slate); font-family: monospace; font-size: 11px;">
                        Token: {{ substr($exam->digital_signature_token, 0, 24) }}...
                    </small>
                @endif
            </div>
            <div style="text-align: right; display: flex; flex-direction: column; align-items: flex-end; gap: 6px;">
                <span class="record-status" style="background: rgba(100, 188, 180, 0.15); color: #164e63;">
                    <i class="bx bx-check-shield"></i> Signed
                </span>
                <a href="{{ route('admin.clinical', ['exam_id' => $exam->id]) }}" class="button button-quiet" style="font-size: 11px; padding: 4px 10px;">
                    <i class="bx bx-edit-alt"></i> Edit / Ophthalmoscopy
                </a>
            </div>
        </div>
        @empty
        <div class="admin-empty">No clinical examinations recorded yet.</div>
        @endforelse
    </div>
    @if($recentExaminations->hasPages())
        <div style="margin-top: 14px;">
            {{ $recentExaminations->links() }}
        </div>
    @endif
</section>
@endsection

@push('modals')
<div class="modal-backdrop req-modal-backdrop" data-ehr-incomplete-modal hidden>
    <section class="modal req-modal ehr-incomplete-modal" role="dialog" aria-modal="true" aria-labelledby="ehr-incomplete-title" aria-describedby="ehr-incomplete-desc">
        <button class="modal-close" type="button" data-close-ehr-modal aria-label="Close alert">&times;</button>
        <div class="ehr-modal-kicker">
            <i class="bx bx-error-circle"></i> Incomplete Clinical Record
        </div>
        <h2 id="ehr-incomplete-title">Please fill all text boxes</h2>
        <p id="ehr-incomplete-desc" class="req-modal-sub">
            All clinical examination fields and text boxes must be filled in before you can sign and record this examination.
        </p>

        <div class="ehr-missing-box">
            <strong data-ehr-missing-count>Empty fields remaining:</strong>
            <ul class="ehr-missing-list" data-ehr-missing-list></ul>
        </div>

        <div class="req-modal-actions">
            <button type="button" class="button button-teal arrivals-btn-solid" data-close-ehr-modal>
                <i class="bx bx-edit-alt"></i> Fill Missing Fields
            </button>
        </div>
    </section>
</div>
@endpush

@push('scripts')
<script>
    (() => {
        const form = document.querySelector('[data-ehr-form]');
        const backdrop = document.querySelector('[data-ehr-incomplete-modal]');
        if (!form || !backdrop) return;

        const missingList = backdrop.querySelector('[data-ehr-missing-list]');
        const missingCount = backdrop.querySelector('[data-ehr-missing-count]');
        let firstMissingField = null;

        const OPTIONAL_FIELDS = new Set(['add_od', 'add_os', 'iop_od', 'iop_os']);

        const FIELD_LABELS = {
            patient_id: 'Patient',
            chief_complaint: 'Chief Complaint',
            visual_acuity_od: 'OD Visual Acuity',
            visual_acuity_os: 'OS Visual Acuity',
            sph_od: 'OD Sphere (SPH)',
            cyl_od: 'OD Cylinder (CYL)',
            axis_od: 'OD Axis (0-180°)',
            add_od: 'OD Add (ADD)',
            sph_os: 'OS Sphere (SPH)',
            cyl_os: 'OS Cylinder (CYL)',
            axis_os: 'OS Axis (0-180°)',
            add_os: 'OS Add (ADD)',
            pd: 'Pupillary Distance (PD mm)',
            diagnosis: 'Clinical Assessment & Diagnosis',
            management_plan: 'Management Plan & Instructions',
        };

        document.querySelectorAll('[data-fill-nsf]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const group = btn.dataset.fillNsf;
                form.querySelectorAll(`[data-fig6-group="${group}"]`).forEach((input) => {
                    if (input.value.trim() === '') {
                        input.value = 'NSF';
                        input.classList.remove('is-ehr-missing');
                    }
                });
            });
        });

        const getFieldLabel = (el) => {
            if (el.getAttribute('aria-label')) return el.getAttribute('aria-label');
            if (FIELD_LABELS[el.name]) return FIELD_LABELS[el.name];
            const label = el.closest('label');
            if (!label) return el.name || 'Field';
            const clone = label.cloneNode(true);
            clone.querySelectorAll('input, select, textarea, small').forEach((child) => child.remove());
            return clone.textContent.replace(/\s+/g, ' ').trim() || el.name;
        };

        const getRequiredFields = () => Array.from(
            form.querySelectorAll('select[name="patient_id"], input[type="text"], input[type="number"], textarea')
        ).filter((el) => !OPTIONAL_FIELDS.has(el.name));

        const openModal = (missing) => {
            firstMissingField = missing[0]?.el || null;
            if (missingCount) {
                missingCount.textContent = `${missing.length} empty ${missing.length === 1 ? 'field' : 'fields'} remaining:`;
            }
            if (missingList) {
                missingList.innerHTML = '';
                missing.forEach(({ label }) => {
                    const li = document.createElement('li');
                    li.textContent = label;
                    missingList.appendChild(li);
                });
            }

            backdrop.hidden = false;
            document.body.style.overflow = 'hidden';
            requestAnimationFrame(() => {
                backdrop.classList.add('is-open');
                backdrop.querySelector('[data-close-ehr-modal]:not(.modal-close)')?.focus();
            });
        };

        const closeModal = () => {
            backdrop.classList.remove('is-open');
            document.body.style.overflow = '';
            window.setTimeout(() => {
                if (!backdrop.classList.contains('is-open')) {
                    backdrop.hidden = true;
                    if (firstMissingField) {
                        firstMissingField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        firstMissingField.focus({ preventScroll: true });
                    }
                }
            }, 220);
        };

        form.addEventListener('submit', (event) => {
            if (form.dataset.guardConfirmed === '1') {
                return;
            }

            const missing = [];

            getRequiredFields().forEach((el) => {
                const isEmpty = (el.value ?? '').trim() === '';
                el.classList.toggle('is-ehr-missing', isEmpty);
                if (isEmpty) {
                    missing.push({ el, label: getFieldLabel(el) });
                }
            });

            if (missing.length > 0) {
                event.preventDefault();
                openModal(missing);
                return;
            }

            if (window.MOAFormGuard) {
                event.preventDefault();
                window.MOAFormGuard.confirmForm(form, {
                    kicker: 'Sign Clinical Examination',
                    title: 'Confirm clinical details',
                    subtitle: 'All clinical text boxes are filled. Please confirm all examination details before signing and saving.',
                    buttonText: 'Confirm & Sign Record',
                    onConfirm: () => {
                        form.dataset.guardConfirmed = '1';
                        form.submit();
                    },
                });
            }
        });

        form.addEventListener('input', (event) => {
            if (event.target.classList?.contains('is-ehr-missing') && event.target.value.trim() !== '') {
                event.target.classList.remove('is-ehr-missing');
            }
        });

        form.addEventListener('change', (event) => {
            if (event.target.classList?.contains('is-ehr-missing') && event.target.value.trim() !== '') {
                event.target.classList.remove('is-ehr-missing');
            }
        });

        backdrop.querySelectorAll('[data-close-ehr-modal]').forEach((btn) => {
            btn.addEventListener('click', closeModal);
        });

        backdrop.addEventListener('click', (event) => {
            if (event.target === backdrop) {
                closeModal();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !backdrop.hidden) {
                closeModal();
            }
        });
    })();
</script>
@endpush

