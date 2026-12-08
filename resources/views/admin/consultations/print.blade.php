<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Consultation Form {{ $consultation->record_number }} · {{ $consultation->patient_name }} · M.O.A Optical
        Clinic</title>
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Alegreya+SC:wght@500;700&family=DM+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <style>
        :root {
            --moa-blue: #1C74A3;
            --moa-red: #B82925;
            --moa-ink: #1C1B1A;
            --moa-muted: #5A544F;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: "DM Sans", Arial, sans-serif;
            background: #F4F1EA;
            color: var(--moa-ink);
            margin: 0;
            padding: 24px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .toolbar {
            width: 100%;
            max-width: 880px;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-bottom: 14px;
        }

        .btn {
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid #C8BFB5;
            background: #fff;
            color: var(--moa-ink);
            text-decoration: none;
        }

        .fig6-sheet-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
            font-size: 11px;
        }

        .fig6-sheet-table th,
        .fig6-sheet-table td {
            border: 1.5px solid #2A2521;
            padding: 4px 8px;
            text-align: center;
        }

        .fig6-sheet-table .fig6-banner {
            background: #F4EFE8;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--moa-ink);
        }

        .fig6-sheet-table .fig6-param {
            background: #FAF7F2;
            font-weight: 600;
            width: 28%;
        }

        .btn-primary {
            background: #1C74A3;
            color: #fff;
            border-color: #1C74A3;
        }

        .form-sheet {
            background: #fff;
            width: 100%;
            max-width: 880px;
            padding: 28px 34px;
            border: 1px solid #D5CBC0;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.06);
        }

        .sheet-header {
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            align-items: start;
            gap: 12px;
            margin-bottom: 14px;
        }

        .clinic-logo-block {
            text-align: center;
        }

        .clinic-title {
            font: 700 28px/1 "Alegreya SC", serif;
            color: var(--moa-blue);
            letter-spacing: 0.5px;
        }

        .clinic-tagline {
            font-size: 10.5px;
            font-style: italic;
            color: var(--moa-blue);
            margin-top: 2px;
        }

        .form-title {
            font-size: 16px;
            font-weight: 800;
            color: var(--moa-red);
            letter-spacing: 0.6px;
            margin-top: 6px;
            text-transform: uppercase;
        }

        .header-right {
            text-align: right;
            font-size: 12.5px;
        }

        .checkbox-row {
            display: flex;
            justify-content: flex-end;
            gap: 16px;
            margin-bottom: 10px;
            font-weight: 600;
        }

        .check-box {
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .check-square {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 14px;
            border: 1.5px solid #1C1B1A;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
        }

        .meta-line {
            margin-bottom: 4px;
            font-weight: 700;
        }

        .meta-val {
            display: inline-block;
            min-width: 115px;
            border-bottom: 1px solid #444;
            text-align: left;
            padding: 0 4px;
            font-weight: 500;
        }

        .info-grid {
            display: grid;
            grid-template-columns: 1.25fr 1fr;
            gap: 18px;
            margin-bottom: 14px;
            font-size: 12px;
        }

        .line-row {
            display: flex;
            align-items: baseline;
            gap: 6px;
            margin-bottom: 6px;
        }

        .line-label {
            font-weight: 700;
            white-space: nowrap;
            text-transform: uppercase;
            font-size: 11px;
        }

        .line-value {
            flex: 1;
            border-bottom: 1px solid #999;
            min-height: 16px;
            padding: 0 4px;
            font-size: 12.5px;
        }

        .optical-box {
            border: 1.5px solid #1C1B1A;
            display: grid;
            grid-template-columns: 1fr 1.25fr;
        }

        .optical-col {
            padding: 10px 14px;
            font-size: 12px;
        }

        .optical-col-left {
            border-right: 1.5px solid #1C1B1A;
        }

        .section-heading {
            text-align: center;
            font-weight: 800;
            font-size: 12.5px;
            text-transform: uppercase;
            margin: 2px 0 8px;
            letter-spacing: 0.4px;
        }

        .rx-grid-head {
            display: grid;
            grid-template-columns: 36px 1fr 68px 54px;
            gap: 6px;
            font-weight: 700;
            font-size: 11px;
            text-align: center;
            margin-bottom: 4px;
        }

        .rx-grid-row {
            display: grid;
            grid-template-columns: 36px 1fr 68px 54px;
            gap: 6px;
            align-items: baseline;
            margin-bottom: 6px;
        }

        .rx-cell-val {
            border-bottom: 1px solid #999;
            min-height: 16px;
            padding: 0 4px;
            text-align: center;
        }

        .rx-cell-val.left {
            text-align: left;
        }

        .sheet-footer {
            display: flex;
            justify-content: space-between;
            margin-top: 10px;
            font-size: 10.5px;
            color: var(--moa-muted);
        }

        @media print {
            body {
                background: #fff;
                padding: 0;
            }

            .no-print {
                display: none !important;
            }

            .form-sheet {
                border: none;
                box-shadow: none;
                padding: 10mm;
                max-width: 100%;
            }

            @page {
                size: A4 portrait;
                margin: 8mm;
            }
        }
    </style>
</head>

<body>
    <div class="toolbar no-print">
        <a href="{{ route('admin.consultations.show', $consultation) }}" class="btn">Back to Consultation</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Print Consultation Form</button>
    </div>

    <article class="form-sheet">
        <header class="sheet-header">
            <div></div>
            <div class="clinic-logo-block">
                <div class="clinic-title">M·O·A Optical Clinic</div>
                <div class="clinic-tagline">"Your Vision and Eye Care Specialist"</div>
                <div style="font-size: 9.5px; color: var(--moa-muted); margin-top: 2px;">Luzon Branch · 186 Area 1-A Luzon Ave., Matandang Balara, Quezon City · Tel: 09088744854</div>
                <div class="form-title">Optometry Consultation Form</div>
            </div>
            <div class="header-right">
                <div class="checkbox-row">
                    <span class="check-box">
                        <span class="check-square">{{ $consultation->patient_type === 'old' ? '✓' : '' }}</span> Old
                    </span>
                    <span class="check-box">
                        <span class="check-square">{{ $consultation->patient_type === 'new' ? '✓' : '' }}</span> New
                    </span>
                </div>
                <div class="meta-line">DATE: <span
                        class="meta-val">{{ $consultation->consultation_date?->format('m/d/Y') }}</span></div>
                <div class="meta-line">RECORD NO.: <span class="meta-val">{{ $consultation->record_number }}</span>
                </div>
            </div>
        </header>

        <section class="info-grid">
            <div>
                <div class="line-row">
                    <span class="line-label">Patient's Name:</span>
                    <span class="line-value">{{ $consultation->patient_name }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Address:</span>
                    <span class="line-value">{{ $consultation->address }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Birthday:</span>
                    <span class="line-value">{{ $consultation->birthday?->format('F d, Y') }}</span>
                    <span class="line-label" style="margin-left: 8px;">Age:</span>
                    <span class="line-value"
                        style="max-width: 70px;">{{ $consultation->age ? $consultation->age . ' yrs' : '' }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Reason for Visit:</span>
                    <span class="line-value">{{ $consultation->reason_for_visit }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Chief Complaint:</span>
                    <span class="line-value">{{ $consultation->chief_complaint }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Ocular History:</span>
                    <span class="line-value">{{ $consultation->ocular_history }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Medication:</span>
                    <span class="line-value">{{ $consultation->medication }}</span>
                </div>
            </div>

            <div>
                <div class="line-row">
                    <span class="line-label">Contact No.:</span>
                    <span class="line-value">{{ $consultation->contact_no }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Occupation:</span>
                    <span class="line-value">{{ $consultation->occupation }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Civil Status:</span>
                    <span class="line-value">{{ $consultation->civil_status }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Facebook:</span>
                    <span class="line-value">{{ $consultation->facebook }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Associated Complaint:</span>
                    <span class="line-value">{{ $consultation->associated_complaint }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">Medical History:</span>
                    <span class="line-value">{{ $consultation->medical_history }}</span>
                </div>
            </div>
        </section>

        <section class="optical-box">
            <div class="optical-col optical-col-left">
                <div class="section-heading">AR Reading</div>
                <div class="line-row">
                    <span class="line-label">OD:</span>
                    <span class="line-value">{{ $consultation->formatEyeRx('ar', 'od') }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">OS:</span>
                    <span class="line-value">{{ $consultation->formatEyeRx('ar', 'os') }}</span>
                </div>

                <div class="section-heading" style="margin-top: 12px;">VA W/O Correction</div>
                <div class="line-row">
                    <span class="line-label">PH:</span>
                    <span class="line-value">{{ $consultation->va_uncorrected_ph }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">OD:</span>
                    <span class="line-value">{{ $consultation->va_uncorrected_od }}</span>
                </div>
                <div class="line-row">
                    <span class="line-label">OS:</span>
                    <span class="line-value">{{ $consultation->va_uncorrected_os }}</span>
                </div>

                <div class="line-row" style="margin-top: 12px; align-items: flex-start;">
                    <span class="line-label">Remarks:</span>
                    <span class="line-value" style="min-height: 38px;">{{ $consultation->remarks }}</span>
                </div>
            </div>

            <div class="optical-col">
                <div class="rx-grid-head">
                    <span></span>
                    <span>HABITUAL RX</span>
                    <span>VA</span>
                    <span>PD</span>
                </div>
                <div class="rx-grid-row">
                    <span class="line-label">OD:</span>
                    <span class="rx-cell-val left">
                        {{ $consultation->formatEyeRx('habitual', 'od') }}
                        @if($consultation->habitual_od_add) (ADD
                        +{{ number_format((float) $consultation->habitual_od_add, 2) }}) @endif
                    </span>
                    <span class="rx-cell-val">{{ $consultation->habitual_od_va }}</span>
                    <span
                        class="rx-cell-val">{{ $consultation->habitual_od_pd !== null ? rtrim(rtrim(number_format((float) $consultation->habitual_od_pd, 2), '0'), '.') : '' }}</span>
                </div>
                <div class="rx-grid-row">
                    <span class="line-label">OS:</span>
                    <span class="rx-cell-val left">
                        {{ $consultation->formatEyeRx('habitual', 'os') }}
                        @if($consultation->habitual_os_add) (ADD
                        +{{ number_format((float) $consultation->habitual_os_add, 2) }}) @endif
                    </span>
                    <span class="rx-cell-val">{{ $consultation->habitual_os_va }}</span>
                    <span
                        class="rx-cell-val">{{ $consultation->habitual_os_pd !== null ? rtrim(rtrim(number_format((float) $consultation->habitual_os_pd, 2), '0'), '.') : '' }}</span>
                </div>

                <div class="rx-grid-head" style="margin-top: 14px;">
                    <span></span>
                    <span>MANIFEST REFRACTION</span>
                    <span>VA</span>
                    <span>PD</span>
                </div>
                <div class="rx-grid-row">
                    <span class="line-label">OD:</span>
                    <span class="rx-cell-val left">
                        {{ $consultation->formatEyeRx('manifest', 'od') }}
                        @if($consultation->manifest_od_add) (ADD
                        +{{ number_format((float) $consultation->manifest_od_add, 2) }}) @endif
                    </span>
                    <span class="rx-cell-val">{{ $consultation->manifest_od_va }}</span>
                    <span
                        class="rx-cell-val">{{ $consultation->manifest_od_pd !== null ? rtrim(rtrim(number_format((float) $consultation->manifest_od_pd, 2), '0'), '.') : '' }}</span>
                </div>
                <div class="rx-grid-row">
                    <span class="line-label">OS:</span>
                    <span class="rx-cell-val left">
                        {{ $consultation->formatEyeRx('manifest', 'os') }}
                        @if($consultation->manifest_os_add) (ADD
                        +{{ number_format((float) $consultation->manifest_os_add, 2) }}) @endif
                    </span>
                    <span class="rx-cell-val">{{ $consultation->manifest_os_va }}</span>
                    <span
                        class="rx-cell-val">{{ $consultation->manifest_os_pd !== null ? rtrim(rtrim(number_format((float) $consultation->manifest_os_pd, 2), '0'), '.') : '' }}</span>
                </div>
                <div class="line-row" style="margin-top: 8px;">
                    <span class="line-label">ADD:</span>
                    <span class="line-value" style="max-width: 140px;">
                        {{ $consultation->manifest_add !== null ? '+' . number_format((float) $consultation->manifest_add, 2) : '' }}
                    </span>
                </div>
            </div>
        </section>

        @php
            $linkedExam = $consultation->clinicalExamination;
            $intExam = $linkedExam?->internal_exam ?? [];
            $extExam = $linkedExam?->external_exam ?? [];
        @endphp

        <table class="fig6-sheet-table" aria-label="Internal Examination (Direct Ophthalmoscopy)">
            <thead>
                <tr>
                    <th colspan="3" class="fig6-banner">Internal Examination (Direct Ophthalmoscopy)</th>
                </tr>
                <tr>
                    <th style="width: 36%;">OD</th>
                    <th class="fig6-param">Parameter</th>
                    <th style="width: 36%;">OS</th>
                </tr>
            </thead>
            <tbody>
                @foreach(\App\Models\ClinicalExamination::INTERNAL_EXAM_FIELDS as $key => $label)
                    <tr>
                        <td>{{ $intExam['od'][$key] ?? '' }}</td>
                        <td class="fig6-param">{{ $label }}</td>
                        <td>{{ $intExam['os'][$key] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="fig6-sheet-table" aria-label="External Examination (SLE)">
            <thead>
                <tr>
                    <th colspan="3" class="fig6-banner">External Examination (SLE)</th>
                </tr>
                <tr>
                    <th style="width: 36%;">OD</th>
                    <th class="fig6-param">Parameter</th>
                    <th style="width: 36%;">OS</th>
                </tr>
            </thead>
            <tbody>
                @foreach(\App\Models\ClinicalExamination::EXTERNAL_EXAM_FIELDS as $key => $label)
                    <tr>
                        <td>{{ $extExam['od'][$key] ?? '' }}</td>
                        <td class="fig6-param">{{ $label }}</td>
                        <td>{{ $extExam['os'][$key] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <footer class="sheet-footer">
            <span>Recorded by: {{ $consultation->createdBy?->name ?? 'Clinic Staff' }}</span>
            <span>Optometrist: {{ $consultation->optometrist?->name ?? '______________________' }}</span>
        </footer>
    </article>
</body>

</html>