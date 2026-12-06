@extends('patient.layout')

@section('title', 'Smart Online Booking & Digital Intake')

@section('content')
    <div class="patient-page-head">
        <div>
            <h1>Smart online booking & <em>pre-visit intake.</em></h1>
            <p>Select your specialized optical service, choose your preferred optometrist, and complete your digital health intake ahead of your visit.</p>
        </div>
    </div>

    @if(session('success'))
        <p class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
            <i class="bx bx-check-circle"></i> {{ session('success') }}
        </p>
    @endif

    @if($errors->any())
        <div class="admin-validation" role="alert" style="margin-bottom: 20px;">
            <strong>Check your booking details:</strong>
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    @if($activeAppointment)
        <div class="portal-feedback" role="note" style="border-left: 4px solid var(--moa-bronze, #b7772f); background: rgba(240, 186, 127, 0.18); color: #6b4a1f; margin-bottom: 20px;">
            <strong><i class="bx bx-info-circle"></i> You already have an appointment.</strong><br>
            {{ $activeAppointment->service }} on {{ $activeAppointment->starts_at->format('l, F j, Y \a\t g:i A') }}.
            {{ \App\Support\BookingRules::oneAppointmentPolicy() }}
            If you continue, you'll be asked to confirm and give a reason for cancelling it.
        </div>
    @endif

    <div class="split-page-grid" style="grid-template-columns: 2fr 1.2fr; gap: 32px;">
        <section class="portal-panel booking-panel" style="padding: 28px;">
            <form method="POST" action="{{ route('appointments.store', [], false) }}" data-booking-form novalidate style="display: flex; flex-direction: column; gap: 20px;">
                @csrf
                <input type="hidden" name="replace_existing" value="0" data-replace-flag>
                <input type="hidden" name="cancellation_reason" value="" data-replace-reason-field>
                <!-- Section 1: Service & Specialist -->
                <div>
                    <div style="font-weight: 700; font-size: 14px; color: var(--moa-bronze); margin-bottom: 12px; display: flex; align-items: center; gap: 6px;">
                        <span>1.</span> SELECT CLINICAL SERVICE & SPECIALIST
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 14px;">
                        @include('patient.appointments._service-picker', [
                            'services' => $services,
                            'consultationFee' => $consultationFee ?? \App\Models\ClinicSetting::consultationFee(),
                        ])

                        <label style="display: flex; flex-direction: column; gap: 5px; font-weight: 600; font-size: 13px;">
                            Doctor / Optometrist
                            <select name="doctor_id" id="doctor_select" style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 14px;">
                                <option value="">First Available Doctor / Optometrist</option>
                                @foreach($doctors as $doc)
                                    <option value="{{ $doc->id }}">{{ $doc->name }} ({{ ucfirst($doc->role) }})</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </div>

                <!-- Section 2: Date & Available Slot -->
                <div style="border-top: 1px solid #EAE4DC; padding-top: 18px;">
                    <div style="font-weight: 700; font-size: 14px; color: var(--moa-bronze); margin-bottom: 12px; display: flex; align-items: center; gap: 6px;">
                        <span>2.</span> CHOOSE DATE & REAL-TIME SLOT
                    </div>

                    @php
                        $defaultDoctorId = $doctors->first()?->id;
                        $calendar = \App\Support\BookingRules::monthCalendar(null, $defaultDoctorId);
                        $scheduleSummary = \App\Support\BookingRules::scheduleSummary($defaultDoctorId);
                    @endphp
                    <style>
                        .symptoms-textarea { width: 100%; box-sizing: border-box; padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-family: inherit; font-size: 13px; line-height: 1.45; resize: none; overflow: hidden; overflow-wrap: break-word; word-break: break-word; }
                    </style>
                    <div style="display: flex; flex-direction: column; gap: 8px; font-weight: 600; font-size: 13px; margin-bottom: 14px;">
                        <span class="required">Date</span>
                        <small style="font-weight: 400; color: #7a7064;">Appointments must be booked at least {{ \App\Support\BookingRules::LEAD_DAYS }} days in advance, with a maximum of {{ \App\Support\BookingRules::DAILY_LIMIT }} appointments per day. {{ $scheduleSummary['closedWeekdaysText'] }} {{ $scheduleSummary['closedDatesText'] }} Use the calendar to browse upcoming months and tap any available date.</small>
                        <div class="cal-shell" data-calendar data-current-month="{{ $calendar['month'] }}" data-prev-month="{{ $calendar['prevMonth'] }}" data-next-month="{{ $calendar['nextMonth'] }}">
                            <div class="cal-header">
                                <button type="button" class="cal-nav" data-cal-prev {{ $calendar['canPrev'] ? '' : 'disabled' }} aria-label="Previous month">
                                    <i class="bx bx-chevron-left"></i>
                                </button>
                                <h3 class="cal-title" data-cal-title>{{ $calendar['monthLabel'] }}</h3>
                                <button type="button" class="cal-nav" data-cal-next aria-label="Next month">
                                    <i class="bx bx-chevron-right"></i>
                                </button>
                            </div>
                            <div class="cal-weekdays" aria-hidden="true">
                                <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
                            </div>
                            <div class="cal-grid" data-cal-grid role="group" aria-label="Choose an appointment date">
                                @foreach($calendar['days'] as $day)
                                    <button type="button"
                                        class="cal-day {{ $day['in_month'] ? '' : 'outside' }} {{ $day['is_today'] ? 'is-today' : '' }} {{ $day['status'] === 'full' ? 'is-full' : '' }} {{ $day['available'] ? '' : 'unavailable' }}"
                                        data-day="{{ $day['date'] }}"
                                        data-reason="{{ $day['reason'] ?? '' }}"
                                        aria-label="{{ \Carbon\Carbon::parse($day['date'])->format('l, F j, Y') }}{{ $day['available'] ? '' : ' (Unavailable)' }}">
                                        <strong>{{ $day['day'] }}</strong>
                                        @if($day['is_today'])
                                            <small>Today</small>
                                        @elseif(!$day['in_month'])
                                            <small>{{ $day['month'] }}</small>
                                        @elseif($day['status'] === 'full')
                                            <small>Full</small>
                                        @elseif($day['status'] === 'closed')
                                            <small>Closed</small>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        <div class="cal-legend">
                            <span class="cal-legend-item"><i class="cal-swatch avail"></i> Open</span>
                            <span class="cal-legend-item"><i class="cal-swatch sel"></i> Selected</span>
                            <span class="cal-legend-item"><i class="cal-swatch unavail"></i> Unavailable / Closed</span>
                            <span class="cal-legend-item"><i class="cal-swatch full"></i> Fully Booked</span>
                        </div>
                        <input type="hidden" name="appointment_date" data-slot-date>
                    </div>

                    <label style="display: flex; flex-direction: column; gap: 5px; font-weight: 600; font-size: 13px;">
                        <span class="required">Available Time</span>
                        <small style="font-weight: 400; color: #7a7064;">{{ $scheduleSummary['slotTimesSummary'] }}</small>
                        <select name="starts_at" required data-slot-select disabled style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px;">
                            <option>Select a date first</option>
                        </select>
                    </label>
                    <p class="auth-error" data-slot-error hidden role="alert" style="color: #C53030; font-size: 13px; margin-top: 8px;"></p>
                </div>

                <!-- Section 3: Digital Pre-Visit Health Intake -->
                <div style="border-top: 1px solid #EAE4DC; padding-top: 18px; background: #FAF7F2; padding: 18px; border-radius: 12px;">
                    <div style="font-weight: 700; font-size: 14px; color: var(--moa-teal); margin-bottom: 4px; display: flex; align-items: center; gap: 6px;">
                        <span>3.</span> PRE-VISIT DIGITAL INTAKE (OPTIONAL BUT RECOMMENDED)
                    </div>
                    <p style="font-size: 12px; color: var(--moa-slate); margin: 0 0 14px;">
                        Helps your optometrist prepare necessary diagnostic equipment and verify insurance allowances ahead of time.
                    </p>

                    <div style="display: flex; flex-direction: column; gap: 12px;">
                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                            Current Vision Symptoms / Chief Concerns
                            <textarea name="symptoms" rows="1" data-auto-grow class="symptoms-textarea" placeholder="e.g. Blurriness when reading, eye strain at computer, headaches">{{ old('symptoms') }}</textarea>
                        </label>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; align-items: start;">
                            <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                                Medical / General Health History
                                <textarea name="medical_history" rows="1" data-auto-grow class="symptoms-textarea auto-grow-textarea" placeholder="e.g. Hypertension, Diabetes, None">{{ old('medical_history') }}</textarea>
                            </label>
                            <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                                Known Allergies / Eye Sensitivities
                                <textarea name="allergies" rows="1" data-auto-grow class="symptoms-textarea auto-grow-textarea" placeholder="e.g. Latex, preservative drops, None">{{ old('allergies') }}</textarea>
                            </label>
                        </div>

                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                            How Long Have You Been Wearing Glasses?
                            <select name="glasses_wear_duration" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
                                <option value="">Select duration (optional)</option>
                                @foreach(\App\Models\DigitalIntake::GLASSES_WEAR_DURATIONS as $value => $label)
                                    <option value="{{ $value }}" {{ old('glasses_wear_duration') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <label style="display: flex; flex-direction: column; gap: 5px; font-weight: 600; font-size: 13px;">
                        Additional Notes for Reception Desk
                        <textarea name="notes" rows="3" data-auto-grow class="auto-grow-textarea" placeholder="Tell us anything else we should know ahead of your visit" style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-family: inherit; font-size: 13px;">{{ old('notes') }}</textarea>
                    </label>

                    <div role="note" style="display: flex; gap: 10px; align-items: flex-start; padding: 11px 13px; border-radius: 8px; background: rgba(100, 188, 180, 0.12); border-left: 3px solid var(--moa-teal); font-size: 12.5px; line-height: 1.5; color: #1f3b3a;">
                        <i class="bx bx-info-circle" style="font-size: 17px; color: var(--moa-teal); margin-top: 1px; flex-shrink: 0;"></i>
                        <div>
                            <strong>Special Disability &amp; Accessibility Reminder:</strong>
                            If you have a special disability or require accessibility accommodations, please let us know in the notes above by specifying both the <strong>type of disability</strong> and its <strong>level or severity</strong> (e.g., mild, moderate, or severe) so our clinic team can prepare accordingly.
                        </div>
                    </div>
                </div>

                <button class="button button-teal button-primary" type="submit" data-submit style="padding: 12px 24px; font-size: 14px;">
                    Confirm & Submit Booking Request
                </button>
            </form>
        </section>

        <aside class="portal-note" style="padding: 24px; background: #fff; border: 1px solid #E5DFD7; border-radius: 12px; height: fit-content;">
            <h2 style="margin: 8px 0 12px; font-size: 20px;">What to bring on your visit.</h2>
            <ul style="padding-left: 18px; font-size: 13px; color: #4A4540; line-height: 1.6; margin: 0 0 18px;">
                <li>Your current spectacles or contact lens packaging.</li>
                <li>A list of any current intake medications you are taking (including oral medications and eye drops).</li>
                <li>Your medical history, if you have one and it is necessary or relevant to your visit.</li>
                <li>Sunglasses for light sensitivity afterwards, if you are having retinal pupil dilation.</li>
            </ul>

            <div style="background: rgba(240, 186, 127, 0.18); border-radius: 8px; padding: 14px; font-size: 12px; color: var(--moa-bronze);">
                <strong>Fast-Track Front Desk:</strong> Completing your digital pre-visit intake above automatically generates your queue ticket upon arrival!
            </div>
        </aside>
    </div>
@endsection

@if($activeAppointment)
@push('modals')
<div class="modal-backdrop logout-modal-backdrop" data-replace-modal hidden>
    <section class="modal logout-modal" role="dialog" aria-modal="true" aria-labelledby="replace-title" style="max-width: 520px;">
        <button class="modal-close" type="button" data-replace-close aria-label="Close">×</button>
        <h2 id="replace-title">One appointment per account</h2>
        <p>{{ \App\Support\BookingRules::oneAppointmentPolicy() }}</p>
        <p style="background: #f6f1ea; border-radius: 8px; padding: 10px 12px; font-size: 14px;">
            <strong>Your current appointment:</strong><br>
            {{ $activeAppointment->service }} · {{ $activeAppointment->starts_at->format('l, F j, Y \a\t g:i A') }}
        </p>
        <label style="display: flex; flex-direction: column; gap: 5px; font-weight: 600; font-size: 13px; text-align: left;">
            Reason for cancelling your current appointment
            <textarea rows="3" maxlength="500" data-replace-reason placeholder="e.g. I need a different date" style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font: inherit;"></textarea>
        </label>
        <label style="display: flex; gap: 8px; align-items: flex-start; font-size: 13px; margin-top: 12px; text-align: left;">
            <input type="checkbox" data-replace-agree style="margin-top: 3px;">
            <span>I understand the policy and agree to cancel my previous appointment in order to book this new one.</span>
        </label>
        <p class="auth-error" data-replace-error hidden role="alert" style="color: #C53030; font-size: 13px; margin: 10px 0 0;"></p>
        <div class="logout-actions">
            <button class="button button-quiet" type="button" data-replace-close>Keep my current appointment</button>
            <button class="button button-dark" type="button" data-replace-confirm>Cancel previous &amp; book new</button>
        </div>
    </section>
</div>
@endpush
@endif
@push('scripts')
<script>
const bookingForm = document.querySelector('[data-booking-form]');
const submitButton = document.querySelector('[data-submit]');
const dateInput = document.querySelector('[data-slot-date]');
const doctorSelect = document.getElementById('doctor_select');
const calendarShell = document.querySelector('[data-calendar]');
const calendarGrid = document.querySelector('[data-cal-grid]');
const calendarTitle = document.querySelector('[data-cal-title]');
const calPrevBtn = document.querySelector('[data-cal-prev]');
const calNextBtn = document.querySelector('[data-cal-next]');

async function loadSlots() {
    const dateVal = dateInput?.value;
    if (!dateVal) return;

    const select = document.querySelector('[data-slot-select]');
    const error = document.querySelector('[data-slot-error]');
    select.disabled = true;
    select.setAttribute('aria-busy', 'true');
    select.innerHTML = '<option>Loading available times…</option>';
    error.hidden = true;

    try {
        let url = '{{ route('appointments.slots', [], false) }}?date=' + encodeURIComponent(dateVal);
        if (doctorSelect?.value) {
            url += '&doctor_id=' + encodeURIComponent(doctorSelect.value);
        }

        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Unable to load times.');

        select.innerHTML = data.data.length
            ? '<option value="">Choose a time slot</option>' + data.data.map(slot => `<option value="${slot.value}">${slot.label}</option>`).join('')
            : '<option>No times available for this date</option>';

        select.disabled = !data.data.length;
        select.removeAttribute('aria-busy');

        if (!data.data.length) {
            error.textContent = data.reason || 'There are no open times on this date. Please choose another date.';
            error.hidden = false;
        }
    } catch (errorValue) {
        select.innerHTML = '<option>Unable to load times</option>';
        select.removeAttribute('aria-busy');
        error.textContent = errorValue.message;
        error.hidden = false;
    }
}

function renderCalendarMonth(payload) {
    if (!calendarShell || !calendarGrid) return;
    calendarShell.dataset.currentMonth = payload.month;
    calendarShell.dataset.prevMonth = payload.prevMonth;
    calendarShell.dataset.nextMonth = payload.nextMonth;
    calendarTitle.textContent = payload.monthLabel;
    calPrevBtn.disabled = !payload.canPrev;

    const fragment = document.createDocumentFragment();
    payload.days.forEach((day) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'cal-day'
            + (day.in_month ? '' : ' outside')
            + (day.is_today ? ' is-today' : '')
            + (day.status === 'full' ? ' is-full' : '')
            + (day.available ? '' : ' unavailable')
            + (dateInput?.value === day.date && day.available ? ' selected' : '');
        btn.dataset.day = day.date;
        btn.dataset.reason = day.reason || '';
        btn.setAttribute('aria-label', `${day.weekday}, ${day.month} ${day.day}${day.available ? '' : ' (Unavailable)'}`);

        const strong = document.createElement('strong');
        strong.textContent = day.day;
        btn.appendChild(strong);

        if (day.is_today || !day.in_month || day.status === 'full' || day.status === 'closed') {
            const small = document.createElement('small');
            small.textContent = day.is_today
                ? 'Today'
                : (!day.in_month ? day.month : (day.status === 'full' ? 'Full' : 'Closed'));
            btn.appendChild(small);
        }

        fragment.appendChild(btn);
    });

    calendarGrid.replaceChildren(fragment);
}

async function loadCalendarMonth(monthStr) {
    if (!monthStr) return;
    calPrevBtn.disabled = true;
    calNextBtn.disabled = true;
    try {
        let url = '{{ route('appointments.calendar', [], false) }}?month=' + encodeURIComponent(monthStr);
        if (doctorSelect?.value) {
            url += '&doctor_id=' + encodeURIComponent(doctorSelect.value);
        }
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || 'Unable to load calendar.');
        renderCalendarMonth(payload);
    } catch (errorValue) {
        const error = document.querySelector('[data-slot-error]');
        if (error) {
            error.textContent = errorValue.message;
            error.hidden = false;
        }
    } finally {
        calNextBtn.disabled = false;
    }
}

calPrevBtn?.addEventListener('click', () => loadCalendarMonth(calendarShell?.dataset.prevMonth));
calNextBtn?.addEventListener('click', () => loadCalendarMonth(calendarShell?.dataset.nextMonth));

calendarGrid?.addEventListener('click', (event) => {
    const card = event.target.closest('.cal-day');
    if (!card) return;

    const select = document.querySelector('[data-slot-select]');
    const error = document.querySelector('[data-slot-error]');
    calendarGrid.querySelectorAll('.cal-day').forEach((item) => item.classList.remove('selected', 'focused'));

    if (card.dataset.reason) {
        // Blocked date: explain why instead of selecting it.
        card.classList.add('focused');
        dateInput.value = '';
        select.innerHTML = '<option>Select an available date first</option>';
        select.disabled = true;
        error.textContent = card.dataset.reason;
        error.hidden = false;
        return;
    }

    card.classList.add('selected');
    dateInput.value = card.dataset.day;
    loadSlots();
});
doctorSelect?.addEventListener('change', async () => {
    await loadCalendarMonth(calendarShell?.dataset.currentMonth);
    if (dateInput?.value) {
        loadSlots();
    }
});

bookingForm?.addEventListener('submit', (event) => {
    if (bookingForm.dataset.guardConfirmed === '1') {
        submitButton.disabled = true;
        submitButton.setAttribute('aria-busy', 'true');
        if (submitButton.firstChild) submitButton.firstChild.textContent = '';
        return;
    }

    const missing = [];
    const serviceInput = bookingForm.querySelector('#service_select');
    const dateValEl = bookingForm.querySelector('[data-slot-date]');
    const slotSelectEl = bookingForm.querySelector('[data-slot-select]');

    if (!serviceInput || !serviceInput.value.trim()) {
        missing.push({ el: bookingForm.querySelector('[data-service-trigger]') || serviceInput, label: 'Optical Service' });
    }
    if (!dateValEl || !dateValEl.value.trim()) {
        missing.push({ el: bookingForm.querySelector('.cal-shell') || dateValEl, label: 'Appointment Date' });
    }
    if (!slotSelectEl || slotSelectEl.disabled || !slotSelectEl.value.trim()) {
        slotSelectEl?.classList.add('is-ehr-missing');
        missing.push({ el: slotSelectEl, label: 'Available Time' });
    }

    if (missing.length > 0 && window.MOAFormGuard) {
        event.preventDefault();
        window.MOAFormGuard.openValidationModal(missing, {
            kicker: 'Incomplete Appointment Booking',
            title: 'Please fill all boxes',
            subtitle: 'Please select a service, date, and available time slot before booking your appointment.',
        });
        return;
    }

    const flag = document.querySelector('[data-replace-flag]');
    const modal = document.querySelector('[data-replace-modal]');
    if (modal && flag.value !== '1') {
        // Existing appointment: show the one-appointment policy and ask for agreement + reason first.
        event.preventDefault();
        modal.hidden = false;
        modal.querySelector('[data-replace-reason]')?.focus();
        return;
    }

    if (window.MOAFormGuard) {
        event.preventDefault();
        const escapeB = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const serviceText = bookingForm.querySelector('[data-service-trigger-label]')?.textContent?.trim() || 'Optical Service';
        const doctorText = doctorSelect?.selectedOptions?.[0]?.textContent?.trim() || 'First Available Doctor / Optometrist';
        const dateText = dateValEl?.value || '';
        const slotText = slotSelectEl?.selectedOptions?.[0]?.textContent?.trim() || slotSelectEl?.value || '';
        const symptomsVal = bookingForm.querySelector('textarea[name="symptoms"]')?.value.trim() || '';

        const rows = [
            ['Optical Service', serviceText],
            ['Doctor / Optometrist', doctorText],
            ['Date', dateText],
            ['Time Slot', slotText],
        ];
        if (symptomsVal) rows.push(['Vision Symptoms', symptomsVal]);

        const summaryHtml = `<table style="width:100%;border-collapse:collapse;font-size:12.5px;">${rows.map(([k, v]) =>
            `<tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;width:36%;color:#031273;">${escapeB(k)}</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;color:#364772;">${escapeB(v)}</td></tr>`
        ).join('')}</table>`;

        window.MOAFormGuard.confirmForm(bookingForm, {
            kicker: 'Ready to Book',
            title: 'Confirm appointment details',
            subtitle: 'All required booking details are filled. Please review the details below — are you sure you want to submit this appointment request?',
            buttonText: 'Confirm & Submit Request',
            summaryHtml,
            onConfirm: () => {
                bookingForm.dataset.guardConfirmed = '1';
                bookingForm.submit();
            },
        });
        return;
    }

    submitButton.disabled = true;
    submitButton.setAttribute('aria-busy', 'true');
    submitButton.firstChild.textContent = '';
});

(() => {
    const modal = document.querySelector('[data-replace-modal]');
    if (!modal) return;
    const error = modal.querySelector('[data-replace-error]');
    const close = () => { modal.hidden = true; error.hidden = true; };
    modal.querySelectorAll('[data-replace-close]').forEach((btn) => btn.addEventListener('click', close));
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });
    modal.querySelector('[data-replace-confirm]').addEventListener('click', () => {
        const reason = modal.querySelector('[data-replace-reason]').value.trim();
        if (!modal.querySelector('[data-replace-agree]').checked) {
            error.textContent = 'Please tick the box to confirm you agree to cancel your previous appointment.';
            error.hidden = false;
            return;
        }
        if (reason.length < {{ \App\Support\BookingRules::CANCELLATION_REASON_MIN }}) {
            error.textContent = 'Please give a reason for cancelling (at least {{ \App\Support\BookingRules::CANCELLATION_REASON_MIN }} characters).';
            error.hidden = false;
            return;
        }
        document.querySelector('[data-replace-flag]').value = '1';
        document.querySelector('[data-replace-reason-field]').value = reason;
        modal.hidden = true;
        bookingForm.requestSubmit(submitButton);
    });
    @if(session('existing_appointment'))
        modal.hidden = false;
    @endif
})();

(() => {
    const picker = document.querySelector('[data-service-picker]');
    if (!picker) return;

    const hiddenInput = picker.querySelector('#service_select');
    const trigger = picker.querySelector('[data-service-trigger]');
    const triggerLabel = picker.querySelector('[data-service-trigger-label]');
    const menu = picker.querySelector('[data-service-menu]');
    const options = Array.from(picker.querySelectorAll('[data-service-option]'));
    const detail = {
        category: picker.querySelector('[data-detail-category]'),
        name: picker.querySelector('[data-detail-name]'),
        description: picker.querySelector('[data-detail-description]'),
    };
    const selectedNoteDesc = document.querySelector('[data-selected-service-desc]');

    const previewOption = (opt) => {
        if (!opt) return;
        options.forEach((btn) => btn.classList.toggle('is-hovered', btn === opt));
        if (detail.category) detail.category.textContent = opt.dataset.category || 'Clinical';
        if (detail.name) detail.name.textContent = opt.dataset.name || '';
        if (detail.description) detail.description.textContent = opt.dataset.description || '';
    };

    const selectOption = (opt) => {
        if (!opt) return;
        if (hiddenInput) {
            hiddenInput.value = opt.dataset.id || '';
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (triggerLabel) {
            triggerLabel.textContent = opt.dataset.label || opt.dataset.name || '';
        }
        if (selectedNoteDesc) {
            selectedNoteDesc.textContent = opt.dataset.description || '';
        }
        options.forEach((btn) => {
            const isMatch = btn === opt;
            btn.classList.toggle('is-selected', isMatch);
            btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
            const icon = btn.querySelector('i.bx');
            if (icon) {
                icon.className = isMatch ? 'bx bx-check' : 'bx bx-info-circle';
                icon.style.opacity = isMatch ? '1' : '0.45';
            }
        });
        previewOption(opt);
    };

    const openMenu = () => {
        menu.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        const current = options.find((btn) => btn.classList.contains('is-selected')) || options[0];
        if (current) {
            previewOption(current);
        }
    };

    const closeMenu = (restoreFocus = false) => {
        if (menu.hidden) return;
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        options.forEach((btn) => btn.classList.remove('is-hovered'));
        if (restoreFocus) trigger.focus();
    };

    trigger.addEventListener('click', () => {
        if (menu.hidden) openMenu();
        else closeMenu();
    });

    trigger.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (menu.hidden) openMenu();
            const currentIdx = options.findIndex((btn) => btn.classList.contains('is-selected'));
            const target = options[Math.max(0, currentIdx)] || options[0];
            target?.focus();
        }
    });

    options.forEach((opt, idx) => {
        opt.addEventListener('mouseenter', () => previewOption(opt));
        opt.addEventListener('focus', () => previewOption(opt));
        opt.addEventListener('click', () => {
            selectOption(opt);
            closeMenu(true);
        });
        opt.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                options[(idx + 1) % options.length]?.focus();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                options[(idx - 1 + options.length) % options.length]?.focus();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                closeMenu(true);
            }
        });
    });

    document.addEventListener('click', (event) => {
        if (!picker.contains(event.target)) {
            closeMenu(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !menu.hidden) {
            closeMenu(true);
        }
    });
})();
</script>
@endpush
