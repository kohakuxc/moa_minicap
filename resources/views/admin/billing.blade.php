@extends('admin.layout')

@section('title', 'Billing & Invoices')

@section('content')
<div class="admin-page-head">
    <div>
        <h1>Clinic billing & <em>payments.</em></h1>
        <p>End-of-day register reconciliation, itemized invoices, and refund authorizations.</p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center;">
        <form method="POST" action="{{ route('admin.billing.reconcile') }}" style="margin: 0;" onsubmit="return confirm('Execute end-of-day billing reconciliation? This balances all paid transactions for today.');">
            @csrf
            <button class="button button-teal" type="submit">
                <i class="bx bx-check-double"></i> Reconcile & Balance Day
            </button>
        </form>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Check billing inputs:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Operational Billing KPI Cards -->
<div class="kpi-grid-5" style="margin-bottom: 24px;">
    <div class="kpi-card-custom kpi-appointments">
        <div class="kpi-header"><span>Paid Invoices Today</span><i class="bx bx-receipt"></i></div>
        <div class="kpi-value">{{ $todayStats['paid_today_count'] }}</div>
        <div class="kpi-sub">Cleared invoices issued today</div>
    </div>
    <div class="kpi-card-custom kpi-lab">
        <div class="kpi-header"><span>Reconciled Today</span><i class="bx bx-check-double"></i></div>
        <div class="kpi-value">{{ $todayStats['reconciled_today_count'] }}</div>
        <div class="kpi-sub">Balanced in register closure</div>
    </div>
    <div class="kpi-card-custom kpi-inventory">
        <div class="kpi-header"><span>Unreconciled Invoices</span><i class="bx bx-scale"></i></div>
        <div class="kpi-value">{{ $todayStats['unreconciled_count'] }}</div>
        <div class="kpi-sub">Awaiting end-of-day register closure</div>
    </div>
    <div class="kpi-card-custom kpi-noshow">
        <div class="kpi-header"><span>Refunded Invoices</span><i class="bx bx-undo"></i></div>
        <div class="kpi-value">{{ $todayStats['refunded_count'] }}</div>
        <div class="kpi-sub">Authorized invoice refunds</div>
    </div>
</div>

<!-- Complete Invoices Ledger & Refund Authorizations -->
<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head">
        <div>
            <h2>Invoices & receipt register</h2>
            <p>Complete itemized transactions, staff details, reconciliation stamps, and refund authorizations.</p>
        </div>
    </div>

    <div class="admin-record-list">
        @forelse($invoices as $inv)
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: flex-start; padding: 16px 18px;">
            <div style="flex: 1.5;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <strong style="font-size: 15px;">{{ $inv->invoice_number }}</strong>
                    <span style="font-size: 13px; color: #333;">— {{ $inv->patient->name }}</span>
                    <span class="record-status" style="font-size: 10px;
                        @if($inv->payment_status === 'refunded') background: rgba(224, 86, 76, 0.15); color: #C53030;
                        @else background: rgba(100, 188, 180, 0.15); color: #164e63;
                        @endif">
                        {{ ucfirst($inv->payment_status) }}
                    </span>
                    @if($inv->reconciled_at)
                        <span style="font-size: 10px; background: #EFE8E1; color: var(--moa-bronze); padding: 2px 6px; border-radius: 4px; font-weight: 600;">
                            <i class="bx bx-check"></i> Reconciled
                        </span>
                    @endif
                </div>

                <div style="font-size: 12px; color: var(--moa-slate); margin: 4px 0 8px;">
                    Issued {{ $inv->created_at->format('M d, Y · g:i A') }} by {{ $inv->creator ? $inv->creator->name : 'Clinic Staff' }} · Method: {{ ucfirst($inv->payment_method) }}
                </div>

                <div style="background: #FAF8F5; border-radius: 8px; padding: 8px 12px; font-size: 12px; display: inline-block;">
                    @foreach($inv->items as $item)
                        <div>• {{ $item->description }} (Qty: {{ $item->quantity }}) — ₱{{ number_format($item->line_total, 2) }}</div>
                    @endforeach
                </div>

                @if($inv->refund_reason)
                    <div style="font-size: 12px; color: #C53030; margin-top: 6px;">
                        <em>Refund Note: {{ $inv->refund_reason }} (Authorized by: {{ $inv->refundApprover ? $inv->refundApprover->name : 'Administrator' }})</em>
                    </div>
                @endif
            </div>

            <!-- Total and Admin Refund Button -->
            <div style="text-align: right; min-width: 180px;">
                <div style="font: 700 22px/1 'Alegreya SC', serif; color: var(--moa-bronze);">
                    ₱{{ number_format($inv->patient_payable_amount, 2) }}
                </div>
                <div style="font-size: 11px; color: var(--moa-slate); margin-bottom: 8px;">Subtotal: ₱{{ number_format($inv->subtotal, 2) }}</div>

                @if($inv->payment_status === 'paid' && auth()->user()->isAdmin())
                    <details>
                        <summary style="font-size: 11px; color: #C53030; cursor: pointer; text-decoration: underline;">
                            Authorize Refund
                        </summary>
                        <form method="POST" action="{{ route('admin.billing.refund', $inv) }}" style="margin-top: 6px; text-align: left;" onsubmit="return confirm('Authorize refund for this invoice? Physical inventory frames will be automatically restocked.');">
                            @csrf
                            <textarea name="refund_reason" rows="1" data-auto-grow class="auto-grow-textarea" placeholder="Refund justification..." required style="width: 100%; padding: 6px; font-size: 11px; border: 1px solid #DDD; border-radius: 8px; box-sizing: border-box; margin-bottom: 4px;"></textarea>
                            <button type="submit" class="button" style="background: #C53030; color: #fff; font-size: 10px; padding: 4px 8px; width: 100%;">
                                Confirm Refund
                            </button>
                        </form>
                    </details>
                @endif
            </div>
        </div>
        @empty
        <div class="admin-empty">No invoices recorded.</div>
        @endforelse
    </div>
    {{ $invoices->links() }}
</section>
@endsection
