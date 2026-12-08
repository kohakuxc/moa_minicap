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
            </small>
        </a>
    </section>

    <p class="sr-only">
        You have {{ $upcomingCount }} upcoming {{ \Illuminate\Support\Str::plural('appointment', $upcomingCount) }},
        {{ $prescriptionCount }} {{ \Illuminate\Support\Str::plural('prescription', $prescriptionCount) }} on file and
        {{ $visitCount }} past {{ \Illuminate\Support\Str::plural('visit', $visitCount) }}.
    </p>

    <!-- 3-Month Vision & Eyewear Follow-Up Notice -->
    @if(isset($followUps) && $followUps->isNotEmpty())
        @foreach($followUps as $followUp)
            @php
                $isBooked = $followUp->status === \App\Models\RecallAlert::STATUS_BOOKED && $followUp->appointment;
                $bookedAt = $isBooked ? $followUp->appointment->starts_at : null;
            @endphp
            <section class="admin-panel"
                     data-patient-followup-card="{{ $followUp->id }}"
                     style="background: #FFFDF9; border: 1px solid #E5DFD7; border-left: 4px solid {{ $isBooked ? 'var(--moa-teal)' : 'var(--moa-bronze)' }}; border-radius: 12px; padding: 18px 20px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
                <div style="flex: 1; min-width: 240px;">
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <span style="display: inline-block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; padding: 3px 8px; border-radius: 999px; background: {{ $isBooked ? 'rgba(100, 188, 180, 0.18)' : 'rgba(159, 101, 44, 0.14)' }}; color: {{ $isBooked ? '#164e63' : '#7A5530' }};">
                            {{ $isBooked ? '3-Month Follow-Up Scheduled' : '3-Month Follow-Up Due' }}
                        </span>
                        @if($followUp->source === \App\Models\RecallAlert::SOURCE_GLASSES_DISPENSED)
                            <span style="font-size: 11.5px; color: var(--moa-slate);">Post-Eyewear Check</span>
                        @endif
                    </div>
                    <h2 style="margin: 6px 0 4px; font-size: 18px;">
                        {{ $followUp->service_name ?: \App\Services\FollowUpService::DEFAULT_SERVICE_NAME }}
                    </h2>
                    @if($isBooked && $bookedAt)
                        <p style="margin: 0; font-size: 13.5px; color: #164e63; font-weight: 600;">
                            Scheduled Visit: {{ $bookedAt->format('l, M j, Y · g:i A') }}
                        </p>
                    @else
                        <p style="margin: 0; font-size: 13.5px; color: #57534E;">
                            Recommended return date: <strong>{{ $followUp->due_date?->format('M j, Y') ?? 'In 3 months' }}</strong>
                            @if($followUp->due_date)
                                ({{ $followUp->due_date->diffForHumans() }})
                            @endif
                        </p>
                    @endif
                    @if(filled($followUp->notes))
                        <p style="margin: 5px 0 0; font-size: 12.5px; color: var(--moa-slate);">{{ $followUp->notes }}</p>
                    @endif
                </div>

                <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                    @if($isBooked)
                        <a href="{{ route('patient.appointments.upcoming', [], false) }}" class="button button-teal">
                            <i class="bx bx-calendar-check"></i> View Scheduled Visit
                        </a>
                    @else
                        <form method="POST" action="{{ route('patient.follow-ups.book', $followUp) }}" style="margin: 0;">
                            @csrf
                            <button type="submit" class="button button-teal">
                                <i class="bx bx-calendar-plus"></i> Book 3-Month Follow-Up
                            </button>
                        </form>
                        <a href="{{ route('patient.appointments.create', [], false) }}" class="button button-quiet">
                            Choose Custom Date
                        </a>
                    @endif
                </div>
            </section>
        @endforeach
    @endif

    <!-- Active Eyewear Lab Order Tracker -->
    @if(isset($activeLabOrders) && $activeLabOrders->isNotEmpty())
        @foreach($activeLabOrders as $order)
        @php
            $stages = [
                'ordered' => 1,
                'in_edging_coating' => 2,
                'delivered_by_supplier' => 3,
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
                        ● {{ $order->statusLabel() }}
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
                    <small style="font-size: 10px; color: var(--moa-slate);">Sent to Supplier</small>
                </div>
                <div style="text-align: center;">
                    <div style="height: 6px; border-radius: 3px; background: {{ $currentStage >= 2 ? 'var(--moa-teal)' : '#E2D9D0' }}; margin-bottom: 8px;"></div>
                    <div style="font-size: 11px; font-weight: 700; color: {{ $currentStage >= 2 ? 'var(--moa-dark)' : 'var(--moa-slate)' }};">2. In Edging &amp; Coating</div>
                    <small style="font-size: 10px; color: var(--moa-slate);">Supplier Fabrication</small>
                </div>
                <div style="text-align: center;">
                    <div style="height: 6px; border-radius: 3px; background: {{ $currentStage >= 3 ? 'var(--moa-teal)' : '#E2D9D0' }}; margin-bottom: 8px;"></div>
                    <div style="font-size: 11px; font-weight: 700; color: {{ $currentStage >= 3 ? 'var(--moa-dark)' : 'var(--moa-slate)' }};">3. Delivered by Supplier</div>
                    <small style="font-size: 10px; color: var(--moa-slate);">Received at Clinic</small>
                </div>
                <div style="text-align: center;">
                    <div style="height: 6px; border-radius: 3px; background: {{ $currentStage >= 4 ? 'var(--moa-gold)' : '#E2D9D0' }}; margin-bottom: 8px;"></div>
                    <div style="font-size: 11px; font-weight: 700; color: {{ $currentStage >= 4 ? 'var(--moa-bronze)' : 'var(--moa-slate)' }};">4. Ready for Patient Pickup</div>
                    <small style="font-size: 10px; color: var(--moa-slate);">Clinic Front-Desk</small>
                </div>
            </div>

            @php
                $orderInvoice = $order->invoices->where('payment_status', '!=', 'refunded')->sortByDesc('id')->first();
            @endphp
            @if($orderInvoice)
                <div style="margin-top: 14px; padding: 11px 14px; border-radius: 8px; background: {{ $orderInvoice->isPartiallyPaid() ? '#FFFBEB' : '#F4F7FC' }}; border: 1px solid {{ $orderInvoice->isPartiallyPaid() ? '#FCD34D' : '#DCE5F5' }}; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; font-size: 12.5px;">
                    <div>
                        <strong>Invoice {{ $orderInvoice->invoice_number }}:</strong>
                        Total ₱{{ number_format($orderInvoice->patient_payable_amount, 2) }} ·
                        Paid ₱{{ number_format($orderInvoice->total_paid, 2) }}
                    </div>
                    @if($orderInvoice->isPartiallyPaid())
                        <div style="color: #92400E; font-weight: 700;">
                            @if($order->status === 'ready_for_pickup')
                                Ready for Patient Pickup — Remaining Balance Due: ₱{{ number_format($orderInvoice->remainingBalance(), 2) }}
                            @else
                                Remaining Balance on Pickup: ₱{{ number_format($orderInvoice->remainingBalance(), 2) }}
                            @endif
                        </div>
                    @else
                        <div style="color: #0F766E; font-weight: 700;">Paid in Full</div>
                    @endif
                </div>
            @endif
        </section>
        @endforeach
    @endif

    <!-- Upcoming Appointment Focal Card -->
    <section class="overview-focal-card">
        <div class="overview-focal-header">
            <span class="overview-status-eyebrow {{ $nextAppointment && $nextAppointment->status === 'confirmed' ? 'is-confirmed' : ($nextAppointment && $nextAppointment->status === 'requested' ? 'is-pending' : '') }}">
                @if($nextAppointment)
                    @if($nextAppointment->status === 'requested')
                        Appointment Request · Pending Approval
                    @else
                        Upcoming Appointment · {{ strtoupper(str_replace('_', ' ', $nextAppointment->status)) }}
                    @endif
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
                    <p class="overview-next-meta"><i class="bx bx-map"></i> M.O.A Optical Clinic (Luzon Branch) · 186 Area 1-A Luzon Ave., Matandang Balara, Quezon City · Tel: 09088744854</p>
                    @if($nextAppointment->status === 'requested')
                        <p role="status" style="margin: 10px 0 0; padding: 10px 12px; border-radius: 8px; background: rgba(240, 186, 127, 0.16); border: 1px solid rgba(159, 101, 44, 0.28); color: #6b4a1f; font-size: 12.5px; line-height: 1.45; max-width: 540px;">
                            <i class="bx bx-time-five" style="vertical-align: -1px; margin-right: 4px;" aria-hidden="true"></i>
                            <strong>Waiting for doctor approval:</strong> Your appointment request is still pending. You will be notified as soon as the doctor accepts it.
                        </p>
                    @endif
                @endif
            </div>

            @if($nextAppointment)
                @php
                    $calStart = $nextAppointment->starts_at->copy()->utc();
                    $calEnd = $calStart->copy()->addMinutes(60);
                    $calUrl = 'https://calendar.google.com/calendar/render?'.http_build_query([
                        'action' => 'TEMPLATE',
                        'text' => $nextAppointment->service.' at M.O.A Optical Clinic',
                        'dates' => $calStart->format('Ymd\THis\Z').'/'.$calEnd->format('Ymd\THis\Z'),
                        'details' => 'Appointment with '.($nextAppointment->specialist ?: 'the M.O.A care team'),
                        'location' => 'M.O.A Optical Clinic (Luzon Branch), Commercial Unit 1, 138, LTM Building, 186 Area 1-A Luzon Avenue, Matandang Balara, Quezon City, 1119 Metro Manila',
                    ]);
                @endphp
                <div class="overview-focal-controls">
                    <div class="overview-focal-primary-row">
                        @if($nextAppointment->status !== 'requested')
                            <a class="button button-teal button-small" href="{{ $calUrl }}" target="_blank" rel="noopener">
                                <i class="bx bx-calendar-plus" aria-hidden="true"></i> Add to calendar
                            </a>
                        @endif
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
