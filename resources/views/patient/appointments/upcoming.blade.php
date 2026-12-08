@extends('patient.layout')

@section('title', 'Upcoming appointments')

@section('content')
    <div class="patient-page-head compact-head">
        <div>
            <h1>Scheduled <em>appointments.</em></h1>
            <p>Keep track of what is next and make changes when you need to.</p>
        </div>
    </div>
    @if(session('success'))
        <p class="portal-feedback" role="status">{{ session('success') }}</p>
    @endif
    @if($errors->any())
        <div class="admin-validation" role="alert" style="margin-bottom: 16px;"><span>{{ $errors->first() }}</span></div>
    @endif
    <section class="records-panel">@forelse($appointments as $appointment)
        <article class="appointment-record">
            <div class="appointment-date">
                <strong>{{ $appointment->starts_at->format('d') }}</strong><span>{{ $appointment->starts_at->format('M') }}</span>
            </div>
            <div class="appointment-details">
                <div class="eyebrow">{{ $appointment->starts_at->format('l · g:i A') }}</div>
                <h2>{{ $appointment->service }}</h2>
                <p>{{ $appointment->specialist ? 'With ' . $appointment->specialist : 'M.O.A Care Team' }}
                    @if($appointment->notes) · {{ $appointment->notes }}@endif
                </p>
                @if($appointment->status === 'requested')
                    <p style="margin: 6px 0 0; font-size: 12px; color: #7a5530; font-weight: 500;">
                        <i class="bx bx-time-five" style="vertical-align: -1px;" aria-hidden="true"></i>
                        Pending doctor approval — you will be notified once your appointment is accepted.
                    </p>
                @endif
                @if($appointment->check_in_token)
                    <div style="margin-top: 6px; display: inline-flex; align-items: center; gap: 6px; font-size: 12px; background: rgba(100, 188, 180, 0.15); color: #2C6B65; border: 1px solid var(--moa-teal); padding: 3px 8px; border-radius: 4px; font-weight: 700;">
                        <span>Check-in Token:</span> <code>{{ $appointment->check_in_token }}</code>
                    </div>
                @endif
            </div><span
                class="record-status status-{{ $appointment->status }}">{{ $appointment->status === 'requested' ? 'Pending Approval' : ucfirst(str_replace('_', ' ', $appointment->status)) }}</span>@if(in_array($appointment->status, \App\Support\BookingRules::ACTIVE_STATUSES, true))
                    <button type="button"
                        class="button req-btn-cancel"
                        style="padding: 8px 14px; font-size: 13px;"
                        data-open-patient-cancel-modal
                        data-action="{{ route('appointments.cancel', $appointment, false) }}"
                        data-appointment-id="{{ $appointment->id }}"
                        data-service="{{ $appointment->service }}"
                        data-specialist="{{ $appointment->specialist ? 'With ' . $appointment->specialist : 'M.O.A Care Team' }}"
                        data-schedule="{{ $appointment->starts_at->format('l, M j, Y · g:i A') }}">
                        <i class="bx bx-x-circle"></i> Cancel
                    </button>
                @endif
    </article>@empty<div class="records-empty"><span><i class="bx bx-calendar-x"></i></span>
            <h2>Your calendar is clear.</h2>
            <p>Book an appointment when you are ready to see the care team.</p><a class="button button-teal"
                href="{{ route('patient.appointments.create', [], false) }}">Book an appointment</a>
        </div>@endforelse
    </section>
@endsection

@push('modals')
    <div class="modal-backdrop req-modal-backdrop" data-patient-cancel-modal hidden>
        <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="patient-cancel-title"
            aria-describedby="patient-cancel-desc">
            <button class="modal-close" type="button" data-close-patient-cancel-modal
                aria-label="Close cancellation dialog">&times;</button>
            <div class="req-modal-kicker">
                <i class="bx bx-calendar-x"></i> Cancel Appointment
            </div>
            <h2 id="patient-cancel-title">Write cancellation reason</h2>
            <p id="patient-cancel-desc" class="req-modal-sub">
                Please let the clinic know why you are cancelling this appointment so we can free your slot.
            </p>

            <div class="req-modal-summary">
                <strong data-modal-service>Service</strong>
                <span data-modal-specialist>Specialist</span>
                <small data-modal-schedule>Schedule</small>
            </div>

            <form method="POST"
                action="{{ old('appointment_id') ? route('appointments.cancel', old('appointment_id'), false) : '' }}"
                data-patient-cancel-form>
                @csrf
                @method('DELETE')
                <input type="hidden" name="appointment_id" value="{{ old('appointment_id') }}" data-modal-appointment-id>

                <label class="req-modal-field">
                    <span>Cancellation Reason <strong style="color: #dc2626;">*</strong></span>
                    <textarea name="reason" rows="3" required
                        minlength="{{ \App\Support\BookingRules::CANCELLATION_REASON_MIN }}" maxlength="500"
                        data-modal-reason
                        placeholder="Reason for cancelling (min. {{ \App\Support\BookingRules::CANCELLATION_REASON_MIN }} characters)...">{{ old('reason') }}</textarea>
                    @if($errors->has('reason'))
                        <small class="req-modal-error" data-modal-error>{{ $errors->first('reason') }}</small>
                    @else
                        <small class="req-modal-hint">Minimum {{ \App\Support\BookingRules::CANCELLATION_REASON_MIN }} characters required.</small>
                    @endif
                </label>

                <div class="req-modal-actions">
                    <button type="button" class="button button-quiet" data-close-patient-cancel-modal>Keep Appointment</button>
                    <button type="submit" class="button req-btn-cancel-confirm">
                        <i class="bx bx-check-circle"></i> Confirm Cancellation
                    </button>
                </div>
            </form>
        </section>
    </div>
@endpush

@push('scripts')
    <script>
        (() => {
            const backdrop = document.querySelector('[data-patient-cancel-modal]');
            if (!backdrop) return;

            const form = backdrop.querySelector('[data-patient-cancel-form]');
            const idInput = backdrop.querySelector('[data-modal-appointment-id]');
            const serviceEl = backdrop.querySelector('[data-modal-service]');
            const specialistEl = backdrop.querySelector('[data-modal-specialist]');
            const scheduleEl = backdrop.querySelector('[data-modal-schedule]');
            const reasonInput = backdrop.querySelector('[data-modal-reason]');
            let lastTrigger = null;

            const openModal = ({ action, appointmentId, service, specialist, schedule, preserveReason = false }) => {
                if (action) form.setAttribute('action', action);
                if (appointmentId) idInput.value = appointmentId;
                if (service) serviceEl.textContent = service;
                if (specialist) specialistEl.textContent = specialist;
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

            document.querySelectorAll('[data-open-patient-cancel-modal]').forEach((button) => {
                button.addEventListener('click', () => {
                    lastTrigger = button;
                    openModal({
                        action: button.dataset.action,
                        appointmentId: button.dataset.appointmentId,
                        service: button.dataset.service,
                        specialist: button.dataset.specialist,
                        schedule: button.dataset.schedule,
                    });
                });
            });

            backdrop.querySelectorAll('[data-close-patient-cancel-modal]').forEach((button) => {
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
                const failedBtn = document.querySelector('[data-open-patient-cancel-modal][data-appointment-id="{{ old('appointment_id') }}"]');
                if (failedBtn) {
                    openModal({
                        action: failedBtn.dataset.action,
                        appointmentId: failedBtn.dataset.appointmentId,
                        service: failedBtn.dataset.service,
                        specialist: failedBtn.dataset.specialist,
                        schedule: failedBtn.dataset.schedule,
                        preserveReason: true,
                    });
                }
            @endif
        })();
    </script>
@endpush