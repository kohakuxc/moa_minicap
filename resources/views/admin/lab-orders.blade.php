@extends('admin.layout')

@section('title', 'Lens Status')

@section('content')
<div class="admin-page-head">
    <div>
        <h1>Lens <em>Status.</em></h1>
        <p>Monitor supplier lens fabrication, clinic delivery, patient pickup readiness, and dispensing handoffs.</p>
    </div>
</div>

@include('partials.receipt-autoprint-banner')

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Check lab order update:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Pipeline Stage Filter Pills -->
<div style="display: flex; gap: 10px; margin-bottom: 20px; overflow-x: auto; padding-bottom: 4px;">
    <a href="{{ route('admin.lab-orders') }}" class="button {{ empty($selectedStatus) ? 'button-dark' : 'button-quiet' }}" style="font-size: 12px; padding: 6px 14px;">
        All Stages ({{ array_sum($pipelineCounts) }})
    </a>
    <a href="{{ route('admin.lab-orders', ['status' => 'ordered']) }}" class="button {{ $selectedStatus === 'ordered' ? 'button-dark' : 'button-quiet' }}" style="font-size: 12px; padding: 6px 14px;">
        1. Ordered ({{ $pipelineCounts['ordered'] ?? 0 }})
    </a>
    <a href="{{ route('admin.lab-orders', ['status' => 'in_edging_coating']) }}" class="button {{ $selectedStatus === 'in_edging_coating' ? 'button-dark' : 'button-quiet' }}" style="font-size: 12px; padding: 6px 14px;">
        2. In Edging &amp; Coating ({{ $pipelineCounts['in_edging_coating'] ?? 0 }})
    </a>
    <a href="{{ route('admin.lab-orders', ['status' => 'delivered_by_supplier']) }}" class="button {{ $selectedStatus === 'delivered_by_supplier' ? 'button-dark' : 'button-quiet' }}" style="font-size: 12px; padding: 6px 14px;">
        3. Delivered by Supplier ({{ $pipelineCounts['delivered_by_supplier'] ?? ($pipelineCounts['quality_check'] ?? 0) }})
    </a>
    <a href="{{ route('admin.lab-orders', ['status' => 'ready_for_pickup']) }}" class="button {{ $selectedStatus === 'ready_for_pickup' ? 'button-dark' : 'button-quiet' }}" style="font-size: 12px; padding: 6px 14px;">
        4. Ready for Patient Pickup ({{ $pipelineCounts['ready_for_pickup'] ?? 0 }})
    </a>
    <a href="{{ route('admin.lab-orders', ['status' => 'dispensed']) }}" class="button {{ $selectedStatus === 'dispensed' ? 'button-dark' : 'button-quiet' }}" style="font-size: 12px; padding: 6px 14px;">
        5. Dispensed ({{ $pipelineCounts['dispensed'] ?? 0 }})
    </a>
</div>

<!-- Orders Table -->
<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head">
        <div>
            <h2>Active laboratory orders</h2>
            <p>Track progress with external edging labs or internal fabrication workshops.</p>
        </div>
    </div>

    <div class="admin-record-list">
        @forelse($orders as $order)
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: flex-start; padding: 18px 20px;">
            <div style="flex: 1.2;">
                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                    <span class="ticket-badge" style="font-size: 13px;">{{ $order->order_number }}</span>
                    <strong style="font-size: 15px;">{{ $order->patient->name }}</strong>
                    <span style="font-size: 12px; color: var(--moa-slate);">
                        Ordered {{ $order->created_at->format('M d, Y') }} by {{ $order->optician ? $order->optician->name : 'Receptionist Team' }}
                    </span>
                </div>

                <div style="font-size: 13px; color: #4A4540; margin: 6px 0;">
                    <strong>Frame:</strong> {{ $order->frame ? $order->frame->brand.' '.$order->frame->model_name.' ('.$order->frame->eye_size.'-'.$order->frame->bridge_size.'-'.$order->frame->temple_length.')' : 'Patient Supplied Frame' }}
                    <br>
                    <strong>Lenses:</strong> {{ $order->lensCatalog ? $order->lensCatalog->name.' ('.$order->lensCatalog->coating.')' : 'Custom Rx' }}
                    <br>
                    <strong>Lab / Supplier:</strong> <span style="color: var(--moa-bronze); font-weight: 600;">{{ $order->lab_vendor }}</span>
                    @if($order->supplier_email)
                        · <small style="color: var(--moa-slate);">{{ $order->supplier_email }}</small>
                    @endif
                    @if($order->supplier_notified_at)
                        · <span style="font-size: 11px; color: #0F766E; font-weight: 600;"><i class="bx bx-mail-send"></i> Supplier Emailed {{ $order->supplier_notified_at->format('M d, g:i A') }}</span>
                    @endif
                    @if($order->estimated_completion_date)
                        · <small style="color: var(--moa-slate);">ETA: {{ $order->estimated_completion_date->format('M d, Y') }}</small>
                    @endif
                    @php
                        $linkedInvoice = $order->invoices->where('payment_status', '!=', 'refunded')->sortByDesc('id')->first();
                    @endphp
                    @if($linkedInvoice)
                        <div style="margin-top: 4px; font-size: 12px;">
                            <strong>Invoice {{ $linkedInvoice->invoice_number }}:</strong>
                            @if($linkedInvoice->isPartiallyPaid())
                                <span style="color: #B45309; font-weight: 700;">50% Down-Payment Paid · Balance Due on Pickup: ₱{{ number_format($linkedInvoice->remainingBalance(), 2) }}</span>
                                — <a href="{{ route('admin.billing', ['q' => $linkedInvoice->invoice_number]) }}" style="color: #031273; text-decoration: underline; font-weight: 600;">Collect in Billing</a>
                            @else
                                <span style="color: #0F766E; font-weight: 600;">Paid in Full (₱{{ number_format($linkedInvoice->patient_payable_amount, 2) }})</span>
                            @endif
                        </div>
                    @endif
                </div>

                @if($order->prescription)
                @php
                    $orderRxPair = ($order->prescription->examination_id && $order->prescription->examination?->prescriptions?->isNotEmpty())
                        ? $order->prescription->examination->prescriptions->sortBy(fn ($r) => $r->eye === 'OD' ? 0 : 1)->values()
                        : collect([$order->prescription]);
                @endphp
                <div style="background: #F8F5F0; border-radius: 8px; padding: 6px 10px; font-size: 11px; font-family: monospace; color: #555; display: inline-block; margin-top: 4px;">
                    @foreach($orderRxPair as $rxItem)
                        <div><strong>{{ $rxItem->eye }}:</strong> SPH {{ $rxItem->sphere ?? '0.00' }} · CYL {{ $rxItem->cylinder ?? '0.00' }} · AXIS {{ $rxItem->axis ?? '0' }}@if($rxItem->add !== null) · ADD {{ $rxItem->add }}@endif · PD {{ $rxItem->pd ?? '—' }}</div>
                    @endforeach
                </div>
                @endif

                @if($order->lab_notes)
                    <div style="font-size: 12px; color: #666; margin-top: 6px;"><em>Notes: {{ $order->lab_notes }}</em></div>
                @endif
            </div>

            <!-- Transition Form -->
            <div style="text-align: right; min-width: 280px;">
                <div style="margin-bottom: 8px;">
                    <span class="record-status" style="font-size: 12px; font-weight: 700;
                        @if($order->status === 'ordered') background: rgba(240, 186, 127, 0.25); color: #7A5530;
                        @elseif($order->status === 'in_edging_coating') background: rgba(159, 101, 44, 0.15); color: #9F652C;
                        @elseif(in_array($order->status, ['delivered_by_supplier', 'quality_check'], true)) background: rgba(240, 186, 127, 0.35); color: #553C00;
                        @elseif($order->status === 'ready_for_pickup') background: rgba(100, 188, 180, 0.25); color: #164e63;
                        @elseif($order->status === 'dispensed') background: rgba(100, 188, 180, 0.4); color: #0d3b4c;
                        @endif">
                        ● {{ $order->statusLabel() }}
                    </span>
                </div>

                <form method="POST" action="{{ route('admin.lab-orders.status', $order) }}" style="display: flex; gap: 6px; justify-content: flex-end; align-items: center; margin: 0;">
                    @csrf
                    @method('PATCH')
                    <select name="status" style="padding: 6px 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 12px;">
                        <option value="ordered" @selected($order->status === 'ordered')>1. Ordered</option>
                        <option value="in_edging_coating" @selected($order->status === 'in_edging_coating')>2. In Edging &amp; Coating</option>
                        <option value="delivered_by_supplier" @selected(in_array($order->status, ['delivered_by_supplier', 'quality_check'], true))>3. Delivered by Supplier</option>
                        <option value="ready_for_pickup" @selected($order->status === 'ready_for_pickup')>4. Ready for Patient Pickup</option>
                        <option value="dispensed" @selected($order->status === 'dispensed')>5. Dispensed to Patient</option>
                        <option value="cancelled" @selected($order->status === 'cancelled')>Cancelled</option>
                    </select>
                    <button type="submit" class="button button-quiet" style="font-size: 11px; padding: 6px 10px;">
                        Update
                    </button>
                </form>

                <form method="POST" action="{{ route('admin.lab-orders.email-supplier', $order) }}" style="display: flex; gap: 6px; justify-content: flex-end; align-items: center; margin-top: 8px;">
                    @csrf
                    <input type="email" name="supplier_email" value="{{ $order->supplier_email ?? $order->supplier?->email }}" placeholder="supplier@email.com" style="padding: 5px 8px; border: 1px solid #D5CBC0; border-radius: 6px; font-size: 11px; width: 170px;">
                    <button type="submit" class="button button-quiet" style="font-size: 11px; padding: 5px 9px;">
                        <i class="bx bx-envelope"></i> {{ $order->supplier_notified_at ? 'Resend Email' : 'Email Supplier' }}
                    </button>
                </form>
                @if($order->invoices->isNotEmpty())
                    @php($latestOrderInvoice = $order->invoices->sortByDesc('id')->first())
                    <div style="margin-top: 8px; display: flex; justify-content: flex-end;">
                        <a href="{{ route('admin.billing.receipt', $latestOrderInvoice) }}" target="_blank" rel="noopener" class="button button-quiet" style="font-size: 11px; padding: 5px 10px;">
                            <i class="bx bx-printer"></i> Print Receipt
                        </a>
                    </div>
                @endif
            </div>
        </div>
        @empty
        <div class="admin-empty">No lab orders in this stage.</div>
        @endforelse
    </div>
    {{ $orders->links() }}
</section>
@endsection
