@extends('admin.layout')

@section('title', 'Executive Clinic Dashboard')

@section('content')
<style>
    .dash-module-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
    }
    .dash-module-card {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 15px 18px;
        border: 1px solid #E5DFD7;
        border-radius: 10px;
        background: #FAF8F5;
        text-decoration: none;
        color: inherit;
        transition: border-color 0.15s ease, background 0.15s ease, transform 0.15s ease;
    }
    .dash-module-card:hover {
        border-color: var(--moa-teal, #64bcb4);
        background: #fff;
        transform: translateY(-1px);
    }
    .dash-btn-secondary {
        gap: 6px;
        padding: 9px 15px;
        font-size: 13px;
        font-weight: 600;
        border-radius: 8px;
        background: #FAF7F2;
        color: var(--ink);
        border: 1px solid #D5CBC0;
        white-space: nowrap;
    }
    .dash-btn-primary {
        gap: 6px;
        padding: 9px 16px;
        font-size: 13px;
        font-weight: 600;
        border-radius: 8px;
        background: var(--moa-bronze);
        color: #fff;
        white-space: nowrap;
    }
    @media (max-width: 960px) {
        .dash-module-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 600px) {
        .dash-module-grid { grid-template-columns: 1fr; }
    }
</style>

<div class="admin-page-head" id="overview" style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 20px; padding-bottom: 28px;">
    <div>
        <h1>Clinic <em>operations &amp; analytics.</em></h1>
        <p style="margin: 0; color: var(--portal-muted); font-size: 13px;">Real-time clinical throughput, scheduling, patient EHR, and inventory governance.</p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <form method="POST" action="{{ route('admin.recalls.trigger') }}" style="margin: 0;">
            @csrf
            <button class="button dash-btn-secondary" type="submit" title="Scan patient database for annual exams and expiring contact lens prescriptions">
                <i class="bx bx-bolt-circle"></i> Run Recall Scan
            </button>
        </form>
        <a href="{{ route('admin.appointments.requests') }}" class="button dash-btn-secondary">
            <i class="bx bx-calendar-exclamation"></i> Pending Requests ({{ $kpis['pending_requests'] }})
        </a>
        <a href="{{ route('admin.queue') }}" class="button dash-btn-primary">
            <i class="bx bx-list-ol"></i> Front-Desk Queue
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
        <strong>Check the highlighted request:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Executive KPI Widgets -->
<div class="kpi-grid-5">
    <div class="kpi-card-custom kpi-appointments">
        <div class="kpi-header">
            <span>Upcoming Appointments</span>
            <span style="color: var(--moa-teal); font-size: 16px;"><i class="bx bx-calendar"></i></span>
        </div>
        <div class="kpi-value">{{ $kpis['today_appointments'] }}</div>
        <div class="kpi-sub">
            <strong>{{ $kpis['today_completed'] }}</strong> completed today · {{ $kpis['pending_requests'] }} pending request(s)
        </div>
    </div>

    <div class="kpi-card-custom kpi-lab">
        <div class="kpi-header">
            <span>Lens Status</span>
            <span style="color: var(--moa-gold); font-size: 16px;"><i class="bx bx-cog"></i></span>
        </div>
        <div class="kpi-value">{{ $kpis['pending_lab_orders'] }}</div>
        <div class="kpi-sub">
            Active in surfacing, edging, tinting or quality check
        </div>
    </div>

    <div class="kpi-card-custom kpi-inventory">
        <div class="kpi-header">
            <span>Inventory Alerts</span>
            <span style="color: #E0564C; font-size: 16px;"><i class="bx bx-error-alt"></i></span>
        </div>
        <div class="kpi-value" style="color: {{ ($kpis['low_stock_count'] + $kpis['expiring_batches_count']) > 0 ? '#E0564C' : 'inherit' }};">
            {{ $kpis['low_stock_count'] + $kpis['expiring_batches_count'] }}
        </div>
        <div class="kpi-sub">
            {{ $kpis['low_stock_count'] }} low stock · {{ $kpis['expiring_batches_count'] }} expiring ≤60d
        </div>
    </div>

    <div class="kpi-card-custom kpi-noshow">
        <div class="kpi-header">
            <span>Cancelled & No-Show</span>
            <span style="color: #cf1d11; font-size: 16px;"><i class="bx bx-x-circle"></i></span>
        </div>
        <div class="kpi-value">{{ $kpis['no_show_rate'] }}%</div>
        <div class="kpi-sub">
            Across {{ $kpis['total_past'] }} recorded past visits · {{ $kpis['active_queue_count'] }} in queue
        </div>
    </div>
</div>

<!-- Quick Module Shortcuts -->
<section class="admin-panel" style="margin-top: 0; margin-bottom: 24px;">
    <div class="admin-section-head">
        <div>
            <h2>Module Directory &amp; Quick Summary</h2>
            <p>Dedicated workspaces for Appointments, Inventory, Optical POS, and Clinic Records.</p>
        </div>
    </div>
    <div class="dash-module-grid">
        <a href="{{ route('admin.appointments.requests') }}" class="dash-module-card">
            <div>
                <strong style="display: block; font-size: 14px; margin-bottom: 2px;">Appointment Requests</strong>
                <small style="color: var(--moa-slate);">{{ $kpis['pending_requests'] }} awaiting review</small>
            </div>
            <i class="bx bx-chevron-right" style="font-size: 20px; color: var(--moa-bronze); flex-shrink: 0;"></i>
        </a>
        <a href="{{ route('admin.dispensing') }}" class="dash-module-card">
            <div>
                <strong style="display: block; font-size: 14px; margin-bottom: 2px;">Dispensing &amp; POS</strong>
                <small style="color: var(--moa-slate);">Services, Frames, Cash &amp; GCash</small>
            </div>
            <i class="bx bx-chevron-right" style="font-size: 20px; color: var(--moa-bronze); flex-shrink: 0;"></i>
        </a>
        <a href="{{ route('admin.inventory.alerts') }}" class="dash-module-card">
            <div>
                <strong style="display: block; font-size: 14px; margin-bottom: 2px;">Inventory Alerts</strong>
                <small style="color: var(--moa-slate);">{{ $kpis['low_stock_count'] }} low stock · {{ $kpis['expiring_batches_count'] }} batch alerts</small>
            </div>
            <i class="bx bx-chevron-right" style="font-size: 20px; color: var(--moa-bronze); flex-shrink: 0;"></i>
        </a>
        <a href="{{ route('admin.patients.index') }}" class="dash-module-card">
            <div>
                <strong style="display: block; font-size: 14px; margin-bottom: 2px;">Patients Directory</strong>
                <small style="color: var(--moa-slate);">{{ $summaryCounts['patients'] }} registered patients</small>
            </div>
            <i class="bx bx-chevron-right" style="font-size: 20px; color: var(--moa-bronze); flex-shrink: 0;"></i>
        </a>
        <a href="{{ route('admin.prescriptions.index') }}" class="dash-module-card">
            <div>
                <strong style="display: block; font-size: 14px; margin-bottom: 2px;">Prescription Vault</strong>
                <small style="color: var(--moa-slate);">{{ $summaryCounts['prescriptions'] }} issued prescriptions</small>
            </div>
            <i class="bx bx-chevron-right" style="font-size: 20px; color: var(--moa-bronze); flex-shrink: 0;"></i>
        </a>
        @if(auth()->user()->isAdmin())
        <a href="{{ route('admin.audit-logs.index') }}" class="dash-module-card">
            <div>
                <strong style="display: block; font-size: 14px; margin-bottom: 2px;">Live Audit Logs</strong>
                <small style="color: var(--moa-slate);">{{ $summaryCounts['audit_logs'] }} recorded events</small>
            </div>
            <i class="bx bx-chevron-right" style="font-size: 20px; color: var(--moa-bronze); flex-shrink: 0;"></i>
        </a>
        @endif
    </div>
</section>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px;">
    <!-- Today's Schedule Snapshot -->
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head" style="gap: 14px; align-items: flex-start;">
            <div>
                <h2>Today's Active Appointments</h2>
                <p>Snapshot of today's upcoming and in-progress visits.</p>
            </div>
            <a href="{{ route('admin.appointments.index') }}" class="button dash-btn-secondary">Awaiting Arrivals <i class="bx bx-right-arrow-alt"></i></a>
        </div>
        <div class="admin-record-list">
            @forelse($upcomingToday as $appointment)
            <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                <div>
                    <strong style="font-size: 14px;">{{ $appointment->user?->name ?? 'Patient' }}</strong>
                    <div style="font-size: 12px; color: var(--moa-slate);">
                        {{ $appointment->starts_at->format('g:i A') }} · {{ $appointment->service }}
                    </div>
                </div>
                <span class="record-status status-{{ $appointment->status }}">{{ ucfirst(str_replace('_', ' ', $appointment->status)) }}</span>
            </div>
            @empty
            <div class="admin-empty">No remaining active appointments scheduled for today.</div>
            @endforelse
        </div>
    </section>

    @if(auth()->user()->isAdmin())
    <!-- Recent Activity Snapshot -->
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head" style="gap: 14px; align-items: flex-start;">
            <div>
                <h2>Recent Clinic Activity</h2>
                <p>Latest staff actions across all clinic modules.</p>
            </div>
            <a href="{{ route('admin.audit-logs.index') }}" class="button dash-btn-secondary">Full Audit Trail <i class="bx bx-right-arrow-alt"></i></a>
        </div>
        <div class="audit-stream">
            @forelse($recentAuditLogs as $log)
            <div class="audit-row">
                <div>
                    <span class="audit-action-tag">{{ $log->action }}</span>
                    <span style="margin-left: 8px;">
                        by <strong>{{ $log->actor ? $log->actor->name : 'System' }}</strong>
                    </span>
                </div>
                <div style="color: var(--moa-slate); font-size: 11px;">
                    {{ $log->created_at->diffForHumans() }}
                </div>
            </div>
            @empty
            <div class="admin-empty">No audit events recorded yet.</div>
            @endforelse
        </div>
    </section>
    @endif
</div>
@endsection
