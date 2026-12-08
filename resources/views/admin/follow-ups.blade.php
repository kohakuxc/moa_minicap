@extends('admin.layout')

@section('title', '3-Month Follow-Ups')

@section('content')
<div class="admin-page-head arrivals-head">
    <div>
        <h1>3-Month <em>follow-ups.</em></h1>
        <p>Track post-consultation and eyewear-dispensed patients returning every 3 months. Glasses dispensed automatically schedule a confirmed 3-month return visit.</p>
    </div>
    <div class="arrivals-head-actions">
        <a href="{{ route('admin.appointments.requests') }}" class="button arrivals-btn-outline">
            <i class="bx bx-calendar-exclamation"></i>
            <span>Pending Requests</span>
        </a>
        <a href="{{ route('admin.appointments.index', ['range' => 'today']) }}" class="button arrivals-btn-outline">
            <i class="bx bx-calendar-check"></i>
            <span>Awaiting Arrivals</span>
        </a>
        <button type="button" class="button button-teal arrivals-btn-solid" data-open-add-followup>
            <i class="bx bx-plus-circle"></i>
            <span>Add Follow-Up</span>
        </button>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback arrivals-feedback-success" role="status">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Check follow-up action:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Summary KPIs -->
<div class="kpi-grid-5 arrivals-kpi-grid" style="margin-bottom: 22px;">
    <a href="{{ route('admin.appointments.follow-ups', ['filter' => 'open']) }}" class="kpi-card-custom kpi-appointments arrivals-kpi-link">
        <div class="kpi-header"><span>Open Follow-Ups</span><i class="bx bx-time-five" style="color: #D97706;"></i></div>
        <div class="kpi-value">{{ $counts['open'] }}</div>
        <div class="kpi-sub">Awaiting booking or reminder</div>
    </a>
    <a href="{{ route('admin.appointments.follow-ups', ['filter' => 'due']) }}" class="kpi-card-custom kpi-noshow arrivals-kpi-link">
        <div class="kpi-header"><span>Due Within 14 Days</span><i class="bx bx-bell-ring" style="color: #C53030;"></i></div>
        <div class="kpi-value">{{ $counts['due'] }}</div>
        <div class="kpi-sub">Due soon or overdue for check</div>
    </a>
    <a href="{{ route('admin.appointments.follow-ups', ['filter' => 'booked']) }}" class="kpi-card-custom kpi-lab arrivals-kpi-link">
        <div class="kpi-header"><span>Scheduled Returns</span><i class="bx bx-calendar-check" style="color: var(--moa-teal);"></i></div>
        <div class="kpi-value">{{ $counts['booked'] }}</div>
        <div class="kpi-sub">Confirmed in Appointments</div>
    </a>
    <a href="{{ route('admin.appointments.follow-ups', ['filter' => 'glasses']) }}" class="kpi-card-custom kpi-revenue arrivals-kpi-link">
        <div class="kpi-header"><span>Eyewear Dispensed</span><i class="bx bx-glasses" style="color: var(--moa-bronze);"></i></div>
        <div class="kpi-value">{{ $counts['glasses'] }}</div>
        <div class="kpi-sub">Post-fitting 3-month returns</div>
    </a>
</div>

<!-- Filter Tabs & Search -->
<section class="admin-panel arrivals-panel">
    <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px;">
        @php
            $tabs = [
                'open' => 'Open Queue',
                'due' => 'Due / Overdue',
                'booked' => 'Scheduled Visits',
                'consultation' => 'After Consultation',
                'glasses' => 'After Glasses Dispensed',
                'dismissed' => 'Dismissed',
                'all' => 'All Records',
            ];
        @endphp
        @foreach($tabs as $tabKey => $tabLabel)
            <a href="{{ route('admin.appointments.follow-ups', array_filter(['filter' => $tabKey, 'q' => $search])) }}"
               class="button {{ $filter === $tabKey ? 'button-teal arrivals-btn-solid' : 'arrivals-btn-outline' }}"
               style="padding: 7px 14px; font-size: 12.5px;">
                {{ $tabLabel }}
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('admin.appointments.follow-ups') }}" class="req-filter-form" style="margin-bottom: 18px;">
        <input type="hidden" name="filter" value="{{ $filter }}">
        <label class="arrivals-filter-field arrivals-filter-search">
            <span>Search Patient / Notes</span>
            <div class="arrivals-input-wrap">
                <i class="bx bx-search"></i>
                <input type="text" name="q" value="{{ $search }}" placeholder="Patient name, contact no., email, or notes...">
            </div>
        </label>
        <div class="arrivals-filter-actions">
            <button type="submit" class="button button-teal arrivals-btn-solid">Search</button>
            @if($search !== '')
                <a href="{{ route('admin.appointments.follow-ups', ['filter' => $filter]) }}" class="button arrivals-btn-outline">Reset</a>
            @endif
        </div>
    </form>

    <div class="req-list">
        @forelse($followUps as $followUp)
            @php
                $patient = $followUp->patient;
                $patientName = $patient?->name ?? 'Patient';
                $isOverdue = $followUp->isOverdue();
                $isDueSoon = $followUp->isDueSoon();
                $linkedAppt = \App\Models\RecallAlert::hasExtendedColumns() ? $followUp->appointment : null;
                $linkedConsult = \App\Models\RecallAlert::hasExtendedColumns() ? $followUp->consultation : null;
                $linkedLab = \App\Models\RecallAlert::hasExtendedColumns() ? $followUp->labOrder : null;
                $statusBg = match (true) {
                    $isOverdue => 'background: #FEE2E2; color: #991B1B;',
                    $followUp->status === \App\Models\RecallAlert::STATUS_BOOKED => 'background: #DCFCE7; color: #166534;',
                    $followUp->status === \App\Models\RecallAlert::STATUS_NOTIFIED => 'background: #DBEAFE; color: #1E40AF;',
                    $followUp->status === \App\Models\RecallAlert::STATUS_DISMISSED => 'background: #F3F4F6; color: #4B5563;',
                    $isDueSoon => 'background: #FEF3C7; color: #92400E;',
                    default => 'background: #EFE8E1; color: #7A5530;',
                };
                $sourceBg = match ($followUp->source ?? null) {
                    \App\Models\RecallAlert::SOURCE_GLASSES_DISPENSED => 'background: #E0F2FE; color: #075985;',
                    \App\Models\RecallAlert::SOURCE_CONSULTATION => 'background: #EDE9FE; color: #5B21B6;',
                    default => 'background: #F5F5F4; color: #44403C;',
                };
            @endphp
            <article class="arrival-card req-card" data-followup-card="{{ $followUp->id }}">
                <div class="arrival-card-main">
                    <div class="arrival-time-col" style="min-width: 112px; text-align: center;">
                        @if($linkedAppt && $linkedAppt->starts_at)
                            <div style="font-size: 11px; font-weight: 700; color: #166534; text-transform: uppercase;">Scheduled</div>
                            <div style="font-size: 15px; font-weight: 700; color: var(--moa-ink);">{{ $linkedAppt->starts_at->format('M j, Y') }}</div>
                            <div style="font-size: 12px; color: var(--moa-slate);">{{ $linkedAppt->starts_at->format('g:i A') }}</div>
                        @else
                            <div style="font-size: 11px; font-weight: 700; color: {{ $isOverdue ? '#991B1B' : 'var(--moa-bronze)' }}; text-transform: uppercase;">Target Return</div>
                            <div style="font-size: 15px; font-weight: 700; color: var(--moa-ink);">{{ $followUp->due_date?->format('M j, Y') ?? '—' }}</div>
                            <div style="font-size: 11.5px; color: var(--moa-slate);">{{ $followUp->due_date?->diffForHumans() }}</div>
                        @endif
                    </div>

                    <div class="arrival-details-col" style="flex: 1;">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <strong style="font-size: 15.5px;">{{ $patientName }}</strong>
                            <span class="staff-role-badge" style="{{ $statusBg }}">{{ $followUp->statusLabel() }}</span>
                            <span class="staff-role-badge" style="{{ $sourceBg }}">{{ $followUp->sourceLabel() }}</span>
                        </div>
                        <div style="font-size: 13px; color: var(--moa-ink); margin-top: 4px; font-weight: 500;">
                            {{ $followUp->service_name ?: \App\Services\FollowUpService::DEFAULT_SERVICE_NAME }}
                        </div>
                        @if(filled($followUp->notes))
                            <p style="margin: 4px 0; font-size: 12.5px; color: #57534E;">{{ $followUp->notes }}</p>
                        @endif
                        <div style="display: flex; flex-wrap: wrap; gap: 12px; font-size: 12px; color: var(--moa-slate); margin-top: 4px;">
                            @if($patient?->phone)
                                <span><i class="bx bx-phone"></i> {{ $patient->phone }}</span>
                            @endif
                            @if($patient?->email)
                                <span><i class="bx bx-envelope"></i> {{ $patient->email }}</span>
                            @endif
                            @if($linkedConsult)
                                <span><i class="bx bx-clipboard"></i> <a href="{{ route('admin.consultations.show', $linkedConsult) }}" style="color: var(--moa-teal); font-weight: 600;">{{ $linkedConsult->record_number }}</a></span>
                            @endif
                            @if($linkedLab)
                                <span><i class="bx bx-glasses"></i> Order #{{ $linkedLab->order_number }}{{ $linkedLab->frame ? " ({$linkedLab->frame->brand} {$linkedLab->frame->model_name})" : '' }}</span>
                            @endif
                            @if($followUp->last_notified_at)
                                <span><i class="bx bx-mail-send"></i> Reminded {{ $followUp->last_notified_at->format('M j, Y · g:i A') }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="arrival-actions-col" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                    @if($followUp->status !== \App\Models\RecallAlert::STATUS_BOOKED && $followUp->status !== \App\Models\RecallAlert::STATUS_DISMISSED)
                        <button type="button"
                                class="button button-teal arrivals-btn-solid"
                                style="font-size: 12px; padding: 7px 12px;"
                                data-open-schedule-modal
                                data-action="{{ route('admin.appointments.follow-ups.schedule', $followUp) }}"
                                data-patient-name="{{ $patientName }}"
                                data-due-date="{{ $followUp->due_date?->toDateString() }}">
                            <i class="bx bx-calendar-plus"></i> Schedule Visit
                        </button>
                    @endif

                    @if($followUp->status !== \App\Models\RecallAlert::STATUS_DISMISSED)
                        <form method="POST" action="{{ route('admin.appointments.follow-ups.remind', $followUp) }}" style="margin: 0;">
                            @csrf
                            <button type="submit" class="button arrivals-btn-outline" style="font-size: 12px; padding: 7px 12px;">
                                <i class="bx bx-mail-send"></i> Send Reminder
                            </button>
                        </form>
                    @endif

                    @if($followUp->status !== \App\Models\RecallAlert::STATUS_BOOKED)
                        <button type="button"
                                class="button arrivals-btn-outline"
                                style="font-size: 12px; padding: 7px 12px;"
                                data-open-edit-followup
                                data-action="{{ route('admin.appointments.follow-ups.update', $followUp) }}"
                                data-patient-name="{{ $patientName }}"
                                data-due-date="{{ $followUp->due_date?->toDateString() }}"
                                data-service-name="{{ $followUp->service_name ?: \App\Services\FollowUpService::DEFAULT_SERVICE_NAME }}"
                                data-notes="{{ $followUp->notes }}"
                                data-status="{{ $followUp->status }}">
                            <i class="bx bx-edit-alt"></i> Adjust
                        </button>
                    @endif

                    @if(in_array($followUp->status, [\App\Models\RecallAlert::STATUS_PENDING, \App\Models\RecallAlert::STATUS_NOTIFIED], true))
                        <form method="POST" action="{{ route('admin.appointments.follow-ups.update', $followUp) }}" style="margin: 0;">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ \App\Models\RecallAlert::STATUS_DISMISSED }}">
                            <button type="submit" class="button arrivals-btn-outline" style="font-size: 12px; padding: 7px 11px; color: #78716C;">
                                Dismiss
                            </button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <div class="admin-empty" style="padding: 28px 16px;">
                No 3-month follow-ups match the selected filter yet. Follow-ups appear here automatically after Consultation completion or Glasses Dispensing, or you can click <strong>Add Follow-Up</strong> above.
            </div>
        @endforelse
    </div>

    <div style="margin-top: 18px;">
        {{ $followUps->links() }}
    </div>
</section>
@endsection

@push('modals')
<!-- Add Manual Follow-Up Modal -->
<div class="modal-backdrop req-modal-backdrop" data-add-followup-modal hidden>
    <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="add-followup-title" style="max-width: 520px;">
        <button class="modal-close" type="button" data-close-add-followup aria-label="Close modal">&times;</button>
        <div class="req-modal-kicker">3-Month Follow-Up Submodule</div>
        <h2 id="add-followup-title">Add Patient Follow-Up</h2>
        <p class="req-modal-sub">Create a custom or 3-month return recall for a patient after consultation or glasses wear.</p>

        <form method="POST" action="{{ route('admin.appointments.follow-ups.store') }}">
            @csrf
            <div style="display: grid; gap: 12px;">
                <label class="req-modal-field">
                    <span>Patient <strong style="color: #dc2626;">*</strong></span>
                    <select name="patient_id" required style="width: 100%; padding: 9px 12px; border: 1px solid #D5CBC0; border-radius: 8px; background: #fff;">
                        <option value="">-- Select Registered Patient --</option>
                        @foreach($patients as $pat)
                            <option value="{{ $pat->id }}">{{ $pat->name }} ({{ $pat->phone ?: $pat->email }})</option>
                        @endforeach
                    </select>
                </label>

                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 10px;">
                    <label class="req-modal-field">
                        <span>Target Return Date <strong style="color: #dc2626;">*</strong></span>
                        <input type="date" name="due_date" value="{{ $defaultDueDate }}" min="{{ now()->toDateString() }}" required style="width: 100%; padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px;">
                    </label>
                    <label class="req-modal-field">
                        <span>Interval (Mos)</span>
                        <input type="number" name="interval_months" value="3" min="1" max="24" style="width: 100%; padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px;">
                    </label>
                </div>

                <label class="req-modal-field">
                    <span>Follow-Up Type / Reason</span>
                    <input type="text" name="service_name" value="{{ \App\Services\FollowUpService::DEFAULT_SERVICE_NAME }}" maxlength="120" style="width: 100%; padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px;">
                </label>

                <label class="req-modal-field">
                    <span>Clinical Follow-Up Notes</span>
                    <textarea name="notes" rows="2" maxlength="1000" placeholder="e.g. Check progressive lens adaptation and corneal comfort after 3 months."></textarea>
                </label>

                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--moa-ink); cursor: pointer;">
                    <input type="checkbox" name="auto_book" value="1">
                    <span>Automatically book a confirmed Appointment on an open clinic slot at/after the target date</span>
                </label>
            </div>

            <div class="req-modal-actions" style="margin-top: 16px;">
                <button type="button" class="button arrivals-btn-outline" data-close-add-followup>Cancel</button>
                <button type="submit" class="button button-teal arrivals-btn-solid">
                    <i class="bx bx-save"></i> Save Follow-Up
                </button>
            </div>
        </form>
    </section>
</div>

<!-- Schedule / Book Appointment Modal -->
<div class="modal-backdrop req-modal-backdrop" data-schedule-followup-modal hidden>
    <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="schedule-followup-title" style="max-width: 500px;">
        <button class="modal-close" type="button" data-close-schedule-followup aria-label="Close modal">&times;</button>
        <div class="req-modal-kicker">Book 3-Month Appointment</div>
        <h2 id="schedule-followup-title">Schedule Follow-Up Visit</h2>
        <p class="req-modal-sub">Confirm a return appointment for <strong data-schedule-patient></strong> and send email/SMS confirmation.</p>

        <form method="POST" action="" data-schedule-form>
            @csrf
            <div style="display: grid; gap: 12px; margin-bottom: 14px;">
                <label style="display: flex; align-items: flex-start; gap: 8px; font-size: 13px; padding: 10px 12px; border: 1px solid #E5DFD7; border-radius: 8px; background: #FAF7F2; cursor: pointer;">
                    <input type="radio" name="mode" value="auto" checked data-schedule-mode-radio>
                    <span>
                        <strong>Auto-Find First Open 3-Month Slot</strong><br>
                        <small style="color: var(--moa-slate);">Books the first open clinic day &amp; time slot on or after <span data-schedule-due></span>.</small>
                    </span>
                </label>
                <label style="display: flex; align-items: flex-start; gap: 8px; font-size: 13px; padding: 10px 12px; border: 1px solid #E5DFD7; border-radius: 8px; cursor: pointer;">
                    <input type="radio" name="mode" value="custom" data-schedule-mode-radio>
                    <span>
                        <strong>Choose Exact Clinic Date &amp; Time</strong><br>
                        <small style="color: var(--moa-slate);">Pick a specific open clinic day and available slot.</small>
                    </span>
                </label>

                <div data-custom-slot-fields hidden style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <label class="req-modal-field">
                        <span>Appointment Date</span>
                        <input type="date" name="appointment_date" min="{{ $minBookingDate }}" data-schedule-date-input style="width: 100%; padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px;">
                    </label>
                    <label class="req-modal-field">
                        <span>Clinic Slot Time</span>
                        <select name="appointment_time" data-schedule-time-select style="width: 100%; padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; background: #fff;">
                            @foreach($slotOptions as $slot)
                                <option value="{{ $slot['value'] }}">{{ $slot['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>

            <div class="req-modal-actions">
                <button type="button" class="button arrivals-btn-outline" data-close-schedule-followup>Cancel</button>
                <button type="submit" class="button button-teal arrivals-btn-solid">
                    <i class="bx bx-calendar-check"></i> Confirm &amp; Notify Patient
                </button>
            </div>
        </form>
    </section>
</div>

<!-- Adjust / Edit Follow-Up Modal -->
<div class="modal-backdrop req-modal-backdrop" data-edit-followup-modal hidden>
    <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="edit-followup-title" style="max-width: 480px;">
        <button class="modal-close" type="button" data-close-edit-followup aria-label="Close modal">&times;</button>
        <div class="req-modal-kicker">Adjust Follow-Up</div>
        <h2 id="edit-followup-title">Adjust Follow-Up Schedule</h2>
        <p class="req-modal-sub">Update target return date or notes for <strong data-edit-patient></strong>.</p>

        <form method="POST" action="" data-edit-form>
            @csrf
            @method('PATCH')
            <div style="display: grid; gap: 12px;">
                <label class="req-modal-field">
                    <span>Target Return Date <strong style="color: #dc2626;">*</strong></span>
                    <input type="date" name="due_date" required data-edit-due style="width: 100%; padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px;">
                </label>
                <label class="req-modal-field">
                    <span>Follow-Up Title</span>
                    <input type="text" name="service_name" maxlength="120" data-edit-service style="width: 100%; padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px;">
                </label>
                <label class="req-modal-field">
                    <span>Status</span>
                    <select name="status" data-edit-status style="width: 100%; padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; background: #fff;">
                        <option value="{{ \App\Models\RecallAlert::STATUS_PENDING }}">Pending</option>
                        <option value="{{ \App\Models\RecallAlert::STATUS_NOTIFIED }}">Notified</option>
                        <option value="{{ \App\Models\RecallAlert::STATUS_DISMISSED }}">Dismissed</option>
                    </select>
                </label>
                <label class="req-modal-field">
                    <span>Notes</span>
                    <textarea name="notes" rows="2" maxlength="1000" data-edit-notes></textarea>
                </label>
            </div>
            <div class="req-modal-actions" style="margin-top: 16px;">
                <button type="button" class="button arrivals-btn-outline" data-close-edit-followup>Cancel</button>
                <button type="submit" class="button button-teal arrivals-btn-solid">Save Changes</button>
            </div>
        </form>
    </section>
</div>
@endpush

@push('scripts')
<script>
(() => {
    const wireModal = (backdropSelector, openButtonsSelector, closeButtonsSelector, onOpen) => {
        const backdrop = document.querySelector(backdropSelector);
        if (!backdrop) return;

        const open = (btn) => {
            if (typeof onOpen === 'function') onOpen(backdrop, btn);
            backdrop.hidden = false;
            document.body.style.overflow = 'hidden';
            requestAnimationFrame(() => backdrop.classList.add('is-open'));
        };

        const close = () => {
            backdrop.classList.remove('is-open');
            document.body.style.overflow = '';
            window.setTimeout(() => {
                if (!backdrop.classList.contains('is-open')) backdrop.hidden = true;
            }, 220);
        };

        document.querySelectorAll(openButtonsSelector).forEach((btn) => btn.addEventListener('click', () => open(btn)));
        backdrop.querySelectorAll(closeButtonsSelector).forEach((btn) => btn.addEventListener('click', close));
        backdrop.addEventListener('click', (e) => { if (e.target === backdrop) close(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !backdrop.hidden) close(); });
    };

    wireModal('[data-add-followup-modal]', '[data-open-add-followup]', '[data-close-add-followup]');

    wireModal('[data-schedule-followup-modal]', '[data-open-schedule-modal]', '[data-close-schedule-followup]', (backdrop, btn) => {
        const form = backdrop.querySelector('[data-schedule-form]');
        const patientEl = backdrop.querySelector('[data-schedule-patient]');
        const dueEl = backdrop.querySelector('[data-schedule-due]');
        const dateInput = backdrop.querySelector('[data-schedule-date-input]');
        const customBox = backdrop.querySelector('[data-custom-slot-fields]');

        if (form && btn.dataset.action) form.setAttribute('action', btn.dataset.action);
        if (patientEl) patientEl.textContent = btn.dataset.patientName || 'Patient';
        if (dueEl) dueEl.textContent = btn.dataset.dueDate || 'the 3-month mark';
        if (dateInput) dateInput.value = btn.dataset.dueDate || '';

        const autoRadio = backdrop.querySelector('input[name="mode"][value="auto"]');
        if (autoRadio) autoRadio.checked = true;
        if (customBox) customBox.hidden = true;
    });

    document.querySelectorAll('[data-schedule-mode-radio]').forEach((radio) => {
        radio.addEventListener('change', () => {
            const modal = radio.closest('[data-schedule-followup-modal]');
            const customBox = modal?.querySelector('[data-custom-slot-fields]');
            const dateInput = modal?.querySelector('[data-schedule-date-input]');
            const isCustom = radio.value === 'custom' && radio.checked;
            if (customBox) customBox.hidden = !isCustom;
            if (dateInput) dateInput.required = isCustom;
        });
    });

    wireModal('[data-edit-followup-modal]', '[data-open-edit-followup]', '[data-close-edit-followup]', (backdrop, btn) => {
        const form = backdrop.querySelector('[data-edit-form]');
        if (form && btn.dataset.action) form.setAttribute('action', btn.dataset.action);
        backdrop.querySelector('[data-edit-patient]').textContent = btn.dataset.patientName || 'Patient';
        backdrop.querySelector('[data-edit-due]').value = btn.dataset.dueDate || '';
        backdrop.querySelector('[data-edit-service]').value = btn.dataset.serviceName || '';
        backdrop.querySelector('[data-edit-notes]').value = btn.dataset.notes || '';
        backdrop.querySelector('[data-edit-status]').value = btn.dataset.status || 'pending';
    });
})();
</script>
@endpush
