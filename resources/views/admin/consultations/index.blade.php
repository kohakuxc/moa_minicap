@extends('admin.layout')

@section('title', 'Optometry Consultations')

@section('content')
@php
    $canEditClinical = auth()->user()->isOptometrist();
    $isEditing = $editingConsultation !== null;
    $queueFilter = $queueFilter ?? '';
    $showForm = $showForm ?? $isEditing;
    $isActiveConsultation = $showForm && (! $isEditing || $editingConsultation->status !== \App\Models\Consultation::STATUS_COMPLETED);
    $waitingCount = $stats['waiting'] ?? 0;
    $inConsultationCount = $stats['in_consultation'] ?? 0;
    $completedTodayCount = $stats['completed_today'] ?? ($stats['completed'] ?? 0);
    $totalCount = $stats['total'] ?? 0;
    $todayDate = now()->toDateString();
    $isCompletedTodayActive = ($filters['status'] ?? '') === 'completed' && ($filters['date'] ?? '') === $todayDate;
    $isAllActive = $queueFilter === '' && ! array_filter($filters ?? []);

    $formAction = $isEditing
        ? route('admin.consultations.update', $editingConsultation)
        : route('admin.consultations.store');
    $val = function (string $key, $default = '') use ($editingConsultation, $prefill) {
        if (old($key) !== null) {
            return old($key);
        }
        if ($editingConsultation) {
            $attr = $editingConsultation->{$key};
            if ($attr instanceof \Carbon\CarbonInterface) {
                return $attr->toDateString();
            }
            return $attr ?? $default;
        }
        return $prefill[$key] ?? $default;
    };
@endphp

<style>
    .con-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 18px; }
    .con-field { display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; color: #3D342C; }
    .con-input, .con-textarea, .con-select {
        padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;
        font-family: inherit; width: 100%; box-sizing: border-box; background: #fff;
    }
    .con-input::placeholder, .con-textarea::placeholder, .con-rx-table td input::placeholder {
        color: rgba(61, 52, 44, 0.42);
    }
    .con-select, input[type="date"].con-input { height: 37px; }
    .con-input:disabled, .con-textarea:disabled, .con-select:disabled {
        background: #F5F2ED; color: #6E655D; cursor: not-allowed;
    }
    .con-box {
        border: 1px solid #DFD7CD; border-radius: 12px; padding: 16px; background: #FCFBF9;
    }
    .con-box-title {
        font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px;
        color: var(--moa-bronze); margin: 0 0 10px; display: flex; align-items: center; justify-content: space-between;
        flex-wrap: wrap; gap: 8px;
    }
    .con-rx-table { width: 100%; border-collapse: collapse; font-size: 12px; }
    .con-rx-table th {
        text-align: center; font-size: 11px; text-transform: uppercase; color: var(--moa-bronze);
        padding: 6px 4px; background: #F3ECE4; border: 1px solid #DFD7CD;
    }
    .con-rx-table td { padding: 5px 4px; border: 1px solid #DFD7CD; background: #fff; }
    .con-rx-table td input {
        width: 100%; min-width: 54px; padding: 5px 6px; border: 1px solid #DFD7CD; border-radius: 6px;
        font-size: 12px; text-align: center; box-sizing: border-box;
    }
    .con-rx-table td input:disabled { background: #F5F2ED; color: #6E655D; }
    .con-pill {
        display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700;
        text-transform: uppercase; white-space: nowrap;
    }
    .con-pill-new { background: rgba(100, 188, 180, 0.18); color: #164E63; }
    .con-pill-old { background: rgba(240, 186, 127, 0.25); color: #7A5530; }
    .con-pill-intake { background: rgba(217, 119, 6, 0.15); color: #92400E; }
    .con-pill-completed { background: rgba(22, 163, 74, 0.14); color: #166534; }
    .con-kpi-grid {
        display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 12px; margin-bottom: 20px;
    }
    .con-kpi-link {
        display: flex; flex-direction: column; gap: 4px; padding: 15px 18px; border-radius: 12px;
        background: #fff; border: 1px solid #e2e8f6; text-decoration: none; color: inherit;
        transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
    }
    .con-kpi-link:hover {
        transform: translateY(-2px); border-color: #b7c8ee; box-shadow: 0 8px 20px rgba(3, 18, 115, 0.06);
    }
    .con-kpi-link.is-active {
        border-color: #4169e1; background: #f5f8ff; box-shadow: 0 6px 18px rgba(65, 105, 225, 0.12);
    }
    .con-kpi-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #5b6b92; display: flex; justify-content: space-between; align-items: center; }
    .con-kpi-val { font: 600 28px/1.1 "Alegreya SC", serif; color: var(--ink); }
    .con-kpi-sub { font-size: 11.5px; color: #6b7a9e; }
    .con-waiting-card {
        background: #fff; border: 1px solid #e2e8f6; border-radius: 14px; padding: 18px 20px; margin-bottom: 22px;
    }
    .con-waiting-head {
        display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px;
    }
    .con-waiting-head h2 { margin: 0; font: 500 22px/1.15 "Alegreya SC", serif; color: var(--ink); }
    .con-waiting-list { display: grid; gap: 10px; }
    .con-waiting-row {
        display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;
        padding: 12px 14px; border-radius: 11px; border: 1px solid #e6ecf8; background: #fbfcff;
        transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }
    .con-waiting-row:hover { border-color: #c5d4f7; box-shadow: 0 4px 12px rgba(3, 18, 115, 0.05); }
    .con-waiting-left { display: flex; align-items: center; gap: 12px; flex: 1; min-width: 240px; }
    .con-copy-actions { display: inline-flex; gap: 6px; align-items: center; }
    .con-copy-btn {
        display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 6px;
        border: 1px solid #d5cbc0; background: #fff; color: var(--moa-bronze); font-size: 11px; font-weight: 700;
        text-transform: none; letter-spacing: 0; cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease;
    }
    .con-copy-btn:hover { background: #faf5ee; border-color: var(--moa-bronze); }
</style>

<div class="admin-page-head arrivals-head">
    <div>
        <h1>Optometry <em>consultations.</em></h1>
        <p>Start consultations for checked-in patients, compare habitual vs. manifest refraction, and save directly to permanent patient, EHR, and prescription records.</p>
    </div>
    <div class="arrivals-head-actions">
        @if($isEditing)
            <a href="{{ route('admin.consultations.print', $editingConsultation) }}" target="_blank" class="button arrivals-btn-outline">
                <i class="bx bx-printer"></i> Print Consultation Form
            </a>
            @if($canEditClinical)
                <a href="{{ route('admin.clinical', ['consultation_id' => $editingConsultation->id]) }}" class="button arrivals-btn-outline">
                    <i class="bx bx-pulse"></i> Send to EHR &amp; Refraction
                </a>
                @if($editingConsultation->patient_id)
                    <a href="{{ route('admin.dispensing', ['patient_id' => $editingConsultation->patient_id]) }}" class="button arrivals-btn-outline">
                        <i class="bx bx-cart"></i> Order Frame, Lens &amp; Bill
                    </a>
                @endif
            @endif
            <a href="{{ route('admin.consultations.index') }}" class="button arrivals-btn-outline">
                <i class="bx bx-arrow-back"></i> Back to Waiting List
            </a>
        @elseif($showForm)
            <a href="{{ route('admin.consultations.index') }}" class="button arrivals-btn-outline">
                <i class="bx bx-x"></i> Close Form
            </a>
        @endif
        <a href="{{ route('admin.appointments.index') }}" class="button button-teal arrivals-btn-solid">
            <i class="bx bx-calendar-check"></i> Awaiting Arrivals
        </a>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback arrivals-feedback-success" role="status">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Please check consultation inputs:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Clickable Status KPI Strip -->
<div class="con-kpi-grid" aria-label="Consultation status filters">
    <a href="{{ route('admin.consultations.index', ['queue_status' => 'waiting']) }}"
       class="con-kpi-link {{ $queueFilter === 'waiting' ? 'is-active' : '' }}">
        <span class="con-kpi-label"><span>Waiting</span><i class="bx bx-time-five" style="color: #d97706;"></i></span>
        <strong class="con-kpi-val">{{ $waitingCount }}</strong>
        <span class="con-kpi-sub">Checked-in &amp; ready for doctor</span>
    </a>
    <a href="{{ route('admin.consultations.index', ['queue_status' => 'in_consultation']) }}"
       class="con-kpi-link {{ $queueFilter === 'in_consultation' ? 'is-active' : '' }}">
        <span class="con-kpi-label"><span>In Consultation</span><i class="bx bx-user-voice" style="color: #4169e1;"></i></span>
        <strong class="con-kpi-val">{{ $inConsultationCount }}</strong>
        <span class="con-kpi-sub">Currently being examined</span>
    </a>
    <a href="{{ route('admin.consultations.index', ['status' => 'completed', 'date' => $todayDate]) }}"
       class="con-kpi-link {{ $isCompletedTodayActive ? 'is-active' : '' }}">
        <span class="con-kpi-label"><span>Completed Today</span><i class="bx bx-check-circle" style="color: #16a34a;"></i></span>
        <strong class="con-kpi-val">{{ $completedTodayCount }}</strong>
        <span class="con-kpi-sub">Saved to permanent records</span>
    </a>
    <a href="{{ route('admin.consultations.index') }}"
       class="con-kpi-link {{ $isAllActive ? 'is-active' : '' }}">
        <span class="con-kpi-label"><span>All Records</span><i class="bx bx-folder-open" style="color: var(--moa-bronze);"></i></span>
        <strong class="con-kpi-val">{{ $totalCount }}</strong>
        <span class="con-kpi-sub">Show full archive</span>
    </a>
</div>

<!-- Waiting for Doctor Queue (Always at the Very Top) -->
<section class="con-waiting-card" aria-label="Waiting for doctor">
    <div class="con-waiting-head">
        <div>
            <h2>
                @if($queueFilter === 'waiting')
                    Waiting for Doctor
                @elseif($queueFilter === 'in_consultation')
                    Currently In Consultation
                @else
                    Waiting for Doctor
                @endif
            </h2>
            <p style="margin: 2px 0 0; font-size: 12.5px; color: #5b6b92;">
                Checked-in scheduled appointments ready for optometry examination.
            </p>
        </div>
        @if($queueFilter !== '')
            <a href="{{ route('admin.consultations.index') }}" class="button arrivals-btn-outline" style="min-height: 32px; padding: 5px 12px; font-size: 12px;">Show All Active</a>
        @endif
    </div>

    <div class="con-waiting-list">
        @forelse($queuePatients as $qp)
            @php
                $reasonText = $qp->appointment?->service
                    ?? $qp->clinicService?->name
                    ?? 'Scheduled Eye Care Visit';
                $intakeSymptoms = $qp->appointment?->digitalIntake?->symptoms;
                $isInConsult = $qp->status === \App\Models\QueueTicket::STATUS_IN_CONSULTATION;
            @endphp
            <div class="con-waiting-row">
                <div class="con-waiting-left">
                    <span class="ticket-badge" style="font-size: 13px; padding: 6px 10px;">{{ $qp->ticket_number }}</span>
                    <div style="min-width: 0;">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <strong style="font-size: 15px; color: var(--ink);">{{ $qp->patient_name }}</strong>
                            <span class="con-pill {{ $isInConsult ? 'con-pill-new' : 'con-pill-intake' }}">
                                {{ $isInConsult ? 'In Consultation' : 'Waiting' }}
                            </span>
                        </div>
                        <div style="font-size: 12.5px; color: #364772; margin-top: 2px;">
                            <strong>Reason:</strong> {{ $reasonText }}
                            @if($intakeSymptoms)
                                &middot; <em>{{ \Illuminate\Support\Str::limit($intakeSymptoms, 70) }}</em>
                            @endif
                        </div>
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.consultations.start', $qp) }}" style="margin: 0;">
                    @csrf
                    <button type="submit" class="button button-teal arrivals-btn-solid" style="padding: 8px 16px; font-size: 12.5px;">
                        <i class="bx {{ $isInConsult ? 'bx-edit-alt' : 'bx-play-circle' }}"></i>
                        <span>{{ $isInConsult ? 'Resume Consultation' : 'Start Consultation' }}</span>
                    </button>
                </form>
            </div>
        @empty
            <div class="admin-empty" style="padding: 18px 12px;">
                No checked-in patients waiting right now. Check in arriving patients on <a href="{{ route('admin.appointments.index') }}" style="text-decoration: underline; color: var(--bronze);">Awaiting Arrivals</a>.
            </div>
        @endforelse
    </div>
</section>

<!-- Optometry Consultation Form (Hidden by Default until Start Consultation or Record Open) -->
@if($showForm)
<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head" style="border-bottom: 2px solid var(--moa-bronze); padding-bottom: 12px; margin-bottom: 18px;">
        <div>
            <h2 style="margin-bottom: 2px;">
                {{ $isEditing ? 'Consultation Record: ' . $editingConsultation->record_number : 'Active Consultation Form' }}
            </h2>
            <p>Patient details and habitual eye grade are pre-loaded automatically. Enter AR Reading, VA, Manifest Refraction, and Remarks, then click Save &amp; Complete Consultation.</p>
        </div>
        <div style="display: flex; gap: 8px; align-items: center;">
            @php($badgeType = $val('patient_type', 'new'))
            <span class="con-pill {{ $badgeType === 'old' ? 'con-pill-old' : 'con-pill-new' }}">
                {{ ucfirst($badgeType) }} Patient
            </span>
            @if($isEditing)
                <span class="con-pill {{ $editingConsultation->status === 'completed' ? 'con-pill-completed' : 'con-pill-intake' }}">
                    {{ $editingConsultation->status === 'completed' ? 'Completed' : 'Intake' }}
                </span>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ $formAction }}" data-admin-form data-consultation-form novalidate>
        @csrf
        @if($isEditing)
            @method('PATCH')
        @endif

        <input type="hidden" name="appointment_id" value="{{ $val('appointment_id') }}">
        <input type="hidden" name="queue_ticket_id" value="{{ $val('queue_ticket_id') }}">

        <!-- Top Form Header: Patient Link, Old/New, Date, Record No. -->
        <div style="display: grid; grid-template-columns: minmax(220px, 2fr) auto 1fr 1fr; gap: 14px; align-items: end; background: #FAF7F2; border: 1px solid #E5DFD7; border-radius: 10px; padding: 14px; margin-bottom: 18px;">
            <label class="con-field">
                Scheduled Patient
                <select name="patient_id" id="con_patient_select" class="con-select">
                    <option value="">-- Select Registered Patient --</option>
                    @foreach($allPatients as $pat)
                        <option value="{{ $pat->id }}"
                                data-name="{{ $pat->name }}"
                                data-phone="{{ $pat->phone }}"
                                data-address="{{ $pat->address }}"
                                data-dob="{{ $pat->date_of_birth?->toDateString() }}"
                                data-returning="{{ isset($returningPatientIds[$pat->id]) ? '1' : '0' }}"
                                @selected((string) $val('patient_id') === (string) $pat->id)>
                            {{ $pat->name }} ({{ $pat->phone ?: $pat->email }})
                        </option>
                    @endforeach
                </select>
            </label>

            <div class="con-field">
                <span>Patient Status</span>
                @php($selectedType = $val('patient_type', 'new'))
                <input type="hidden" name="patient_type" id="con_patient_type_hidden" value="{{ $selectedType }}">
                <div id="con_patient_status_display"
                     aria-readonly="true"
                     title="Automatically determined by the system from clinic records"
                     style="display: flex; gap: 8px; align-items: center; height: 37px; padding: 0 12px; background: #fff; border: 1px solid #D5CBC0; border-radius: 8px; cursor: default;">
                    <span class="con-pill {{ $selectedType === 'old' ? 'con-pill-old' : 'con-pill-new' }}" id="con_patient_status_pill">
                        {{ $selectedType === 'old' ? 'Old' : 'New' }}
                    </span>
                    <small style="font-size: 11px; color: var(--moa-slate);" id="con_patient_status_hint">
                        {{ $selectedType === 'old' ? 'Existing clinic record' : 'No prior record' }}
                    </small>
                </div>
            </div>

            <label class="con-field">
                <span class="required">Date</span>
                <input type="date" name="consultation_date" class="con-input" value="{{ $val('consultation_date', now()->toDateString()) }}" required>
            </label>

            <label class="con-field">
                Record No.
                <input type="text" name="record_number" class="con-input" value="{{ $val('record_number') }}" placeholder="Auto-generated if blank">
            </label>
        </div>

        <!-- Demographics & History -->
        <div class="con-grid-2" style="margin-bottom: 20px;">
            <div class="con-box" style="display: flex; flex-direction: column; gap: 11px;">
                <h3 class="con-box-title">Patient Info &amp; Primary History</h3>

                <label class="con-field">
                    <span class="required">Patient's Name</span>
                    <input type="text" name="patient_name" id="con_patient_name" class="con-input" value="{{ $val('patient_name') }}" placeholder="Full name" required>
                </label>

                <label class="con-field">
                    Address
                    <input type="text" name="address" id="con_address" class="con-input" value="{{ $val('address') }}" placeholder="Street, Barangay, City">
                </label>

                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 10px;">
                    <label class="con-field">
                        Birthday
                        <input type="date" name="birthday" id="con_birthday" class="con-input" value="{{ $val('birthday') }}">
                    </label>
                    <label class="con-field">
                        Age
                        <input type="number" name="age" id="con_age" min="0" max="130" class="con-input" value="{{ $val('age') }}" placeholder="yrs">
                    </label>
                </div>

                <label class="con-field">
                    Reason for Visit
                    <input type="text" name="reason_for_visit" id="con_reason_for_visit" class="con-input" value="{{ $val('reason_for_visit') }}" placeholder="e.g. Comprehensive eye exam">
                </label>

                <label class="con-field">
                    Chief Complaint
                    <textarea name="chief_complaint" rows="2" data-auto-grow class="con-textarea" placeholder="Primary visual symptoms reported by patient">{{ $val('chief_complaint') }}</textarea>
                </label>

                <label class="con-field">
                    Ocular History
                    <textarea name="ocular_history" rows="2" data-auto-grow class="con-textarea" placeholder="Prior eye conditions, surgeries, strabismus, trauma, glasses history">{{ $val('ocular_history') }}</textarea>
                </label>

                <label class="con-field">
                    Medication
                    <textarea name="medication" rows="2" data-auto-grow class="con-textarea" placeholder="Current eye drops or systemic medications">{{ $val('medication') }}</textarea>
                </label>
            </div>

            <div class="con-box" style="display: flex; flex-direction: column; gap: 11px;">
                <h3 class="con-box-title">Contact &amp; Associated History</h3>

                <label class="con-field">
                    Contact No.
                    <input type="text" name="contact_no" id="con_contact_no" class="con-input" value="{{ $val('contact_no') }}" placeholder="09XX XXX XXXX">
                </label>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <label class="con-field">
                        Occupation
                        <input type="text" name="occupation" class="con-input" value="{{ $val('occupation') }}" placeholder="e.g. Student, Office staff">
                    </label>
                    <label class="con-field">
                        Civil Status
                        <select name="civil_status" class="con-select">
                            <option value="">-- Select --</option>
                            @foreach(\App\Models\Consultation::CIVIL_STATUSES as $cs)
                                <option value="{{ $cs }}" @selected($val('civil_status') === $cs)>{{ $cs }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <label class="con-field">
                    Facebook
                    <input type="text" name="facebook" class="con-input" value="{{ $val('facebook') }}" placeholder="Facebook name / handle">
                </label>

                <label class="con-field">
                    Associated Complaint
                    <textarea name="associated_complaint" rows="2" data-auto-grow class="con-textarea" placeholder="e.g. Headache, eye strain, tearing, squinting">{{ $val('associated_complaint') }}</textarea>
                </label>

                <label class="con-field">
                    Medical History
                    <textarea name="medical_history" rows="4" data-auto-grow class="con-textarea" placeholder="e.g. Diabetes, Hypertension, allergies, family history">{{ $val('medical_history') }}</textarea>
                </label>
            </div>
        </div>

        @if(! $canEditClinical)
            <div style="background: #F8F5F0; border: 1px solid #DFD7CD; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 13px; color: #52483F;">
                <i class="bx bx-lock-alt"></i> <strong>Front-Desk Intake Mode:</strong> You can save and edit patient demographics &amp; history above. Optical measurements below (AR Reading, VA w/o Correction, Habitual Rx, Manifest Refraction, and Remarks) are completed by an Optometrist or Administrator.
            </div>
        @endif

        <div id="con_screening_notice" hidden style="background: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 10px; padding: 11px 14px; margin-bottom: 14px; font-size: 13px; color: #1E3A8A;">
            <i class="bx bx-info-circle"></i> <strong id="con_screening_notice_title">Screening Service Mode:</strong>
            <span id="con_screening_notice_text">AR Reading, VA W/O Correction, Habitual Rx, and Manifest Refraction are optional for this visit. Record your test results in Remarks.</span>
        </div>

        <div class="con-grid-2">
            <!-- Bottom Left: AR Reading, VA W/O Correction, Remarks -->
            <div class="con-box" style="display: flex; flex-direction: column; gap: 14px;">
                <div data-optical-section="ar">
                    <h3 class="con-box-title">
                        <span style="display: inline-flex; align-items: center; gap: 6px;">
                            AR Reading
                            <span class="con-pill" data-optional-badge hidden style="background: #EFF6FF; color: #1E40AF; font-size: 10px; text-transform: none;">Optional</span>
                        </span>
                        <button type="button" class="con-copy-btn" data-toggle-optical="ar" hidden>Show AR Reading</button>
                    </h3>
                    <div data-optical-body="ar">
                        <table class="con-rx-table">
                            <thead>
                                <tr>
                                    <th style="width: 48px;">Eye</th>
                                    <th>SPH</th>
                                    <th>CYL</th>
                                    <th>AXIS</th>
                                    <th>Notes / Raw</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>OD</strong></td>
                                    <td><input type="number" step="0.25" min="-30" max="30" name="ar_od_sph" value="{{ $val('ar_od_sph') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                    <td><input type="number" step="0.25" min="-30" max="0" name="ar_od_cyl" value="{{ $val('ar_od_cyl') }}" placeholder="-0.75" @disabled(! $canEditClinical)></td>
                                    <td><input type="number" min="0" max="180" name="ar_od_axis" value="{{ $val('ar_od_axis') }}" placeholder="180" @disabled(! $canEditClinical)></td>
                                    <td><input type="text" name="ar_od_notes" value="{{ $val('ar_od_notes') }}" placeholder="Optional" style="text-align: left;" @disabled(! $canEditClinical)></td>
                                </tr>
                                <tr>
                                    <td><strong>OS</strong></td>
                                    <td><input type="number" step="0.25" min="-30" max="30" name="ar_os_sph" value="{{ $val('ar_os_sph') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                    <td><input type="number" step="0.25" min="-30" max="0" name="ar_os_cyl" value="{{ $val('ar_os_cyl') }}" placeholder="-0.75" @disabled(! $canEditClinical)></td>
                                    <td><input type="number" min="0" max="180" name="ar_os_axis" value="{{ $val('ar_os_axis') }}" placeholder="180" @disabled(! $canEditClinical)></td>
                                    <td><input type="text" name="ar_os_notes" value="{{ $val('ar_os_notes') }}" placeholder="Optional" style="text-align: left;" @disabled(! $canEditClinical)></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div data-optical-section="va">
                    <h3 class="con-box-title">
                        <span style="display: inline-flex; align-items: center; gap: 6px;">
                            VA W/O Correction
                            <span class="con-pill" data-optional-badge hidden style="background: #EFF6FF; color: #1E40AF; font-size: 10px; text-transform: none;">Optional</span>
                        </span>
                    </h3>
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px;">
                        <label class="con-field">
                            PH
                            <input type="text" maxlength="20" name="va_uncorrected_ph" class="con-input" value="{{ $val('va_uncorrected_ph') }}" placeholder="e.g. 20/30" @disabled(! $canEditClinical)>
                        </label>
                        <label class="con-field">
                            OD
                            <input type="text" maxlength="20" name="va_uncorrected_od" class="con-input" value="{{ $val('va_uncorrected_od') }}" placeholder="e.g. 20/40" @disabled(! $canEditClinical)>
                        </label>
                        <label class="con-field">
                            OS
                            <input type="text" maxlength="20" name="va_uncorrected_os" class="con-input" value="{{ $val('va_uncorrected_os') }}" placeholder="e.g. 20/40" @disabled(! $canEditClinical)>
                        </label>
                    </div>
                </div>

                <label class="con-field">
                    Remarks
                    <textarea name="remarks" rows="3" data-auto-grow class="con-textarea" placeholder="e.g. Alternate Exotropia, advise cycloplegic exam, frame fitting notes" @disabled(! $canEditClinical)>{{ $val('remarks') }}</textarea>
                </label>
            </div>

            <!-- Bottom Right: Habitual Rx & Manifest Refraction -->
            <div class="con-box" style="display: flex; flex-direction: column; gap: 16px;">
                <div data-optical-section="habitual">
                    <h3 class="con-box-title">
                        <span style="display: inline-flex; align-items: center; gap: 6px;">
                            <span>Habitual Rx</span>
                            @if($val('patient_type', 'new') === 'old')
                                <span class="con-pill con-pill-old" style="text-transform: none; font-size: 10.5px;">Loaded from prior visit</span>
                            @endif
                            <span class="con-pill" data-optional-badge hidden style="background: #EFF6FF; color: #1E40AF; font-size: 10px; text-transform: none;">Optional</span>
                        </span>
                    </h3>
                    <table class="con-rx-table">
                        <thead>
                            <tr>
                                <th style="width: 48px;">Eye</th>
                                <th>SPH</th>
                                <th>CYL</th>
                                <th>AXIS</th>
                                <th>ADD</th>
                                <th>VA</th>
                                <th>PD</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong>OD</strong></td>
                                <td><input type="number" step="0.25" min="-30" max="30" name="habitual_od_sph" value="{{ $val('habitual_od_sph') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="-30" max="0" name="habitual_od_cyl" value="{{ $val('habitual_od_cyl') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                <td><input type="number" min="0" max="180" name="habitual_od_axis" value="{{ $val('habitual_od_axis') }}" placeholder="180" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="0" max="10" name="habitual_od_add" value="{{ $val('habitual_od_add') }}" placeholder="+1.00" @disabled(! $canEditClinical)></td>
                                <td><input type="text" maxlength="20" name="habitual_od_va" value="{{ $val('habitual_od_va') }}" placeholder="20/20" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.5" min="15" max="100" name="habitual_od_pd" value="{{ $val('habitual_od_pd') }}" placeholder="28" @disabled(! $canEditClinical)></td>
                            </tr>
                            <tr>
                                <td><strong>OS</strong></td>
                                <td><input type="number" step="0.25" min="-30" max="30" name="habitual_os_sph" value="{{ $val('habitual_os_sph') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="-30" max="0" name="habitual_os_cyl" value="{{ $val('habitual_os_cyl') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                <td><input type="number" min="0" max="180" name="habitual_os_axis" value="{{ $val('habitual_os_axis') }}" placeholder="180" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="0" max="10" name="habitual_os_add" value="{{ $val('habitual_os_add') }}" placeholder="+1.00" @disabled(! $canEditClinical)></td>
                                <td><input type="text" maxlength="20" name="habitual_os_va" value="{{ $val('habitual_os_va') }}" placeholder="20/20" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.5" min="15" max="100" name="habitual_os_pd" value="{{ $val('habitual_os_pd') }}" placeholder="28" @disabled(! $canEditClinical)></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div data-optical-section="manifest">
                    <h3 class="con-box-title">
                        <span style="display: inline-flex; align-items: center; gap: 6px;">
                            <span>Manifest Refraction</span>
                            <span class="con-pill" data-optional-badge hidden style="background: #EFF6FF; color: #1E40AF; font-size: 10px; text-transform: none;">Optional</span>
                        </span>
                        <span class="con-copy-actions">
                            <button type="button" class="con-copy-btn" data-toggle-optical="manifest" hidden>Show Manifest Refraction</button>
                            @if($canEditClinical)
                                <button type="button" class="con-copy-btn" data-copy-ar title="Copy SPH, CYL, AXIS from AR Reading">
                                    <i class="bx bx-copy"></i> Copy AR
                                </button>
                                <button type="button" class="con-copy-btn" data-copy-old-rx title="Copy values from Habitual Rx">
                                    <i class="bx bx-history"></i> Copy Old Rx
                                </button>
                            @endif
                        </span>
                    </h3>
                    <div data-optical-body="manifest">
                    <table class="con-rx-table">
                        <thead>
                            <tr>
                                <th style="width: 48px;">Eye</th>
                                <th>SPH</th>
                                <th>CYL</th>
                                <th>AXIS</th>
                                <th>ADD</th>
                                <th>VA</th>
                                <th>PD</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong>OD</strong></td>
                                <td><input type="number" step="0.25" min="-30" max="30" name="manifest_od_sph" value="{{ $val('manifest_od_sph') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="-30" max="0" name="manifest_od_cyl" value="{{ $val('manifest_od_cyl') }}" placeholder="-2.25" @disabled(! $canEditClinical)></td>
                                <td><input type="number" min="0" max="180" name="manifest_od_axis" value="{{ $val('manifest_od_axis') }}" placeholder="180" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="0" max="10" name="manifest_od_add" value="{{ $val('manifest_od_add') }}" placeholder="+1.25" @disabled(! $canEditClinical)></td>
                                <td><input type="text" maxlength="20" name="manifest_od_va" value="{{ $val('manifest_od_va') }}" placeholder="20/20" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.5" min="15" max="100" name="manifest_od_pd" value="{{ $val('manifest_od_pd') }}" placeholder="28" @disabled(! $canEditClinical)></td>
                            </tr>
                            <tr>
                                <td><strong>OS</strong></td>
                                <td><input type="number" step="0.25" min="-30" max="30" name="manifest_os_sph" value="{{ $val('manifest_os_sph') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="-30" max="0" name="manifest_os_cyl" value="{{ $val('manifest_os_cyl') }}" placeholder="-2.25" @disabled(! $canEditClinical)></td>
                                <td><input type="number" min="0" max="180" name="manifest_os_axis" value="{{ $val('manifest_os_axis') }}" placeholder="180" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="0" max="10" name="manifest_os_add" value="{{ $val('manifest_os_add') }}" placeholder="+1.25" @disabled(! $canEditClinical)></td>
                                <td><input type="text" maxlength="20" name="manifest_os_va" value="{{ $val('manifest_os_va') }}" placeholder="20/20" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.5" min="15" max="100" name="manifest_os_pd" value="{{ $val('manifest_os_pd') }}" placeholder="28" @disabled(! $canEditClinical)></td>
                            </tr>
                        </tbody>
                    </table>

                    <div style="margin-top: 10px;">
                        <label class="con-field" style="max-width: 220px;">
                            Binocular ADD (Near)
                            <input type="number" step="0.25" min="0" max="10" name="manifest_add" class="con-input" value="{{ $val('manifest_add') }}" placeholder="e.g. +1.50" @disabled(! $canEditClinical)>
                        </label>
                    </div>
                    </div>
                </div>
            </div>
        </div>

        <div style="margin-top: 18px; padding-top: 14px; border-top: 1px solid #EBE4DC; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="font-size: 12px; color: var(--moa-slate);">
                @if($isEditing)
                    Created by <strong>{{ $editingConsultation->createdBy?->name ?? 'Staff' }}</strong>
                    @if($editingConsultation->optometrist)
                        · Optometrist: <strong>{{ $editingConsultation->optometrist->name }}</strong>
                    @endif
                @else
                    Completing this checkup automatically saves into Patients, EHR &amp; Refraction, and Prescriptions.
                @endif
            </div>
            @if($canEditClinical)
                <button type="submit" name="status" value="completed" class="button button-teal arrivals-btn-solid" data-admin-submit style="padding: 10px 22px;">
                    <i class="bx bx-check-circle"></i>
                    <span>Save &amp; Complete Consultation</span>
                </button>
            @else
                <button type="submit" class="button button-teal arrivals-btn-solid" data-admin-submit style="padding: 10px 22px;">
                    <i class="bx bx-check"></i>
                    <span>Save Patient Intake</span>
                </button>
            @endif
        </div>
    </form>
</section>
@endif

<!-- Consultation Records Archive & Search -->
<section class="admin-panel" style="margin-top: 24px;">
    <div class="admin-section-head">
        <div>
            <h2>Consultation records</h2>
            <p>Search completed and active consultation records by patient name, record number, or contact number.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.consultations.index') }}" style="display: grid; grid-template-columns: minmax(200px, 2fr) 1fr 1fr 1fr auto; gap: 10px; align-items: center; margin-bottom: 16px;">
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
                <a href="{{ route('admin.consultations.index') }}" class="button button-quiet">Reset</a>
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

    <div style="margin-top: 14px;">
        {{ $consultations->links() }}
    </div>
</section>
@endsection

@push('modals')
<div class="modal-backdrop req-modal-backdrop" data-con-incomplete-modal hidden>
    <section class="modal req-modal ehr-incomplete-modal" role="dialog" aria-modal="true" aria-labelledby="con-incomplete-title" aria-describedby="con-incomplete-desc">
        <button class="modal-close" type="button" data-close-con-modal aria-label="Close alert">&times;</button>
        <div class="ehr-modal-kicker">
            <i class="bx bx-error-circle"></i> Incomplete Consultation Form
        </div>
        <h2 id="con-incomplete-title">Please fill all boxes</h2>
        <p id="con-incomplete-desc" class="req-modal-sub">
            You need to fill these boxes before saving and completing the consultation.
        </p>

        <div class="ehr-missing-box">
            <strong data-con-missing-count>Empty boxes remaining:</strong>
            <ul class="ehr-missing-list" data-con-missing-list></ul>
        </div>

        <div class="req-modal-actions">
            <button type="button" class="button button-teal arrivals-btn-solid" data-close-con-modal>
                <i class="bx bx-edit-alt"></i> Fill Missing Boxes
            </button>
        </div>
    </section>
</div>

<div class="modal-backdrop req-modal-backdrop" id="con_leave_confirm_modal" hidden>
    <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="con-leave-title" aria-describedby="con-leave-desc">
        <button class="modal-close" type="button" data-close-con-leave aria-label="Close leave confirmation">&times;</button>
        <div class="req-modal-kicker">
            <i class="bx bx-error"></i> Consultation In Progress
        </div>
        <h2 id="con-leave-title">Leave active consultation?</h2>
        <p id="con-leave-desc" class="req-modal-sub">
            A patient consultation is currently active. Unsaved measurements, refraction, and remarks will be lost if you leave this page before completing or saving.
        </p>

        <div class="req-modal-summary">
            <strong>Destination</strong>
            <span id="con_leave_destination_label">Another clinic page</span>
        </div>

        <div class="req-modal-actions">
            <button type="button" class="button button-quiet" data-close-con-leave>Stay on Consultation</button>
            <button type="button" class="button req-btn-cancel-confirm" id="con_leave_confirm_btn">
                <i class="bx bx-exit"></i> Leave Page
            </button>
        </div>
    </section>
</div>
@endpush

@push('scripts')
<script>
    (function () {
        const patientSelect = document.getElementById('con_patient_select');
        const nameInput = document.getElementById('con_patient_name');
        const addressInput = document.getElementById('con_address');
        const birthdayInput = document.getElementById('con_birthday');
        const ageInput = document.getElementById('con_age');
        const contactInput = document.getElementById('con_contact_no');

        const computeAge = (dobStr) => {
            if (!dobStr) return '';
            const dob = new Date(dobStr + 'T00:00:00');
            if (isNaN(dob.getTime())) return '';
            const today = new Date();
            let age = today.getFullYear() - dob.getFullYear();
            const m = today.getMonth() - dob.getMonth();
            if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) {
                age--;
            }
            return age >= 0 ? String(age) : '';
        };

        birthdayInput?.addEventListener('change', () => {
            const calculated = computeAge(birthdayInput.value);
            if (calculated !== '' && ageInput) {
                ageInput.value = calculated;
            }
        });

        patientSelect?.addEventListener('change', () => {
            const opt = patientSelect.options[patientSelect.selectedIndex];
            if (!opt || !opt.value) return;
            @if(! $isEditing)
                const params = new URLSearchParams(window.location.search);
                params.set('patient_id', opt.value);
                window.location.href = "{{ route('admin.consultations.index') }}?" + params.toString();
            @else
                if (nameInput && opt.dataset.name) nameInput.value = opt.dataset.name;
                if (addressInput && opt.dataset.address) addressInput.value = opt.dataset.address;
                if (contactInput && opt.dataset.phone) contactInput.value = opt.dataset.phone;
                if (birthdayInput && opt.dataset.dob) {
                    birthdayInput.value = opt.dataset.dob;
                    if (ageInput) ageInput.value = computeAge(opt.dataset.dob);
                }
                const isReturning = opt.dataset.returning === '1';
                const statusHidden = document.getElementById('con_patient_type_hidden');
                const statusPill = document.getElementById('con_patient_status_pill');
                const statusHint = document.getElementById('con_patient_status_hint');
                if (statusHidden) statusHidden.value = isReturning ? 'old' : 'new';
                if (statusPill) {
                    statusPill.textContent = isReturning ? 'Old' : 'New';
                    statusPill.classList.toggle('con-pill-old', isReturning);
                    statusPill.classList.toggle('con-pill-new', !isReturning);
                }
                if (statusHint) {
                    statusHint.textContent = isReturning ? 'Existing clinic record' : 'No prior record';
                }
            @endif
        });

        const copyFieldPairs = (pairs) => {
            pairs.forEach(([sourceName, targetName]) => {
                const src = document.querySelector(`[name="${sourceName}"]`);
                const dst = document.querySelector(`[name="${targetName}"]`);
                if (src && dst) {
                    dst.value = src.value;
                    if (dst.value.trim() !== '') {
                        dst.classList.remove('is-ehr-missing');
                    }
                }
            });
        };

        document.querySelector('[data-copy-ar]')?.addEventListener('click', () => {
            copyFieldPairs([
                ['ar_od_sph', 'manifest_od_sph'],
                ['ar_od_cyl', 'manifest_od_cyl'],
                ['ar_od_axis', 'manifest_od_axis'],
                ['ar_os_sph', 'manifest_os_sph'],
                ['ar_os_cyl', 'manifest_os_cyl'],
                ['ar_os_axis', 'manifest_os_axis'],
            ]);
        });

        document.querySelector('[data-copy-old-rx]')?.addEventListener('click', () => {
            copyFieldPairs([
                ['habitual_od_sph', 'manifest_od_sph'],
                ['habitual_od_cyl', 'manifest_od_cyl'],
                ['habitual_od_axis', 'manifest_od_axis'],
                ['habitual_od_add', 'manifest_od_add'],
                ['habitual_od_va', 'manifest_od_va'],
                ['habitual_od_pd', 'manifest_od_pd'],
                ['habitual_os_sph', 'manifest_os_sph'],
                ['habitual_os_cyl', 'manifest_os_cyl'],
                ['habitual_os_axis', 'manifest_os_axis'],
                ['habitual_os_add', 'manifest_os_add'],
                ['habitual_os_va', 'manifest_os_va'],
                ['habitual_os_pd', 'manifest_os_pd'],
            ]);
        });

        const conForm = document.querySelector('[data-consultation-form]');
        const isActiveConsultation = @json((bool) $isActiveConsultation);
        let allowConsultationLeave = false;

        if (conForm && isActiveConsultation) {
            const leaveModal = document.getElementById('con_leave_confirm_modal');
            const leaveDestLabel = document.getElementById('con_leave_destination_label');
            const leaveConfirmBtn = document.getElementById('con_leave_confirm_btn');
            let pendingLeaveHref = null;
            let pendingLeaveForm = null;

            const openLeaveModal = (destText, { href = null, form = null } = {}) => {
                if (!leaveModal) return;
                pendingLeaveHref = href;
                pendingLeaveForm = form;
                if (leaveDestLabel) {
                    leaveDestLabel.textContent = destText || 'Another page';
                }
                leaveModal.hidden = false;
                document.body.style.overflow = 'hidden';
                requestAnimationFrame(() => {
                    leaveModal.classList.add('is-open');
                    leaveModal.querySelector('[data-close-con-leave]:not(.modal-close)')?.focus();
                });
            };

            const closeLeaveModal = () => {
                if (!leaveModal || leaveModal.hidden) return;
                leaveModal.classList.remove('is-open');
                document.body.style.overflow = '';
                pendingLeaveHref = null;
                pendingLeaveForm = null;
                window.setTimeout(() => {
                    if (!leaveModal.classList.contains('is-open')) {
                        leaveModal.hidden = true;
                    }
                }, 220);
            };

            leaveModal?.querySelectorAll('[data-close-con-leave]').forEach((btn) => {
                btn.addEventListener('click', closeLeaveModal);
            });

            leaveModal?.addEventListener('click', (event) => {
                if (event.target === leaveModal) {
                    closeLeaveModal();
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && leaveModal && !leaveModal.hidden) {
                    closeLeaveModal();
                }
            });

            leaveConfirmBtn?.addEventListener('click', () => {
                const targetHref = pendingLeaveHref;
                const targetForm = pendingLeaveForm;
                allowConsultationLeave = true;
                closeLeaveModal();
                if (targetHref) {
                    window.location.href = targetHref;
                } else if (targetForm) {
                    targetForm.submit();
                }
            });

            document.querySelector('[data-admin-logout-modal] form')?.addEventListener('submit', () => {
                allowConsultationLeave = true;
            });

            document.addEventListener('click', (event) => {
                if (allowConsultationLeave) return;
                if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                    return;
                }

                const link = event.target.closest('a[href]');
                if (!link) return;

                const rawHref = (link.getAttribute('href') || '').trim();
                if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:')) {
                    return;
                }
                if (link.target === '_blank' || link.hasAttribute('download')) {
                    return;
                }

                event.preventDefault();
                const linkLabel = link.textContent.replace(/\s+/g, ' ').trim();
                openLeaveModal(linkLabel || link.href, { href: link.href });
            }, true);

            document.addEventListener('submit', (event) => {
                if (allowConsultationLeave) return;
                const submittedForm = event.target;
                if (!submittedForm || submittedForm === conForm || submittedForm.closest('[data-admin-logout-modal]')) {
                    return;
                }

                event.preventDefault();
                const submitLabel = submittedForm.querySelector('button[type="submit"], input[type="submit"]')?.textContent?.replace(/\s+/g, ' ').trim();
                openLeaveModal(submitLabel || 'Leave current consultation', { form: submittedForm });
            }, true);

            window.addEventListener('beforeunload', (event) => {
                if (allowConsultationLeave) return;
                event.preventDefault();
                event.returnValue = '';
            });
        }

        const conBackdrop = document.querySelector('[data-con-incomplete-modal]');
        if (conForm && conBackdrop) {
            const missingList = conBackdrop.querySelector('[data-con-missing-list]');
            const missingCount = conBackdrop.querySelector('[data-con-missing-count]');
            let firstMissingField = null;

            const CON_FIELD_LABELS = {
                patient_id: 'Scheduled Patient',
                record_number: 'Record No.',
                ar_od_sph: 'AR Reading · OD SPH',
                ar_od_cyl: 'AR Reading · OD CYL',
                ar_od_axis: 'AR Reading · OD AXIS',
                ar_od_notes: 'AR Reading · OD Notes',
                ar_os_sph: 'AR Reading · OS SPH',
                ar_os_cyl: 'AR Reading · OS CYL',
                ar_os_axis: 'AR Reading · OS AXIS',
                ar_os_notes: 'AR Reading · OS Notes',
                va_uncorrected_ph: 'VA W/O Correction · PH',
                va_uncorrected_od: 'VA W/O Correction · OD',
                va_uncorrected_os: 'VA W/O Correction · OS',
                habitual_od_sph: 'Habitual Rx · OD SPH',
                habitual_od_cyl: 'Habitual Rx · OD CYL',
                habitual_od_axis: 'Habitual Rx · OD AXIS',
                habitual_od_add: 'Habitual Rx · OD ADD',
                habitual_od_va: 'Habitual Rx · OD VA',
                habitual_od_pd: 'Habitual Rx · OD PD',
                habitual_os_sph: 'Habitual Rx · OS SPH',
                habitual_os_cyl: 'Habitual Rx · OS CYL',
                habitual_os_axis: 'Habitual Rx · OS AXIS',
                habitual_os_add: 'Habitual Rx · OS ADD',
                habitual_os_va: 'Habitual Rx · OS VA',
                habitual_os_pd: 'Habitual Rx · OS PD',
                manifest_od_sph: 'Manifest Rx · OD SPH',
                manifest_od_cyl: 'Manifest Rx · OD CYL',
                manifest_od_axis: 'Manifest Rx · OD AXIS',
                manifest_od_add: 'Manifest Rx · OD ADD',
                manifest_od_va: 'Manifest Rx · OD VA',
                manifest_od_pd: 'Manifest Rx · OD PD',
                manifest_os_sph: 'Manifest Rx · OS SPH',
                manifest_os_cyl: 'Manifest Rx · OS CYL',
                manifest_os_axis: 'Manifest Rx · OS AXIS',
                manifest_os_add: 'Manifest Rx · OS ADD',
                manifest_os_va: 'Manifest Rx · OS VA',
                manifest_os_pd: 'Manifest Rx · OS PD',
                manifest_add: 'Binocular ADD (Near)',
            };

            Object.entries(CON_FIELD_LABELS).forEach(([fieldName, labelText]) => {
                const inputEl = conForm.querySelector(`[name="${CSS.escape(fieldName)}"]`);
                if (inputEl && !inputEl.dataset.guardLabel) {
                    inputEl.dataset.guardLabel = labelText;
                }
            });

            const OPTIONAL_FIELDS = new Set(['ar_od_notes', 'ar_os_notes', 'record_number']);

            const getConFieldLabel = (el) => {
                if (CON_FIELD_LABELS[el.name]) return CON_FIELD_LABELS[el.name];
                const label = el.closest('label');
                if (!label) return el.name || 'Field';
                const clone = label.cloneNode(true);
                clone.querySelectorAll('input, select, textarea').forEach((child) => child.remove());
                return clone.textContent.replace(/\s+/g, ' ').trim() || el.name;
            };

            const reasonInput = document.getElementById('con_reason_for_visit');
            const screeningNotice = document.getElementById('con_screening_notice');
            const screeningNoticeTitle = document.getElementById('con_screening_notice_title');
            const screeningNoticeText = document.getElementById('con_screening_notice_text');
            const manualExpanded = { ar: false, manifest: false };

            const hasAnySectionValue = (sectionEl) => Array.from(
                sectionEl.querySelectorAll('input:not([type="hidden"]), select, textarea')
            ).some((el) => String(el.value ?? '').trim() !== '');

            const syncScreeningServiceMode = () => {
                const reason = (reasonInput?.value || '').trim();
                const isColorVision = /\bcolor\s*vision\b/i.test(reason);
                const isDepthPerception = /\bdepth\s*perception\b/i.test(reason);
                const isScleralGp = /\b(scleral|corneal\s*gp)\b/i.test(reason);
                const hasServiceNotice = isColorVision || isDepthPerception || isScleralGp;

                const optionalSections = isColorVision
                    ? new Set(['ar', 'va', 'habitual', 'manifest'])
                    : isDepthPerception
                      ? new Set(['ar', 'manifest'])
                      : isScleralGp
                        ? new Set(['ar'])
                        : new Set();

                if (screeningNotice) {
                    screeningNotice.hidden = !hasServiceNotice;
                    if (isColorVision) {
                        if (screeningNoticeTitle) screeningNoticeTitle.textContent = 'Color Vision Screening Mode:';
                        if (screeningNoticeText) screeningNoticeText.textContent = 'AR Reading and Manifest Refraction are not required; VA W/O Correction is optional, and Habitual Rx should be filled if the patient wears glasses. Record color vision findings (e.g. Ishihara score) in Remarks.';
                    } else if (isDepthPerception) {
                        if (screeningNoticeTitle) screeningNoticeTitle.textContent = 'Depth Perception Screening Mode:';
                        if (screeningNoticeText) screeningNoticeText.textContent = 'VA W/O Correction and Habitual Rx are required to verify balanced binocular vision; AR Reading and Manifest Refraction are optional. Record stereopsis findings in Remarks.';
                    } else if (isScleralGp) {
                        if (screeningNoticeTitle) screeningNoticeTitle.textContent = 'Scleral & Corneal GP Mode:';
                        if (screeningNoticeText) screeningNoticeText.textContent = 'VA W/O Correction, Habitual Rx, and Manifest (over-refraction) are required. AR Reading is optional since irregular corneas/keratoconus may be unreadable.';
                    }
                }

                ['ar', 'va', 'habitual', 'manifest'].forEach((key) => {
                    const section = conForm.querySelector(`[data-optical-section="${key}"]`);
                    if (!section) return;
                    const isSectionOptional = optionalSections.has(key);
                    section.dataset.opticalOptional = isSectionOptional ? '1' : '0';
                    const badge = section.querySelector('[data-optional-badge]');
                    if (badge) {
                        badge.hidden = !isSectionOptional;
                        if (isColorVision && key === 'habitual') {
                            badge.textContent = 'Optional (if worn)';
                        } else if (isScleralGp && key === 'ar') {
                            badge.textContent = 'Optional (if readable)';
                        } else {
                            badge.textContent = 'Optional';
                        }
                    }

                    if (isSectionOptional) {
                        section.querySelectorAll('.is-ehr-missing').forEach((el) => el.classList.remove('is-ehr-missing'));
                    }

                    const toggleBtn = section.querySelector(`[data-toggle-optical="${key}"]`);
                    const body = section.querySelector(`[data-optical-body="${key}"]`);
                    if (toggleBtn && body) {
                        if (isSectionOptional) {
                            const shouldExpand = manualExpanded[key] || hasAnySectionValue(body);
                            body.hidden = !shouldExpand;
                            toggleBtn.hidden = false;
                            const label = key === 'ar' ? 'AR Reading' : 'Manifest Refraction';
                            toggleBtn.textContent = shouldExpand ? `Hide ${label}` : `Show ${label}`;
                        } else {
                            body.hidden = false;
                            toggleBtn.hidden = true;
                        }
                    }
                });
            };

            conForm.querySelectorAll('[data-toggle-optical]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const key = btn.dataset.toggleOptical;
                    const body = conForm.querySelector(`[data-optical-body="${key}"]`);
                    if (!body) return;
                    const nextVisible = body.hidden;
                    manualExpanded[key] = nextVisible;
                    body.hidden = !nextVisible;
                    const label = key === 'ar' ? 'AR Reading' : 'Manifest Refraction';
                    btn.textContent = nextVisible ? `Hide ${label}` : `Show ${label}`;
                });
            });

            reasonInput?.addEventListener('input', syncScreeningServiceMode);
            reasonInput?.addEventListener('change', syncScreeningServiceMode);
            syncScreeningServiceMode();

            const getCheckedInputs = () => Array.from(
                conForm.querySelectorAll('input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]), select, textarea')
            ).filter((el) => !el.disabled && !OPTIONAL_FIELDS.has(el.name) && !el.closest('[data-optical-optional="1"]'));

            const openConModal = (missing) => {
                firstMissingField = missing[0]?.el || null;
                if (missingCount) {
                    missingCount.textContent = `${missing.length} unfilled ${missing.length === 1 ? 'box' : 'boxes'} remaining:`;
                }
                if (missingList) {
                    missingList.innerHTML = '';
                    missing.forEach(({ label }) => {
                        const li = document.createElement('li');
                        li.textContent = label;
                        missingList.appendChild(li);
                    });
                }

                conBackdrop.hidden = false;
                document.body.style.overflow = 'hidden';
                requestAnimationFrame(() => {
                    conBackdrop.classList.add('is-open');
                    conBackdrop.querySelector('[data-close-con-modal]:not(.modal-close)')?.focus();
                });
            };

            const closeConModal = () => {
                conBackdrop.classList.remove('is-open');
                document.body.style.overflow = '';
                window.setTimeout(() => {
                    if (!conBackdrop.classList.contains('is-open')) {
                        conBackdrop.hidden = true;
                        if (firstMissingField) {
                            firstMissingField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            firstMissingField.focus({ preventScroll: true });
                        }
                    }
                }, 220);
            };

            conForm.addEventListener('submit', (event) => {
                if (conForm.dataset.guardConfirmed === '1') {
                    return;
                }

                const missing = [];
                const checkedSet = new Set(getCheckedInputs());

                conForm.querySelectorAll('input[type="number"]').forEach((el) => {
                    if (el.disabled) return;
                    const rawVal = (el.value ?? '').trim();
                    if (rawVal === '') return;
                    const numVal = Number(rawVal);
                    const minBound = el.min !== '' ? Number(el.min) : null;
                    const maxBound = el.max !== '' ? Number(el.max) : null;
                    const outOfRange = Number.isNaN(numVal)
                        || (minBound !== null && numVal < minBound)
                        || (maxBound !== null && numVal > maxBound);
                    if (outOfRange) {
                        el.classList.add('is-ehr-missing');
                        const rangeText = (minBound !== null && maxBound !== null) ? `${minBound} to ${maxBound}` : 'allowed range';
                        missing.push({ el, label: `${getConFieldLabel(el)} (must be ${rangeText})` });
                    }
                });

                checkedSet.forEach((el) => {
                    const isEmpty = (el.value ?? '').trim() === '';
                    if (isEmpty) {
                        el.classList.add('is-ehr-missing');
                        missing.push({ el, label: getConFieldLabel(el) });
                    } else if (!missing.some((item) => item.el === el)) {
                        el.classList.remove('is-ehr-missing');
                    }
                });

                if (missing.length > 0) {
                    event.preventDefault();
                    openConModal(missing);
                    return;
                }

                if (window.MOAFormGuard) {
                    event.preventDefault();
                    window.MOAFormGuard.confirmForm(conForm, {
                        kicker: 'Consultation Complete',
                        title: 'Confirm consultation details',
                        subtitle: 'All required consultation boxes are filled. Are you sure you want to save and complete this consultation?',
                        buttonText: 'Confirm & Save Consultation',
                        fieldLabels: CON_FIELD_LABELS,
                        onConfirm: () => {
                            allowConsultationLeave = true;
                            conForm.dataset.guardConfirmed = '1';
                            conForm.submit();
                        },
                    });
                }
            });

            const clearMissingState = (event) => {
                if (event.target.classList?.contains('is-ehr-missing') && (event.target.value ?? '').trim() !== '') {
                    event.target.classList.remove('is-ehr-missing');
                }
            };

            conForm.addEventListener('input', clearMissingState);
            conForm.addEventListener('change', clearMissingState);

            conBackdrop.querySelectorAll('[data-close-con-modal]').forEach((btn) => {
                btn.addEventListener('click', closeConModal);
            });

            conBackdrop.addEventListener('click', (event) => {
                if (event.target === conBackdrop) {
                    closeConModal();
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !conBackdrop.hidden) {
                    closeConModal();
                }
            });
        }
    })();
</script>
@endpush
