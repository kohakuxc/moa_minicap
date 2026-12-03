@extends('admin.layout')

@section('title', $mode === 'requests' ? 'Pending Appointment Requests' : 'Appointments Management')

@section('content')
<div class="admin-page-head">
    <div>
        @if($mode === 'requests')
            <h1>Pending appointment <em>requests.</em></h1>
            <p>Review incoming patient booking requests, inspect digital intake details, and confirm, reschedule, or decline visits.</p>
        @else
            <h1>Appointments <em>management.</em></h1>
            <p>Accept, reschedule, cancel, or complete patient appointments and review pre-visit digital intake notes.</p>
        @endif
    </div>
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        @if($mode === 'requests')
            <a href="{{ route('admin.appointments.index') }}" class="button button-quiet" style="gap: 6px; padding: 10px 16px; font-size: 13px; border-radius: 8px; background: #FAF7F2; color: var(--ink); border: 1px solid #D5CBC0;">
                <i class="bx bx-calendar-check"></i> View All Appointments
            </a>
        @else
            <a href="{{ route('admin.appointments.requests') }}" class="button button-quiet" style="gap: 6px; padding: 10px 16px; font-size: 13px; border-radius: 8px; background: #FAF7F2; color: var(--ink); border: 1px solid #D5CBC0;">
                <i class="bx bx-calendar-exclamation"></i> Pending Requests ({{ $counts['requested'] }})
            </a>
        @endif
        <a href="{{ route('admin.queue') }}" class="button button-teal" style="gap: 6px; padding: 10px 16px; font-size: 13px; border-radius: 8px;">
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
        <strong>Check appointment update:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Summary KPIs -->
<div class="kpi-grid-5" style="margin-bottom: 20px;">
    <div class="kpi-card-custom kpi-appointments">
        <div class="kpi-header"><span>Pending Requests</span><i class="bx bx-time-five" style="color: #D97706;"></i></div>
        <div class="kpi-value">{{ $counts['requested'] }}</div>
        <div class="kpi-sub">Awaiting clinic confirmation</div>
    </div>
    <div class="kpi-card-custom kpi-lab">
        <div class="kpi-header"><span>Confirmed</span><i class="bx bx-check-circle" style="color: var(--moa-teal);"></i></div>
        <div class="kpi-value">{{ $counts['confirmed'] }}</div>
        <div class="kpi-sub">Scheduled & approved visits</div>
    </div>
    <div class="kpi-card-custom">
        <div class="kpi-header"><span>Today's Total</span><i class="bx bx-calendar" style="color: var(--moa-bronze);"></i></div>
        <div class="kpi-value">{{ $counts['today'] }}</div>
        <div class="kpi-sub">Appointments on today's calendar</div>
    </div>
    <div class="kpi-card-custom kpi-noshow">
        <div class="kpi-header"><span>Cancelled / No-Show</span><i class="bx bx-x-circle" style="color: #C53030;"></i></div>
        <div class="kpi-value">{{ $counts['cancelled'] }}</div>
        <div class="kpi-sub">{{ $counts['completed'] }} completed overall</div>
    </div>
</div>

<!-- Filter Bar -->
<section class="admin-panel" style="margin-top: 0;">
    <form method="GET" action="{{ $mode === 'requests' ? route('admin.appointments.requests') : route('admin.appointments.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 18px;">
        <label style="flex: 2; min-width: 220px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Search Patient / Service
            <input type="text" name="q" value="{{ $search }}" placeholder="Patient name, contact no., email, or service..." style="padding: 9px 11px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        @if($mode !== 'requests')
        <label style="flex: 1; min-width: 160px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Status
            <select name="status" style="padding: 9px 11px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">All Statuses</option>
                <option value="requested" @selected($statusFilter === 'requested')>Requested</option>
                <option value="confirmed" @selected($statusFilter === 'confirmed')>Confirmed</option>
                <option value="in_progress" @selected($statusFilter === 'in_progress')>In Progress</option>
                <option value="completed" @selected($statusFilter === 'completed')>Completed</option>
                <option value="rescheduled" @selected($statusFilter === 'rescheduled')>Rescheduled</option>
                <option value="rejected" @selected($statusFilter === 'rejected')>Rejected</option>
                <option value="cancelled" @selected($statusFilter === 'cancelled')>Cancelled</option>
                <option value="no_show" @selected($statusFilter === 'no_show')>No-Show</option>
            </select>
        </label>
        @endif
        <label style="flex: 1; min-width: 150px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Appointment Date
            <input type="date" name="date" value="{{ $dateFilter }}" style="padding: 9px 11px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="button button-teal" style="padding: 9px 18px; min-height: 39px; border-radius: 8px; font-size: 13px; gap: 6px;">Filter</button>
            @if($search !== '' || ($mode !== 'requests' && $statusFilter !== '') || $dateFilter !== '')
                <a href="{{ $mode === 'requests' ? route('admin.appointments.requests') : route('admin.appointments.index') }}" class="button button-quiet" style="padding: 9px 14px; min-height: 39px; border-radius: 8px; font-size: 13px; background: #FAF7F2; color: var(--ink); border: 1px solid #D5CBC0;">Reset</a>
            @endif
        </div>
    </form>

    <div class="admin-record-list">
        @forelse($appointments as $appointment)
        <article class="admin-appointment-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap;">
                <div style="display: flex; gap: 14px; align-items: flex-start; flex: 1; min-width: 260px;">
                    <div class="admin-record-date" style="flex-shrink: 0;">
                        <strong>{{ $appointment->starts_at->format('d') }}</strong>
                        <span>{{ $appointment->starts_at->format('M') }}</span>
                    </div>
                    <div class="admin-appointment-main" style="min-width: 0;">
                        <div style="font-size: 11px; font-weight: 700; letter-spacing: 0.6px; text-transform: uppercase; color: var(--moa-bronze); margin-bottom: 2px;">
                            {{ $appointment->starts_at->format('l, M j, Y · g:i A') }} ({{ $appointment->duration_minutes }} min)
                        </div>
                        <h3 style="margin: 2px 0 4px; font-size: 20px; line-height: 1.15;">
                            @if($appointment->user)
                                <a href="{{ route('admin.patients.show', $appointment->user) }}" style="color: inherit; text-decoration: underline; text-decoration-color: #D5CBC0;">
                                    {{ $appointment->user->name }}
                                </a>
                            @else
                                Patient
                            @endif
                        </h3>
                        <p style="margin: 2px 0; font-size: 13px; color: var(--ink);">
                            <strong>{{ $appointment->service }}</strong>
                            {{ $appointment->doctor ? ' · Dr./Opt. ' . $appointment->doctor->name : '' }}
                        </p>
                        <small style="display: block; margin-top: 2px; font-size: 12px; color: var(--moa-slate);">
                            Contact: {{ $appointment->user?->phone ?: 'No phone' }} · {{ $appointment->user?->email ?: 'No email' }}
                        </small>
                    </div>
                </div>

                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <span class="record-status status-{{ $appointment->status }}" style="border-radius: 6px; padding: 6px 10px;">{{ ucfirst(str_replace('_', ' ', $appointment->status)) }}</span>
                    @if($appointment->status === 'requested')
                        <form method="POST" action="{{ route('admin.appointments.update', $appointment) }}" style="margin: 0;">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="confirmed">
                            <button type="submit" class="button button-teal" style="font-size: 12.5px; font-weight: 600; padding: 8px 14px; border-radius: 8px; gap: 6px;">
                                <i class="bx bx-check"></i> Accept
                            </button>
                        </form>
                    @endif
                    @if($appointment->user && in_array($appointment->status, ['confirmed', 'rescheduled'], true))
                        <form method="POST" action="{{ route('admin.queue.check-in', $appointment) }}" style="margin: 0;">
                            @csrf
                            <button type="submit" class="button button-quiet" style="font-size: 12.5px; font-weight: 600; padding: 8px 14px; border-radius: 8px; gap: 6px; background: #FAF7F2; color: var(--ink); border: 1px solid #D5CBC0;">
                                <i class="bx bx-log-in-circle"></i> Check In
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            <!-- Notes & Digital Intake Summary -->
            @if($appointment->notes || $appointment->reason || $appointment->digitalIntake)
            <details style="width: 100%; box-sizing: border-box; background: #FAF7F2; border: 1px solid #E5DFD7; border-radius: 10px; padding: 10px 14px; font-size: 12.5px;">
                <summary style="cursor: pointer; font-weight: 600; color: var(--moa-bronze);">
                    View Patient Notes &amp; Digital Intake
                </summary>
                <div style="margin-top: 8px; display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px;">
                    @if($appointment->notes)
                        <div><strong>Booking Notes:</strong> {{ $appointment->notes }}</div>
                    @endif
                    @if($appointment->reason)
                        <div><strong>Status / Cancellation Reason:</strong> {{ $appointment->reason }}</div>
                    @endif
                    @if($appointment->digitalIntake)
                        @php($intake = $appointment->digitalIntake)
                        <div><strong>Symptoms:</strong> {{ $intake->symptoms ?: '—' }}</div>
                        <div><strong>Medical History:</strong> {{ $intake->medical_history ?: '—' }}</div>
                        <div><strong>Ocular History:</strong> {{ $intake->ocular_history ?: '—' }}</div>
                        <div><strong>Current Medications:</strong> {{ $intake->current_medications ?: '—' }}</div>
                        <div><strong>Allergies:</strong> {{ $intake->allergies ?: '—' }}</div>
                        <div><strong>Glasses Wear Duration:</strong> {{ $intake->glassesWearDurationLabel() ?: '—' }}</div>
                    @endif
                </div>
            </details>
            @endif

            <!-- Update / Reschedule / Cancel Form -->
            <form class="admin-update-form" method="POST" action="{{ route('admin.appointments.update', $appointment) }}" data-admin-form style="padding-top: 10px; border-top: 1px dashed #EAE4DC;">
                @csrf
                @method('PATCH')
                <select name="status" aria-label="Appointment status">
                    <option value="requested" @selected($appointment->status === 'requested')>Requested</option>
                    <option value="confirmed" @selected($appointment->status === 'confirmed')>Confirmed</option>
                    <option value="in_progress" @selected($appointment->status === 'in_progress')>In progress</option>
                    <option value="completed" @selected($appointment->status === 'completed')>Completed</option>
                    <option value="rescheduled" @selected($appointment->status === 'rescheduled')>Rescheduled</option>
                    <option value="rejected" @selected($appointment->status === 'rejected')>Rejected</option>
                    <option value="cancelled" @selected($appointment->status === 'cancelled')>Cancelled</option>
                    <option value="no_show" @selected($appointment->status === 'no_show')>No-Show</option>
                </select>
                <input type="datetime-local" name="starts_at" value="{{ $appointment->starts_at->format('Y-m-d\TH:i') }}" aria-label="Appointment time">
                <textarea name="reason" rows="1" data-auto-grow class="auto-grow-textarea" placeholder="Reason (required for cancel, reject, or reschedule)" aria-label="Reason">{{ $appointment->reason }}</textarea>
                <button class="button button-quiet" type="submit" data-admin-submit>Save Update</button>
            </form>
        </article>
        @empty
        <div class="admin-empty">
            {{ $mode === 'requests' ? 'No pending appointment requests at the moment.' : 'No appointments match your current filters.' }}
        </div>
        @endforelse
    </div>

    <div style="margin-top: 16px;">
        {{ $appointments->links() }}
    </div>
</section>
@endsection
