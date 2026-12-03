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

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 24px;">
    <!-- 1. Dispensing & Services POS Counter -->
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>Services &amp; Frames POS</h2>
                <p>Select clinic services and/or eyewear frames. Fixed lens catalog pricing is currently on hold.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.dispensing.checkout') }}" enctype="multipart/form-data" data-admin-form id="pos_checkout_form" style="display: flex; flex-direction: column; gap: 16px;">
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

            <!-- Clinic Services Selector (Multi-select) -->
            <div>
                <div style="font-weight: 600; font-size: 13px; margin-bottom: 6px;">
                    Clinic Services <small style="font-weight: 400; color: var(--moa-slate);">(select one or more services)</small>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 8px; max-height: 210px; overflow-y: auto; padding: 8px; border: 1px solid #E5DFD7; border-radius: 8px; background: #FAF7F2;">
                    @forelse($services as $svc)
                        <label style="display: flex; align-items: flex-start; gap: 8px; padding: 8px 10px; background: #fff; border: 1px solid #E5DFD7; border-radius: 8px; cursor: pointer; font-size: 12.5px;">
                            <input type="checkbox" name="service_ids[]" value="{{ $svc->id }}" data-service-price="{{ $svc->fee }}" class="pos-service-check" onchange="updateCartTotal()" @checked(in_array($svc->id, (array) old('service_ids', []))) style="margin-top: 3px;">
                            <span style="flex: 1;">
                                <strong style="display: block;">{{ $svc->name }}</strong>
                                <small style="color: var(--moa-slate);">{{ ucfirst($svc->category) }} · {{ $svc->duration_minutes }}m</small>
                                <div style="font-weight: 700; color: var(--moa-bronze); margin-top: 2px;">₱{{ number_format($svc->fee, 2) }}</div>
                            </span>
                        </label>
                    @empty
                        <div style="color: var(--moa-slate); font-size: 12px; padding: 6px;">No active clinic services configured in Master Scheduling.</div>
                    @endforelse
                </div>
            </div>

            <!-- Eyewear Frames Selector (Multi-row) -->
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <span style="font-weight: 600; font-size: 13px;">
                        Eyewear Frames <small style="font-weight: 400; color: var(--moa-slate);">(optional if billing services only)</small>
                    </span>
                    <button type="button" class="button button-quiet" onclick="addFrameRow()" style="font-size: 11px; padding: 4px 10px;">
                        <i class="bx bx-plus"></i> Add Another Frame
                    </button>
                </div>
                <div id="frame_rows_container" style="display: flex; flex-direction: column; gap: 8px;">
                    <div class="pos-frame-row" style="display: flex; gap: 8px; align-items: center;">
                        <select name="frame_ids[]" class="pos-frame-select" style="flex: 1; padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;" onchange="updateCartTotal()">
                            <option value="" data-price="0">-- Choose Frame from Stock --</option>
                            @foreach($frames as $fr)
                                <option value="{{ $fr->id }}" data-price="{{ $fr->retail_price }}" @disabled($fr->availableStock() <= 0)>
                                    {{ $fr->brand }} {{ $fr->model_name }} ({{ $fr->eye_size }}-{{ $fr->bridge_size }}-{{ $fr->temple_length }}) · {{ ucfirst($fr->color) }} — ₱{{ number_format($fr->retail_price, 2) }} [{{ $fr->availableStock() }} avail]
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <!-- Custom Quoted Lens (Option B — On Hold Notice + Optional Manual Quote) -->
            <div style="background: #FAF8F5; border: 1px solid #E5DFD7; border-radius: 8px; padding: 12px 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 13px; cursor: pointer;">
                        <input type="checkbox" name="custom_lens_enabled" value="1" id="custom_lens_toggle" @checked(old('custom_lens_enabled')) onchange="toggleCustomLens(); updateCartTotal();">
                        Include Custom Quoted Lens <span style="font-size: 11px; font-weight: 500; color: var(--moa-slate);">(Optional)</span>
                    </label>
                    <span style="font-size: 11px; background: #EFE8E1; color: #7A5530; padding: 2px 8px; border-radius: 999px; font-weight: 600;">
                        Fixed Lens Catalog On Hold
                    </span>
                </div>
                <p style="font-size: 11.5px; color: var(--moa-slate); margin: 4px 0 0;">
                    Fixed lens pricing is paused because lens cost varies by size, thickness/index, and grade. Use this option only when quoting a specific custom lens job.
                </p>
                <div id="custom_lens_fields" style="display: {{ old('custom_lens_enabled') ? 'grid' : 'none' }}; grid-template-columns: 2fr 1fr; gap: 10px; margin-top: 10px;">
                    <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                        Lens Specs &amp; Quote Notes
                        <input type="text" name="custom_lens_description" id="custom_lens_description" value="{{ old('custom_lens_description') }}" placeholder="e.g. 1.67 High-Index Photochromic AR (OD -4.50)" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 12.5px;">
                    </label>
                    <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                        Quoted Price (₱)
                        <input type="number" step="0.01" min="0" name="custom_lens_price" id="custom_lens_price" value="{{ old('custom_lens_price', '0') }}" oninput="updateCartTotal()" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 12.5px;">
                    </label>
                </div>
            </div>

            <!-- Lab Routing Option (when dispensing a frame) -->
            <div style="background: rgba(100, 188, 180, 0.08); border: 1px dashed var(--moa-teal); border-radius: 8px; padding: 12px 14px;">
                <label style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: #164e63; font-size: 13px; cursor: pointer;">
                    <input type="checkbox" name="send_to_lab" value="1" id="send_to_lab_check" @checked(old('send_to_lab'))>
                    Route Frame Job to Lens Status (Edging &amp; Surfacing)
                </label>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 10px;">
                    <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                        Optical Lab Facility
                        <input type="text" name="lab_vendor" value="{{ old('lab_vendor', 'In-House Optical Edging Lab') }}" style="padding: 7px; border: 1px solid #D5CBC0; border-radius: 8px;">
                    </label>
                    <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                        Fabrication Notes
                        <textarea name="lab_notes" rows="1" data-auto-grow class="auto-grow-textarea" placeholder="e.g. Drill-mount rimless, bevel groove" style="padding: 7px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">{{ old('lab_notes') }}</textarea>
                    </label>
                </div>
            </div>

            <!-- Payment Mode & Summary (Strictly Cash or GCash) -->
            <div style="border-top: 2px solid #EAE4DC; padding-top: 14px; display: flex; flex-direction: column; gap: 12px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600;">
                        Mode of Payment:
                        <select name="payment_method" id="payment_method_select" onchange="togglePaymentMethod()" style="padding: 8px 12px; border: 1px solid #D5CBC0; border-radius: 8px; font-weight: 600;">
                            <option value="cash" @selected(old('payment_method', 'cash') === 'cash')>Cash</option>
                            <option value="gcash" @selected(old('payment_method') === 'gcash')>GCash</option>
                        </select>
                    </label>
                    <div style="text-align: right;">
                        <div style="font-size: 12px; color: var(--moa-slate);">Total Due:</div>
                        <div style="font: 700 26px/1 'Alegreya SC', serif; color: var(--moa-bronze);" id="total_display">₱0.00</div>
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

    <!-- 2. Eyewear Frames Quick Stock Lookup -->
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head" style="flex-direction: column; align-items: stretch; gap: 14px;">
            <div>
                <h2>Optical frames stock</h2>
                <p>Quick stock lookup. Manage batches, suppliers, &amp; monthly sheets in the Inventory module.</p>
            </div>
            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <a href="{{ route('admin.inventory.index') }}" class="button button-quiet" style="font-size: 12px; padding: 9px 14px; gap: 6px; border-radius: 8px; white-space: nowrap; background: #FAF7F2; color: var(--ink); border: 1px solid #D5CBC0;">
                    <i class="bx bx-package"></i> Open Inventory
                </a>
                @can('manageCatalog', \App\Models\Frame::class)
                <details style="position: relative;">
                    <summary class="button button-teal" style="font-size: 12px; padding: 9px 14px; gap: 6px; border-radius: 8px; white-space: nowrap; cursor: pointer; list-style: none;"><i class="bx bx-plus"></i> New Frame SKU</summary>
                    <div style="position: absolute; left: 0; top: 100%; width: min(380px, calc(100vw - 32px)); background: #fff; border: 1px solid #E5DFD7; border-radius: 12px; padding: 18px; box-shadow: 0 8px 24px rgba(0,0,0,0.12); z-index: 20; margin-top: 6px; box-sizing: border-box;">
                        <form method="POST" action="{{ route('admin.dispensing.frames.store') }}" style="display: flex; flex-direction: column; gap: 8px;">
                            @csrf
                            <div style="font-weight: 700; font-size: 13px; margin-bottom: 4px;">Register Eyewear Frame</div>
                            <input type="text" name="sku" placeholder="SKU (e.g. MOA-AT-009)" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <input type="text" name="brand" placeholder="Brand" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                                <input type="text" name="model_name" placeholder="Model Name" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <select name="category" style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                                    <option value="spectacle">Spectacle</option>
                                    <option value="sunglasses">Sunglasses</option>
                                    <option value="reading">Reading</option>
                                </select>
                                <select name="shape" style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                                    <option value="rectangular">Rectangular</option>
                                    <option value="round">Round</option>
                                    <option value="cat-eye">Cat-Eye</option>
                                    <option value="aviator">Aviator</option>
                                    <option value="geometric">Geometric</option>
                                </select>
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <input type="text" name="material" placeholder="Material (e.g. titanium)" value="acetate" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                                <input type="text" name="color" placeholder="Color" value="Black" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px;">
                                <input type="number" name="eye_size" placeholder="Eye mm" value="52" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                                <input type="number" name="bridge_size" placeholder="Bridge mm" value="18" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                                <input type="number" name="temple_length" placeholder="Temple mm" value="140" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <input type="number" step="0.01" name="retail_price" placeholder="Retail (PHP)" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                                <input type="number" step="0.01" name="cost_price" placeholder="Cost (PHP)" style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <input type="number" name="stock_quantity" placeholder="Initial Stock" value="10" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                                <input type="number" name="reorder_threshold" placeholder="Safe Threshold" value="4" required style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                            </div>
                            <input type="text" name="supplier_name" placeholder="Supplier / Artisan Vendor" style="width: 100%; min-width: 0; box-sizing: border-box; padding: 6px; border: 1px solid #DDD; border-radius: 8px; font-size: 12px;">
                            <input type="hidden" name="gender" value="unisex">
                            <button type="submit" class="button button-teal" style="font-size: 12px; margin-top: 4px;">Save Frame SKU</button>
                        </form>
                    </div>
                </details>
                @endcan
            </div>
        </div>

        <div class="admin-record-list" style="max-height: 540px; overflow-y: auto;">
            @foreach($frames as $fr)
            <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 14px;">
                <div>
                    <div style="font-weight: 700; font-size: 14px;">{{ $fr->brand }} — {{ $fr->model_name }}</div>
                    <small style="color: var(--moa-slate);">
                        SKU: {{ $fr->sku }} · {{ $fr->eye_size }}-{{ $fr->bridge_size }}-{{ $fr->temple_length }} · {{ ucfirst($fr->material) }} · {{ ucfirst($fr->color) }}
                    </small>
                    <div style="font-weight: 600; color: var(--moa-bronze); font-size: 13px; margin-top: 2px;">
                        ₱{{ number_format($fr->retail_price, 2) }}
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span class="record-status" style="{{ $fr->isLowStock() ? 'background: rgba(224, 86, 76, 0.15); color: #C53030; font-weight: 700;' : '' }}">
                        {{ $fr->stock_quantity }} in stock
                    </span>
                    <form method="POST" action="{{ route('admin.dispensing.frames.adjust', $fr) }}" style="display: flex; gap: 4px; margin: 0;">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="adjustment" value="5">
                        <button type="submit" class="button button-quiet" title="Restock +5 units" style="font-size: 11px; padding: 4px 8px;">
                            +5
                        </button>
                    </form>
                </div>
            </div>
            @endforeach
        </div>
    </section>
</div>

<!-- 3. Recent Dispensed Invoices -->
<section class="admin-panel" style="margin-top: 24px;">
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
                <span class="record-status" style="background: rgba(100, 188, 180, 0.15); color: #164e63; font-size: 10px;">
                    {{ ucfirst($inv->payment_status) }}
                </span>
            </div>
        </div>
        @empty
        <div class="admin-empty">No invoices created yet.</div>
        @endforelse
    </div>
    {{ $recentInvoices->links() }}
</section>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>
<script>
const frameRowTemplateHtml = `
    <select name="frame_ids[]" class="pos-frame-select" style="flex: 1; padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;" onchange="updateCartTotal()">
        <option value="" data-price="0">-- Choose Frame from Stock --</option>
        @foreach($frames as $fr)
            <option value="{{ $fr->id }}" data-price="{{ $fr->retail_price }}" @disabled($fr->availableStock() <= 0)>
                {{ addslashes($fr->brand . ' ' . $fr->model_name) }} ({{ $fr->eye_size }}-{{ $fr->bridge_size }}-{{ $fr->temple_length }}) · {{ ucfirst($fr->color) }} — ₱{{ number_format($fr->retail_price, 2) }} [{{ $fr->availableStock() }} avail]
            </option>
        @endforeach
    </select>
    <button type="button" class="button button-quiet" onclick="this.parentElement.remove(); updateCartTotal();" style="padding: 8px 10px; color: #B91C1C;" title="Remove frame row">×</button>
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

function getCurrentTotal() {
    let total = 0;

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

function updateCartTotal() {
    const total = getCurrentTotal();
    document.getElementById('total_display').textContent = '₱' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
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
});
</script>
@endpush
