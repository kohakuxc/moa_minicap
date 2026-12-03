@extends('patient.layout')

@section('title', 'Patient Overview')

@section('content')
    <div class="patient-page-head overview-head">
        <div>
            <h1>Welcome back, <em>{{ \Illuminate\Support\Str::title(mb_strtolower(explode(' ', trim($user->name))[0])) }}</em></h1>
            <p>Keep your next appointment, verified prescriptions, eyewear orders, and visit summaries close at hand.</p>
        </div>
    </div>
    @if(session('success'))
        <p class="portal-feedback" role="status">{{ session('success') }}</p>
    @endif
    @if($errors->any())
        <div class="admin-validation" role="alert"><span>{{ $errors->first() }}</span></div>
    @endif

    <!-- Summary KPI Cards Row -->
    <section class="overview-kpi-grid" aria-label="Account summary">
        <a class="overview-kpi-card" href="{{ route('patient.appointments.upcoming', [], false) }}">
            <div class="overview-kpi-top">
                <span>Upcoming Appointments</span>
                <span class="overview-kpi-icon"><i class="bx bx-calendar-check"></i></span>
            </div>
            <strong class="overview-kpi-value">{{ $upcomingCount }}</strong>
            <small class="overview-kpi-note">
                <span>{{ $upcomingCount > 0 ? 'Scheduled & confirmed' : 'No upcoming visits' }}</span>
                <i class="bx bx-right-arrow-alt" aria-hidden="true"></i>
            </small>
        </a>

        <a class="overview-kpi-card" href="{{ route('patient.prescriptions', [], false) }}">
            <div class="overview-kpi-top">
                <span>Active Prescriptions</span>
                <span class="overview-kpi-icon"><i class="bx bx-file-blank"></i></span>
            </div>
            <strong class="overview-kpi-value">{{ $prescriptionCount }}</strong>
            <small class="overview-kpi-note">
                @if($prescriptionCount === 0)
                    <span class="overview-kpi-pill">No active Rx</span>
                @else
                    <span>Verified Rx on file</span>
                @endif
                <i class="bx bx-right-arrow-alt" aria-hidden="true"></i>
            </small>
        </a>

        <a class="overview-kpi-card" href="{{ route('patient.appointments.history', [], false) }}">
            <div class="overview-kpi-top">
                <span>Past Visits</span>
                <span class="overview-kpi-icon"><i class="bx bx-history"></i></span>
            </div>
            <strong class="overview-kpi-value">{{ $visitCount }}</strong>
            <small class="overview-kpi-note">
                <span>{{ $visitCount > 0 ? 'View visit history & receipts' : 'No completed visits yet' }}</span>
                <i class="bx bx-right-arrow-alt" aria-hidden="true"></i>
            </small>
        </a>
    </section>

    <p class="sr-only">
        You have {{ $upcomingCount }} upcoming {{ \Illuminate\Support\Str::plural('appointment', $upcomingCount) }},
        {{ $prescriptionCount }} {{ \Illuminate\Support\Str::plural('prescription', $prescriptionCount) }} on file and
        {{ $visitCount }} past {{ \Illuminate\Support\Str::plural('visit', $visitCount) }}.
    </p>

    <!-- Active Eyewear Lab Order Tracker -->
    @if(isset($activeLabOrders) && $activeLabOrders->isNotEmpty())
        @foreach($activeLabOrders as $order)
        @php
            $stages = [
                'ordered' => 1,
                'in_edging_coating' => 2,
                'quality_check' => 3,
                'ready_for_pickup' => 4,
                'dispensed' => 5,
            ];
            $currentStage = $stages[$order->status] ?? 1;
        @endphp
        <section class="admin-panel" style="background: #fff; border: 1px solid #E5DFD7; border-radius: 12px; padding: 22px; margin-bottom: 24px; border-left: 4px solid var(--moa-teal);">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px; flex-wrap: wrap; gap: 8px;">
                <div>
                    <h2 style="margin: 4px 0 2px; font-size: 20px;">Order #{{ $order->order_number }}</h2>
                    <p style="margin: 0; color: var(--moa-slate); font-size: 13px;">
                        {{ $order->frame ? $order->frame->brand.' '.$order->frame->model_name : 'Custom Eyewear' }}
                        with {{ $order->lensCatalog ? $order->lensCatalog->name : 'Prescription Lenses' }}
                    </p>
                </div>
                <div style="text-align: right;">
                    <span class="record-status" style="background: rgba(100, 188, 180, 0.2); color: #164e63; font-weight: 700;">
                        ● {{ ucfirst(str_replace('_', ' ', $order->status)) }}
                    </span>
                    @if($order->estimated_completion_date)
                        <div style="font-size: 12px; color: var(--moa-slate); margin-top: 4px;">
                            Estimated Ready: <strong>{{ $order->estimated_completion_date->format('M d, Y') }}</strong>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Progress Bar Tracker -->
            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 18px 0 10px;">
                <div style="text-align: center;">
                    <div style="height: 6px; border-radius: 3px; background: {{ $currentStage >= 1 ? 'var(--moa-teal)' : '#E2D9D0' }}; margin-bottom: 8px;"></div>
                    <div style="font-size: 11px; font-weight: 700; color: {{ $currentStage >= 1 ? 'var(--moa-dark)' : 'var(--moa-slate)' }};">1. Ordered</div>
                    <small style="font-size: 10px; color: var(--moa-slate);">Rx Received</small>
                </div>
                <div style="text-align: center;">
                    <div style="height: 6px; border-radius: 3px; background: {{ $currentStage >= 2 ? 'var(--moa-teal)' : '#E2D9D0' }}; margin-bottom: 8px;"></div>
                    <div style="font-size: 11px; font-weight: 700; color: {{ $currentStage >= 2 ? 'var(--moa-dark)' : 'var(--moa-slate)' }};">2. Edging & Tint</div>
                    <small style="font-size: 10px; color: var(--moa-slate);">Lab Fabrication</small>
                </div>
                <div style="text-align: center;">
                    <div style="height: 6px; border-radius: 3px; background: {{ $currentStage >= 3 ? 'var(--moa-teal)' : '#E2D9D0' }}; margin-bottom: 8px;"></div>
                    <div style="font-size: 11px; font-weight: 700; color: {{ $currentStage >= 3 ? 'var(--moa-dark)' : 'var(--moa-slate)' }};">3. Quality Check</div>
                    <small style="font-size: 10px; color: var(--moa-slate);">Dispensing Audit</small>
                </div>
                <div style="text-align: center;">
                    <div style="height: 6px; border-radius: 3px; background: {{ $currentStage >= 4 ? 'var(--moa-gold)' : '#E2D9D0' }}; margin-bottom: 8px;"></div>
                    <div style="font-size: 11px; font-weight: 700; color: {{ $currentStage >= 4 ? 'var(--moa-bronze)' : 'var(--moa-slate)' }};">4. Ready for Pickup</div>
                    <small style="font-size: 10px; color: var(--moa-slate);">Clinic Front-Desk</small>
                </div>
            </div>
        </section>
        @endforeach
    @endif

    <!-- Active In-Store Reservations -->
    @if(isset($activeReservations) && $activeReservations->isNotEmpty())
        <div style="background: rgba(240, 186, 127, 0.18); border: 1px solid var(--moa-gold); border-radius: 10px; padding: 14px 18px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <strong style="color: var(--moa-bronze);">In-Store Try-On Reservations Active:</strong>
                <span style="font-size: 13px; margin-left: 6px;">
                    @foreach($activeReservations as $res)
                        "{{ $res->frame->brand }} {{ $res->frame->model_name }}" (Held until {{ $res->reserved_until->format('M d, g:i A') }}){{ ! $loop->last ? ' · ' : '' }}
                    @endforeach
                </span>
            </div>
        </div>
    @endif

    <!-- Upcoming Appointment Focal Card -->
    <section class="overview-focal-card">
        <div class="overview-focal-header">
            <span class="overview-status-eyebrow {{ $nextAppointment && $nextAppointment->status === 'confirmed' ? 'is-confirmed' : '' }}">
                @if($nextAppointment)
                    Upcoming Appointment · {{ strtoupper(str_replace('_', ' ', $nextAppointment->status)) }}
                @else
                    Next Appointment
                @endif
            </span>
            <a class="overview-view-all" href="{{ route('patient.appointments.upcoming', [], false) }}">
                View all <i class="bx bx-right-arrow-alt" aria-hidden="true"></i>
            </a>
        </div>

        <div class="overview-focal-body">
            <div class="overview-focal-info">
                <h2>{{ $nextAppointment ? $nextAppointment->starts_at->format('l, M j') : 'Nothing scheduled yet' }}</h2>
                <p class="overview-focal-detail">{{ $nextAppointment ? $nextAppointment->service . ' · ' . $nextAppointment->starts_at->format('g:i A') . ($nextAppointment->specialist ? ' with '.$nextAppointment->specialist : '') : 'Choose a time when you are ready to see the doctor.' }}</p>
                @if($nextAppointment)
                    <p class="overview-next-meta"><i class="bx bx-map"></i> M.O.A Optical Clinic · Quezon City</p>
                @endif
            </div>

            @if($nextAppointment)
                @php
                    $calStart = $nextAppointment->starts_at->copy()->utc();
                    $calEnd = $calStart->copy()->addMinutes($nextAppointment->duration_minutes ?? 30);
                    $calUrl = 'https://calendar.google.com/calendar/render?'.http_build_query([
                        'action' => 'TEMPLATE',
                        'text' => $nextAppointment->service.' at M.O.A Optical Clinic',
                        'dates' => $calStart->format('Ymd\THis\Z').'/'.$calEnd->format('Ymd\THis\Z'),
                        'details' => 'Appointment with '.($nextAppointment->specialist ?: 'the M.O.A care team'),
                        'location' => 'M.O.A Optical Clinic, Quezon City',
                    ]);
                @endphp
                <div class="overview-focal-controls">
                    <div class="overview-focal-primary-row">
                        <a class="button button-teal button-small" href="{{ $calUrl }}" target="_blank" rel="noopener">
                            <i class="bx bx-calendar-plus" aria-hidden="true"></i> Add to calendar
                        </a>
                        <a class="button button-secondary button-small" href="{{ route('patient.appointments.create', [], false) }}">
                            <i class="bx bx-refresh" aria-hidden="true"></i> Reschedule
                        </a>
                    </div>
                    <button class="overview-cancel-link" type="button" data-open-cancel>Cancel appointment</button>
                </div>
            @else
                <div class="overview-focal-controls">
                    <a class="button button-teal button-small" href="{{ route('patient.appointments.create', [], false) }}">
                        <i class="bx bx-calendar-plus" aria-hidden="true"></i> Book an appointment
                    </a>
                </div>
            @endif
        </div>
    </section>

    @if($prescriptionCount === 0)
        <div class="overview-rx-banner" role="note">
            <span>
                <i class="bx bx-info-circle" style="vertical-align: -1px; margin-right: 6px; color: #031273;" aria-hidden="true"></i>
                No active prescriptions on file. Verified prescriptions from your exams will appear here.
            </span>
            <a class="overview-view-all" href="{{ route('patient.prescriptions', [], false) }}">
                Prescriptions <i class="bx bx-right-arrow-alt" aria-hidden="true"></i>
            </a>
        </div>
    @endif

    <!-- Quick Actions & Care Shortcuts -->
    <section aria-label="Quick actions and care shortcuts">
        <div class="overview-shortcuts-head">
            <h2>Quick actions &amp; care shortcuts</h2>
        </div>
        <div class="overview-shortcuts-grid">
            <a class="overview-shortcut-card" href="{{ route('patient.appointments.create', [], false) }}">
                <span class="overview-shortcut-icon"><i class="bx bx-calendar-edit" aria-hidden="true"></i></span>
                <div>
                    <strong>Book an Appointment</strong>
                    <p>Choose your optical service, optometrist, and complete your pre-visit digital intake.</p>
                </div>
                <span class="overview-shortcut-cta">Schedule visit <i class="bx bx-right-arrow-alt" aria-hidden="true"></i></span>
            </a>

            <a class="overview-shortcut-card" href="{{ route('patient.eyewear', [], false) }}">
                <span class="overview-shortcut-icon"><i class="bx bx-glasses" aria-hidden="true"></i></span>
                <div>
                    <strong>Browse Eyewear Catalog</strong>
                    <p>Explore frames by shape and material and reserve pairs for your in-clinic try-on.</p>
                </div>
                <span class="overview-shortcut-cta">Explore frames <i class="bx bx-right-arrow-alt" aria-hidden="true"></i></span>
            </a>

            <a class="overview-shortcut-card" href="{{ route('patient.appointments.history', [], false) }}">
                <span class="overview-shortcut-icon"><i class="bx bx-receipt" aria-hidden="true"></i></span>
                <div>
                    <strong>Recent Visit Summary</strong>
                    <p>
                        @if($latestPastVisit)
                            Latest: {{ $latestPastVisit->service }} · {{ $latestPastVisit->starts_at->format('M j, Y') }}. Review exam notes and receipts.
                        @elseif($visitCount > 0)
                            {{ $visitCount }} past {{ \Illuminate\Support\Str::plural('visit', $visitCount) }} recorded. Review your exam summaries and receipts.
                        @else
                            Your completed eye exams, clinical summaries, and receipts will appear here.
                        @endif
                    </p>
                </div>
                <span class="overview-shortcut-cta">View visit history <i class="bx bx-right-arrow-alt" aria-hidden="true"></i></span>
            </a>
        </div>
    </section>

@push('modals')
    @if($nextAppointment)
        <div class="modal-backdrop logout-modal-backdrop" data-cancel-modal hidden>
            <section class="modal logout-modal" role="dialog" aria-modal="true" aria-labelledby="cancel-title">
                <button class="modal-close" type="button" data-close-cancel aria-label="Close dialog">×</button>
                <h2 id="cancel-title">Cancel this appointment?</h2>
                <p>{{ $nextAppointment->service }} · {{ $nextAppointment->starts_at->format('l, M j · g:i A') }}. Please tell us why so we can improve.</p>
                <form method="POST" action="{{ route('appointments.cancel', $nextAppointment, false) }}" class="cancel-form">@csrf
                    @method('DELETE')
                    <label for="cancel-reason">Reason for cancelling</label>
                    <textarea id="cancel-reason" name="reason" required minlength="5" maxlength="500" rows="3" data-auto-grow class="auto-grow-textarea" placeholder="At least 5 characters"></textarea>
                    <div class="logout-actions">
                        <button class="button button-secondary" type="button" data-close-cancel>Keep appointment</button>
                        <button class="button button-dark" type="submit">Confirm cancellation</button>
                    </div>
                </form>
            </section>
        </div>
    @endif
@endpush

@push('scripts')
    <script>
        (() => { const modal = document.querySelector('[data-cancel-modal]'); if (!modal) return; const trigger = document.querySelector('[data-open-cancel]'); const close = () => { modal.hidden = true; trigger?.focus(); }; trigger?.addEventListener('click', () => { modal.hidden = false; modal.querySelector('textarea')?.focus(); }); modal.querySelectorAll('[data-close-cancel]').forEach((b) => b.addEventListener('click', close)); modal.addEventListener('click', (e) => { if (e.target === modal) close(); }); document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.hidden) close(); }); })();
    </script>
@endpush
@endsection
