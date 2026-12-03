@extends('admin.layout')

@section('title', 'Live Audit Logs')

@section('content')
<div class="admin-page-head">
    <div>
        <h1>Live <em>audit trail.</em></h1>
        <p>Immutable chronological record of actions performed across clinic roles, modules, and sensitive patient records.</p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('admin.audit-logs.export', request()->query()) }}" class="button button-teal">
            <i class="bx bx-download"></i> Export CSV
        </a>
    </div>
</div>

<!-- Audit Summary KPIs -->
<div class="kpi-grid-5" style="margin-bottom: 22px;">
    <div class="kpi-card-custom kpi-appointments">
        <div class="kpi-header"><span>Total Audit Events</span><i class="bx bx-history"></i></div>
        <div class="kpi-value">{{ $totalCount }}</div>
        <div class="kpi-sub">Immutable trail entries</div>
    </div>
    <div class="kpi-card-custom kpi-lab">
        <div class="kpi-header"><span>Events Today</span><i class="bx bx-time"></i></div>
        <div class="kpi-value">{{ $todayCount }}</div>
        <div class="kpi-sub">Recorded since midnight</div>
    </div>
</div>

<section class="admin-panel" style="margin-top: 0;">
    <form method="GET" action="{{ route('admin.audit-logs.index') }}" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 10px; align-items: flex-end; margin-bottom: 18px;">
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Search Action / Actor
            <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Action, staff name..." style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Role
            <select name="role" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">All Roles</option>
                <option value="admin" @selected($filters['role'] === 'admin')>Admin</option>
                <option value="doctor" @selected($filters['role'] === 'doctor')>Doctor</option>
                <option value="optometrist" @selected($filters['role'] === 'optometrist')>Optometrist</option>
                <option value="receptionist" @selected($filters['role'] === 'receptionist')>Receptionist</option>
                <option value="patient" @selected($filters['role'] === 'patient')>Patient</option>
                <option value="system" @selected($filters['role'] === 'system')>System / Automated</option>
            </select>
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Staff Member
            <select name="actor_id" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">All Staff</option>
                @foreach($staffMembers as $staff)
                    <option value="{{ $staff->id }}" @selected($filters['actor_id'] == $staff->id)>
                        {{ $staff->name }} ({{ ucfirst($staff->role) }})
                    </option>
                @endforeach
            </select>
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Module / Category
            <select name="category" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">All Categories</option>
                <option value="appointments" @selected($filters['category'] === 'appointments')>Appointments &amp; Scheduling</option>
                <option value="clinical" @selected($filters['category'] === 'clinical')>Clinical, EHR &amp; Rx</option>
                <option value="billing" @selected($filters['category'] === 'billing')>Billing &amp; Invoices</option>
                <option value="inventory" @selected($filters['category'] === 'inventory')>Inventory &amp; Lab</option>
                <option value="queue" @selected($filters['category'] === 'queue')>Queue &amp; Front Desk</option>
                <option value="staff" @selected($filters['category'] === 'staff')>Staff &amp; Security</option>
            </select>
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            From Date
            <input type="date" name="from_date" value="{{ $filters['from_date'] }}" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            To Date
            <input type="date" name="to_date" value="{{ $filters['to_date'] }}" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="button button-teal" style="padding: 9px 16px;">Apply</button>
            @if(array_filter($filters) !== [])
                <a href="{{ route('admin.audit-logs.index') }}" class="button button-quiet" style="padding: 9px 14px;">Reset</a>
            @endif
        </div>
    </form>

    <div class="audit-stream">
        @forelse($logs as $log)
        <div class="audit-row" style="align-items: flex-start; gap: 12px; flex-wrap: wrap;">
            <div style="flex: 1; min-width: 280px;">
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <span class="audit-action-tag">{{ $log->action }}</span>
                    @if($log->actor)
                        <span class="staff-role-badge" style="margin-top: 0;">{{ ucfirst($log->actor->role) }}</span>
                        <strong>{{ $log->actor->name }}</strong>
                    @else
                        <span class="staff-role-badge" style="margin-top: 0; background: #E2E8F0; color: #334155;">System</span>
                        <strong>Automated Job</strong>
                    @endif
                </div>
                <div style="font-size: 12px; color: var(--moa-slate); margin-top: 4px;">
                    Target: <strong>{{ \App\Http\Controllers\AuditLogController::describeSubject($log) }}</strong>
                </div>
            </div>
            <div style="color: var(--moa-slate); font-size: 11.5px; text-align: right; white-space: nowrap;">
                <div>{{ $log->created_at->format('M d, Y · g:i:s A') }}</div>
                <div>{{ $log->created_at->diffForHumans() }}</div>
            </div>
        </div>
        @empty
        <div class="admin-empty">No audit log events matched your filters.</div>
        @endforelse
    </div>

    <div style="margin-top: 16px;">
        {{ $logs->links() }}
    </div>
</section>
@endsection
