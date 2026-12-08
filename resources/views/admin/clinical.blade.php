@extends('admin.layout')

@section('title', 'EHR & Digital Refraction Builder')

@section('content')
@php
    $selectedConsultation = $selectedConsultation ?? null;
    $consultations = $consultations ?? new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 5);
    $filters = array_merge([
        'q' => '',
        'patient_type' => '',
        'status' => '',
        'date' => '',
    ], $filters ?? []);
@endphp

<div class="admin-page-head arrivals-head">
    <div>
        <h1>EHR clinical exams</h1>
        <p>Consultation records archive, patient clinical snapshots, and tamper-evident digital examination records.</p>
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
        <span style="font-size: 13px; color: #555; margin-left: 6px;">Select a patient to start or resume their consultation:</span>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        @foreach($queuePatients as $qp)
        <form method="POST" action="{{ route('admin.consultations.start', $qp) }}" style="margin: 0;">
            @csrf
            <button type="submit" class="button button-quiet" style="font-size: 12px; padding: 5px 12px; background: #fff; border-color: var(--moa-gold);">
                <span class="ticket-badge" style="font-size: 11px; padding: 2px 5px; margin-right: 4px;">{{ $qp->ticket_number }}</span>
                {{ $qp->patient_name }}
            </button>
        </form>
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
        @php
            $optometristName = trim((string) ($exam->optometrist?->name ?? 'Clinic Staff'));
            $optometristLabel = preg_match('/^dr\.?\s/i', $optometristName) ? $optometristName : 'Dr. ' . $optometristName;
            $linkedConsult = $exam->consultation;
            $hasManifestRx = $exam->sph_od !== null || $exam->cyl_od !== null || $exam->axis_od !== null
                || $exam->sph_os !== null || $exam->cyl_os !== null || $exam->axis_os !== null
                || $exam->pd !== null || $exam->iop_od !== null || $exam->iop_os !== null;
            $vaOd = $exam->visual_acuity_od ?: $linkedConsult?->manifest_od_va ?: $linkedConsult?->va_uncorrected_od;
            $vaOs = $exam->visual_acuity_os ?: $linkedConsult?->manifest_os_va ?: $linkedConsult?->va_uncorrected_os;
            $vaPh = $linkedConsult?->va_uncorrected_ph;
            $hasVa = filled($vaOd) || filled($vaOs) || filled($vaPh);
            $habitualOd = $linkedConsult ? $linkedConsult->formatEyeRx('habitual', 'od') : '—';
            $habitualOs = $linkedConsult ? $linkedConsult->formatEyeRx('habitual', 'os') : '—';
            $hasHabitualRx = $habitualOd !== '—' || $habitualOs !== '—';
            $arOd = $linkedConsult ? $linkedConsult->formatEyeRx('ar', 'od') : '—';
            $arOs = $linkedConsult ? $linkedConsult->formatEyeRx('ar', 'os') : '—';
            $hasArReading = $arOd !== '—' || $arOs !== '—';
        @endphp
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: flex-start;">
            <div style="flex: 1;">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <strong style="font-size: 15px;">{{ $exam->patient?->name ?? 'Patient' }}</strong>
                    <span class="staff-role-badge">Exam #{{ $exam->id }}</span>
                    @if($linkedConsult)
                        <span class="staff-role-badge" style="background: rgba(100, 188, 180, 0.16); color: #164e63;">{{ $linkedConsult->record_number }}</span>
                    @endif
                    <span style="font-size: 12px; color: var(--moa-slate);">
                        by {{ $optometristLabel }} on {{ $exam->created_at->format('M d, Y · g:i A') }}
                    </span>
                </div>
                @if($hasManifestRx || (! $hasVa && ! $hasHabitualRx && ! $hasArReading))
                <p style="margin: 6px 0 4px; font-size: 13px;">
                    <strong>OD:</strong> SPH {{ $exam->sph_od ?? '—' }} · CYL {{ $exam->cyl_od ?? '—' }} · AXIS {{ $exam->axis_od ?? '—' }} | 
                    <strong>OS:</strong> SPH {{ $exam->sph_os ?? '—' }} · CYL {{ $exam->cyl_os ?? '—' }} · AXIS {{ $exam->axis_os ?? '—' }} | 
                    <strong>PD:</strong> {{ $exam->pd ?? '—' }} mm | 
                    <strong>IOP:</strong> {{ $exam->iop_od ?? '—' }}/{{ $exam->iop_os ?? '—' }} mmHg
                </p>
                @endif
                @if($hasVa)
                <p style="margin: 6px 0 4px; font-size: 13px;">
                    <strong>VA:</strong> OD {{ $vaOd ?: '—' }} · OS {{ $vaOs ?: '—' }}@if($vaPh) · PH {{ $vaPh }}@endif
                </p>
                @endif
                @if(! $hasManifestRx && $hasHabitualRx)
                <p style="margin: 4px 0; font-size: 13px;">
                    <strong>Habitual Rx:</strong>
                    OD {{ $habitualOd }}@if($linkedConsult->habitual_od_add) (ADD +{{ number_format((float) $linkedConsult->habitual_od_add, 2) }})@endif @if($linkedConsult->habitual_od_va) · VA {{ $linkedConsult->habitual_od_va }}@endif
                    | OS {{ $habitualOs }}@if($linkedConsult->habitual_os_add) (ADD +{{ number_format((float) $linkedConsult->habitual_os_add, 2) }})@endif @if($linkedConsult->habitual_os_va) · VA {{ $linkedConsult->habitual_os_va }}@endif
                    @if($linkedConsult->habitual_od_pd !== null || $linkedConsult->habitual_os_pd !== null)
                        | <strong>PD:</strong> {{ $linkedConsult->habitual_od_pd ?? '—' }}/{{ $linkedConsult->habitual_os_pd ?? '—' }} mm
                    @endif
                </p>
                @endif
                @if(! $hasManifestRx && $hasArReading)
                <p style="margin: 4px 0; font-size: 13px;">
                    <strong>AR Reading:</strong> OD {{ $arOd }} · OS {{ $arOs }}
                </p>
                @endif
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
            <div style="text-align: right;">
                <span class="record-status" style="background: rgba(100, 188, 180, 0.15); color: #164e63;">
                    <i class="bx bx-check-shield"></i> Signed
                </span>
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

