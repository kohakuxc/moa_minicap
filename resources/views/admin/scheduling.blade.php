@extends('admin.layout')

@section('title', 'Master Scheduling & Clinic Configuration')

@section('content')
<style>
    .sched-day-row {
        display: grid;
        grid-template-columns: 165px 1fr;
        gap: 12px;
        align-items: start;
        padding: 12px 14px;
        border: 1px solid #EAE2D7;
        border-radius: 10px;
        background: #fff;
        transition: background 0.15s ease, opacity 0.15s ease;
    }
    .sched-day-row.is-closed {
        background: #FAF7F2;
        opacity: 0.78;
    }
    .sched-time-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        align-items: center;
    }
    .sched-time-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 9px;
        border-radius: 999px;
        background: #EEF3FF;
        color: #031273;
        font-size: 12px;
        font-weight: 600;
        border: 1px solid #D3DDFB;
    }
    .sched-time-chip button {
        border: 0;
        background: none;
        color: #031273;
        cursor: pointer;
        font-size: 14px;
        line-height: 1;
        padding: 0 2px;
        opacity: 0.7;
    }
    .sched-time-chip button:hover {
        opacity: 1;
        color: #B91C1C;
    }
    @media (max-width: 680px) {
        .sched-day-row {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="admin-page-head">
    <div>
        <h1>Clinic <em>schedules &amp; services.</em></h1>
        <p>Set the doctor's weekly days and consultation hours, constantly closed holidays or gatherings, temporary leave blocks, and clinic services.</p>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Check your inputs:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(440px, 1fr)); gap: 24px;">
    <!-- 1. Doctor Weekly Schedule (Days & Times) -->
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head" style="flex-wrap: wrap; gap: 12px;">
            <div>
                <h2>Doctor availability &amp; hours</h2>
                <p>Choose which days of the week the doctor is at the clinic and which consultation times are open.</p>
            </div>
            @if($doctors->count() > 1)
                <form method="GET" action="{{ route('admin.scheduling') }}" style="margin: 0;">
                    <select name="doctor_id" onchange="this.form.submit()" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                        @foreach($doctors as $doc)
                            <option value="{{ $doc->id }}" @selected($selectedDoctor && $selectedDoctor->id === $doc->id)>
                                {{ $doc->name }} ({{ ucfirst($doc->role) }})
                            </option>
                        @endforeach
                    </select>
                </form>
            @elseif($selectedDoctor)
                <span class="staff-role-badge">{{ $selectedDoctor->name }}</span>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.scheduling.weekly.update') }}" style="display: flex; flex-direction: column; gap: 10px;" data-weekly-schedule-form data-form-guard data-confirm-title="Confirm weekly schedule" data-confirm-button="Save Weekly Schedule">
            @csrf
            <input type="hidden" name="doctor_id" value="{{ $selectedDoctor?->id }}">

            @foreach($weeklySchedule as $dow => $day)
                <div class="sched-day-row {{ $day['is_open'] ? '' : 'is-closed' }}" data-day-row="{{ $dow }}">
                    <div style="display: flex; flex-direction: column; gap: 4px;">
                        <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 700; font-size: 13.5px; cursor: pointer;">
                            <input type="checkbox" name="days[{{ $dow }}][is_open]" value="1" @checked($day['is_open']) data-day-toggle="{{ $dow }}">
                            <span>{{ $day['label'] }}</span>
                        </label>
                        <small style="font-size: 11px; color: {{ $day['is_open'] ? '#164e63' : '#9f652c' }}; font-weight: 600;" data-day-status="{{ $dow }}">
                            {{ $day['is_open'] ? 'At clinic' : 'Not at clinic (Closed)' }}
                        </small>
                    </div>

                    <div data-day-controls="{{ $dow }}" style="{{ $day['is_open'] ? '' : 'display: none;' }}">
                        <div class="sched-time-chips" data-day-chips="{{ $dow }}">
                            @foreach($day['slot_times'] as $slotTime)
                                @php
                                    $label = \Carbon\Carbon::createFromFormat('H:i:s', $slotTime, \App\Support\BookingRules::TIMEZONE)->format('g:i A');
                                @endphp
                                <span class="sched-time-chip" data-time-chip="{{ $slotTime }}">
                                    <span>{{ $label }}</span>
                                    <input type="hidden" name="days[{{ $dow }}][slot_times][]" value="{{ $slotTime }}">
                                    <button type="button" data-remove-time aria-label="Remove {{ $label }}">×</button>
                                </span>
                            @endforeach
                        </div>

                        <div style="display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-top: 8px;">
                            <input type="time" data-custom-time-input="{{ $dow }}" style="padding: 4px 8px; border: 1px solid #D5CBC0; border-radius: 6px; font-size: 12px;">
                            <button type="button" class="button button-quiet" data-add-time="{{ $dow }}" style="padding: 4px 9px; font-size: 11px;">
                                + Add time
                            </button>
                            <button type="button" class="button button-quiet" data-copy-times="{{ $dow }}" style="padding: 4px 9px; font-size: 11px;" title="Apply these times to all open days">
                                Apply to all open days
                            </button>
                        </div>
                    </div>

                    <div data-day-closed-note="{{ $dow }}" style="{{ $day['is_open'] ? 'display: none;' : '' }} font-size: 12px; color: var(--moa-slate); padding-top: 2px;">
                        Doctor does not hold clinic on {{ $day['label'] }}s.
                    </div>
                </div>
            @endforeach

            <div style="display: flex; justify-content: flex-end; margin-top: 6px;">
                <button class="button button-teal" type="submit">
                    Save Weekly Schedule
                </button>
            </div>
        </form>
    </section>

    <!-- 2. Holidays & Constantly Closed Dates -->
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>Holidays &amp; constantly closed dates</h2>
                <p>Mark annual holidays, family gatherings, or specific dates when the clinic is always closed.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.scheduling.closed-dates.store') }}" data-form-guard data-guard-kicker="Incomplete Closed Date" data-confirm-title="Confirm closed date details" data-confirm-button="Add Closed Date" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 20px; background: #FAF7F2; padding: 14px; border-radius: 10px;">
            @csrf
            <label style="grid-column: 1 / -1; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                Occasion / Reason
                <input type="text" name="title" placeholder="e.g. Christmas Day, Family Gathering, Clinic Anniversary" required maxlength="120" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
            </label>
            <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                Date
                <input type="date" name="closed_date" required style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
            </label>
            <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                Frequency
                <select name="recurrence_type" required style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
                    <option value="recurring">Every year (Annual holiday / gathering)</option>
                    <option value="one_time">One-time date only</option>
                </select>
            </label>
            <button class="button button-teal" type="submit" style="grid-column: 1 / -1; justify-self: start;">
                Add Closed Date
            </button>
        </form>

        <div class="admin-record-list" style="max-height: 430px; overflow-y: auto;">
            @forelse($closedDates as $closed)
                @php
                    if ($closed->is_recurring && $closed->month_day) {
                        $dt = \Carbon\Carbon::createFromFormat('!m-d', $closed->month_day, \App\Support\BookingRules::TIMEZONE);
                        $dayNum = $dt ? $dt->format('d') : '--';
                        $monthLbl = $dt ? $dt->format('M') : '';
                        $dateSummary = ($dt ? $dt->format('F j') : $closed->month_day) . ' · Repeats every year';
                    } else {
                        $dayNum = $closed->closed_date ? $closed->closed_date->format('d') : '--';
                        $monthLbl = $closed->closed_date ? $closed->closed_date->format('M') : '';
                        $dateSummary = ($closed->closed_date ? $closed->closed_date->format('F j, Y') : '') . ' · One-time closure';
                    }
                @endphp
                <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div class="admin-record-date">
                            <strong>{{ $dayNum }}</strong>
                            <span>{{ $monthLbl }}</span>
                        </div>
                        <div>
                            <strong>{{ $closed->title }}</strong>
                            <small style="display: block; color: var(--moa-slate);">{{ $dateSummary }}</small>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.scheduling.closed-dates.destroy', $closed) }}" onsubmit="return confirm('Remove this closed date?');" style="margin: 0;">
                        @csrf
                        @method('DELETE')
                        <button type="submit" style="color: #c53030; background: none; border: none; font-size: 12px; cursor: pointer;">
                            Remove <i class="bx bx-x"></i>
                        </button>
                    </form>
                </div>
            @empty
                <div class="admin-empty">No holidays or closed dates configured.</div>
            @endforelse
        </div>
    </section>
</div>

<!-- 3. Temporary Leave & Blackout Blocks -->
<section class="admin-panel" style="margin-top: 24px;">
    <div class="admin-section-head">
        <div>
            <h2>Temporary leave &amp; blackout blocks</h2>
            <p>Block patient bookings during temporary leave, conferences, or specific off-duty date ranges.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.leave.store') }}" data-form-guard data-guard-kicker="Incomplete Leave Block" data-confirm-title="Confirm leave block details" data-confirm-button="Register Leave Block" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; align-items: end; margin-bottom: 20px; background: #FAF7F2; padding: 14px; border-radius: 10px;">
        @csrf
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Doctor
            <select name="doctor_id" required style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
                @foreach($doctors as $doc)
                    <option value="{{ $doc->id }}">{{ $doc->name }} ({{ ucfirst($doc->role) }})</option>
                @endforeach
            </select>
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Leave Starts
            <input type="datetime-local" name="starts_at" required style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Leave Ends
            <input type="datetime-local" name="ends_at" required style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Reason
            <input type="text" name="reason" placeholder="e.g. Annual Medical Leave, Conference" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
        </label>
        <button class="button button-quiet" type="submit" style="justify-self: start;">
            Register Leave Block
        </button>
    </form>

    <div class="admin-record-list">
        @forelse($leaveBlocks as $block)
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <strong>{{ $block->doctor->name }}</strong>
                <p style="margin: 2px 0 0; font-size: 12px; color: var(--moa-slate);">
                    {{ $block->starts_at->format('M d, Y g:i A') }} – {{ $block->ends_at->format('M d, Y g:i A') }}
                    @if($block->reason) · <em>"{{ $block->reason }}"</em> @endif
                </p>
            </div>
            <form method="POST" action="{{ route('admin.leave.destroy', $block) }}" onsubmit="return confirm('Remove this leave block?');">
                @csrf
                @method('DELETE')
                <button type="submit" style="color: #c53030; background: none; border: none; font-size: 12px; cursor: pointer;">
                    Remove <i class="bx bx-x"></i>
                </button>
            </form>
        </div>
        @empty
        <div class="admin-empty">No active doctor leave blocks on file.</div>
        @endforelse
    </div>
</section>

<!-- 4. Doctor Consultation Fee & Clinical Services -->
<section class="admin-panel" style="margin-top: 24px;">
    <div class="admin-section-head">
        <div>
            <h2>Doctor consultation fee &amp; clinical services</h2>
            <p>Set the standard doctor / consultation fee per visit and manage offered clinical services (no separate service fees).</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.scheduling.consultation-fee.update') }}" data-form-guard data-guard-kicker="Incomplete Consultation Fee" data-confirm-title="Confirm consultation fee" data-confirm-button="Save Consultation Fee" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; background: rgba(100, 188, 180, 0.1); border: 1px solid rgba(100, 188, 180, 0.35); padding: 14px 16px; border-radius: 12px; margin-bottom: 16px;">
        @csrf
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; min-width: 220px;">
            Doctor / Consultation Fee (PHP)
            <input type="number" step="0.01" min="0" name="consultation_fee" value="{{ number_format((float) ($consultationFee ?? \App\Models\ClinicSetting::DEFAULT_CONSULTATION_FEE), 2, '.', '') }}" required style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; background: #fff;">
        </label>
        <button class="button button-teal" type="submit" style="padding: 9px 18px;">
            Save Consultation Fee
        </button>
        <small style="color: var(--moa-slate); font-size: 12px; flex: 1 1 260px;">
            Applied once per consultation visit in Dispensing &amp; Billing POS and shown to patients as the standard doctor fee.
        </small>
    </form>

    <form method="POST" action="{{ route('admin.services.store') }}" data-form-guard data-guard-kicker="Incomplete Service Form" data-confirm-title="Confirm new optical service" data-confirm-button="Save Service" style="display: grid; grid-template-columns: 2fr 1fr auto; gap: 12px; align-items: end; background: #FAF7F2; padding: 16px; border-radius: 12px; margin-bottom: 20px;">
        @csrf
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Service Name
            <input type="text" name="name" placeholder="e.g. Scleral Lens Assessment" required style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
        </label>
        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Category
            <select name="category" required style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px;">
                <option value="clinical">Clinical Exam</option>
                <option value="optical">Optical / Dispensing</option>
                <option value="consultation">Consultation</option>
            </select>
        </label>
        <button class="button button-dark" type="submit" style="padding: 9px 18px;">
            Save Service <i class="bx bx-plus"></i>
        </button>
        <label style="grid-column: 1 / -1; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Service Description (shown to patients on hover &amp; Care Services page)
            <textarea name="description" rows="2" maxlength="1000" data-auto-grow class="auto-grow-textarea" placeholder="Describe what this service includes and who it is for..." style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;"></textarea>
        </label>
    </form>

    <div style="overflow-x: auto;">
        <table class="ehr-table">
            <thead>
                <tr>
                    <th>Service Name</th>
                    <th>Category</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($services as $svc)
                <tr>
                    <td>
                        <strong>{{ $svc->name }}</strong>
                        @if($svc->description)<br><small style="color: var(--moa-slate);">{{ Str::limit($svc->description, 80) }}</small>@endif
                    </td>
                    <td><span class="staff-role-badge">{{ ucfirst($svc->category) }}</span></td>
                    <td>
                        <span class="record-status" style="background: {{ $svc->is_active ? 'rgba(100, 188, 180, 0.18)' : '#eee' }}; color: {{ $svc->is_active ? '#164e63' : '#777' }};">
                            {{ $svc->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.services.toggle', $svc) }}" style="margin: 0;">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="button button-quiet" style="font-size: 11px; padding: 4px 10px;">
                                {{ $svc->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<script>
(() => {
    const form = document.querySelector('[data-weekly-schedule-form]');
    if (!form) return;

    const formatTimeLabel = (hhmmss) => {
        const [hStr, mStr] = hhmmss.split(':');
        let h = parseInt(hStr, 10);
        const ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        return `${h}:${mStr} ${ampm}`;
    };

    const addChipToDay = (dow, hhmmss) => {
        const container = form.querySelector(`[data-day-chips="${dow}"]`);
        if (!container) return;
        if (container.querySelector(`[data-time-chip="${hhmmss}"]`)) return;

        const chip = document.createElement('span');
        chip.className = 'sched-time-chip';
        chip.dataset.timeChip = hhmmss;

        const text = document.createElement('span');
        text.textContent = formatTimeLabel(hhmmss);

        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = `days[${dow}][slot_times][]`;
        input.value = hhmmss;

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.setAttribute('data-remove-time', '');
        removeBtn.setAttribute('aria-label', `Remove ${text.textContent}`);
        removeBtn.textContent = '×';

        chip.append(text, input, removeBtn);
        container.appendChild(chip);

        // Keep chips sorted chronologically
        const sorted = Array.from(container.querySelectorAll('[data-time-chip]'))
            .sort((a, b) => a.dataset.timeChip.localeCompare(b.dataset.timeChip));
        sorted.forEach(node => container.appendChild(node));
    };

    form.querySelectorAll('[data-day-toggle]').forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            const dow = checkbox.dataset.dayToggle;
            const row = form.querySelector(`[data-day-row="${dow}"]`);
            const controls = form.querySelector(`[data-day-controls="${dow}"]`);
            const closedNote = form.querySelector(`[data-day-closed-note="${dow}"]`);
            const status = form.querySelector(`[data-day-status="${dow}"]`);
            const isOpen = checkbox.checked;

            row?.classList.toggle('is-closed', !isOpen);
            if (controls) controls.style.display = isOpen ? '' : 'none';
            if (closedNote) closedNote.style.display = isOpen ? 'none' : '';
            if (status) {
                status.textContent = isOpen ? 'At clinic' : 'Not at clinic (Closed)';
                status.style.color = isOpen ? '#164e63' : '#9f652c';
            }

            if (isOpen) {
                const container = form.querySelector(`[data-day-chips="${dow}"]`);
                if (container && container.children.length === 0) {
                    ['10:00:00', '13:00:00', '15:00:00'].forEach(t => addChipToDay(dow, t));
                }
            }
        });
    });

    form.addEventListener('click', (event) => {
        const removeBtn = event.target.closest('[data-remove-time]');
        if (removeBtn) {
            removeBtn.closest('[data-time-chip]')?.remove();
            return;
        }

        const addBtn = event.target.closest('[data-add-time]');
        if (addBtn) {
            const dow = addBtn.dataset.addTime;
            const input = form.querySelector(`[data-custom-time-input="${dow}"]`);
            if (!input || !input.value) return;
            const hhmmss = input.value.length === 5 ? `${input.value}:00` : input.value;
            addChipToDay(dow, hhmmss);
            input.value = '';
            return;
        }

        const copyBtn = event.target.closest('[data-copy-times]');
        if (copyBtn) {
            const sourceDow = copyBtn.dataset.copyTimes;
            const sourceChips = Array.from(form.querySelectorAll(`[data-day-chips="${sourceDow}"] [data-time-chip]`))
                .map(el => el.dataset.timeChip);

            form.querySelectorAll('[data-day-toggle]').forEach((checkbox) => {
                const targetDow = checkbox.dataset.dayToggle;
                if (!checkbox.checked || targetDow === sourceDow) return;
                const container = form.querySelector(`[data-day-chips="${targetDow}"]`);
                if (!container) return;
                container.innerHTML = '';
                sourceChips.forEach(t => addChipToDay(targetDow, t));
            });
        }
    });
})();
</script>
@endsection
