@extends('admin.layout')

@section('title', 'Optical Dispensing & POS')

@section('content')
<div class="admin-page-head">
    <div>
        <h1>Optical dispensing &amp; <em>billing POS.</em></h1>
        <p>Bill clinic services and eyewear frames via Cash or GCash (with receipt OCR detection), plus optional custom quoted lenses.</p>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Check dispensing &amp; billing inputs:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

@if(isset($dispensingQueue) && $dispensingQueue->isNotEmpty())
<div style="margin-bottom: 18px; padding: 12px 16px; background: #FAF7F2; border: 1px solid #E5DFD7; border-radius: 10px; display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
    <strong style="font-size: 12.5px; color: var(--moa-bronze);"><i class="bx bx-user-check"></i> Patients Waiting for Dispensing:</strong>
    @foreach($dispensingQueue as $ticket)
        @if($ticket->patient_id)
            <a href="{{ route('admin.dispensing', ['patient_id' => $ticket->patient_id]) }}" class="button {{ ($selectedPatient && $selectedPatient->id == $ticket->patient_id) ? 'button-teal' : 'button-quiet' }}" style="font-size: 12px; padding: 5px 11px;">
                {{ $ticket->ticket_number }} · {{ $ticket->patient_name }}
            </a>
        @endif
    @endforeach
</div>
@endif

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 24px;">
    <!-- 1. Dispensing & Services POS Counter -->
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>Services &amp; Frames POS</h2>
                <p>Select clinic services and/or eyewear frames. Fixed lens catalog pricing is currently on hold.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.dispensing.checkout') }}" enctype="multipart/form-data" data-admin-form id="pos_checkout_form" novalidate style="display: flex; flex-direction: column; gap: 16px;">
            @csrf

            <!-- Patient Selector -->
            <label style="display: flex; flex-direction: column; gap: 5px; font-weight: 600; font-size: 13px;">
                <span class="required">Select Patient</span>
                <select name="patient_id" required style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 14px;" onchange="window.location.href='{{ route('admin.dispensing') }}?patient_id=' + this.value">
                    <option value="">-- Choose Patient --</option>
                    @foreach($patients as $pat)
                        <option value="{{ $pat->id }}" @selected(($selectedPatient && $selectedPatient->id == $pat->id) || old('patient_id') == $pat->id)>
                            {{ $pat->name }} ({{ $pat->phone ?: $pat->email }})
                        </option>
                    @endforeach
                </select>
            </label>

            <!-- Active Prescription Banner -->
            @if($selectedPatient)
                <div style="background: rgba(240, 186, 127, 0.18); border: 1px solid var(--moa-gold); border-radius: 8px; padding: 12px 14px; font-size: 13px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <strong style="color: var(--moa-bronze);">Active Prescriptions on File:</strong>
                        <span style="font-size: 11px; color: var(--moa-slate);">{{ $activePrescriptions->count() }} records found</span>
                    </div>
                    @forelse($activePrescriptions as $rx)
                        <div style="padding: 4px 0; border-top: 1px dashed rgba(159, 101, 44, 0.2); display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <input type="radio" name="prescription_id" value="{{ $rx->id }}" id="rx_{{ $rx->id }}" @checked($loop->first)>
                                <label for="rx_{{ $rx->id }}" style="cursor: pointer; margin-left: 4px;">
                                    <strong>{{ $rx->eye }} ({{ ucfirst($rx->rx_type) }}):</strong>
                                    SPH {{ $rx->sphere ?? '0.00' }} · CYL {{ $rx->cylinder ?? '0.00' }} · AXIS {{ $rx->axis ?? '0' }} · PD {{ $rx->pd ?? '—' }} mm
                                </label>
                            </div>
                            <small style="color: var(--moa-slate);">Issued {{ $rx->issued_at->format('M d, Y') }}</small>
                        </div>
                    @empty
                        <div style="color: var(--moa-slate);">No prescription on file. General service or frame sale will apply.</div>
                    @endforelse
                </div>
            @endif

            @php($posConsultationFee = (float) ($consultationFee ?? \App\Models\ClinicSetting::DEFAULT_CONSULTATION_FEE))
            <!-- Required Doctor / Consultation Fee -->
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 11px 14px; background: rgba(100, 188, 180, 0.12); border: 1px solid rgba(100, 188, 180, 0.45); border-radius: 10px;">
                <input type="hidden" id="consultation_fee_amount" value="{{ $posConsultationFee }}">
                <span>
                    <strong style="display: block; font-size: 13.5px; color: #164e63;">
                        Doctor / Consultation Fee
                        <span style="display: inline-block; margin-left: 6px; padding: 2px 7px; border-radius: 999px; background: #164e63; color: #fff; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; vertical-align: middle;">Required</span>
                    </strong>
                    <small style="color: var(--moa-slate); font-size: 11.5px;">Standard optometrist evaluation fee applied to every visit (specialty cases only; no frame-only purchases).</small>
                </span>
                <strong style="font: 700 16px/1 'Alegreya SC', serif; color: var(--moa-bronze); white-space: nowrap;">
                    ₱{{ number_format($posConsultationFee, 2) }}
                </strong>
            </div>

            <!-- Clinic Services Selector (Multi-select) -->
            <div>
                <div style="font-weight: 600; font-size: 13px; margin-bottom: 6px;">
                    Clinic Services Performed <small style="font-weight: 400; color: var(--moa-slate);">(optional record of services; no separate fee)</small>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 8px; max-height: 210px; overflow-y: auto; padding: 8px; border: 1px solid #E5DFD7; border-radius: 8px; background: #FAF7F2;">
                    @forelse($services as $svc)
                        <label style="display: flex; align-items: flex-start; gap: 8px; padding: 8px 10px; background: #fff; border: 1px solid #E5DFD7; border-radius: 8px; cursor: pointer; font-size: 12.5px;">
                            <input type="checkbox" name="service_ids[]" value="{{ $svc->id }}" data-service-price="{{ $svc->fee }}" class="pos-service-check" onchange="updateCartTotal()" @checked(in_array($svc->id, (array) old('service_ids', []))) style="margin-top: 3px;">
                            <span style="flex: 1;">
                                <strong style="display: block;">{{ $svc->name }}</strong>
                                <small style="color: var(--moa-slate);">{{ ucfirst($svc->category) }}</small>
                                @if((float) $svc->fee > 0)
                                    <div style="font-weight: 700; color: var(--moa-bronze); margin-top: 2px;">₱{{ number_format($svc->fee, 2) }}</div>
                                @endif
                            </span>
                        </label>
                    @empty
                        <div style="color: var(--moa-slate); font-size: 12px; padding: 6px;">No active clinic services configured in Master Scheduling.</div>
                    @endforelse
                </div>
            </div>

            <!-- Eyewear Frames Selector (Multi-row, Starts at ₱2,000+) -->
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <span style="font-weight: 600; font-size: 13px;">
                        Eyewear Frame from Inventory <small style="font-weight: 400; color: var(--moa-slate);">(starts at ₱2,000+ · sent to supplier for lens fitting)</small>
                    </span>
                    <button type="button" class="button button-quiet" onclick="addFrameRow()" style="font-size: 11px; padding: 4px 10px;">
                        <i class="bx bx-plus"></i> Add Another Frame
                    </button>
                </div>
                <div id="frame_rows_container" style="display: flex; flex-direction: column; gap: 8px;">
                    <div class="pos-frame-row" style="display: flex; gap: 8px; align-items: center;">
                        <select name="frame_ids[]" class="pos-frame-select" style="flex: 1; padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;" onchange="onFrameOrLensChange()">
                            <option value="" data-price="0">-- Choose Frame from Clinic Stock --</option>
                            @foreach($frames as $fr)
                                <option value="{{ $fr->id }}" data-price="{{ $fr->retail_price }}" data-supplier-id="{{ $fr->supplier_id }}" @disabled($fr->availableStock() <= 0)>
                                    {{ $fr->brand }} {{ $fr->model_name }} ({{ $fr->eye_size }}-{{ $fr->bridge_size }}-{{ $fr->temple_length }}) · {{ ucfirst($fr->color) }} — ₱{{ number_format($fr->retail_price, 2) }} [{{ $fr->availableStock() }} avail]
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <!-- Specialty Lens Order (Custom Quoted — Starts at ₱6,000+) -->
            <div style="background: #FAF8F5; border: 1px solid #E5DFD7; border-radius: 8px; padding: 12px 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 13px; cursor: pointer;">
                        <input type="checkbox" name="custom_lens_enabled" value="1" id="custom_lens_toggle" @checked(old('custom_lens_enabled')) onchange="toggleCustomLens(); onFrameOrLensChange();">
                        Order Specialty Prescription Lens from Supplier
                    </label>
                    <span style="font-size: 11px; background: #EFE8E1; color: #7A5530; padding: 2px 8px; border-radius: 999px; font-weight: 600;">
                        Starts at ₱6,000.00+
                    </span>
                </div>
                <p style="font-size: 11.5px; color: var(--moa-slate); margin: 4px 0 0;">
                    Lens pricing varies by prescription grade, thickness/index, and coating (starting at ₱6,000.00). Enter the quoted specs and price below.
                </p>
                <div id="custom_lens_fields" style="display: {{ old('custom_lens_enabled') ? 'grid' : 'none' }}; grid-template-columns: 2fr 1fr; gap: 10px; margin-top: 10px;">
                    <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                        Lens Specs &amp; Quote Notes
                        <input type="text" name="custom_lens_description" id="custom_lens_description" value="{{ old('custom_lens_description') }}" placeholder="e.g. 1.67 High-Index Progressive Photochromic AR (OD -6.00)" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 12.5px;">
                    </label>
                    <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                        Quoted Lens Price (₱, min 6,000)
                        <input type="number" step="0.01" min="6000" name="custom_lens_price" id="custom_lens_price" value="{{ old('custom_lens_price', '6000') }}" oninput="updateCartTotal()" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 12.5px;">
                    </label>
                </div>
            </div>

            <!-- Supplier & Frame-Fitting Dispatch -->
            <div style="background: rgba(100, 188, 180, 0.08); border: 1px dashed var(--moa-teal); border-radius: 8px; padding: 12px 14px;">
                <label style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: #164e63; font-size: 13px; cursor: pointer;">
                    <input type="checkbox" name="send_to_lab" value="1" id="send_to_lab_check" @checked(old('send_to_lab'))>
                    Dispatch Frame &amp; Lens Request to Supplier (Email Order Directly)
                </label>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 10px; margin-top: 10px;">
                    <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                        Registered Supplier
                        <select name="supplier_id" id="supplier_select" onchange="syncSupplierDetails()" style="padding: 7px 9px; border: 1px solid #D5CBC0; border-radius: 8px; background: #fff; font-size: 12.5px;">
                            <option value="" data-email="" data-name="">-- Select Supplier / Custom Lab --</option>
                            @foreach(($suppliers ?? collect()) as $sup)
                                <option value="{{ $sup->id }}" data-email="{{ $sup->email }}" data-name="{{ $sup->name }}" @selected(old('supplier_id') == $sup->id)>
                                    {{ $sup->name }}{{ $sup->email ? ' (' . $sup->email . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                        Supplier Email (Direct Request)
                        <input type="email" name="supplier_email" id="supplier_email_input" value="{{ old('supplier_email') }}" placeholder="supplier@optical-lab.com" style="padding: 7px 9px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 12.5px;">
                    </label>
                    <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                        Lab / Supplier Facility Name
                        <input type="text" name="lab_vendor" id="lab_vendor_input" value="{{ old('lab_vendor', 'External Lens Supplier') }}" style="padding: 7px 9px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 12.5px;">
                    </label>
                </div>
                <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; margin-top: 10px;">
                    Fabrication &amp; Frame-Fitting Notes
                    <textarea name="lab_notes" rows="1" data-auto-grow class="auto-grow-textarea" placeholder="e.g. Clinic frame SKU sent with patient Rx; high-index anti-reflective coating" style="padding: 7px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">{{ old('lab_notes') }}</textarea>
                </label>
            </div>

            <!-- Payment Plan & Summary (50% Down-Payment vs Full Payment; Cash or GCash) -->
            <div style="border-top: 2px solid #EAE4DC; padding-top: 14px; display: flex; flex-direction: column; gap: 12px;">
                <div>
                    <div style="font-size: 12px; font-weight: 700; color: var(--moa-bronze); text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px;">Payment Schedule</div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 8px;">
                        <label style="display: flex; align-items: flex-start; gap: 8px; padding: 9px 11px; border: 1px solid #D5CBC0; border-radius: 8px; background: #FAF7F2; cursor: pointer; font-size: 12.5px;">
                            <input type="radio" name="payment_plan" value="down_payment" id="plan_down_payment" onchange="updateCartTotal()" @checked(old('payment_plan', 'down_payment') === 'down_payment') style="margin-top: 2px;">
                            <span>
                                <strong style="display: block;">50% Down-Payment (Half Now)</strong>
                                <small style="color: var(--moa-slate);">Pay 50% of total now; pay remaining 50% when picking up glasses.</small>
                            </span>
                        </label>
                        <label style="display: flex; align-items: flex-start; gap: 8px; padding: 9px 11px; border: 1px solid #D5CBC0; border-radius: 8px; background: #fff; cursor: pointer; font-size: 12.5px;">
                            <input type="radio" name="payment_plan" value="full" id="plan_full" onchange="updateCartTotal()" @checked(old('payment_plan') === 'full') style="margin-top: 2px;">
                            <span>
                                <strong style="display: block;">Full Payment (100% Today)</strong>
                                <small style="color: var(--moa-slate);">Settle entire balance upfront (used automatically for consultation-only).</small>
                            </span>
                        </label>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600;">
                        Mode of Payment:
                        <select name="payment_method" id="payment_method_select" onchange="togglePaymentMethod()" style="padding: 8px 12px; border: 1px solid #D5CBC0; border-radius: 8px; font-weight: 600;">
                            <option value="cash" @selected(old('payment_method', 'cash') === 'cash')>Cash</option>
                            <option value="gcash" @selected(old('payment_method') === 'gcash')>GCash</option>
                        </select>
                    </label>
                    <div style="text-align: right;">
                        <div style="font-size: 11.5px; color: var(--moa-slate);">
                            Order Total: <strong id="order_total_display">₱{{ number_format($posConsultationFee, 2) }}</strong>
                            <span id="pickup_balance_wrap" style="display: none;"> · Pickup Balance: <strong id="pickup_balance_display" style="color: #B45309;">₱0.00</strong></span>
                        </div>
                        <div style="font-size: 12px; color: #164e63; font-weight: 700; margin-top: 2px;">Amount Due Now:</div>
                        <div style="font: 700 26px/1 'Alegreya SC', serif; color: var(--moa-bronze);" id="total_display">₱{{ number_format($posConsultationFee, 2) }}</div>
                    </div>
                </div>

                <!-- CASH PAYMENT PANEL -->
                <div id="cash_payment_panel" style="background: #FAF7F2; border: 1px solid #E5DFD7; border-radius: 10px; padding: 14px;">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; align-items: end;">
                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                            Cash Tendered (₱)
                            <input type="number" step="0.01" min="0" name="cash_tendered" id="cash_tendered_input" value="{{ old('cash_tendered') }}" placeholder="Enter cash received" oninput="updateCashChange()" style="padding: 9px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 14px; font-weight: 600;">
                        </label>
                        <div style="background: #fff; border: 1px solid #E5DFD7; border-radius: 8px; padding: 8px 12px;">
                            <div style="font-size: 11px; color: var(--moa-slate); font-weight: 600;">Change Due</div>
                            <div id="cash_change_display" style="font: 700 18px/1.2 'Alegreya SC', serif; color: #164e63;">₱0.00</div>
                        </div>
                    </div>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-top: 8px;">
                        <button type="button" class="button button-quiet" onclick="setExactCash()" style="font-size: 11px; padding: 4px 10px;">Exact Amount</button>
                        <button type="button" class="button button-quiet" onclick="setQuickCash(500)" style="font-size: 11px; padding: 4px 10px;">₱500</button>
                        <button type="button" class="button button-quiet" onclick="setQuickCash(1000)" style="font-size: 11px; padding: 4px 10px;">₱1,000</button>
                        <button type="button" class="button button-quiet" onclick="setQuickCash(2000)" style="font-size: 11px; padding: 4px 10px;">₱2,000</button>
                        <button type="button" class="button button-quiet" onclick="setQuickCash(5000)" style="font-size: 11px; padding: 4px 10px;">₱5,000</button>
                    </div>
                </div>

                <!-- GCASH PAYMENT PANEL + OCR -->
                <div id="gcash_payment_panel" style="display: none; background: #F0F7FF; border: 1px solid #BFD8F5; border-radius: 10px; padding: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 6px;">
                        <strong style="color: #0057B8; font-size: 13.5px;"><i class="bx bx-mobile-alt"></i> GCash Payment Verification &amp; Receipt OCR</strong>
                        <span id="gcash_ocr_status" style="font-size: 11.5px; color: #1E40AF; font-weight: 600;">Upload screenshot to auto-detect or enter manually below</span>
                    </div>

                    <div style="display: grid; grid-template-columns: auto 1fr; gap: 12px; align-items: center; margin-bottom: 12px; background: #fff; border: 1px dashed #93C5FD; border-radius: 8px; padding: 10px;">
                        <div id="gcash_preview_wrap" style="display: none;">
                            <img id="gcash_preview_img" src="" alt="GCash receipt preview" style="width: 72px; height: 96px; object-fit: cover; border-radius: 6px; border: 1px solid #CBD5E1;">
                        </div>
                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; cursor: pointer;">
                            <span>Upload GCash "Payment Successful" Screenshot (Optional)</span>
                            <input type="file" name="gcash_receipt" id="gcash_receipt_input" accept="image/png,image/jpeg,image/webp" onchange="handleGcashScreenshot(this)" style="font-size: 12px;">
                            <small style="font-weight: 400; color: var(--moa-slate);">Automatically scans Reference No., Sender Name, Sender Mobile/Account No., Amount, and Date/Time.</small>
                        </label>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 10px;">
                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                            <span class="required">GCash Reference Number</span>
                            <input type="text" name="gcash_reference_number" id="gcash_ref_input" value="{{ old('gcash_reference_number') }}" placeholder="e.g. 0024812941823" style="padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 13px; background: #fff;">
                        </label>
                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                            Sender Name
                            <input type="text" name="gcash_sender_name" id="gcash_sender_name_input" value="{{ old('gcash_sender_name') }}" placeholder="e.g. Juan Dela Cruz" style="padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 13px; background: #fff;">
                        </label>
                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                            Sender Account / Mobile No.
                            <input type="text" name="gcash_sender_number" id="gcash_sender_number_input" value="{{ old('gcash_sender_number') }}" placeholder="e.g. 0917 123 4567" style="padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 13px; background: #fff;">
                        </label>
                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                            Amount Sent (₱)
                            <input type="number" step="0.01" min="0" name="gcash_amount" id="gcash_amount_input" value="{{ old('gcash_amount') }}" placeholder="0.00" style="padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 13px; background: #fff;">
                        </label>
                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; grid-column: 1 / -1;">
                            Detected Date / Time &amp; Notes
                            <input type="text" name="gcash_paid_at" id="gcash_paid_at_input" value="{{ old('gcash_paid_at') }}" placeholder="e.g. Dec 04, 2026 2:15 PM" style="padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 13px; background: #fff;">
                        </label>
                    </div>

                    <details id="gcash_ocr_raw_wrap" style="display: none; margin-top: 8px; font-size: 11px;">
                        <summary style="cursor: pointer; color: #1E40AF; font-weight: 600;">View Raw OCR Text</summary>
                        <pre id="gcash_ocr_raw_text" style="white-space: pre-wrap; background: #fff; border: 1px solid #CBD5E1; border-radius: 6px; padding: 8px; margin-top: 6px; max-height: 140px; overflow-y: auto;"></pre>
                    </details>
                </div>
            </div>

            <button class="button button-teal button-primary" type="submit" data-admin-submit style="padding: 12px; font-size: 14px;">
                Complete Payment &amp; Generate Invoice
            </button>
        </form>
    </section>

    <!-- 2. Recent Dispensed Invoices -->
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>Recent optical &amp; service invoices</h2>
                <p>Itemized receipts with Cash / GCash payment details and lab job linkages.</p>
            </div>
            <a href="{{ route('admin.billing') }}" class="button button-quiet">View Billing &amp; Payments <i class="bx bx-right-arrow-alt"></i></a>
        </div>

        <div class="admin-record-list">
            @forelse($recentInvoices as $inv)
            <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <strong style="font-size: 14px;">{{ $inv->patient?->name ?? 'Patient' }}</strong>
                        <span class="staff-role-badge">{{ $inv->invoice_number }}</span>
                        @if($inv->labOrder)
                            <span style="font-size: 11px; background: rgba(100, 188, 180, 0.2); color: #164e63; padding: 2px 6px; border-radius: 4px; font-weight: 600;">
                                Lab: {{ $inv->labOrder->order_number }}
                            </span>
                        @endif
                    </div>
                    <small style="color: var(--moa-slate);">
                        {{ $inv->created_at->format('M d, Y · g:i A') }} · Method: {{ $inv->paymentMethodLabel() }}
                        @if($inv->payment_method === 'gcash' && $inv->gcash_reference_number)
                            · Ref: <strong>{{ $inv->gcash_reference_number }}</strong>
                        @endif
                    </small>
                </div>
                <div style="text-align: right;">
                    <div style="font: 700 16px/1 'Alegreya SC', serif; color: var(--moa-bronze);">
                        ₱{{ number_format($inv->patient_payable_amount, 2) }}
                    </div>
                    <span class="record-status" style="background: {{ $inv->isPartiallyPaid() ? 'rgba(245, 158, 11, 0.18)' : 'rgba(100, 188, 180, 0.15)' }}; color: {{ $inv->isPartiallyPaid() ? '#92400E' : '#164e63' }}; font-size: 10px;">
                        {{ ucfirst(str_replace('_', ' ', $inv->payment_status)) }}
                    </span>
                    @if($inv->isPartiallyPaid())
                        <div style="font-size: 11px; color: #92400E; margin-top: 2px;">
                            Paid: ₱{{ number_format($inv->total_paid, 2) }} · Bal: ₱{{ number_format($inv->remainingBalance(), 2) }}
                        </div>
                    @endif
                </div>
            </div>
            @empty
            <div class="admin-empty">No invoices created yet.</div>
            @endforelse
        </div>
        {{ $recentInvoices->links() }}
    </section>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>
<script>
const frameRowTemplateHtml = `
    <select name="frame_ids[]" class="pos-frame-select" style="flex: 1; padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;" onchange="onFrameOrLensChange()">
        <option value="" data-price="0">-- Choose Frame from Clinic Stock --</option>
        @foreach($frames as $fr)
            <option value="{{ $fr->id }}" data-price="{{ $fr->retail_price }}" data-supplier-id="{{ $fr->supplier_id }}" @disabled($fr->availableStock() <= 0)>
                {{ addslashes($fr->brand . ' ' . $fr->model_name) }} ({{ $fr->eye_size }}-{{ $fr->bridge_size }}-{{ $fr->temple_length }}) · {{ ucfirst($fr->color) }} — ₱{{ number_format($fr->retail_price, 2) }} [{{ $fr->availableStock() }} avail]
            </option>
        @endforeach
    </select>
    <button type="button" class="button button-quiet" onclick="this.parentElement.remove(); onFrameOrLensChange();" style="padding: 8px 10px; color: #B91C1C;" title="Remove frame row">×</button>
`;

function addFrameRow() {
    const container = document.getElementById('frame_rows_container');
    const row = document.createElement('div');
    row.className = 'pos-frame-row';
    row.style.cssText = 'display: flex; gap: 8px; align-items: center;';
    row.innerHTML = frameRowTemplateHtml;
    container.appendChild(row);
}

function toggleCustomLens() {
    const checked = document.getElementById('custom_lens_toggle')?.checked;
    const fields = document.getElementById('custom_lens_fields');
    if (fields) fields.style.display = checked ? 'grid' : 'none';
}

function syncSupplierDetails() {
    const select = document.getElementById('supplier_select');
    const emailInput = document.getElementById('supplier_email_input');
    const vendorInput = document.getElementById('lab_vendor_input');
    if (!select) return;

    const opt = select.options[select.selectedIndex];
    if (opt && opt.value) {
        if (emailInput && opt.dataset.email) emailInput.value = opt.dataset.email;
        if (vendorInput && opt.dataset.name) vendorInput.value = opt.dataset.name;
    }
}

function hasGlassesItems() {
    let hasFrame = false;
    document.querySelectorAll('.pos-frame-select').forEach((sel) => {
        if (sel.value) hasFrame = true;
    });
    const hasCustomLens = Boolean(document.getElementById('custom_lens_toggle')?.checked);
    return hasFrame || hasCustomLens;
}

function onFrameOrLensChange() {
    const sendToLabCheck = document.getElementById('send_to_lab_check');
    if (sendToLabCheck && hasGlassesItems()) {
        sendToLabCheck.checked = true;
    }
    updateCartTotal();
}

function getOrderTotal() {
    let total = parseFloat(document.getElementById('consultation_fee_amount')?.value || '0') || 0;

    document.querySelectorAll('.pos-service-check:checked').forEach((cb) => {
        total += parseFloat(cb.dataset.servicePrice || '0');
    });

    document.querySelectorAll('.pos-frame-select').forEach((sel) => {
        const opt = sel.options[sel.selectedIndex];
        total += parseFloat(opt?.dataset?.price || '0');
    });

    const customLensChecked = document.getElementById('custom_lens_toggle')?.checked;
    if (customLensChecked) {
        const customPrice = parseFloat(document.getElementById('custom_lens_price')?.value || '0');
        if (!Number.isNaN(customPrice) && customPrice >= 0) {
            total += customPrice;
        }
    }

    return Math.round(total * 100) / 100;
}

function getCurrentTotal() {
    const orderTotal = getOrderTotal();
    const isDownPayment = document.getElementById('plan_down_payment')?.checked && hasGlassesItems();
    if (!isDownPayment) {
        return orderTotal;
    }
    return Math.round((orderTotal / 2) * 100) / 100;
}

function updateCartTotal() {
    const orderTotal = getOrderTotal();
    const dueNow = getCurrentTotal();
    const pickupBalance = Math.max(0, Math.round((orderTotal - dueNow) * 100) / 100);
    const fmt = (n) => '₱' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const orderEl = document.getElementById('order_total_display');
    const dueEl = document.getElementById('total_display');
    const balWrap = document.getElementById('pickup_balance_wrap');
    const balEl = document.getElementById('pickup_balance_display');

    if (orderEl) orderEl.textContent = fmt(orderTotal);
    if (dueEl) dueEl.textContent = fmt(dueNow);
    if (balWrap && balEl) {
        balWrap.style.display = pickupBalance > 0 ? 'inline' : 'none';
        balEl.textContent = fmt(pickupBalance);
    }

    updateCashChange();
}

function updateCashChange() {
    const total = getCurrentTotal();
    const tenderedInput = document.getElementById('cash_tendered_input');
    const display = document.getElementById('cash_change_display');
    if (!tenderedInput || !display) return;

    const raw = tenderedInput.value.trim();
    if (raw === '') {
        display.textContent = '₱0.00';
        display.style.color = '#164e63';
        return;
    }

    const tendered = parseFloat(raw);
    if (Number.isNaN(tendered)) return;
    const diff = Math.round((tendered - total) * 100) / 100;
    if (diff < 0) {
        display.textContent = 'Short ₱' + Math.abs(diff).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        display.style.color = '#B91C1C';
    } else {
        display.textContent = '₱' + diff.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        display.style.color = '#164e63';
    }
}

function setExactCash() {
    const input = document.getElementById('cash_tendered_input');
    if (input) {
        input.value = getCurrentTotal().toFixed(2);
        updateCashChange();
    }
}

function setQuickCash(amount) {
    const input = document.getElementById('cash_tendered_input');
    if (input) {
        input.value = Number(amount).toFixed(2);
        updateCashChange();
    }
}

function togglePaymentMethod() {
    const method = document.getElementById('payment_method_select')?.value || 'cash';
    const cashPanel = document.getElementById('cash_payment_panel');
    const gcashPanel = document.getElementById('gcash_payment_panel');
    const refInput = document.getElementById('gcash_ref_input');

    if (method === 'gcash') {
        cashPanel.style.display = 'none';
        gcashPanel.style.display = 'block';
        if (refInput) refInput.required = true;
    } else {
        cashPanel.style.display = 'block';
        gcashPanel.style.display = 'none';
        if (refInput) refInput.required = false;
    }
}

function parseGcashReceiptText(text) {
    const lines = text.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
    const full = lines.join('\n');

    // 1. Reference Number
    let refNumber = '';
    const refMatch = full.match(/(?:Ref(?:erence)?\.?\s*(?:No\.?|Number|#)?|Transaction\s*(?:No\.?|ID))\s*[:\-]?\s*([A-Z0-9][A-Z0-9\s\-]{6,22}[A-Z0-9])/i);
    if (refMatch) {
        refNumber = refMatch[1].replace(/\s+/g, '');
    } else {
        const groupedDigits = full.match(/\b\d{4}\s+\d{3}\s+\d{6}\b|\b\d{10,14}\b/);
        if (groupedDigits) {
            refNumber = groupedDigits[0].replace(/\s+/g, '');
        }
    }

    // 2. Amount Sent
    let amount = '';
    const labelledAmt = full.match(/(?:Total\s*Amount\s*Sent|Amount\s*(?:Sent|Paid|Due)?|Total)\s*[:\-]?\s*(?:PHP|PhP|₱|P)?\s*([0-9]{1,3}(?:,[0-9]{3})*(?:\.[0-9]{2})|[0-9]+(?:\.[0-9]{2}))/i);
    if (labelledAmt) {
        amount = labelledAmt[1].replace(/,/g, '');
    } else {
        const currencyAmt = full.match(/(?:PHP|PhP|₱)\s*([0-9]{1,3}(?:,[0-9]{3})*(?:\.[0-9]{2})?)/i);
        if (currencyAmt) {
            amount = currencyAmt[1].replace(/,/g, '');
        }
    }

    // 3. Sender Account / Mobile Number
    let senderNumber = '';
    const fromBlock = full.match(/(?:From|Sender|Sent\s*by|Paid\s*by)[\s\S]{0,120}?((?:\+?63|0)\s*9\d{2}[\s\-*•xX]{0,4}\d{3}[\s\-*•xX]{0,4}\d{3,4})/i);
    if (fromBlock) {
        senderNumber = fromBlock[1].trim();
    } else {
        const anyMobile = full.match(/(?:\+?63|0)\s*9\d{2}[\s\-*•xX]{0,4}\d{3}[\s\-*•xX]{0,4}\d{3,4}/);
        if (anyMobile) {
            senderNumber = anyMobile[0].trim();
        }
    }

    // 4. Sender Name
    let senderName = '';
    const explicitSender = full.match(/(?:From|Sender(?:\s*Name)?|Sent\s*by|Paid\s*by|Account\s*Name)\s*[:\-]\s*([A-Za-z][A-Za-z\s.\-*•']{2,50})/i);
    if (explicitSender) {
        senderName = explicitSender[1].trim();
    } else {
        for (let i = 0; i < lines.length; i++) {
            if (/^(?:From|Sender)$/i.test(lines[i]) && lines[i + 1]) {
                senderName = lines[i + 1].trim();
                break;
            }
            if (senderNumber && lines[i].includes(senderNumber) && i > 0) {
                const candidate = lines[i - 1];
                if (/^[A-Za-z][A-Za-z\s.\-*•']{2,45}$/.test(candidate) && !/gcash|successfully|sent|payment|amount|total/i.test(candidate)) {
                    senderName = candidate;
                    break;
                }
            }
        }
    }

    // 5. Date & Time
    let paidAt = '';
    const dateMatch = full.match(/([A-Z][a-z]{2,8}\s+\d{1,2},?\s+\d{4}(?:\s+\d{1,2}:\d{2}(?:\s*[AP]M)?)?|\d{1,2}\/\d{1,2}\/\d{2,4}(?:\s+\d{1,2}:\d{2}(?:\s*[AP]M)?)?|\d{4}-\d{2}-\d{2}(?:\s+\d{2}:\d{2})?)/i);
    if (dateMatch) {
        paidAt = dateMatch[1].trim();
    }

    return { refNumber, amount, senderNumber, senderName, paidAt };
}

async function handleGcashScreenshot(input) {
    const file = input.files?.[0];
    const statusEl = document.getElementById('gcash_ocr_status');
    const previewWrap = document.getElementById('gcash_preview_wrap');
    const previewImg = document.getElementById('gcash_preview_img');
    const rawWrap = document.getElementById('gcash_ocr_raw_wrap');
    const rawPre = document.getElementById('gcash_ocr_raw_text');

    if (!file) return;

    const reader = new FileReader();
    reader.onload = (e) => {
        if (previewImg && previewWrap) {
            previewImg.src = e.target.result;
            previewWrap.style.display = 'block';
        }
    };
    reader.readAsDataURL(file);

    if (typeof Tesseract === 'undefined') {
        statusEl.textContent = 'OCR library unavailable offline — please enter GCash details manually.';
        statusEl.style.color = '#B45309';
        return;
    }

    statusEl.textContent = 'Scanning GCash screenshot (OCR)...';
    statusEl.style.color = '#1E40AF';

    try {
        const result = await Tesseract.recognize(file, 'eng', {
            logger: (m) => {
                if (m.status === 'recognizing text') {
                    statusEl.textContent = `Scanning screenshot (${Math.round((m.progress || 0) * 100)}%)...`;
                }
            }
        });

        const text = result?.data?.text || '';
        if (rawPre && rawWrap) {
            rawPre.textContent = text.trim();
            rawWrap.style.display = 'block';
        }

        const parsed = parseGcashReceiptText(text);
        let filledCount = 0;

        if (parsed.refNumber) {
            document.getElementById('gcash_ref_input').value = parsed.refNumber;
            filledCount++;
        }
        if (parsed.senderName) {
            document.getElementById('gcash_sender_name_input').value = parsed.senderName;
            filledCount++;
        }
        if (parsed.senderNumber) {
            document.getElementById('gcash_sender_number_input').value = parsed.senderNumber;
            filledCount++;
        }
        if (parsed.amount) {
            document.getElementById('gcash_amount_input').value = parsed.amount;
            filledCount++;
        }
        if (parsed.paidAt) {
            document.getElementById('gcash_paid_at_input').value = parsed.paidAt;
            filledCount++;
        }

        if (filledCount > 0) {
            statusEl.textContent = `Auto-detected ${filledCount} field(s) — please verify before completing payment.`;
            statusEl.style.color = '#0F766E';
        } else {
            statusEl.textContent = 'Could not confidently detect fields — please verify or enter manually.';
            statusEl.style.color = '#B45309';
        }
    } catch (err) {
        statusEl.textContent = 'OCR scan failed — please enter GCash details manually.';
        statusEl.style.color = '#B91C1C';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    togglePaymentMethod();
    updateCartTotal();
    initPosCheckoutModals();
});

function openPosModal(modalId, focusSelector) {
    const modal = document.getElementById(modalId);
    if (!modal) return;
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    requestAnimationFrame(() => {
        modal.classList.add('is-open');
        if (focusSelector) {
            modal.querySelector(focusSelector)?.focus();
        }
    });
}

function closePosModal(modalId, onClosed) {
    const modal = document.getElementById(modalId);
    if (!modal || modal.hidden) return;
    modal.classList.remove('is-open');
    document.body.style.overflow = '';
    window.setTimeout(() => {
        if (!modal.classList.contains('is-open')) {
            modal.hidden = true;
            if (typeof onClosed === 'function') onClosed();
        }
    }, 220);
}

function escapePosHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function initPosCheckoutModals() {
    const form = document.getElementById('pos_checkout_form');
    const validationModal = document.getElementById('pos_validation_modal');
    const validationCount = document.getElementById('pos_validation_count');
    const validationList = document.getElementById('pos_validation_list');
    const validationFocusBtn = document.getElementById('pos_validation_focus_btn');
    const confirmModal = document.getElementById('pos_confirm_modal');
    const confirmSummary = document.getElementById('pos_confirm_summary');
    const confirmSubmitBtn = document.getElementById('pos_confirm_submit_btn');

    if (!form || !validationModal || !confirmModal) return;

    let firstMissingField = null;

    const clearAllMissingHighlights = () => {
        form.querySelectorAll('.is-ehr-missing').forEach((el) => el.classList.remove('is-ehr-missing'));
    };

    const collectMissingFields = () => {
        clearAllMissingHighlights();
        const missing = [];
        const flagMissing = (el, label) => {
            if (el) el.classList.add('is-ehr-missing');
            missing.push({ el, label });
        };

        const patientSelect = form.querySelector('select[name="patient_id"]');
        if (!patientSelect || !patientSelect.value) {
            flagMissing(patientSelect, 'Select Patient');
        }

        const customLensToggle = document.getElementById('custom_lens_toggle');
        if (customLensToggle?.checked) {
            const lensDesc = document.getElementById('custom_lens_description');
            const lensPrice = document.getElementById('custom_lens_price');
            if (!lensDesc || !lensDesc.value.trim()) {
                flagMissing(lensDesc, 'Lens Specs & Quote Notes');
            }
            const parsedLensPrice = parseFloat(lensPrice?.value || '');
            if (!lensPrice || lensPrice.value.trim() === '' || Number.isNaN(parsedLensPrice) || parsedLensPrice < 6000) {
                flagMissing(lensPrice, 'Quoted Lens Price (min ₱6,000)');
            }
        }

        const sendToLabCheck = document.getElementById('send_to_lab_check');
        if (sendToLabCheck?.checked) {
            const supplierEmail = document.getElementById('supplier_email_input');
            const labVendor = document.getElementById('lab_vendor_input');
            const emailVal = supplierEmail?.value.trim() || '';
            const emailValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal);
            if (!emailVal || !emailValid) {
                flagMissing(supplierEmail, 'Supplier Email');
            }
            if (!labVendor || !labVendor.value.trim()) {
                flagMissing(labVendor, 'Lab / Supplier Facility Name');
            }
        }

        const paymentMethod = document.getElementById('payment_method_select')?.value || 'cash';
        const dueNow = getCurrentTotal();

        if (paymentMethod === 'cash') {
            const cashInput = document.getElementById('cash_tendered_input');
            const rawCash = cashInput?.value.trim() || '';
            const cashVal = parseFloat(rawCash);
            if (rawCash === '' || Number.isNaN(cashVal)) {
                flagMissing(cashInput, 'Cash Tendered (₱)');
            } else if (cashVal < dueNow) {
                flagMissing(cashInput, `Cash Tendered (min ₱${dueNow.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })})`);
            }
        } else if (paymentMethod === 'gcash') {
            const gcashRef = document.getElementById('gcash_ref_input');
            if (!gcashRef || !gcashRef.value.trim()) {
                flagMissing(gcashRef, 'GCash Reference Number');
            }
        }

        return { missing, firstField: missing[0]?.el || null };
    };

    const clearMissingState = (event) => {
        if (event.target.classList?.contains('is-ehr-missing') && (event.target.value ?? '').trim() !== '') {
            event.target.classList.remove('is-ehr-missing');
        }
    };
    form.addEventListener('input', clearMissingState);
    form.addEventListener('change', clearMissingState);

    const buildConfirmSummaryHtml = () => {
        const fmt = (n) => '₱' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        const patientSelect = form.querySelector('select[name="patient_id"]');
        const patientText = patientSelect?.selectedOptions?.[0]?.textContent?.trim() || 'Not selected';

        const rxRadio = form.querySelector('input[name="prescription_id"]:checked');
        const rxLabel = rxRadio ? rxRadio.closest('div')?.querySelector('label')?.textContent?.trim() : 'None linked';

        const consultationFee = parseFloat(document.getElementById('consultation_fee_amount')?.value || '0') || 0;

        const checkedServices = Array.from(document.querySelectorAll('.pos-service-check:checked')).map((cb) => {
            return cb.closest('label')?.querySelector('strong')?.textContent?.trim() || 'Clinical Service';
        });

        const selectedFrames = Array.from(document.querySelectorAll('.pos-frame-select'))
            .map((sel) => {
                const opt = sel.selectedOptions?.[0];
                return opt && opt.value ? opt.textContent.trim() : null;
            })
            .filter(Boolean);

        const customLensEnabled = Boolean(document.getElementById('custom_lens_toggle')?.checked);
        const lensDesc = document.getElementById('custom_lens_description')?.value.trim() || '';
        const lensPrice = parseFloat(document.getElementById('custom_lens_price')?.value || '0') || 0;

        const sendToLab = Boolean(document.getElementById('send_to_lab_check')?.checked);
        const labVendor = document.getElementById('lab_vendor_input')?.value.trim() || '';
        const supplierEmail = document.getElementById('supplier_email_input')?.value.trim() || '';
        const labNotes = form.querySelector('textarea[name="lab_notes"]')?.value.trim() || '';

        const orderTotal = getOrderTotal();
        const dueNow = getCurrentTotal();
        const pickupBalance = Math.max(0, Math.round((orderTotal - dueNow) * 100) / 100);
        const isDownPayment = Boolean(document.getElementById('plan_down_payment')?.checked && hasGlassesItems());
        const paymentPlanText = isDownPayment ? '50% Down-Payment (Half Now, Half on Pickup)' : 'Full Payment (100% Settled Today)';

        const paymentMethod = document.getElementById('payment_method_select')?.value || 'cash';
        let paymentDetailRows = '';
        if (paymentMethod === 'cash') {
            const cashVal = parseFloat(document.getElementById('cash_tendered_input')?.value || '0') || 0;
            const changeVal = Math.max(0, Math.round((cashVal - dueNow) * 100) / 100);
            paymentDetailRows = `
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Mode of Payment</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">Cash</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Cash Tendered</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${fmt(cashVal)}</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Change Due</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${fmt(changeVal)}</td></tr>
            `;
        } else {
            const ref = document.getElementById('gcash_ref_input')?.value.trim() || '—';
            const sender = document.getElementById('gcash_sender_name_input')?.value.trim() || '—';
            const senderNo = document.getElementById('gcash_sender_number_input')?.value.trim() || '—';
            const sentAmt = document.getElementById('gcash_amount_input')?.value.trim();
            paymentDetailRows = `
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Mode of Payment</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">GCash</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">GCash Reference No.</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${escapePosHtml(ref)}</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Sender</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${escapePosHtml(sender)} (${escapePosHtml(senderNo)})</td></tr>
                ${sentAmt ? `<tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">GCash Amount Entered</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${fmt(sentAmt)}</td></tr>` : ''}
            `;
        }

        return `
            <table style="width:100%;border-collapse:collapse;font-size:12.5px;border-radius:8px;overflow:hidden;">
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;width:36%;">Patient</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${escapePosHtml(patientText)}</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Prescription</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${escapePosHtml(rxLabel)}</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Doctor / Consultation Fee</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${fmt(consultationFee)} (Required)</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Clinic Services Performed</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${checkedServices.length ? checkedServices.map(escapePosHtml).join(', ') : 'None selected'}</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Eyewear Frame(s)</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${selectedFrames.length ? selectedFrames.map(escapePosHtml).join('<br>') : 'None selected'}</td></tr>
                ${customLensEnabled ? `<tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Specialty Lens</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${escapePosHtml(lensDesc)} — <strong>${fmt(lensPrice)}</strong></td></tr>` : ''}
                ${sendToLab ? `<tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Supplier Dispatch</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;"><strong>${escapePosHtml(labVendor)}</strong> (${escapePosHtml(supplierEmail)})${labNotes ? `<br><em>Notes: ${escapePosHtml(labNotes)}</em>` : ''}</td></tr>` : ''}
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Payment Schedule</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${escapePosHtml(paymentPlanText)}</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Order Total</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;"><strong>${fmt(orderTotal)}</strong></td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Amount Due Now</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;color:#0F766E;font-weight:700;">${fmt(dueNow)}</td></tr>
                ${pickupBalance > 0 ? `<tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Remaining Balance on Pickup</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;color:#B45309;font-weight:700;">${fmt(pickupBalance)}</td></tr>` : ''}
                ${paymentDetailRows}
            </table>
        `;
    };

    form.addEventListener('submit', (event) => {
        if (form.dataset.posConfirmed === '1') {
            return;
        }

        event.preventDefault();

        const { missing, firstField } = collectMissingFields();
        firstMissingField = firstField;

        if (missing.length > 0) {
            if (validationCount) {
                validationCount.textContent = `${missing.length} unfilled ${missing.length === 1 ? 'box' : 'boxes'} remaining:`;
            }
            if (validationList) {
                validationList.innerHTML = '';
                missing.forEach(({ label }) => {
                    const li = document.createElement('li');
                    li.textContent = label;
                    validationList.appendChild(li);
                });
            }
            openPosModal('pos_validation_modal', '#pos_validation_focus_btn');
            return;
        }

        confirmSummary.innerHTML = buildConfirmSummaryHtml();
        openPosModal('pos_confirm_modal', '#pos_confirm_submit_btn');
    });

    validationFocusBtn?.addEventListener('click', () => {
        closePosModal('pos_validation_modal', () => {
            if (firstMissingField) {
                firstMissingField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                firstMissingField.focus({ preventScroll: true });
            }
        });
    });

    confirmSubmitBtn?.addEventListener('click', () => {
        form.dataset.posConfirmed = '1';
        closePosModal('pos_confirm_modal', () => {
            form.submit();
        });
    });

    [validationModal, confirmModal].forEach((modal) => {
        modal.addEventListener('click', (event) => {
            if (event.target === modal) closePosModal(modal.id);
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            if (!validationModal.hidden) closePosModal('pos_validation_modal');
            if (!confirmModal.hidden) closePosModal('pos_confirm_modal');
        }
    });
}
</script>
@endpush

@push('modals')
<div class="modal-backdrop req-modal-backdrop" id="pos_validation_modal" hidden>
    <section class="modal req-modal ehr-incomplete-modal" role="dialog" aria-modal="true" aria-labelledby="pos_validation_title" aria-describedby="pos_validation_desc">
        <button class="modal-close" type="button" onclick="closePosModal('pos_validation_modal')" aria-label="Close alert">&times;</button>
        <div class="ehr-modal-kicker">
            <i class="bx bx-error-circle"></i> Incomplete Payment &amp; Billing Form
        </div>
        <h2 id="pos_validation_title">Please fill all boxes</h2>
        <p id="pos_validation_desc" class="req-modal-sub">
            You need to fill these boxes before completing payment and generating the invoice.
        </p>

        <div class="ehr-missing-box">
            <strong id="pos_validation_count">Unfilled boxes remaining:</strong>
            <ul id="pos_validation_list" class="ehr-missing-list"></ul>
        </div>

        <div class="req-modal-actions">
            <button type="button" class="button button-teal arrivals-btn-solid" id="pos_validation_focus_btn">
                <i class="bx bx-edit-alt"></i> Fill Missing Boxes
            </button>
        </div>
    </section>
</div>

<div class="modal-backdrop req-modal-backdrop" id="pos_confirm_modal" hidden>
    <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="pos_confirm_title" aria-describedby="pos_confirm_desc" style="max-width: 600px; max-height: 90vh; overflow-y: auto;">
        <button class="modal-close" type="button" onclick="closePosModal('pos_confirm_modal')" aria-label="Close confirmation dialog">&times;</button>
        <div class="ehr-modal-kicker" style="background: #dcfce7; color: #166534;">
            <i class="bx bx-check-shield"></i> Ready to Generate Invoice
        </div>
        <h2 id="pos_confirm_title">Confirm all details</h2>
        <p id="pos_confirm_desc" class="req-modal-sub">
            All required boxes are filled. Please review the details listed below — are you sure you want to confirm payment and generate this invoice?
        </p>

        <div class="ehr-missing-box" id="pos_confirm_summary" style="max-height: 320px; overflow-y: auto;"></div>

        <div class="req-modal-actions">
            <button type="button" class="button button-quiet" onclick="closePosModal('pos_confirm_modal')">Review Details</button>
            <button type="button" class="button button-teal arrivals-btn-solid" id="pos_confirm_submit_btn">
                <i class="bx bx-check-circle"></i> Confirm &amp; Generate Invoice
            </button>
        </div>
    </section>
</div>
@endpush
