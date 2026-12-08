@extends('admin.layout')

@section('title', 'Pending Appointment Requests')

@section('content')
<div class="admin-page-head arrivals-head">
    <div>
        <h1>Pending appointment <em>requests.</em></h1>
        <p>Review incoming patient booking requests, approve visits directly into Awaiting Arrivals, or cancel with a
            reason to notify the patient.</p>
    </div>
    <div class="arrivals-head-actions">
        <a href="{{ route('admin.appointments.index') }}" class="button arrivals-btn-outline">
            <i class="bx bx-calendar-check"></i>
            <span>Awaiting Arrivals</span>
            <span class="arrivals-count-chip"
                style="background: #e8eeff; color: var(--ink);">{{ $counts['awaiting'] ?? $counts['confirmed'] }}</span>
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

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Check appointment action:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Summary KPIs -->
<div class="kpi-grid-5 arrivals-kpi-grid">
    <div class="kpi-card-custom kpi-appointments">
        <div class="kpi-header"><span>Pending Requests</span><i class="bx bx-time-five" style="color: #D97706;"></i>
        </div>
        <div class="kpi-value">{{ $counts['requested'] }}</div>
        <div class="kpi-sub">Awaiting accept or cancel decision</div>
    </div>
    <a href="{{ route('admin.appointments.index') }}" class="kpi-card-custom kpi-lab arrivals-kpi-link"
        title="Open Awaiting Arrivals">
        <div class="kpi-header"><span>Awaiting Arrivals</span><i class="bx bx-check-circle"
                style="color: var(--moa-teal);"></i></div>
        <div class="kpi-value">{{ $counts['awaiting'] ?? $counts['confirmed'] }}</div>
        <div class="kpi-sub">Approved &amp; scheduled visits &rarr;</div>
    </a>
    <div class="kpi-card-custom kpi-revenue">
        <div class="kpi-header"><span>Today's Total</span><i class="bx bx-calendar"
                style="color: var(--moa-bronze);"></i></div>
        <div class="kpi-value">{{ $counts['today'] }}</div>
        <div class="kpi-sub">Appointments on today's calendar</div>
    </div>
    <div class="kpi-card-custom kpi-noshow">
        <div class="kpi-header"><span>Cancelled / No-Show</span><i class="bx bx-x-circle" style="color: #C53030;"></i>
        </div>
        <div class="kpi-value">{{ $counts['cancelled'] }}</div>
        <div class="kpi-sub">{{ $counts['completed'] }} completed overall</div>
    </div>
</div>

<!-- Filter Bar & Request Queue -->
<section class="admin-panel arrivals-panel">
    <form method="GET" action="{{ route('admin.appointments.requests') }}" class="req-filter-form">
        <label class="arrivals-filter-field arrivals-filter-search">
            <span>Search Patient / Service</span>
            <div class="arrivals-input-wrap">
                <i class="bx bx-search"></i>
                <input type="text" name="q" value="{{ $search }}"
                    placeholder="Patient name, contact no., email, or service...">
            </div>
        </label>
        <label class="arrivals-filter-field">
            <span>Appointment Date</span>
            <input type="date" name="date" value="{{ $dateFilter }}">
        </label>
        <div class="arrivals-filter-actions">
            <button type="submit" class="button button-teal arrivals-btn-solid">Filter</button>
            @if($search !== '' || $dateFilter !== '')
                <a href="{{ route('admin.appointments.requests') }}" class="button arrivals-btn-outline">Reset</a>
            @endif
        </div>
    </form>

    <div class="req-list">
        @forelse($appointments as $appointment)
        @php
            $scheduleLabel = $appointment->starts_at->format('l, M j, Y · g:i A');
            $patientName = $appointment->user?->name ?? 'Patient';
        @endphp
        <article class="arrival-card req-card" data-request-card="{{ $appointment->id }}">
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
                                <a href="{{ route('admin.patients.show', $appointment->user) }}">{{ $patientName }}</a>
                            @else
                                {{ $patientName }}
                            @endif
                        </h3>
                        <span class="record-status status-{{ $appointment->status }}">
                            {{ ucfirst(str_replace('_', ' ', $appointment->status)) }}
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
                            <span>View Patient Notes &amp; Digital Intake</span>
                        </summary>
                        <div class="arrival-intake-grid">
                            @if($appointment->notes)
                                <div><strong>Booking Notes:</strong> {{ $appointment->notes }}</div>
                            @endif
                            @if($appointment->reason)
                                <div><strong>Note:</strong> {{ $appointment->reason }}</div>
                            @endif
                            @if($appointment->digitalIntake)
                            @php($intake = $appointment->digitalIntake)
                            <div><strong>Symptoms:</strong> {{ $intake->symptoms ?: '—' }}</div>
                            <div><strong>Medical History:</strong> {{ $intake->medical_history ?: '—' }}</div>
                            <div><strong>Ocular History:</strong> {{ $intake->ocular_history ?: '—' }}</div>
                            <div><strong>Current Medications:</strong> {{ $intake->current_medications ?: '—' }}</div>
                            <div><strong>Allergies:</strong> {{ $intake->allergies ?: '—' }}</div>
                            <div><strong>Glasses Wear Duration:</strong>
                                {{ $intake->glassesWearDurationLabel() ?: '—' }}</div>
                            @endif
                        </div>
                    </details>
                    @endif
                </div>

                <div class="arrival-actions-col req-decision-actions">
                    <button type="button" class="button button-teal arrivals-btn-solid req-btn-accept"
                        data-open-accept-modal
                        data-action="{{ route('admin.appointments.update', $appointment) }}"
                        data-appointment-id="{{ $appointment->id }}"
                        data-patient-name="{{ $patientName }}"
                        data-service="{{ $appointment->service }}"
                        data-schedule="{{ $scheduleLabel }}">
                        <i class="bx bx-check"></i>
                        <span>Accept</span>
                    </button>
                    <button type="button" class="button req-btn-cancel" data-open-cancel-modal
                        data-action="{{ route('admin.appointments.update', $appointment) }}"
                        data-appointment-id="{{ $appointment->id }}" data-patient-name="{{ $patientName }}"
                        data-service="{{ $appointment->service }}" data-schedule="{{ $scheduleLabel }}">
                        <i class="bx bx-x"></i>
                        <span>Cancel</span>
                    </button>
                </div>
            </div>
        </article>
        @empty
        <div class="arrivals-empty">
            <div class="arrivals-empty-icon"><i class="bx bx-check-double"></i></div>
            <h3>No pending appointment requests</h3>
            <p>
                @if($search !== '' || $dateFilter !== '')
                    No pending requests match your current search or date filter.
                @else
                    All incoming patient requests have been reviewed. Accepted visits are ready in Awaiting Arrivals.
                @endif
            </p>
            <div class="arrivals-empty-actions">
                @if($search !== '' || $dateFilter !== '')
                    <a href="{{ route('admin.appointments.requests') }}" class="button button-teal arrivals-btn-solid">Reset
                        Filters</a>
                @endif
                <a href="{{ route('admin.appointments.index') }}" class="button arrivals-btn-outline">View Awaiting
                    Arrivals</a>
            </div>
        </div>
        @endforelse
    </div>

    @if($appointments->hasPages())
        <div class="arrivals-pagination">
            {{ $appointments->links() }}
        </div>
    @endif
</section>
@endsection

@push('modals')
    <div class="modal-backdrop req-modal-backdrop" data-accept-request-modal hidden>
        <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="accept-request-title"
            aria-describedby="accept-request-desc">
            <button class="modal-close" type="button" data-close-accept-modal
                aria-label="Close acceptance dialog">&times;</button>
            <div class="req-modal-kicker" style="background: #dcfce7; color: #166534;">
                <i class="bx bx-check-circle"></i> Appointment Approval
            </div>
            <h2 id="accept-request-title">Appointment Accepted</h2>
            <p id="accept-request-desc" class="req-modal-sub">
                The patient will receive an email, SMS, and portal notification, and this visit will transfer to Awaiting Arrivals.
            </p>

            <div class="req-modal-summary">
                <strong data-accept-patient>Patient</strong>
                <span data-accept-service>Service</span>
                <small data-accept-schedule>Schedule</small>
            </div>

            <form method="POST" action="" data-accept-modal-form>
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="confirmed">
                <div class="req-modal-actions">
                    <button type="button" class="button arrivals-btn-outline" data-close-accept-modal>Back</button>
                    <button type="submit" class="button button-teal arrivals-btn-solid">
                        <i class="bx bx-check"></i> Confirm
                    </button>
                </div>
            </form>
        </section>
    </div>

    <div class="modal-backdrop req-modal-backdrop" data-cancel-request-modal hidden>
        <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="cancel-request-title"
            aria-describedby="cancel-request-desc">
            <button class="modal-close" type="button" data-close-cancel-modal
                aria-label="Close cancellation dialog">&times;</button>
            <div class="req-modal-kicker">
                <i class="bx bx-calendar-x"></i> Cancel Appointment Request
            </div>
            <h2 id="cancel-request-title">Write cancellation reason</h2>
            <p id="cancel-request-desc" class="req-modal-sub">
                The patient will receive an email, SMS, and portal notification explaining why this request was cancelled.
            </p>

            <div class="req-modal-summary">
                <strong data-modal-patient>Patient</strong>
                <span data-modal-service>Service</span>
                <small data-modal-schedule>Schedule</small>
            </div>

            <form method="POST"
                action="{{ old('appointment_id') ? route('admin.appointments.update', old('appointment_id')) : '' }}"
                data-cancel-modal-form>
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="cancelled">
                <input type="hidden" name="appointment_id" value="{{ old('appointment_id') }}" data-modal-appointment-id>

                <label class="req-modal-field">
                    <span>Cancellation Reason <strong style="color: #dc2626;">*</strong></span>
                    <textarea name="reason" rows="3" required
                        minlength="{{ \App\Support\BookingRules::CANCELLATION_REASON_MIN }}" maxlength="1000"
                        data-modal-reason
                        placeholder="Explain why the clinic is unable to accommodate this request (min. {{ \App\Support\BookingRules::CANCELLATION_REASON_MIN }} characters)...">{{ old('reason') }}</textarea>
                    @if($errors->has('reason'))
                        <small class="req-modal-error" data-modal-error>{{ $errors->first('reason') }}</small>
                    @else
                        <small class="req-modal-hint">Minimum {{ \App\Support\BookingRules::CANCELLATION_REASON_MIN }}
                            characters. This message is shared with the patient.</small>
                    @endif
                </label>

                <div class="req-modal-actions">
                    <button type="button" class="button arrivals-btn-outline" data-close-cancel-modal>Keep Request</button>
                    <button type="submit" class="button req-btn-cancel-confirm">
                        <i class="bx bx-send"></i> Cancel &amp; Notify Patient
                    </button>
                </div>
            </form>
        </section>
    </div>
@endpush

@push('scripts')
    <script>
        (() => {
            const acceptBackdrop = document.querySelector('[data-accept-request-modal]');
            if (acceptBackdrop) {
                const acceptForm = acceptBackdrop.querySelector('[data-accept-modal-form]');
                const acceptPatientEl = acceptBackdrop.querySelector('[data-accept-patient]');
                const acceptServiceEl = acceptBackdrop.querySelector('[data-accept-service]');
                const acceptScheduleEl = acceptBackdrop.querySelector('[data-accept-schedule]');
                let lastAcceptTrigger = null;

                const openAcceptModal = ({ action, patientName, service, schedule }) => {
                    if (action && acceptForm) acceptForm.setAttribute('action', action);
                    if (acceptPatientEl && patientName) acceptPatientEl.textContent = patientName;
                    if (acceptServiceEl && service) acceptServiceEl.textContent = service;
                    if (acceptScheduleEl && schedule) acceptScheduleEl.textContent = schedule;

                    acceptBackdrop.hidden = false;
                    document.body.style.overflow = 'hidden';
                    requestAnimationFrame(() => {
                        acceptBackdrop.classList.add('is-open');
                        acceptBackdrop.querySelector('button[type="submit"]')?.focus();
                    });
                };

                const closeAcceptModal = () => {
                    acceptBackdrop.classList.remove('is-open');
                    document.body.style.overflow = '';
                    window.setTimeout(() => {
                        if (!acceptBackdrop.classList.contains('is-open')) {
                            acceptBackdrop.hidden = true;
                            lastAcceptTrigger?.focus();
                        }
                    }, 220);
                };

                document.querySelectorAll('[data-open-accept-modal]').forEach((button) => {
                    button.addEventListener('click', () => {
                        lastAcceptTrigger = button;
                        openAcceptModal({
                            action: button.dataset.action,
                            patientName: button.dataset.patientName,
                            service: button.dataset.service,
                            schedule: button.dataset.schedule,
                        });
                    });
                });

                acceptBackdrop.querySelectorAll('[data-close-accept-modal]').forEach((button) => {
                    button.addEventListener('click', closeAcceptModal);
                });

                acceptBackdrop.addEventListener('click', (event) => {
                    if (event.target === acceptBackdrop) {
                        closeAcceptModal();
                    }
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !acceptBackdrop.hidden) {
                        closeAcceptModal();
                    }
                });
            }

            const backdrop = document.querySelector('[data-cancel-request-modal]');
            if (!backdrop) return;

            const form = backdrop.querySelector('[data-cancel-modal-form]');
            const idInput = backdrop.querySelector('[data-modal-appointment-id]');
            const patientEl = backdrop.querySelector('[data-modal-patient]');
            const serviceEl = backdrop.querySelector('[data-modal-service]');
            const scheduleEl = backdrop.querySelector('[data-modal-schedule]');
            const reasonInput = backdrop.querySelector('[data-modal-reason]');
            let lastTrigger = null;

            const openModal = ({ action, appointmentId, patientName, service, schedule, preserveReason = false }) => {
                if (action) form.setAttribute('action', action);
                if (appointmentId) idInput.value = appointmentId;
                if (patientName) patientEl.textContent = patientName;
                if (service) serviceEl.textContent = service;
                if (schedule) scheduleEl.textContent = schedule;
                if (!preserveReason) {
                    reasonInput.value = '';
                }

                backdrop.hidden = false;
                document.body.style.overflow = 'hidden';
                requestAnimationFrame(() => {
                    backdrop.classList.add('is-open');
                    reasonInput.focus();
                });
            };

            const closeModal = () => {
                backdrop.classList.remove('is-open');
                document.body.style.overflow = '';
                window.setTimeout(() => {
                    if (!backdrop.classList.contains('is-open')) {
                        backdrop.hidden = true;
                        lastTrigger?.focus();
                    }
                }, 220);
            };

            document.querySelectorAll('[data-open-cancel-modal]').forEach((button) => {
                button.addEventListener('click', () => {
                    lastTrigger = button;
                    openModal({
                        action: button.dataset.action,
                        appointmentId: button.dataset.appointmentId,
                        patientName: button.dataset.patientName,
                        service: button.dataset.service,
                        schedule: button.dataset.schedule,
                    });
                });
            });

            backdrop.querySelectorAll('[data-close-cancel-modal]').forEach((button) => {
                button.addEventListener('click', closeModal);
            });

            backdrop.addEventListener('click', (event) => {
                if (event.target === backdrop) {
                    closeModal();
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !backdrop.hidden) {
                    closeModal();
                }
            });

            @if(old('appointment_id') && $errors->has('reason'))
                const failedBtn = document.querySelector('[data-open-cancel-modal][data-appointment-id="{{ old('appointment_id') }}"]');
                if (failedBtn) {
                    openModal({
                        action: failedBtn.dataset.action,
                        appointmentId: failedBtn.dataset.appointmentId,
                        patientName: failedBtn.dataset.patientName,
                        service: failedBtn.dataset.service,
                        schedule: failedBtn.dataset.schedule,
                        preserveReason: true,
                    });
                }
            @endif
        })();
    </script>
@endpush