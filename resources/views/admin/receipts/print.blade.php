<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Receipt #{{ $invoice->invoice_number }} · M.O.A Optical Clinic</title>
    @include('partials.favicon')
    <style>
        * {
            box-sizing: border-box;
        }

        html,
        body {
            background: #ffffff;
            color: #000000;
            margin: 0;
            padding: 18px 10px;
            font-family: "Courier New", Courier, monospace;
            font-size: 11px;
            line-height: 1.4;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .toolbar {
            width: 80mm;
            max-width: 100%;
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 12px;
            font-family: Arial, sans-serif;
        }

        .btn {
            padding: 7px 12px;
            border: 1px solid #000000;
            background: #ffffff;
            color: #000000;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-solid {
            background: #000000;
            color: #ffffff;
        }

        .receipt {
            width: 80mm;
            max-width: 100%;
            background: #ffffff;
            color: #000000;
            border: 1px solid #000000;
            padding: 4mm 3.5mm;
        }

        .center {
            text-align: center;
        }

        .clinic-name {
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.4px;
            margin: 0;
            color: #000000;
        }

        .clinic-sub {
            margin: 2px 0 0;
            font-size: 10px;
            color: #000000;
        }

        .doc-title {
            margin: 8px 0 0;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: #000000;
        }

        .divider {
            border: 0;
            border-top: 1px dashed #000000;
            margin: 8px 0;
        }

        .solid-divider {
            border: 0;
            border-top: 1px solid #000000;
            margin: 8px 0;
        }

        .meta-row,
        .total-row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 3px;
            font-size: 10.5px;
            color: #000000;
        }

        .meta-row span:last-child,
        .total-row span:last-child {
            text-align: right;
            font-weight: 700;
        }

        table.items {
            width: 100%;
            border-collapse: collapse;
            margin: 4px 0;
            font-size: 10.5px;
            color: #000000;
        }

        table.items th {
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
            padding: 4px 0;
            border-bottom: 1px solid #000000;
            color: #000000;
        }

        table.items th.num,
        table.items td.num {
            text-align: right;
            white-space: nowrap;
            padding-left: 6px;
        }

        table.items td {
            padding: 5px 0;
            vertical-align: top;
            border-bottom: 1px dotted #000000;
            color: #000000;
            word-break: break-word;
        }

        table.items tr:last-child td {
            border-bottom: 0;
        }

        .grand-total {
            font-size: 12.5px;
            font-weight: 700;
            margin: 5px 0;
            color: #000000;
        }

        .section-heading {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            margin: 6px 0 4px;
            color: #000000;
        }

        .payment-entry {
            margin-bottom: 5px;
            font-size: 10.5px;
            color: #000000;
        }

        .footer {
            text-align: center;
            margin-top: 10px;
            font-size: 9.5px;
            color: #000000;
        }

        @media print {
            @page {
                size: 80mm auto;
                margin: 3mm 2mm;
            }

            body {
                padding: 0;
                width: 80mm;
                background: #ffffff !important;
                color: #000000 !important;
            }

            .toolbar {
                display: none !important;
            }

            .receipt {
                border: 0;
                width: 100%;
                max-width: 80mm;
                padding: 0;
            }
        }
    </style>
</head>

<body>
    <div class="toolbar">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('admin.billing') }}" class="btn">Back</a>
        <button type="button" class="btn btn-solid" onclick="window.print()">Print Receipt</button>
    </div>

    <main class="receipt" role="document" aria-label="Official Payment Receipt">
        <div class="center">
            <h1 class="clinic-name">M.O.A OPTICAL CLINIC</h1>
            <p class="clinic-sub">Optometry &amp; Eyewear Dispensing Services</p>
            <p class="clinic-sub">Luzon Branch · Commercial Unit 1, 138, LTM Bldg., 186 Area 1-A Luzon Ave., Matandang Balara, Quezon City</p>
            <p class="clinic-sub">Tel: 09088744854</p>
            <p class="doc-title">Official Receipt</p>
        </div>

        <hr class="divider">

        @php
            $latestPayment = $invoice->payments->last();
            $issuedAt = $latestPayment?->paid_at ?? $invoice->created_at;
            $cashierName = $latestPayment?->receiver?->name ?? $invoice->creator?->name ?? 'Clinic Staff';
        @endphp

        <div class="meta-row">
            <span>Receipt / Invoice #:</span>
            <span>{{ $invoice->invoice_number }}</span>
        </div>
        <div class="meta-row">
            <span>Date &amp; Time:</span>
            <span>{{ $issuedAt?->format('M d, Y g:i A') }}</span>
        </div>
        <div class="meta-row">
            <span>Patient:</span>
            <span>{{ $invoice->patient?->name ?? 'Clinic Patient' }}</span>
        </div>
        @if($invoice->patient?->phone)
            <div class="meta-row">
                <span>Contact No.:</span>
                <span>{{ $invoice->patient->phone }}</span>
            </div>
        @endif
        <div class="meta-row">
            <span>Processed By:</span>
            <span>{{ $cashierName }}</span>
        </div>

        <hr class="divider">

        <div class="section-heading">Itemized Charges</div>
        <table class="items">
            <thead>
                <tr>
                    <th>Description</th>
                    <th class="num">Qty</th>
                    <th class="num">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoice->items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td class="num">{{ $item->quantity }}</td>
                        <td class="num">PHP {{ number_format((float) $item->line_total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <hr class="solid-divider">

        <div class="total-row">
            <span>Subtotal</span>
            <span>PHP {{ number_format((float) $invoice->subtotal, 2) }}</span>
        </div>
        @if((float) $invoice->discount_amount > 0)
            <div class="total-row">
                <span>Discount</span>
                <span>-PHP {{ number_format((float) $invoice->discount_amount, 2) }}</span>
            </div>
        @endif
        <div class="total-row grand-total">
            <span>Total Payable</span>
            <span>PHP {{ number_format((float) $invoice->patient_payable_amount, 2) }}</span>
        </div>

        <hr class="divider">

        <div class="section-heading">Payment Details</div>

        @if($invoice->payments->isNotEmpty())
            @foreach($invoice->payments as $pmt)
                <div class="payment-entry">
                    <div class="total-row">
                        <span>{{ $pmt->installmentLabel() }} ({{ strtoupper($pmt->payment_method) }})</span>
                        <span>PHP {{ number_format((float) $pmt->amount, 2) }}</span>
                    </div>
                    @if($pmt->payment_method === 'cash' && $pmt->cash_tendered !== null)
                        <div class="meta-row">
                            <span>Cash Tendered</span>
                            <span>PHP {{ number_format((float) $pmt->cash_tendered, 2) }}</span>
                        </div>
                        <div class="meta-row">
                            <span>Change</span>
                            <span>PHP {{ number_format((float) ($pmt->cash_change ?? 0), 2) }}</span>
                        </div>
                    @elseif($pmt->payment_method === 'gcash')
                        @if($pmt->gcash_reference_number)
                            <div class="meta-row">
                                <span>GCash Ref #</span>
                                <span>{{ $pmt->gcash_reference_number }}</span>
                            </div>
                        @endif
                        @if($pmt->gcash_sender_name)
                            <div class="meta-row">
                                <span>GCash Sender</span>
                                <span>{{ $pmt->gcash_sender_name }}</span>
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        @else
            <div class="total-row">
                <span>Payment Method</span>
                <span>{{ $invoice->paymentMethodLabel() }}</span>
            </div>
            @if($invoice->payment_method === 'cash' && $invoice->cash_tendered !== null)
                <div class="meta-row">
                    <span>Cash Tendered</span>
                    <span>PHP {{ number_format((float) $invoice->cash_tendered, 2) }}</span>
                </div>
                <div class="meta-row">
                    <span>Change</span>
                    <span>PHP {{ number_format((float) ($invoice->cash_change ?? 0), 2) }}</span>
                </div>
            @elseif($invoice->payment_method === 'gcash' && $invoice->gcash_reference_number)
                <div class="meta-row">
                    <span>GCash Ref #</span>
                    <span>{{ $invoice->gcash_reference_number }}</span>
                </div>
            @endif
        @endif

        <hr class="solid-divider">

        <div class="total-row">
            <span>Total Paid</span>
            <span>PHP {{ number_format((float) $invoice->total_paid, 2) }}</span>
        </div>
        @if($invoice->isPartiallyPaid())
            <div class="total-row grand-total">
                <span>Remaining Pickup Balance</span>
                <span>PHP {{ number_format($invoice->remainingBalance(), 2) }}</span>
            </div>
        @endif
        <div class="meta-row">
            <span>Status</span>
            <span>{{ strtoupper(str_replace('_', ' ', $invoice->payment_status)) }}</span>
        </div>

        <hr class="divider">

        <div class="footer">
            <p style="margin: 0 0 4px; font-weight: 700;">THANK YOU FOR CHOOSING M.O.A OPTICAL CLINIC</p>
            <p style="margin: 0;">Please retain this official receipt for pickup and follow-up reference.</p>
        </div>
    </main>

    @if($autoprint ?? false)
        <script>
            window.addEventListener('load', () => {
                window.setTimeout(() => window.print(), 180);
            });
        </script>
    @endif
</body>

</html>
