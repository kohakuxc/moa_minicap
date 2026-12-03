@extends('patient.layout')

@section('title', 'Visit History & Invoices')

@section('content')
<div class="patient-page-head">
    <div>
        <h1>Visit history & <em>receipts.</em></h1>
        <p>A complete record of your previous optical examinations, itemized billing receipts, and one-click annual exam rebooking.</p>
    </div>
</div>

<section class="records-panel history-panel">
    @forelse($appointments as $appointment)
    <article class="history-record">
        <div class="history-record-top">
            <div class="history-date">
                <strong>{{ $appointment->starts_at->format('M') }}</strong>
                <span>{{ $appointment->starts_at->format('j, Y') }}</span>
            </div>
            <div class="history-record-main">
                <div class="eyebrow">
                    {{ $appointment->starts_at->format('g:i A') }} ({{ $appointment->duration_minutes }} min)
                </div>
                <h2>{{ $appointment->service }}</h2>
                <p>
                    {{ $appointment->specialist ? 'Specialist: '.$appointment->specialist : 'M.O.A Optometry Team' }}
                    @if($appointment->reason) · <em>"{{ $appointment->reason }}"</em> @endif
                </p>

                <!-- Itemized Invoice Receipt Breakdown -->
                @if($appointment->invoices && $appointment->invoices->isNotEmpty())
                    @foreach($appointment->invoices as $inv)
                    <div class="history-invoice-box">
                        <div class="history-invoice-head">
                            <strong>Official Receipt: {{ $inv->invoice_number }}</strong>
                            <span class="record-status status-{{ $inv->payment_status }}">{{ ucfirst($inv->payment_status) }}</span>
                        </div>
                        <div class="history-invoice-meta">
                            Payment: {{ ucfirst($inv->payment_method) }} · Total Paid: <strong>₱{{ number_format($inv->patient_payable_amount, 2) }}</strong>
                        </div>
                    </div>
                    @endforeach
                @endif
            </div>

            <span class="record-status status-{{ $appointment->status }}">
                {{ ucfirst(str_replace('_', ' ', $appointment->status)) }}
            </span>
        </div>

        <div class="history-record-footer">
            <span class="history-record-meta">
                @if($appointment->status === 'completed')
                    Completed on {{ $appointment->starts_at->format('M j, Y') }}
                @else
                    {{ ucfirst(str_replace('_', ' ', $appointment->status)) }} · {{ $appointment->starts_at->format('M j, Y') }}
                @endif
            </span>
            <a href="{{ route('patient.appointments.create') }}?service_id={{ $appointment->service_id }}" class="button button-secondary history-rebook-btn">
                <i class="bx bx-refresh"></i> Book Next Annual Exam
            </a>
        </div>
    </article>
    @empty
    <div class="records-empty">
        <span><i class="bx bx-history"></i></span>
        <h2>No previous visits yet.</h2>
        <p>Your completed appointments, diagnosis summaries, and reimbursement receipts will be cataloged here.</p>
    </div>
    @endforelse
</section>
@endsection
