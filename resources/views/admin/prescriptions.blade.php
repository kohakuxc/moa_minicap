@extends('admin.layout')

@section('title', 'Prescription Vault')

@section('content')
<div class="admin-page-head">
    <div>
        <h1>Prescription <em>vault.</em></h1>
        <p>Complete history of signed spectacle and contact lens prescriptions, prescribing doctor, issue dates, and validity status.</p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        @can('create', \App\Models\ClinicalExamination::class)
            <a href="{{ route('admin.clinical') }}" class="button button-teal">
                <i class="bx bx-pulse"></i> New EHR Prescription
            </a>
        @endcan
    </div>
</div>

<!-- Prescription KPIs -->
<div class="kpi-grid-5" style="margin-bottom: 22px;">
    <div class="kpi-card-custom kpi-appointments">
        <div class="kpi-header"><span>Total Prescriptions</span><i class="bx bx-file-blank"></i></div>
        <div class="kpi-value">{{ $stats['total'] }}</div>
        <div class="kpi-sub">All recorded Rx entries</div>
    </div>
    <div class="kpi-card-custom kpi-lab">
        <div class="kpi-header"><span>Currently Valid</span><i class="bx bx-check-shield" style="color: var(--moa-teal);"></i></div>
        <div class="kpi-value">{{ $stats['active'] }}</div>
        <div class="kpi-sub">Active &amp; unexpired Rx</div>
    </div>
    <div class="kpi-card-custom">
        <div class="kpi-header"><span>Digitally Signed</span><i class="bx bx-lock-alt" style="color: var(--moa-bronze);"></i></div>
        <div class="kpi-value">{{ $stats['verified'] }}</div>
        <div class="kpi-sub">SHA-256 verified records</div>
    </div>
</div>

<section class="admin-panel" style="margin-top: 0;">
    <form method="GET" action="{{ route('admin.prescriptions.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 18px;">
        <label style="flex: 2; min-width: 210px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Search Patient, Prescriber, or Notes
            <input type="text" name="q" value="{{ $search }}" placeholder="Patient name, contact no., doctor, or notes..." style="padding: 9px 11px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        <label style="flex: 1; min-width: 140px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Rx Type
            <select name="rx_type" style="padding: 9px 11px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">All Types</option>
                <option value="spectacle" @selected($rxType === 'spectacle')>Spectacle</option>
                <option value="contact_lens" @selected($rxType === 'contact_lens')>Contact Lens</option>
            </select>
        </label>
        <label style="flex: 1; min-width: 110px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Eye
            <select name="eye" style="padding: 9px 11px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">OD &amp; OS</option>
                <option value="OD" @selected($eye === 'OD')>OD (Right)</option>
                <option value="OS" @selected($eye === 'OS')>OS (Left)</option>
            </select>
        </label>
        <label style="flex: 1; min-width: 160px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Prescribed By
            <select name="doctor_id" style="padding: 9px 11px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">All Doctors / Optometrists</option>
                @foreach($prescribers as $doc)
                    <option value="{{ $doc->id }}" @selected($doctorId == $doc->id)>{{ $doc->name }}</option>
                @endforeach
            </select>
        </label>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="button button-teal" style="padding: 9px 16px;">Filter</button>
            @if($search !== '' || $rxType !== '' || $eye !== '' || $doctorId !== '')
                <a href="{{ route('admin.prescriptions.index') }}" class="button button-quiet" style="padding: 9px 14px;">Reset</a>
            @endif
        </div>
    </form>

    <div class="admin-record-list">
        @forelse($prescriptions as $prescription)
        @php
            $isExpired = $prescription->expires_at && $prescription->expires_at->isPast();
        @endphp
        <div class="admin-prescription" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap;">
            <div style="display: flex; align-items: flex-start; gap: 12px; flex: 1; min-width: 280px;">
                <span class="prescription-eye">{{ $prescription->eye }}</span>
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <h3 style="margin: 0;">
                            @if($prescription->user)
                                <a href="{{ route('admin.patients.show', [$prescription->user, 'tab' => 'prescriptions']) }}" style="color: inherit; text-decoration: underline; text-decoration-color: #D5CBC0;">
                                    {{ $prescription->user->name }}
                                </a>
                            @else
                                Patient
                            @endif
                        </h3>
                        <span class="staff-role-badge" style="margin-top: 0;">{{ ucfirst(str_replace('_', ' ', (string) $prescription->rx_type)) }}</span>
                        @if($isExpired)
                            <span class="record-status" style="background: rgba(224, 86, 76, 0.14); color: #B91C1C; font-size: 10px;">Expired</span>
                        @else
                            <span class="record-status" style="background: rgba(100, 188, 180, 0.16); color: #164e63; font-size: 10px;">Active</span>
                        @endif
                    </div>

                    <p style="margin: 5px 0; font-size: 13px;">
                        <strong>SPH</strong> {{ $prescription->sphere ?? '—' }} ·
                        <strong>CYL</strong> {{ $prescription->cylinder ?? '—' }} ·
                        <strong>AXIS</strong> {{ $prescription->axis ?? '—' }} ·
                        <strong>ADD</strong> {{ $prescription->add ?? '—' }} ·
                        <strong>PD</strong> {{ $prescription->pd ?? '—' }}
                    </p>

                    <div style="font-size: 12px; color: var(--moa-slate);">
                        Prescribed by <strong>{{ $prescription->doctor?->name ?? 'Clinic Optometrist' }}</strong>
                        @if($prescription->doctor)
                            ({{ ucfirst($prescription->doctor->role) }})
                        @endif
                        · Issued <strong>{{ $prescription->issued_at->format('M j, Y') }}</strong>
                        @if($prescription->expires_at)
                            · Valid until {{ $prescription->expires_at->format('M j, Y') }}
                        @endif
                    </div>

                    @if($prescription->notes)
                        <div style="font-size: 12px; color: #52483F; margin-top: 4px;"><em>Notes: {{ $prescription->notes }}</em></div>
                    @endif
                    @if($prescription->signature_token)
                        <small style="color: var(--moa-slate); font-family: monospace; font-size: 11px; display: block; margin-top: 3px;">
                            Verified SHA-256: {{ substr($prescription->signature_token, 0, 16) }}...
                        </small>
                    @endif
                </div>
            </div>

            <div style="display: flex; gap: 6px; align-items: center;">
                <a href="{{ route('admin.prescriptions.print', $prescription) }}" target="_blank" class="button button-quiet" style="font-size: 12px; padding: 6px 12px;">
                    <i class="bx bx-printer"></i> Print Rx
                </a>
            </div>
        </div>
        @empty
        <div class="admin-empty">No prescriptions matched your filters.</div>
        @endforelse
    </div>

    <div style="margin-top: 16px;">
        {{ $prescriptions->links() }}
    </div>
</section>
@endsection
