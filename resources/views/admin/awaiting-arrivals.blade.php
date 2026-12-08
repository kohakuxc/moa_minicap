@extends('admin.layout')

@section('title', 'Awaiting Arrivals')

@section('content')
<div class="admin-page-head arrivals-head">
    <div>
        <h1>Awaiting <em>arrivals.</em></h1>
        <p>Accepted and rescheduled appointments with scheduled dates, organized chronologically for smooth front-desk check-in.</p>
    </div>
    <div class="arrivals-head-actions">
        <a href="{{ route('admin.appointments.requests') }}" class="button arrivals-btn-outline">
            <i class="bx bx-calendar-exclamation"></i>
            <span>Pending Requests</span>
            @if($counts['requested'] > 0)
                <span class="arrivals-count-chip">{{ $counts['requested'] }}</span>
            @endif
        </a>
        @if(auth()->user()->isOptometrist())
            <a href="{{ route('admin.appointments.follow-ups') }}" class="button arrivals-btn-outline">
                <i class="bx bx-calendar-heart"></i>
                <span>Follow-Ups</span>
            </a>
        @endif
        @if(auth()->user()->isReceptionist())
            <a href="{{ route('admin.queue') }}" class="button button-teal arrivals-btn-solid">
                <i class="bx bx-list-ol"></i>
                <span>Front-Desk Queue</span>
            </a>
        @endif
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback arrivals-feedback-success" role="status">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if(session('info'))
    <p class="portal-feedback arrivals-feedback-info" role="status">
        <i class="bx bx-info-circle"></i> {{ session('info') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Check appointment update:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Summary KPIs -->
<div class="kpi-grid-5 arrivals-kpi-grid">
    <div class="kpi-card-custom kpi-appointments">
        <div class="kpi-header"><span>Arriving Today</span><i class="bx bx-calendar-check" style="color: var(--moa-teal);"></i></div>
        <div class="kpi-value">{{ $counts['today'] }}</div>
        <div class="kpi-sub">{{ $counts['checked_in_today'] }} checked in today</div>
    </div>
    <div class="kpi-card-custom kpi-lab">
        <div class="kpi-header"><span>Tomorrow</span><i class="bx bx-sun" style="color: var(--moa-bronze);"></i></div>
        <div class="kpi-value">{{ $counts['tomorrow'] }}</div>
        <div class="kpi-sub">Scheduled for {{ now()->addDay()->format('M j, Y') }}</div>
    </div>
    <div class="kpi-card-custom kpi-revenue">
        <div class="kpi-header"><span>Upcoming Scheduled</span><i class="bx bx-calendar-event" style="color: var(--bronze);"></i></div>
        <div class="kpi-value">{{ $counts['upcoming'] }}</div>
        <div class="kpi-sub">{{ $counts['awaiting_total'] }} total awaiting arrival</div>
    </div>
    <a href="{{ route('admin.appointments.requests') }}" class="kpi-card-custom kpi-noshow arrivals-kpi-link" title="Review incoming booking requests">
        <div class="kpi-header"><span>Pending Requests</span><i class="bx bx-time-five" style="color: #D97706;"></i></div>
        <div class="kpi-value">{{ $counts['requested'] }}</div>
        <div class="kpi-sub">Awaiting clinic confirmation &rarr;</div>
    </a>
</div>

<section class="admin-panel arrivals-panel">
    <!-- Quick Timeframe Tabs & Filters -->
    <div class="arrivals-toolbar">
        <nav class="arrivals-range-tabs" aria-label="Schedule timeframe">
            @php
                $rangeOptions = [
                    'today' => ['label' => 'Today', 'count' => $counts['today']],
                    'tomorrow' => ['label' => 'Tomorrow', 'count' => $counts['tomorrow']],
                    'upcoming' => ['label' => 'Upcoming', 'count' => $counts['upcoming']],
                    'all' => ['label' => 'All Scheduled', 'count' => $counts['awaiting_total']],
                ];
            @endphp
            @foreach($rangeOptions as $key => $option)
                <a href="{{ route('admin.appointments.index', array_filter(['range' => $key === 'all' ? null : $key, 'q' => $search ?: null, 'status' => $statusFilter ?: null])) }}"
                   class="arrivals-range-tab {{ ($dateFilter === '' && $rangeFilter === $key) ? 'is-active' : '' }}">
                    <span>{{ $option['label'] }}</span>
                    <span class="arrivals-tab-badge">{{ $option['count'] }}</span>
                </a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.appointments.index') }}" class="arrivals-filter-form">
            @if($rangeFilter !== 'all' && $dateFilter === '')
                <input type="hidden" name="range" value="{{ $rangeFilter }}">
            @endif
            <label class="arrivals-filter-field arrivals-filter-search">
                <span>Search Patient / Service</span>
                <div class="arrivals-input-wrap">
                    <i class="bx bx-search"></i>
                    <input type="text" name="q" value="{{ $search }}" placeholder="Patient name, contact no., email, or service...">
                </div>
            </label>
            <label class="arrivals-filter-field">
                <span>Status</span>
                <select name="status">
                    <option value="">All Accepted</option>
                    <option value="arrived" @selected($statusFilter === 'arrived')>Arrived (Waiting Room)</option>
                    <option value="confirmed" @selected($statusFilter === 'confirmed')>Confirmed</option>
                    <option value="rescheduled" @selected($statusFilter === 'rescheduled')>Rescheduled</option>
                </select>
            </label>
            <label class="arrivals-filter-field">
                <span>Scheduled Date</span>
                <input type="date" name="date" value="{{ $dateFilter }}">
            </label>
            <div class="arrivals-filter-actions">
                <button type="submit" class="button button-teal arrivals-btn-solid">Filter</button>
                @if($search !== '' || $statusFilter !== '' || $dateFilter !== '' || $rangeFilter !== 'all')
                    <a href="{{ route('admin.appointments.index') }}" class="button arrivals-btn-outline">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <!-- Date-Grouped Accepted Appointments -->
    @forelse($groups as $group)
        <div class="arrivals-group" data-arrivals-group="{{ $group['key'] }}">
            <div class="arrivals-group-head">
                <div class="arrivals-group-title">
                    <span class="arrivals-group-dot arrivals-dot-{{ $group['key'] }}"></span>
                    <h2>{{ $group['label'] }}</h2>
                    <span class="arrivals-group-meta">{{ $group['meta'] }}</span>
                </div>
                <span class="arrivals-group-count">
                    {{ $group['items']->count() }} {{ \Illuminate\Support\Str::plural('visit', $group['items']->count()) }}
                </span>
            </div>

            <div class="arrivals-list">
                @foreach($group['items'] as $appointment)
                    @php
                        $isDrawerOpen = (string) old('appointment_id') === (string) $appointment->id;
                    @endphp
                    <article class="arrival-card {{ $isDrawerOpen ? 'is-manage-open' : '' }}" data-arrival-card>
                        <div class="arrival-card-main">
                            <div class="arrival-schedule-col">
                                <div class="arrival-date-badge">
                                    <strong>{{ $appointment->starts_at->format('d') }}</strong>
                                    <span>{{ $appointment->starts_at->format('M') }}</span>
                                </div>
                                <div class="arrival-time-meta">
                                    <strong>{{ $appointment->starts_at->format('g:i A') }}</strong>
                                    <span>{{ $appointment->starts_at->format('D, Y') }}</span>
                                </div>
                            </div>

                            <div class="arrival-info-col">
                                <div class="arrival-title-row">
                                    <h3>
                                        @if($appointment->user)
                                            <a href="{{ route('admin.patients.show', $appointment->user) }}">{{ $appointment->user->name }}</a>
                                        @else
                                            Patient
                                        @endif
                                    </h3>
                                    <span class="record-status status-{{ $appointment->status }}">
                                        @if($appointment->status === 'arrived')
                                            Arrived &middot; Waiting Room{{ $appointment->check_in_token ? ' (' . $appointment->check_in_token . ')' : '' }}
                                        @else
                                            {{ ucfirst(str_replace('_', ' ', $appointment->status)) }}
                                        @endif
                                    </span>
                                </div>

                                <p class="arrival-service-line">
                                    <strong>{{ $appointment->service }}</strong>
                                    @if($appointment->doctor)
                                        <span>&middot; Dr./Opt. {{ $appointment->doctor->name }}</span>
                                    @endif
                                </p>

                                <div class="arrival-contact-row">
                                    <span><i class="bx bx-phone"></i> {{ $appointment->user?->phone ?: 'No phone' }}</span>
                                    <span><i class="bx bx-envelope"></i> {{ $appointment->user?->email ?: 'No email' }}</span>
                                    @if($appointment->created_at)
                                        <span><i class="bx bx-time-five"></i> Booked {{ $appointment->created_at->copy()->timezone(\App\Support\BookingRules::TIMEZONE)->format('M j, Y · g:i A') }}</span>
                                    @endif
                                </div>

                                @if($appointment->notes || $appointment->reason || $appointment->digitalIntake)
                                    <details class="arrival-intake">
                                        <summary>
                                            <i class="bx bx-notepad"></i>
                                            <span>Patient Notes &amp; Digital Intake</span>
                                        </summary>
                                        <div class="arrival-intake-grid">
                                            @if($appointment->notes)
                                                <div><strong>Booking Notes:</strong> {{ $appointment->notes }}</div>
                                            @endif
                                            @if($appointment->reason)
                                                <div><strong>Schedule / Update Note:</strong> {{ $appointment->reason }}</div>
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
                            </div>

                            <div class="arrival-actions-col">
                                @if($appointment->user)
                                    @if($appointment->status !== 'arrived')
                                        <form method="POST" action="{{ route('admin.queue.arrive', $appointment) }}" style="margin: 0;">
                                            @csrf
                                            <button type="submit" class="button arrival-btn-arrive" title="Brand patient as Arrived and place in Waiting Room">
                                                <i class="bx bx-user-check"></i>
                                                <span>Mark Arrived</span>
                                            </button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.queue.check-in', $appointment) }}" style="margin: 0;">
                                        @csrf
                                        <button type="submit" class="button button-teal arrival-btn-checkin"
                                            title="{{ auth()->user()->isOptometrist() ? 'Move to In Consultation and open Consultation Form' : 'Add to Waiting Room and open Front-Desk Queue' }}">
                                            <i class="bx bx-log-in-circle"></i>
                                            <span>Check In</span>
                                        </button>
                                    </form>
                                @endif
                                <button type="button"
                                        class="arrival-btn-manage"
                                        data-arrival-toggle
                                        aria-expanded="{{ $isDrawerOpen ? 'true' : 'false' }}"
                                        aria-controls="arrival-drawer-{{ $appointment->id }}">
                                    <i class="bx bx-sliders-alt"></i>
                                    <span>Manage</span>
                                    <i class="bx bx-chevron-down arrival-chevron"></i>
                                </button>
                            </div>
                        </div>

                        <div class="arrival-drawer" id="arrival-drawer-{{ $appointment->id }}" data-arrival-drawer @unless($isDrawerOpen) aria-hidden="true" @endunless>
                            <div class="arrival-drawer-inner">
                                <form class="arrival-manage-form" method="POST" action="{{ route('admin.appointments.update', $appointment) }}" data-admin-form>
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="appointment_id" value="{{ $appointment->id }}">

                                    <label class="arrival-form-field">
                                        <span>Status</span>
                                        <select name="status" data-arrival-status>
                                            <option value="confirmed" @selected(($isDrawerOpen ? old('status') : $appointment->status) === 'confirmed')>Confirmed</option>
                                            <option value="arrived" @selected(($isDrawerOpen ? old('status') : $appointment->status) === 'arrived')>Arrived (Waiting Room)</option>
                                            <option value="rescheduled" @selected(($isDrawerOpen ? old('status') : $appointment->status) === 'rescheduled')>Rescheduled</option>
                                            <option value="no_show" @selected(($isDrawerOpen ? old('status') : $appointment->status) === 'no_show')>No-Show</option>
                                            <option value="cancelled" @selected(($isDrawerOpen ? old('status') : $appointment->status) === 'cancelled')>Cancelled</option>
                                        </select>
                                    </label>

                                    <label class="arrival-form-field">
                                        <span>Scheduled Date &amp; Time</span>
                                        <input type="datetime-local"
                                               name="starts_at"
                                               value="{{ $isDrawerOpen ? old('starts_at', $appointment->starts_at->format('Y-m-d\TH:i')) : $appointment->starts_at->format('Y-m-d\TH:i') }}">
                                    </label>

                                    <label class="arrival-form-field arrival-form-reason">
                                        <span>Reason / Notes <em class="arrival-reason-hint" data-reason-hint>(required for reschedule or cancel)</em></span>
                                        <textarea name="reason"
                                                  rows="1"
                                                  data-auto-grow
                                                  class="auto-grow-textarea"
                                                  placeholder="Add reschedule or cancellation reason (min. 5 characters)...">{{ $isDrawerOpen ? old('reason', $appointment->reason) : $appointment->reason }}</textarea>
                                    </label>

                                    <div class="arrival-drawer-actions">
                                        <button type="submit" class="button button-teal arrivals-btn-solid" data-admin-submit>
                                            <i class="bx bx-check"></i> Save Update
                                        </button>
                                        <button type="button" class="button arrivals-btn-outline" data-arrival-close>
                                            Close
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    @empty
        <div class="arrivals-empty">
            <div class="arrivals-empty-icon"><i class="bx bx-calendar-check"></i></div>
            <h3>No awaiting arrivals found</h3>
            <p>
                @if($search !== '' || $statusFilter !== '' || $dateFilter !== '' || $rangeFilter !== 'all')
                    No accepted appointments match your current filter criteria. Try resetting your filters or check another timeframe.
                @else
                    All accepted appointments have been checked in, or new booking requests are still waiting in Pending Requests.
                @endif
            </p>
            <div class="arrivals-empty-actions">
                @if($search !== '' || $statusFilter !== '' || $dateFilter !== '' || $rangeFilter !== 'all')
                    <a href="{{ route('admin.appointments.index') }}" class="button button-teal arrivals-btn-solid">Reset Filters</a>
                @endif
                <a href="{{ route('admin.appointments.requests') }}" class="button arrivals-btn-outline">Review Pending Requests</a>
            </div>
        </div>
    @endforelse

    @if($appointments->hasPages())
        <div class="arrivals-pagination">
            {{ $appointments->links() }}
        </div>
    @endif
</section>
@endsection

@push('scripts')
<script>
    (() => {
        const cards = document.querySelectorAll('[data-arrival-card]');
        const setDrawerState = (card, open) => {
            const toggle = card.querySelector('[data-arrival-toggle]');
            const drawer = card.querySelector('[data-arrival-drawer]');
            card.classList.toggle('is-manage-open', open);
            toggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
            drawer?.setAttribute('aria-hidden', open ? 'false' : 'true');
            if (open) {
                card.querySelectorAll('[data-auto-grow]').forEach((el) => {
                    el.style.height = '';
                    if (el.value) {
                        el.style.height = el.scrollHeight + 'px';
                    }
                });
            }
        };

        const syncReasonHint = (card) => {
            const select = card.querySelector('[data-arrival-status]');
            const hint = card.querySelector('[data-reason-hint]');
            const textarea = card.querySelector('textarea[name="reason"]');
            if (!select || !hint || !textarea) return;
            const needsReason = ['rescheduled', 'cancelled'].includes(select.value);
            hint.classList.toggle('is-required', needsReason);
            textarea.required = needsReason;
        };

        cards.forEach((card) => {
            syncReasonHint(card);

            card.querySelector('[data-arrival-toggle]')?.addEventListener('click', () => {
                const isOpen = card.classList.contains('is-manage-open');
                setDrawerState(card, !isOpen);
            });

            card.querySelector('[data-arrival-close]')?.addEventListener('click', () => {
                setDrawerState(card, false);
            });

            card.querySelector('[data-arrival-status]')?.addEventListener('change', () => {
                syncReasonHint(card);
            });
        });
    })();
</script>
@endpush
