@extends('admin.layout')

@section('title', 'Billing & Invoices')

@section('content')
<div class="admin-page-head">
    <div>
        <h1>Clinic billing &amp; <em>payments.</em></h1>
        <p>Cash &amp; GCash transaction ledger, GCash reference &amp; receipt verification, end-of-day reconciliation, and refund authorizations.</p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('admin.dispensing') }}" class="button button-quiet">
            <i class="bx bx-cart"></i> Open POS
        </a>
        <form method="POST" action="{{ route('admin.billing.reconcile') }}" style="margin: 0;" onsubmit="return confirm('Execute end-of-day billing reconciliation? This balances all paid transactions for today.');">
            @csrf
            <button class="button button-teal" type="submit">
                <i class="bx bx-check-double"></i> Reconcile &amp; Balance Day
            </button>
        </form>
    </div>
</div>

@include('partials.receipt-autoprint-banner')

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
        <div class="kpi-header"><span>Pending Pickup Balances</span><i class="bx bx-time-five"></i></div>
        <div class="kpi-value">{{ $todayStats['pending_balance_count'] ?? 0 }}</div>
        <div class="kpi-sub">50% down-payments awaiting pickup settlement</div>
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
            <h2>Invoices &amp; receipt register</h2>
            <p>Complete itemized transactions, Cash/GCash payment records, reconciliation stamps, and refund authorizations.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.billing') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 16px;">
        <label style="flex: 2; min-width: 220px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Search Invoice, GCash Ref, or Patient
            <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="INV-..., GCash Ref No., patient name or phone..." style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
        </label>
        <label style="flex: 1; min-width: 150px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Payment Mode
            <select name="payment_method" style="padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                <option value="">All Modes</option>
                <option value="cash" @selected(($methodFilter ?? '') === 'cash')>Cash</option>
                <option value="gcash" @selected(($methodFilter ?? '') === 'gcash')>GCash</option>
            </select>
        </label>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="button button-teal" style="padding: 8px 16px;">Filter</button>
            @if(($search ?? '') !== '' || ($methodFilter ?? '') !== '')
                <a href="{{ route('admin.billing') }}" class="button button-quiet" style="padding: 8px 14px;">Reset</a>
            @endif
        </div>
    </form>

    <div class="admin-record-list">
        @forelse($invoices as $inv)
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: flex-start; padding: 16px 18px; gap: 16px; flex-wrap: wrap;">
            <div style="flex: 1.5; min-width: 280px;">
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <strong style="font-size: 15px;">{{ $inv->invoice_number }}</strong>
                    <span style="font-size: 13px; color: #333;">— {{ $inv->patient?->name ?? 'Patient' }}</span>
                    <span class="record-status" style="font-size: 10px;
                        @if($inv->payment_status === 'refunded') background: rgba(224, 86, 76, 0.15); color: #C53030;
                        @elseif($inv->payment_status === 'partially_paid') background: rgba(245, 158, 11, 0.18); color: #92400E;
                        @else background: rgba(100, 188, 180, 0.15); color: #164e63;
                        @endif">
                        {{ ucfirst(str_replace('_', ' ', $inv->payment_status)) }}
                    </span>
                    <span class="staff-role-badge" style="margin-top: 0; {{ $inv->payment_method === 'gcash' ? 'background: #DBEAFE; color: #1E40AF;' : '' }}">
                        {{ $inv->paymentMethodLabel() }}
                    </span>
                    @if($inv->reconciled_at)
                        <span style="font-size: 10px; background: #EFE8E1; color: var(--moa-bronze); padding: 2px 6px; border-radius: 4px; font-weight: 600;">
                            <i class="bx bx-check"></i> Reconciled
                        </span>
                    @endif
                </div>

                <div style="font-size: 12px; color: var(--moa-slate); margin: 4px 0 8px;">
                    Issued {{ $inv->created_at->format('M d, Y · g:i A') }} by {{ $inv->creator ? $inv->creator->name : 'Clinic Staff' }}
                </div>

                <!-- Itemized lines -->
                <div style="background: #FAF8F5; border-radius: 8px; padding: 8px 12px; font-size: 12px; display: inline-block; margin-bottom: 8px;">
                    @foreach($inv->items as $item)
                        <div>• {{ $item->description }} (Qty: {{ $item->quantity }}) — ₱{{ number_format($item->line_total, 2) }}</div>
                    @endforeach
                </div>

                @if($inv->payments->isNotEmpty())
                    <div style="font-size: 11.5px; color: #3D342C; background: #F4F7FC; border: 1px solid #DCE5F5; border-radius: 8px; padding: 7px 10px; margin-bottom: 6px;">
                        <strong style="color: #031273;">Payment History:</strong>
                        @foreach($inv->payments as $pmt)
                            <div style="margin-top: 2px;">
                                • {{ $pmt->installmentLabel() }}: <strong>₱{{ number_format($pmt->amount, 2) }}</strong>
                                via {{ strtoupper($pmt->payment_method) }}
                                @if($pmt->gcash_reference_number) (Ref: {{ $pmt->gcash_reference_number }}) @endif
                                · {{ $pmt->paid_at?->format('M d, Y g:i A') }}
                                @if($pmt->hasGcashReceipt())
                                    · <button type="button" onclick="openGcashReceiptModal('{{ route('admin.billing.gcash-receipt', [$inv, 'payment_id' => $pmt->id]) }}', '{{ $inv->invoice_number }}', '{{ addslashes($pmt->gcash_reference_number ?? $inv->gcash_reference_number ?? '') }}')" style="background: none; border: 0; padding: 0; font: inherit; color: #1E40AF; font-weight: 600; text-decoration: underline; cursor: pointer;">View Receipt</button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                <!-- Cash Details -->
                @if($inv->payment_method === 'cash' && $inv->cash_tendered !== null)
                    <div style="font-size: 12px; color: #3D342C; background: #FAF7F2; border: 1px solid #E5DFD7; border-radius: 8px; padding: 6px 10px; margin-top: 4px;">
                        <strong>Cash Tendered:</strong> ₱{{ number_format($inv->cash_tendered, 2) }} ·
                        <strong>Change:</strong> ₱{{ number_format($inv->cash_change ?? 0, 2) }}
                    </div>
                @endif

                <!-- GCash Details & Screenshot -->
                @if($inv->payment_method === 'gcash')
                    <div style="font-size: 12px; color: #1E3A8A; background: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 8px; padding: 8px 12px; margin-top: 4px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <div>
                            <strong>GCash Ref #:</strong> {{ $inv->gcash_reference_number ?: '—' }}
                            @if($inv->gcash_sender_name) · <strong>Sender:</strong> {{ $inv->gcash_sender_name }} @endif
                            @if($inv->gcash_sender_number) · <strong>Account:</strong> {{ $inv->gcash_sender_number }} @endif
                            @if($inv->gcash_amount !== null) · <strong>Sent:</strong> ₱{{ number_format($inv->gcash_amount, 2) }} @endif
                            @if($inv->gcash_paid_at) · <strong>Date:</strong> {{ $inv->gcash_paid_at }} @endif
                        </div>
                        @if($inv->hasGcashReceipt())
                            <button type="button" class="button button-quiet" onclick="openGcashReceiptModal('{{ route('admin.billing.gcash-receipt', $inv) }}', '{{ $inv->invoice_number }}', '{{ addslashes($inv->gcash_reference_number ?? '') }}')" style="font-size: 11px; padding: 5px 10px; background: #fff; border-color: #93C5FD; color: #1E40AF;">
                                <i class="bx bx-image"></i> View GCash Screenshot
                            </button>
                        @endif
                    </div>
                @endif

                @if($inv->refund_reason)
                    <div style="font-size: 12px; color: #C53030; margin-top: 6px;">
                        <em>Refund Note: {{ $inv->refund_reason }} (Authorized by: {{ $inv->refundApprover ? $inv->refundApprover->name : 'Administrator' }})</em>
                    </div>
                @endif
            </div>

            <!-- Total, Pickup Balance Settlement, and Admin Refund Button -->
            <div style="text-align: right; min-width: 240px;">
                <div style="font: 700 22px/1 'Alegreya SC', serif; color: var(--moa-bronze);">
                    ₱{{ number_format($inv->patient_payable_amount, 2) }}
                </div>
                <div style="font-size: 11px; color: var(--moa-slate); margin-bottom: 4px;">
                    Paid: ₱{{ number_format($inv->total_paid, 2) }}
                    @if($inv->isPartiallyPaid())
                        · <strong style="color: #B45309;">Balance Due: ₱{{ number_format($inv->remainingBalance(), 2) }}</strong>
                    @endif
                </div>

                @if($inv->isPartiallyPaid())
                    <details style="margin: 8px 0; text-align: left; background: #FFFBEB; border: 1px solid #FCD34D; border-radius: 8px; padding: 8px 10px;">
                        <summary style="font-size: 12px; font-weight: 700; color: #92400E; cursor: pointer;">
                            Collect Remaining Balance (₱{{ number_format($inv->remainingBalance(), 2) }})
                        </summary>
                        <form method="POST" action="{{ route('admin.billing.collect-balance', $inv) }}" enctype="multipart/form-data" data-form-guard data-guard-kicker="Incomplete Balance Payment" data-confirm-title="Confirm 2nd-half payment" data-confirm-button="Confirm 2nd-Half Payment" style="margin-top: 8px; display: flex; flex-direction: column; gap: 6px;">
                            @csrf
                            <label style="font-size: 11px; font-weight: 600;">
                                Payment Method
                                <select name="payment_method" style="width: 100%; padding: 6px; border: 1px solid #D5CBC0; border-radius: 6px; font-size: 12px; margin-top: 2px;">
                                    <option value="cash">Cash</option>
                                    <option value="gcash">GCash</option>
                                </select>
                            </label>
                            <label style="font-size: 11px; font-weight: 600;">
                                Cash Tendered (₱, for Cash)
                                <input type="number" step="0.01" min="{{ number_format($inv->remainingBalance(), 2, '.', '') }}" name="cash_tendered" data-guard-required-when="payment_method=cash" data-guard-label="Cash Tendered (min ₱{{ number_format($inv->remainingBalance(), 2) }})" value="{{ number_format($inv->remainingBalance(), 2, '.', '') }}" style="width: 100%; padding: 6px; border: 1px solid #D5CBC0; border-radius: 6px; font-size: 12px; box-sizing: border-box; margin-top: 2px;">
                            </label>
                            <label style="font-size: 11px; font-weight: 600;">
                                GCash Reference No. (for GCash)
                                <input type="text" name="gcash_reference_number" inputmode="numeric" pattern="[0-9]*" oninput="this.value = this.value.replace(/\D+/g, '')" data-guard-required-when="payment_method=gcash" data-guard-label="GCash Reference No. (numbers only)" placeholder="e.g. 0024812941823" style="width: 100%; padding: 6px; border: 1px solid #D5CBC0; border-radius: 6px; font-size: 12px; box-sizing: border-box; margin-top: 2px;">
                            </label>
                            <label style="font-size: 11px; font-weight: 600;">
                                GCash Screenshot (Optional)
                                <input type="file" name="gcash_receipt" accept="image/png,image/jpeg,image/webp" style="font-size: 11px; margin-top: 2px;">
                            </label>
                            @if($inv->labOrder && $inv->labOrder->status !== 'dispensed')
                                <label style="display: flex; align-items: center; gap: 6px; font-size: 11px; color: #164e63; font-weight: 600; cursor: pointer;">
                                    <input type="checkbox" name="mark_dispensed" value="1" checked>
                                    Also mark order #{{ $inv->labOrder->order_number }} as Dispensed
                                </label>
                            @endif
                            <button type="submit" class="button button-teal" style="font-size: 11px; padding: 6px 10px; width: 100%;">
                                Confirm 2nd-Half Payment
                            </button>
                        </form>
                    </details>
                @endif

                <div style="margin-top: 8px; display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;">
                    <a href="{{ route('admin.billing.receipt', $inv) }}" target="_blank" rel="noopener" class="button button-quiet" style="font-size: 11px; padding: 5px 11px;">
                        <i class="bx bx-printer"></i> Print Receipt
                    </a>
                    @if($inv->payment_status === 'paid' && auth()->user()->isAdmin())
                        <button type="button" class="button"
                            onclick="openRefundModal({{ json_encode([
                                'action' => route('admin.billing.refund', $inv),
                                'invoice_number' => $inv->invoice_number,
                                'patient' => $inv->patient?->name ?? 'Patient',
                                'amount' => '₱' . number_format((float) $inv->patient_payable_amount, 2),
                                'method' => $inv->paymentMethodLabel(),
                            ]) }})"
                            style="background: rgba(224, 86, 76, 0.12); color: #C53030; border: 1px solid rgba(224, 86, 76, 0.3); font-size: 11px; padding: 5px 11px;">
                            <i class="bx bx-undo"></i> Authorize Refund
                        </button>
                    @endif
                </div>
            </div>
        </div>
        @empty
        <div class="admin-empty">No invoices recorded.</div>
        @endforelse
    </div>
    {{ $invoices->links() }}
</section>
@endsection

@include('partials.gcash-receipt-modal')

@push('modals')
<div class="modal-backdrop req-modal-backdrop" id="refund_invoice_modal" hidden>
    <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="refund_modal_title" aria-describedby="refund_modal_desc">
        <button class="modal-close" type="button" data-close-refund-modal aria-label="Close refund dialog">&times;</button>
        <div class="req-modal-kicker">
            <i class="bx bx-undo"></i> Authorize Invoice Refund
        </div>
        <h2 id="refund_modal_title">Authorize invoice refund?</h2>
        <p id="refund_modal_desc" class="req-modal-sub">
            Approving this refund will mark the invoice as refunded and automatically restock any physical frames or retail items back into clinic inventory.
        </p>

        <div class="req-modal-summary">
            <strong id="refund_modal_invoice">INV-00000000</strong>
            <span id="refund_modal_patient">Patient</span>
            <small id="refund_modal_amount">₱0.00</small>
        </div>

        <form method="POST" id="refund_invoice_form" action="" novalidate>
            @csrf
            <label class="req-modal-field">
                <span>Refund Justification <strong style="color: #dc2626;">*</strong></span>
                <textarea name="refund_reason" id="refund_reason_input" rows="3" maxlength="500" required
                    placeholder="Explain why this refund is being authorized (e.g. returned frame, billing adjustment)..."></textarea>
                <small class="req-modal-error" id="refund_reason_error" hidden>Please enter a refund justification before confirming.</small>
            </label>

            <div class="req-modal-actions">
                <button type="button" class="button button-quiet" data-close-refund-modal>Keep Invoice</button>
                <button type="submit" class="button req-btn-cancel-confirm">
                    <i class="bx bx-check-circle"></i> Confirm Refund
                </button>
            </div>
        </form>
    </section>
</div>
@endpush

@push('scripts')
<script>
(() => {
    const refundModal = document.getElementById('refund_invoice_modal');
    const refundForm = document.getElementById('refund_invoice_form');
    const refundInvoice = document.getElementById('refund_modal_invoice');
    const refundPatient = document.getElementById('refund_modal_patient');
    const refundAmount = document.getElementById('refund_modal_amount');
    const reasonInput = document.getElementById('refund_reason_input');
    const reasonError = document.getElementById('refund_reason_error');

    window.openRefundModal = (details) => {
        if (!refundModal || !refundForm) return;
        refundForm.action = details.action || '';
        if (refundInvoice) refundInvoice.textContent = details.invoice_number || 'Invoice';
        if (refundPatient) refundPatient.textContent = details.patient || 'Patient';
        if (refundAmount) {
            refundAmount.textContent = `${details.amount || '₱0.00'}` + (details.method ? ` · Paid via ${details.method}` : '');
        }
        if (reasonInput) {
            reasonInput.value = '';
            reasonInput.classList.remove('is-ehr-missing');
        }
        if (reasonError) reasonError.hidden = true;

        refundModal.hidden = false;
        document.body.style.overflow = 'hidden';
        requestAnimationFrame(() => {
            refundModal.classList.add('is-open');
            reasonInput?.focus();
        });
    };

    const closeRefundModal = () => {
        if (!refundModal || refundModal.hidden) return;
        refundModal.classList.remove('is-open');
        document.body.style.overflow = '';
        window.setTimeout(() => {
            if (!refundModal.classList.contains('is-open')) {
                refundModal.hidden = true;
            }
        }, 220);
    };

    refundForm?.addEventListener('submit', (event) => {
        const val = String(reasonInput?.value ?? '').trim();
        if (!val) {
            event.preventDefault();
            if (reasonInput) reasonInput.classList.add('is-ehr-missing');
            if (reasonError) reasonError.hidden = false;
            reasonInput?.focus();
        }
    });

    reasonInput?.addEventListener('input', () => {
        if (String(reasonInput.value ?? '').trim() !== '') {
            reasonInput.classList.remove('is-ehr-missing');
            if (reasonError) reasonError.hidden = true;
        }
    });

    refundModal?.querySelectorAll('[data-close-refund-modal]').forEach((btn) => {
        btn.addEventListener('click', closeRefundModal);
    });

    refundModal?.addEventListener('click', (event) => {
        if (event.target === refundModal) closeRefundModal();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && refundModal && !refundModal.hidden) {
            closeRefundModal();
        }
    });
})();
</script>
@endpush
