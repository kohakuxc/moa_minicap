@extends('admin.layout')

@section('title', 'Optometry Consultations')

@section('content')
@php
    $canEditClinical = auth()->user()->isOptometrist();
    $isEditing = $editingConsultation !== null;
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
        display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700;
        text-transform: uppercase; white-space: nowrap;
    }
    .con-pill-new { background: rgba(100, 188, 180, 0.18); color: #164E63; }
    .con-pill-old { background: rgba(240, 186, 127, 0.25); color: #7A5530; }
    .con-pill-intake { background: rgba(217, 119, 6, 0.15); color: #92400E; }
    .con-pill-completed { background: rgba(22, 163, 74, 0.14); color: #166534; }
</style>

<div class="admin-page-head">
    <div>
        <h1>Optometry <em>consultations.</em></h1>
        <p>Digital M.O.A Optical Clinic Consultation Form — patient intake, ocular/medical history, AR reading, VA without correction, habitual Rx, and manifest refraction.</p>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        @if($isEditing)
            <a href="{{ route('admin.consultations.print', $editingConsultation) }}" target="_blank" class="button button-quiet">
                <i class="bx bx-printer"></i> Print Consultation Form
            </a>
            @if($canEditClinical)
                <a href="{{ route('admin.clinical', ['consultation_id' => $editingConsultation->id]) }}" class="button button-teal">
                    <i class="bx bx-pulse"></i> Send to EHR &amp; Refraction
                </a>
            @endif
            <a href="{{ route('admin.consultations.index') }}" class="button button-quiet">
                <i class="bx bx-plus"></i> New Blank Form
            </a>
        @endif
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Please check consultation inputs:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- KPI Strip -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 20px;">
    <div class="admin-panel" style="margin: 0; padding: 14px 16px;">
        <small style="color: var(--moa-slate); font-weight: 600;">TOTAL RECORDS</small>
        <div style="font-size: 24px; font-weight: 700; color: var(--moa-dark);">{{ $stats['total'] }}</div>
    </div>
    <div class="admin-panel" style="margin: 0; padding: 14px 16px;">
        <small style="color: var(--moa-slate); font-weight: 600;">TODAY'S CONSULTATIONS</small>
        <div style="font-size: 24px; font-weight: 700; color: var(--moa-bronze);">{{ $stats['today'] }}</div>
    </div>
    <div class="admin-panel" style="margin: 0; padding: 14px 16px;">
        <small style="color: var(--moa-slate); font-weight: 600;">AWAITING REFRACTION</small>
        <div style="font-size: 24px; font-weight: 700; color: #92400E;">{{ $stats['intake'] }}</div>
    </div>
    <div class="admin-panel" style="margin: 0; padding: 14px 16px;">
        <small style="color: var(--moa-slate); font-weight: 600;">COMPLETED</small>
        <div style="font-size: 24px; font-weight: 700; color: #166534;">{{ $stats['completed'] }}</div>
    </div>
</div>

<!-- Queue Patient Quick Picker -->
@if($queuePatients->isNotEmpty())
<div style="background: rgba(240, 186, 127, 0.18); border: 1px solid var(--moa-gold); border-radius: 12px; padding: 14px 18px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
    <div>
        <strong style="color: var(--moa-bronze);">Today's Queue:</strong>
        <span style="font-size: 13px; color: #555; margin-left: 6px;">Click a patient to start a pre-filled consultation form:</span>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        @foreach($queuePatients as $qp)
            <a href="{{ route('admin.consultations.index', ['patient_id' => $qp->patient_id, 'appointment_id' => $qp->appointment_id, 'queue_ticket_id' => $qp->id, 'patient_name' => $qp->patient_name]) }}"
               class="button button-quiet" style="font-size: 12px; padding: 5px 12px; background: #fff; border-color: var(--moa-gold);">
                <span class="ticket-badge" style="font-size: 11px; padding: 2px 5px; margin-right: 4px;">{{ $qp->ticket_number }}</span>
                {{ $qp->patient_name }}
            </a>
        @endforeach
    </div>
</div>
@endif

<!-- Optometry Consultation Form -->
<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head" style="border-bottom: 2px solid var(--moa-bronze); padding-bottom: 12px; margin-bottom: 18px;">
        <div>
            <h2 style="margin-bottom: 2px;">
                {{ $isEditing ? 'Consultation Record: ' . $editingConsultation->record_number : 'New Optometry Consultation Form' }}
            </h2>
            <p>Matches M.O.A Optical Clinic Consultation Form. Select a registered patient or type walk-in details directly.</p>
        </div>
        @if($isEditing)
            <div style="display: flex; gap: 8px; align-items: center;">
                <span class="con-pill {{ $editingConsultation->patient_type === 'old' ? 'con-pill-old' : 'con-pill-new' }}">
                    {{ ucfirst($editingConsultation->patient_type) }} Patient
                </span>
                <span class="con-pill {{ $editingConsultation->status === 'completed' ? 'con-pill-completed' : 'con-pill-intake' }}">
                    {{ $editingConsultation->status === 'completed' ? 'Completed' : 'Intake' }}
                </span>
            </div>
        @endif
    </div>

    <form method="POST" action="{{ $formAction }}" data-admin-form>
        @csrf
        @if($isEditing)
            @method('PATCH')
        @endif

        <input type="hidden" name="appointment_id" value="{{ $val('appointment_id') }}">
        <input type="hidden" name="queue_ticket_id" value="{{ $val('queue_ticket_id') }}">

        <!-- Top Form Header: Patient Link, Old/New, Date, Record No. -->
        <div style="display: grid; grid-template-columns: minmax(220px, 2fr) auto 1fr 1fr; gap: 14px; align-items: end; background: #FAF7F2; border: 1px solid #E5DFD7; border-radius: 10px; padding: 14px; margin-bottom: 18px;">
            <label class="con-field">
                Registered Patient (Optional)
                <select name="patient_id" id="con_patient_select" class="con-select">
                    <option value="">-- Walk-in / Unregistered --</option>
                    @foreach($allPatients as $pat)
                        <option value="{{ $pat->id }}"
                                data-name="{{ $pat->name }}"
                                data-phone="{{ $pat->phone }}"
                                data-dob="{{ $pat->date_of_birth?->toDateString() }}"
                                @selected((string) $val('patient_id') === (string) $pat->id)>
                            {{ $pat->name }} ({{ $pat->phone ?: $pat->email }})
                        </option>
                    @endforeach
                </select>
            </label>

            <div class="con-field">
                <span>Patient Status</span>
                <div style="display: flex; gap: 14px; align-items: center; height: 37px; padding: 0 10px; background: #fff; border: 1px solid #D5CBC0; border-radius: 8px;">
                    @php($selectedType = $val('patient_type', 'new'))
                    <label style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600; font-size: 13px; cursor: pointer;">
                        <input type="radio" name="patient_type" value="old" @checked($selectedType === 'old')> Old
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600; font-size: 13px; cursor: pointer;">
                        <input type="radio" name="patient_type" value="new" @checked($selectedType === 'new')> New
                    </label>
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

        <!-- Demographics & History: Left & Right Columns matching Paper Form -->
        <div class="con-grid-2" style="margin-bottom: 20px;">
            <!-- Left Column -->
            <div class="con-box" style="display: flex; flex-direction: column; gap: 11px;">
                <h3 class="con-box-title">Patient Info &amp; Primary History</h3>

                <label class="con-field">
                    <span class="required">Patient's Name</span>
                    <input type="text" name="patient_name" id="con_patient_name" class="con-input" value="{{ $val('patient_name') }}" placeholder="Full name" required>
                </label>

                <label class="con-field">
                    Address
                    <input type="text" name="address" class="con-input" value="{{ $val('address') }}" placeholder="Street, Barangay, City">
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
                    <input type="text" name="reason_for_visit" class="con-input" value="{{ $val('reason_for_visit') }}" placeholder="e.g. Eye checkup, new glasses, blurry vision">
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

            <!-- Right Column -->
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

        <!-- Bottom Optical Measurements Box (Matches Bottom Half of Paper Form) -->
        @if(! $canEditClinical)
            <div style="background: #F8F5F0; border: 1px solid #DFD7CD; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 13px; color: #52483F;">
                <i class="bx bx-lock-alt"></i> <strong>Front-Desk Intake Mode:</strong> You can save and edit patient demographics &amp; history above. Optical measurements below (AR Reading, VA w/o Correction, Habitual Rx, Manifest Refraction, and Remarks) are completed by an Optometrist or Administrator.
            </div>
        @endif

        <div class="con-grid-2">
            <!-- Bottom Left: AR Reading, VA W/O Correction, Remarks -->
            <div class="con-box" style="display: flex; flex-direction: column; gap: 14px;">
                <div>
                    <h3 class="con-box-title">AR Reading</h3>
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

                <div>
                    <h3 class="con-box-title">VA W/O Correction</h3>
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px;">
                        <label class="con-field">
                            PH
                            <input type="text" name="va_uncorrected_ph" class="con-input" value="{{ $val('va_uncorrected_ph') }}" placeholder="e.g. 20/30" @disabled(! $canEditClinical)>
                        </label>
                        <label class="con-field">
                            OD
                            <input type="text" name="va_uncorrected_od" class="con-input" value="{{ $val('va_uncorrected_od') }}" placeholder="e.g. 20/40" @disabled(! $canEditClinical)>
                        </label>
                        <label class="con-field">
                            OS
                            <input type="text" name="va_uncorrected_os" class="con-input" value="{{ $val('va_uncorrected_os') }}" placeholder="e.g. 20/40" @disabled(! $canEditClinical)>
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
                <div>
                    <h3 class="con-box-title">Habitual Rx</h3>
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
                                <td><input type="text" name="habitual_od_va" value="{{ $val('habitual_od_va') }}" placeholder="20/20" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.5" min="15" max="100" name="habitual_od_pd" value="{{ $val('habitual_od_pd') }}" placeholder="28" @disabled(! $canEditClinical)></td>
                            </tr>
                            <tr>
                                <td><strong>OS</strong></td>
                                <td><input type="number" step="0.25" min="-30" max="30" name="habitual_os_sph" value="{{ $val('habitual_os_sph') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="-30" max="0" name="habitual_os_cyl" value="{{ $val('habitual_os_cyl') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                <td><input type="number" min="0" max="180" name="habitual_os_axis" value="{{ $val('habitual_os_axis') }}" placeholder="180" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="0" max="10" name="habitual_os_add" value="{{ $val('habitual_os_add') }}" placeholder="+1.00" @disabled(! $canEditClinical)></td>
                                <td><input type="text" name="habitual_os_va" value="{{ $val('habitual_os_va') }}" placeholder="20/20" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.5" min="15" max="100" name="habitual_os_pd" value="{{ $val('habitual_os_pd') }}" placeholder="28" @disabled(! $canEditClinical)></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div>
                    <h3 class="con-box-title">Manifest Refraction</h3>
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
                                <td><input type="text" name="manifest_od_va" value="{{ $val('manifest_od_va') }}" placeholder="20/20" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.5" min="15" max="100" name="manifest_od_pd" value="{{ $val('manifest_od_pd') }}" placeholder="28" @disabled(! $canEditClinical)></td>
                            </tr>
                            <tr>
                                <td><strong>OS</strong></td>
                                <td><input type="number" step="0.25" min="-30" max="30" name="manifest_os_sph" value="{{ $val('manifest_os_sph') }}" placeholder="0.00" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="-30" max="0" name="manifest_os_cyl" value="{{ $val('manifest_os_cyl') }}" placeholder="-2.25" @disabled(! $canEditClinical)></td>
                                <td><input type="number" min="0" max="180" name="manifest_os_axis" value="{{ $val('manifest_os_axis') }}" placeholder="180" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.25" min="0" max="10" name="manifest_os_add" value="{{ $val('manifest_os_add') }}" placeholder="+1.25" @disabled(! $canEditClinical)></td>
                                <td><input type="text" name="manifest_os_va" value="{{ $val('manifest_os_va') }}" placeholder="20/20" @disabled(! $canEditClinical)></td>
                                <td><input type="number" step="0.5" min="15" max="100" name="manifest_os_pd" value="{{ $val('manifest_os_pd') }}" placeholder="28" @disabled(! $canEditClinical)></td>
                            </tr>
                        </tbody>
                    </table>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 10px;">
                        <label class="con-field">
                            Binocular ADD (Near)
                            <input type="number" step="0.25" min="0" max="10" name="manifest_add" class="con-input" value="{{ $val('manifest_add') }}" placeholder="e.g. +1.50" @disabled(! $canEditClinical)>
                        </label>
                        @if($canEditClinical)
                            <label class="con-field">
                                Consultation Status
                                <select name="status" class="con-select">
                                    @php($currentStatus = $val('status', $isEditing ? $editingConsultation->status : 'intake'))
                                    <option value="intake" @selected($currentStatus === 'intake')>Intake / In Progress</option>
                                    <option value="completed" @selected($currentStatus === 'completed')>Completed</option>
                                </select>
                            </label>
                        @endif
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
                    Saving creates a permanent consultation record in the clinic archive.
                @endif
            </div>
            <button type="submit" class="button button-teal button-primary" data-admin-submit style="padding: 10px 22px;">
                {{ $isEditing ? 'Update Consultation Form' : 'Save Consultation Form' }} <i class="bx bx-check"></i>
            </button>
        </div>
    </form>
</section>

<!-- Consultation Records Archive & Search -->
<section class="admin-panel" style="margin-top: 24px;">
    <div class="admin-section-head">
        <div>
            <h2>Consultation records</h2>
            <p>Search by patient name, record number, or contact number. Open any record to update, print, or send to EHR &amp; Refraction.</p>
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
                <div style="display: flex; gap: 8px; align-items: center;">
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

@push('scripts')
<script>
    (function () {
        const patientSelect = document.getElementById('con_patient_select');
        const nameInput = document.getElementById('con_patient_name');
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
                if (contactInput && opt.dataset.phone) contactInput.value = opt.dataset.phone;
                if (birthdayInput && opt.dataset.dob) {
                    birthdayInput.value = opt.dataset.dob;
                    if (ageInput) ageInput.value = computeAge(opt.dataset.dob);
                }
            @endif
        });
    })();
</script>
@endpush
