@php
    $roText = static function (?string $value, string $fallback = '—'): string {
        $trimmed = trim((string) $value);
        return $trimmed !== '' ? $trimmed : $fallback;
    };
    $roDate = static fn ($date): string => $date ? $date->format('M d, Y') : '—';
    $roNum = static fn ($value): string => $value !== null && $value !== '' ? (string) $value : '—';
    $patientLabel = $consultation->patient
        ? $consultation->patient->name . ' (' . ($consultation->patient->phone ?: $consultation->patient->email) . ')'
        : 'Walk-In / Unlinked Patient';
    $selectedType = $consultation->patient_type ?: \App\Models\Consultation::PATIENT_TYPE_NEW;
@endphp

<div data-consultation-readonly="1">
    <div class="con-readonly-banner" role="status">
        <i class="bx bx-lock-alt" style="font-size: 18px; color: var(--moa-bronze);"></i>
        <div>
            <strong>Read-Only Archived Consultation:</strong> This consultation is completed and permanently locked. It cannot be edited.
        </div>
    </div>

    <!-- Top Form Header: Patient Link, Old/New, Date, Record No. -->
    <div style="display: grid; grid-template-columns: minmax(220px, 2fr) auto 1fr 1fr; gap: 14px; align-items: end; background: #FAF7F2; border: 1px solid #E5DFD7; border-radius: 10px; padding: 14px; margin-bottom: 18px;">
        <div class="con-field">
            <span>Scheduled Patient</span>
            <div class="con-readonly-val">{{ $patientLabel }}</div>
        </div>

        <div class="con-field">
            <span>Patient Status</span>
            <div style="display: flex; gap: 8px; align-items: center; height: 37px; padding: 0 12px; background: #fff; border: 1px solid #D5CBC0; border-radius: 8px;">
                <span class="con-pill {{ $selectedType === 'old' ? 'con-pill-old' : 'con-pill-new' }}">
                    {{ $selectedType === 'old' ? 'Old' : 'New' }}
                </span>
                <small style="font-size: 11px; color: var(--moa-slate);">
                    {{ $selectedType === 'old' ? 'Existing clinic record' : 'No prior record' }}
                </small>
            </div>
        </div>

        <div class="con-field">
            <span>Date</span>
            <div class="con-readonly-val">{{ $roDate($consultation->consultation_date) }}</div>
        </div>

        <div class="con-field">
            <span>Record No.</span>
            <div class="con-readonly-val">{{ $roText($consultation->record_number) }}</div>
        </div>
    </div>

    <!-- Demographics & History -->
    <div class="con-grid-2" style="margin-bottom: 20px;">
        <div class="con-box" style="display: flex; flex-direction: column; gap: 11px;">
            <h3 class="con-box-title">Patient Info &amp; Primary History</h3>

            <div class="con-field">
                <span>Patient's Name</span>
                <div class="con-readonly-val">{{ $roText($consultation->patient_name) }}</div>
            </div>

            <div class="con-field">
                <span>Address</span>
                <div class="con-readonly-val">{{ $roText($consultation->address) }}</div>
            </div>

            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 10px;">
                <div class="con-field">
                    <span>Birthday</span>
                    <div class="con-readonly-val">{{ $roDate($consultation->birthday) }}</div>
                </div>
                <div class="con-field">
                    <span>Age</span>
                    <div class="con-readonly-val">{{ $consultation->age !== null ? $consultation->age . ' yrs' : '—' }}</div>
                </div>
            </div>

            <div class="con-field">
                <span>Reason for Visit</span>
                <div class="con-readonly-val">{{ $roText($consultation->reason_for_visit) }}</div>
            </div>

            <div class="con-field">
                <span>Chief Complaint</span>
                <div class="con-readonly-val is-multiline">{{ $roText($consultation->chief_complaint) }}</div>
            </div>

            <div class="con-field">
                <span>Ocular History</span>
                <div class="con-readonly-val is-multiline">{{ $roText($consultation->ocular_history) }}</div>
            </div>

            <div class="con-field">
                <span>Medication</span>
                <div class="con-readonly-val is-multiline">{{ $roText($consultation->medication) }}</div>
            </div>
        </div>

        <div class="con-box" style="display: flex; flex-direction: column; gap: 11px;">
            <h3 class="con-box-title">Contact &amp; Associated History</h3>

            <div class="con-field">
                <span>Contact No.</span>
                <div class="con-readonly-val">{{ $roText($consultation->contact_no) }}</div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="con-field">
                    <span>Occupation</span>
                    <div class="con-readonly-val">{{ $roText($consultation->occupation) }}</div>
                </div>
                <div class="con-field">
                    <span>Civil Status</span>
                    <div class="con-readonly-val">{{ $roText($consultation->civil_status) }}</div>
                </div>
            </div>

            <div class="con-field">
                <span>Facebook</span>
                <div class="con-readonly-val">{{ $roText($consultation->facebook) }}</div>
            </div>

            <div class="con-field">
                <span>Associated Complaint</span>
                <div class="con-readonly-val is-multiline">{{ $roText($consultation->associated_complaint) }}</div>
            </div>

            <div class="con-field">
                <span>Medical History</span>
                <div class="con-readonly-val is-multiline" style="min-height: 102px;">{{ $roText($consultation->medical_history) }}</div>
            </div>
        </div>
    </div>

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
                        @foreach(['od' => 'OD', 'os' => 'OS'] as $eyeKey => $eyeLabel)
                            <tr>
                                <td><strong>{{ $eyeLabel }}</strong></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"ar_{$eyeKey}_sph"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"ar_{$eyeKey}_cyl"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"ar_{$eyeKey}_axis"}) }}</span></td>
                                <td><span class="con-readonly-cell is-left">{{ $roText($consultation->{"ar_{$eyeKey}_notes"}) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div>
                <h3 class="con-box-title">VA W/O Correction</h3>
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px;">
                    <div class="con-field">
                        <span>PH</span>
                        <div class="con-readonly-val">{{ $roText($consultation->va_uncorrected_ph) }}</div>
                    </div>
                    <div class="con-field">
                        <span>OD</span>
                        <div class="con-readonly-val">{{ $roText($consultation->va_uncorrected_od) }}</div>
                    </div>
                    <div class="con-field">
                        <span>OS</span>
                        <div class="con-readonly-val">{{ $roText($consultation->va_uncorrected_os) }}</div>
                    </div>
                </div>
            </div>

            <div class="con-field">
                <span>Remarks</span>
                <div class="con-readonly-val is-multiline" style="min-height: 76px;">{{ $roText($consultation->remarks) }}</div>
            </div>
        </div>

        <!-- Bottom Right: Habitual Rx & Manifest Refraction -->
        <div class="con-box" style="display: flex; flex-direction: column; gap: 16px;">
            <div>
                <h3 class="con-box-title">
                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                        <span>Habitual Rx</span>
                        @if($selectedType === 'old')
                            <span class="con-pill con-pill-old" style="text-transform: none; font-size: 10.5px;">Loaded from prior visit</span>
                        @endif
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
                        @foreach(['od' => 'OD', 'os' => 'OS'] as $eyeKey => $eyeLabel)
                            <tr>
                                <td><strong>{{ $eyeLabel }}</strong></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"habitual_{$eyeKey}_sph"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"habitual_{$eyeKey}_cyl"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"habitual_{$eyeKey}_axis"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"habitual_{$eyeKey}_add"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roText($consultation->{"habitual_{$eyeKey}_va"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"habitual_{$eyeKey}_pd"}) }}</span></td>
                            </tr>
                        @endforeach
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
                        @foreach(['od' => 'OD', 'os' => 'OS'] as $eyeKey => $eyeLabel)
                            <tr>
                                <td><strong>{{ $eyeLabel }}</strong></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"manifest_{$eyeKey}_sph"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"manifest_{$eyeKey}_cyl"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"manifest_{$eyeKey}_axis"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"manifest_{$eyeKey}_add"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roText($consultation->{"manifest_{$eyeKey}_va"}) }}</span></td>
                                <td><span class="con-readonly-cell">{{ $roNum($consultation->{"manifest_{$eyeKey}_pd"}) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div style="margin-top: 10px;">
                    <div class="con-field" style="max-width: 220px;">
                        <span>Binocular ADD (Near)</span>
                        <div class="con-readonly-val">{{ $roNum($consultation->manifest_add) }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div style="margin-top: 18px; padding-top: 14px; border-top: 1px solid #EBE4DC; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <div style="font-size: 12px; color: var(--moa-slate);">
            Created by <strong>{{ $consultation->createdBy?->name ?? 'Staff' }}</strong>
            @if($consultation->optometrist)
                · Optometrist: <strong>{{ $consultation->optometrist->name }}</strong>
            @endif
        </div>
        <span class="con-pill con-pill-completed" style="display: inline-flex; align-items: center; gap: 5px;">
            <i class="bx bx-lock-alt"></i> Locked · Read-Only
        </span>
    </div>
</div>
