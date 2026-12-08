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

<div style="display: flex; flex-direction: column; gap: 24px;">
    <!-- 1. Dispensing & Services POS Counter -->
    <style>
        .pos-workspace {
            display: grid;
            grid-template-columns: minmax(0, 1.45fr) minmax(340px, 1fr);
            gap: 24px;
            align-items: start;
        }
        .pos-col-left {
            display: flex;
            flex-direction: column;
            gap: 18px;
            min-width: 0;
        }
        .pos-col-right {
            position: sticky;
            top: 20px;
            background: #F8FAFF;
            border: 1px solid #D7E1FF;
            border-radius: 14px;
            padding: 18px;
            display: flex;
            flex-direction: column;
            gap: 14px;
            min-width: 0;
        }
        .pos-card {
            background: #FFFFFF;
            border: 1px solid #E3E8F4;
            border-radius: 12px;
            padding: 16px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .pos-step-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding-bottom: 8px;
            border-bottom: 1px solid #EEF2FB;
        }
        .pos-step-title {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: #031273;
        }
        .pos-step-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 999px;
            background: #EEF3FF;
            color: #031273;
            font-size: 11px;
            font-weight: 700;
        }
        .pos-input {
            width: 100%;
            box-sizing: border-box;
            padding: 9px 11px;
            border: 1px solid #CFD8ED;
            border-radius: 9px;
            background: #fff;
            font-size: 13px;
            color: var(--ink, #031273);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .pos-input:focus {
            outline: none;
            border-color: #4169e1;
            box-shadow: 0 0 0 3px rgba(65, 105, 225, 0.14);
        }
        .pos-services-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(195px, 1fr));
            gap: 8px;
            grid-auto-rows: 1fr;
            max-height: 240px;
            overflow-y: auto;
            padding: 2px;
        }
        .pos-service-chip {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            padding: 10px 11px;
            background: #FAFBFD;
            border: 1px solid #E2E8F5;
            border-radius: 9px;
            cursor: pointer;
            font-size: 12.5px;
            height: 100%;
            box-sizing: border-box;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .pos-service-chip:hover {
            border-color: #93B0F5;
            background: #F4F7FF;
        }
        .pos-service-chip:has(input:checked) {
            border-color: #031273;
            background: #EEF3FF;
            box-shadow: 0 0 0 1px rgba(3, 18, 115, 0.12);
        }
        .pos-plan-card {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            padding: 10px 12px;
            border: 1px solid #CFD8ED;
            border-radius: 10px;
            background: #fff;
            cursor: pointer;
            font-size: 12.5px;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .pos-plan-card:has(input:checked) {
            border-color: #031273;
            background: #EEF3FF;
            box-shadow: 0 0 0 1px rgba(3, 18, 115, 0.14);
        }
        .pos-summary-box {
            background: #fff;
            border: 1px solid #DCE5F5;
            border-radius: 10px;
            padding: 12px 14px;
            display: flex;
            flex-direction: column;
            gap: 7px;
            font-size: 12.5px;
        }
        .pos-summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: #465884;
        }
        .pos-summary-divider {
            border-top: 1px dashed #D7E1FF;
            margin: 4px 0;
        }
        @media (max-width: 1020px) {
            .pos-workspace {
                grid-template-columns: 1fr;
            }
            .pos-col-right {
                position: static;
            }
        }
    </style>

    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>Services &amp; Frames POS</h2>
                <p>Record clinical consultation services, select clinic frames, quote specialty supplier lenses, and generate Cash or GCash invoices.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.dispensing.checkout') }}" enctype="multipart/form-data" data-admin-form id="pos_checkout_form" novalidate>
            @csrf
            @php
                $posConsultationFee = (float) ($consultationFee ?? \App\Models\ClinicSetting::DEFAULT_CONSULTATION_FEE);
            @endphp

            <div class="pos-workspace">
                <!-- LEFT COLUMN: PATIENT, SERVICES, FRAME & SUPPLIER DISPATCH -->
                <div class="pos-col-left">
                    <!-- Step 1: Patient & Consultation -->
                    <div class="pos-card">
                        <div class="pos-step-head">
                            <span class="pos-step-title"><span class="pos-step-num">1</span> Patient &amp; Consultation</span>
                        </div>

                        <label style="display: flex; flex-direction: column; gap: 5px; font-weight: 600; font-size: 13px;">
                            <span class="required">Select Patient</span>
                            <select name="patient_id" required class="pos-input" style="font-size: 13.5px;" onchange="window.location.href='{{ route('admin.dispensing') }}?patient_id=' + this.value">
                                <option value="">-- Choose Patient --</option>
                                @foreach($patients as $pat)
                                    <option value="{{ $pat->id }}" @selected(($selectedPatient && $selectedPatient->id == $pat->id) || old('patient_id') == $pat->id)>
                                        {{ $pat->name }} ({{ $pat->phone ?: $pat->email }})
                                    </option>
                                @endforeach
                            </select>
                        </label>

                        @if(!empty($selectedConsultation))
                            <div style="background: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 9px; padding: 10px 13px; font-size: 12.5px; color: #1E3A8A; display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap;">
                                <div>
                                    <strong><i class="bx bx-clipboard"></i> Loaded from Consultation {{ $selectedConsultation->record_number }}</strong>
                                    @if(filled($selectedConsultation->reason_for_visit))
                                        <span style="color: #334155;"> · {{ $selectedConsultation->reason_for_visit }}</span>
                                    @endif
                                    @if(filled($selectedConsultation->remarks))
                                        <div style="margin-top: 3px; color: #334155;"><em>Remarks: {{ $selectedConsultation->remarks }}</em></div>
                                    @endif
                                </div>
                                <a href="{{ route('admin.consultations.show', $selectedConsultation) }}" style="font-size: 11.5px; font-weight: 600; color: #1E40AF; text-decoration: underline; white-space: nowrap;">View Consultation</a>
                            </div>
                        @endif

                        @if($selectedPatient)
                            @php
                                $groupsToRender = $prescriptionGroups ?? $activePrescriptions->map(fn ($rx) => [
                                    'primary_id' => $rx->id,
                                    'issued_at' => $rx->issued_at,
                                    'rx_type' => $rx->rx_type,
                                    'is_current_consultation' => false,
                                    'items' => collect([$rx]),
                                ]);
                            @endphp
                            <div style="background: rgba(240, 186, 127, 0.16); border: 1px solid var(--moa-gold); border-radius: 9px; padding: 11px 13px; font-size: 12.5px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                    <strong style="color: var(--moa-bronze);">Active Prescriptions on File:</strong>
                                    <span style="font-size: 11px; color: var(--moa-slate);">{{ $groupsToRender->count() }} Rx set(s) found</span>
                                </div>
                                @forelse($groupsToRender as $rxGroup)
                                    <div style="padding: 6px 0; border-top: 1px dashed rgba(159, 101, 44, 0.2); display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
                                        <div style="display: flex; align-items: flex-start; gap: 6px;">
                                            <input type="radio" name="prescription_id" value="{{ $rxGroup['primary_id'] }}" id="rx_{{ $rxGroup['primary_id'] }}" data-rx-specs="{{ $rxGroup['specs_summary'] ?? '' }}" onchange="syncCustomLensFromSelectedRx()" @checked($loop->first) style="margin-top: 3px;">
                                            <label for="rx_{{ $rxGroup['primary_id'] }}" style="cursor: pointer;">
                                                <div style="font-weight: 700; color: var(--ink); margin-bottom: 2px;">
                                                    {{ ucfirst($rxGroup['rx_type'] ?? 'spectacle') }} Rx
                                                    @if(!empty($rxGroup['is_current_consultation']))
                                                        <span style="font-size: 10px; background: #DCFCE7; color: #166534; padding: 1px 7px; border-radius: 999px; margin-left: 4px;">Latest Consultation</span>
                                                    @endif
                                                </div>
                                                @foreach($rxGroup['items'] as $rxItem)
                                                    <div style="line-height: 1.45;">
                                                        <strong>{{ $rxItem->eye }}:</strong>
                                                        SPH {{ $rxItem->sphere ?? '0.00' }} · CYL {{ $rxItem->cylinder ?? '0.00' }} · AXIS {{ $rxItem->axis ?? '0' }} · PD {{ $rxItem->pd ?? '—' }} mm
                                                        @if($rxItem->add !== null) · ADD {{ $rxItem->add }} @endif
                                                    </div>
                                                @endforeach
                                            </label>
                                        </div>
                                        <small style="color: var(--moa-slate); white-space: nowrap;">Issued {{ $rxGroup['issued_at']?->format('M d, Y') }}</small>
                                    </div>
                                @empty
                                    <div style="color: var(--moa-slate);">No prescription on file. General consultation or eyewear order will apply.</div>
                                @endforelse
                            </div>
                        @endif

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
                            <strong style="font: 700 17px/1 'Alegreya SC', serif; color: var(--moa-bronze); white-space: nowrap;">
                                ₱{{ number_format($posConsultationFee, 2) }}
                            </strong>
                        </div>
                    </div>

                    <!-- Step 2: Clinical Services, Eyewear Frame & Specialty Lens -->
                    <div class="pos-card">
                        <div class="pos-step-head">
                            <span class="pos-step-title"><span class="pos-step-num">2</span> Services, Frame &amp; Specialty Lens</span>
                        </div>

                        <!-- Clinic Services Performed -->
                        <div>
                            <div style="font-weight: 600; font-size: 12.5px; margin-bottom: 6px; color: var(--ink);">
                                Clinic Services Performed <small style="font-weight: 400; color: var(--moa-slate);">(optional; select one at a time, no separate fee)</small>
                            </div>
                            <div class="pos-services-grid">
                                @php
                                    $selectedServiceIds = array_slice(array_values(array_map('intval', (array) old('service_ids', $preselectedServiceIds ?? []))), 0, 1);
                                @endphp
                                @forelse($services as $svc)
                                    <label class="pos-service-chip">
                                        <input type="checkbox" name="service_ids[]" value="{{ $svc->id }}" data-service-price="{{ $svc->fee }}" class="pos-service-check" onchange="onServiceCheckChange(this)" @checked(in_array((int) $svc->id, $selectedServiceIds, true)) style="margin-top: 2px; flex-shrink: 0;">
                                        <span style="flex: 1; min-width: 0;">
                                            <strong style="display: block; line-height: 1.3; color: var(--ink);">{{ $svc->name }}</strong>
                                            <small style="color: var(--moa-slate); font-size: 11px;">{{ ucfirst($svc->category) }}</small>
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

                        <!-- Eyewear Frame from Inventory -->
                        <div style="padding-top: 6px; border-top: 1px solid #EEF2FB;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; gap: 8px; flex-wrap: wrap;">
                                <span style="font-weight: 600; font-size: 12.5px; color: var(--ink);">
                                    <span class="required">Eyewear Frame from Inventory</span> <small style="font-weight: 400; color: var(--moa-slate);">(starts at ₱2,000+ · sent to supplier for lens fitting)</small>
                                </span>
                                <button type="button" class="button button-quiet" onclick="addFrameRow()" style="font-size: 11px; padding: 5px 10px;">
                                    <i class="bx bx-plus"></i> Add Another Frame
                                </button>
                            </div>
                            <div id="frame_rows_container" style="display: flex; flex-direction: column; gap: 8px;">
                                <div class="pos-frame-row" style="display: flex; gap: 8px; align-items: center;">
                                    <select name="frame_ids[]" required class="pos-frame-select pos-input" onchange="onFrameOrLensChange()">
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

                        <!-- Specialty Lens Order (Starts at ₱6,000+) -->
                        @php
                            $customLensChecked = old('_token') ? (bool) old('custom_lens_enabled') : true;
                            $sendToLabChecked = old('_token') ? (bool) old('send_to_lab') : true;
                        @endphp
                        <div style="background: #FAF8F5; border: 1px solid #E5DFD7; border-radius: 10px; padding: 12px 14px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 13px; cursor: pointer; color: var(--ink);">
                                    <input type="checkbox" name="custom_lens_enabled" value="1" id="custom_lens_toggle" required @checked($customLensChecked) onchange="toggleCustomLens(); onFrameOrLensChange();">
                                    <span class="required">Order Specialty Prescription Lens from Supplier</span>
                                </label>
                                <span style="font-size: 11px; background: #EFE8E1; color: #7A5530; padding: 2px 9px; border-radius: 999px; font-weight: 700;">
                                    Starts at ₱6,000.00+
                                </span>
                            </div>
                            <p style="font-size: 11.5px; color: var(--moa-slate); margin: 5px 0 0;">
                                Auto-fills from the patient's consultation remarks &amp; OD/OS prescription (you can add lens index/coating details and set the quoted price starting at ₱6,000.00).
                            </p>
                            <div id="custom_lens_fields" style="display: {{ $customLensChecked ? 'grid' : 'none' }}; grid-template-columns: 2fr 1fr; gap: 10px; margin-top: 10px;">
                                <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                                    <span class="required">Lens Specs &amp; Quote Notes</span>
                                    <input type="text" name="custom_lens_description" id="custom_lens_description" required value="{{ old('custom_lens_description', $prefilledLensSpecs ?? '') }}" data-auto-specs="{{ $prefilledLensSpecs ?? '' }}" placeholder="e.g. 1.67 High-Index Progressive Photochromic AR (OD -6.00)" class="pos-input">
                                </label>
                                <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                                    <span class="required">Quoted Lens Price</span>
                                    <input type="number" step="0.01" min="6000" name="custom_lens_price" id="custom_lens_price" required value="{{ old('custom_lens_price', '6000') }}" oninput="updateCartTotal()" class="pos-input">
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Supplier & Frame-Fitting Dispatch -->
                    <div class="pos-card" style="background: #F6FAFF; border-color: #C7D8F4;">
                        <div class="pos-step-head" style="border-bottom-color: #DCE7FA;">
                            <span class="pos-step-title"><span class="pos-step-num" style="background: #DBEAFE; color: #1E40AF;">3</span> Supplier &amp; Frame-Fitting Dispatch</span>
                            <span style="font-size: 11px; color: #1E40AF; font-weight: 600;"><i class="bx bx-mail-send"></i> Direct Email Request</span>
                        </div>

                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: #031273; font-size: 13px; cursor: pointer;">
                            <input type="checkbox" name="send_to_lab" value="1" id="send_to_lab_check" required @checked($sendToLabChecked)>
                            <span class="required">Dispatch Frame &amp; Lens Request to Supplier (Email Order Directly)</span>
                        </label>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 10px;">
                            <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                                <span>Registered Supplier <small style="font-weight: 400; color: var(--moa-slate);">(optional)</small></span>
                                <select name="supplier_id" id="supplier_select" onchange="syncSupplierDetails()" class="pos-input">
                                    <option value="" data-email="" data-name="">-- Select Supplier / Custom Lab --</option>
                                    @foreach(($suppliers ?? collect()) as $sup)
                                        <option value="{{ $sup->id }}" data-email="{{ $sup->email }}" data-name="{{ $sup->name }}" @selected(old('supplier_id') == $sup->id)>
                                            {{ $sup->name }}{{ $sup->email ? ' (' . $sup->email . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                                <span class="required">Supplier Email</span>
                                <input type="email" name="supplier_email" id="supplier_email_input" required value="{{ old('supplier_email') }}" placeholder="supplier@optical-lab.com" class="pos-input">
                            </label>
                            <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                                <span class="required">Lab / Supplier Facility Name</span>
                                <input type="text" name="lab_vendor" id="lab_vendor_input" required value="{{ old('lab_vendor', 'External Lens Supplier') }}" class="pos-input">
                            </label>
                        </div>

                        <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                            <span class="required">Fabrication &amp; Frame-Fitting Notes</span>
                            <textarea name="lab_notes" id="lab_notes_input" rows="1" required data-auto-grow class="pos-input auto-grow-textarea" placeholder="e.g. Clinic frame SKU sent with patient Rx; high-index anti-reflective coating">{{ old('lab_notes') }}</textarea>
                        </label>
                    </div>
                </div>

                <!-- RIGHT COLUMN: PAYMENT SCHEDULE, LIVE SUMMARY & CHECKOUT -->
                <aside class="pos-col-right" aria-label="Payment and checkout summary">
                    <div class="pos-step-head">
                        <span class="pos-step-title"><span class="pos-step-num">4</span> Payment &amp; Summary</span>
                    </div>

                    <!-- Payment Schedule -->
                    <div>
                        <div style="font-size: 11.5px; font-weight: 700; color: var(--moa-bronze); text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px;">Payment Schedule</div>
                        <div style="display: flex; flex-direction: column; gap: 8px;">
                            <label class="pos-plan-card">
                                <input type="radio" name="payment_plan" value="down_payment" id="plan_down_payment" onchange="updateCartTotal()" @checked(old('payment_plan', 'down_payment') === 'down_payment') style="margin-top: 2px;">
                                <span>
                                    <strong style="display: block; color: var(--ink);">50% Down-Payment (Half Now)</strong>
                                    <small style="color: var(--moa-slate);">Pay 50% of total now; pay remaining 50% when picking up glasses.</small>
                                </span>
                            </label>
                            <label class="pos-plan-card">
                                <input type="radio" name="payment_plan" value="full" id="plan_full" onchange="updateCartTotal()" @checked(old('payment_plan') === 'full') style="margin-top: 2px;">
                                <span>
                                    <strong style="display: block; color: var(--ink);">Full Payment (100% Today)</strong>
                                    <small style="color: var(--moa-slate);">Settle entire balance upfront (used automatically for consultation-only).</small>
                                </span>
                            </label>
                        </div>
                    </div>

                    <!-- Live Breakdown Box -->
                    <div class="pos-summary-box">
                        <div class="pos-summary-row">
                            <span>Doctor / Consultation Fee</span>
                            <strong>₱{{ number_format($posConsultationFee, 2) }}</strong>
                        </div>
                        <div class="pos-summary-row">
                            <span>Eyewear Frame(s)</span>
                            <strong id="summary_frames_display">₱0.00</strong>
                        </div>
                        <div class="pos-summary-row">
                            <span>Specialty Lens</span>
                            <strong id="summary_lens_display">₱0.00</strong>
                        </div>
                        <div class="pos-summary-divider"></div>
                        <div class="pos-summary-row">
                            <span>Order Total</span>
                            <strong id="order_total_display" style="color: var(--ink);">₱{{ number_format($posConsultationFee, 2) }}</strong>
                        </div>
                        <div class="pos-summary-row" id="pickup_balance_wrap" style="display: none; color: #B45309;">
                            <span>Remaining Balance on Pickup</span>
                            <strong id="pickup_balance_display">₱0.00</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: baseline; padding-top: 6px; border-top: 1px solid #E2E8F5;">
                            <span style="font-size: 12.5px; font-weight: 700; color: #164e63;">Amount Due Now</span>
                            <div style="font: 700 26px/1 'Alegreya SC', serif; color: var(--moa-bronze);" id="total_display">₱{{ number_format($posConsultationFee, 2) }}</div>
                        </div>
                    </div>

                    <!-- Mode of Payment -->
                    <label style="display: flex; flex-direction: column; gap: 5px; font-size: 12.5px; font-weight: 600;">
                        Mode of Payment
                        <select name="payment_method" id="payment_method_select" onchange="togglePaymentMethod()" class="pos-input" style="font-weight: 600;">
                            <option value="cash" @selected(old('payment_method', 'cash') === 'cash')>Cash</option>
                            <option value="gcash" @selected(old('payment_method') === 'gcash')>GCash</option>
                        </select>
                    </label>

                    <!-- CASH PAYMENT PANEL -->
                    <div id="cash_payment_panel" style="background: #fff; border: 1px solid #E3E8F4; border-radius: 10px; padding: 12px;">
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; align-items: end;">
                            <label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
                                Cash Tendered (₱)
                                <input type="number" step="0.01" min="0" name="cash_tendered" id="cash_tendered_input" value="{{ old('cash_tendered') }}" placeholder="Enter cash received" oninput="updateCashChange()" class="pos-input" style="font-size: 14px; font-weight: 600;">
                            </label>
                            <div style="background: #F8FAFF; border: 1px solid #DCE5F5; border-radius: 9px; padding: 8px 10px;">
                                <div style="font-size: 11px; color: var(--moa-slate); font-weight: 600;">Change Due</div>
                                <div id="cash_change_display" style="font: 700 18px/1.2 'Alegreya SC', serif; color: #164e63;">₱0.00</div>
                            </div>
                        </div>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-top: 8px;">
                            <button type="button" class="button button-quiet" onclick="setExactCash()" style="font-size: 11px; padding: 4px 9px;">Exact Amount</button>
                            <button type="button" class="button button-quiet" onclick="setQuickCash(500)" style="font-size: 11px; padding: 4px 9px;">₱500</button>
                            <button type="button" class="button button-quiet" onclick="setQuickCash(1000)" style="font-size: 11px; padding: 4px 9px;">₱1,000</button>
                            <button type="button" class="button button-quiet" onclick="setQuickCash(2000)" style="font-size: 11px; padding: 4px 9px;">₱2,000</button>
                            <button type="button" class="button button-quiet" onclick="setQuickCash(5000)" style="font-size: 11px; padding: 4px 9px;">₱5,000</button>
                        </div>
                    </div>

                    <!-- GCASH PAYMENT PANEL + OCR -->
                    <div id="gcash_payment_panel" style="display: none; background: #fff; border: 1px solid #BFD8F5; border-radius: 10px; padding: 12px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 4px;">
                            <strong style="color: #0057B8; font-size: 12.5px;"><i class="bx bx-mobile-alt"></i> GCash Verification &amp; OCR</strong>
                            <span id="gcash_ocr_status" style="font-size: 11px; color: #1E40AF; font-weight: 600;">Upload receipt or enter manually</span>
                        </div>

                        <div style="display: grid; grid-template-columns: auto 1fr; gap: 10px; align-items: center; margin-bottom: 10px; background: #F8FBFF; border: 1px dashed #93C5FD; border-radius: 8px; padding: 9px;">
                            <div id="gcash_preview_wrap" style="display: none;">
                                <img id="gcash_preview_img" src="" alt="GCash receipt preview" style="width: 64px; height: 86px; object-fit: cover; border-radius: 6px; border: 1px solid #CBD5E1;">
                            </div>
                            <label style="display: flex; flex-direction: column; gap: 3px; font-size: 11.5px; font-weight: 600; cursor: pointer;">
                                <span>Upload GCash Screenshot (Optional)</span>
                                <input type="file" name="gcash_receipt" id="gcash_receipt_input" accept="image/png,image/jpeg,image/webp" onchange="handleGcashScreenshot(this)" style="font-size: 11.5px;">
                            </label>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr; gap: 8px;">
                            <label style="display: flex; flex-direction: column; gap: 3px; font-size: 11.5px; font-weight: 600;">
                                <span class="required">GCash Reference Number (Numbers Only)</span>
                                <input type="text" name="gcash_reference_number" id="gcash_ref_input" inputmode="numeric" pattern="[0-9]*" oninput="this.value = this.value.replace(/\D+/g, '')" value="{{ old('gcash_reference_number') }}" placeholder="e.g. 1048116305871" class="pos-input">
                            </label>
                        </div>
                    </div>

                    <button class="button button-teal arrivals-btn-solid" type="submit" data-admin-submit style="width: 100%; padding: 13px; font-size: 14px; border-radius: 10px;">
                        <i class="bx bx-receipt"></i> Complete Payment &amp; Generate Invoice
                    </button>
                </aside>
            </div>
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
                        @if($inv->hasGcashReceipt())
                            · <button type="button" onclick="openGcashReceiptModal('{{ route('admin.billing.gcash-receipt', $inv) }}', '{{ $inv->invoice_number }}', '{{ addslashes($inv->gcash_reference_number ?? '') }}')" style="background: none; border: 0; padding: 0; font: inherit; color: #1E40AF; font-weight: 600; text-decoration: underline; cursor: pointer;">View Receipt</button>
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
    <select name="frame_ids[]" class="pos-frame-select pos-input" onchange="onFrameOrLensChange()">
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

function syncCustomLensFromSelectedRx() {
    const descInput = document.getElementById('custom_lens_description');
    const selectedRx = document.querySelector('input[name="prescription_id"]:checked');
    if (!descInput || !selectedRx) return;

    const nextSpecs = (selectedRx.dataset.rxSpecs || '').trim();
    const prevAuto = (descInput.dataset.autoSpecs || '').trim();
    const current = descInput.value.trim();

    if (nextSpecs !== '' && (current === '' || current === prevAuto)) {
        descInput.value = nextSpecs;
        descInput.dataset.autoSpecs = nextSpecs;
    }
}

function toggleCustomLens() {
    const checked = document.getElementById('custom_lens_toggle')?.checked;
    const fields = document.getElementById('custom_lens_fields');
    if (fields) fields.style.display = checked ? 'grid' : 'none';
    if (checked) {
        syncCustomLensFromSelectedRx();
    }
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

function onServiceCheckChange(changedCheckbox) {
    if (changedCheckbox && changedCheckbox.checked) {
        document.querySelectorAll('.pos-service-check').forEach((cb) => {
            if (cb !== changedCheckbox) {
                cb.checked = false;
            }
        });
    }
    updateCartTotal();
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
    const fmt = (n) => '₱' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    let framesTotal = 0;
    document.querySelectorAll('.pos-frame-select').forEach((sel) => {
        const opt = sel.options[sel.selectedIndex];
        framesTotal += parseFloat(opt?.dataset?.price || '0');
    });

    let lensTotal = 0;
    if (document.getElementById('custom_lens_toggle')?.checked) {
        const parsedLens = parseFloat(document.getElementById('custom_lens_price')?.value || '0');
        if (!Number.isNaN(parsedLens) && parsedLens >= 0) {
            lensTotal = parsedLens;
        }
    }

    const orderTotal = getOrderTotal();
    const dueNow = getCurrentTotal();
    const pickupBalance = Math.max(0, Math.round((orderTotal - dueNow) * 100) / 100);

    const framesEl = document.getElementById('summary_frames_display');
    const lensEl = document.getElementById('summary_lens_display');
    const orderEl = document.getElementById('order_total_display');
    const dueEl = document.getElementById('total_display');
    const balWrap = document.getElementById('pickup_balance_wrap');
    const balEl = document.getElementById('pickup_balance_display');

    if (framesEl) framesEl.textContent = fmt(Math.round(framesTotal * 100) / 100);
    if (lensEl) lensEl.textContent = fmt(Math.round(lensTotal * 100) / 100);
    if (orderEl) orderEl.textContent = fmt(orderTotal);
    if (dueEl) dueEl.textContent = fmt(dueNow);
    if (balWrap && balEl) {
        balWrap.style.display = pickupBalance > 0 ? 'flex' : 'none';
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
    const normalized = lines.join(' ').replace(/\s+/g, ' ').trim();

    // 1. Reference Number (digits only — stops before any date/letters like "Dec 07")
    let refNumber = '';
    const refMatch = full.match(/(?:Ref(?:erence)?\.?\s*(?:No\.?|Number|#)?|Transaction\s*(?:No\.?|ID))\s*[:.\-]?\s*(\d[\d\s\-]{5,24}\d)/i);
    if (refMatch) {
        refNumber = refMatch[1].replace(/\D+/g, '');
    } else {
        // Ignore +63/09xx mobile numbers when falling back to standalone grouped digits
        const withoutMobile = full.replace(/(?:\+?63|0)\s*9\d{2}[\s\-*•xX]{0,4}\d{3}[\s\-*•xX]{0,4}\d{3,4}/g, ' ');
        const groupedDigits = withoutMobile.match(/\b\d{4}\s+\d{3}\s+\d{6}\b|\b\d{10,16}\b/);
        if (groupedDigits) {
            refNumber = groupedDigits[0].replace(/\D+/g, '');
        }
    }

    // 2. Amount Sent
    let amount = '';
    const totalAmt = full.match(/(?:Total\s*Amount\s*Sent|Amount\s*(?:Sent|Paid))\s*[:\-]?\s*[^\d\n]{0,6}([0-9]{1,3}(?:,[0-9]{3})*(?:\.[0-9]{2})|[0-9]+(?:\.[0-9]{2}))/i);
    if (totalAmt) {
        amount = totalAmt[1].replace(/,/g, '');
    } else {
        const labelledAmt = full.match(/(?:Amount|Total)\s*[:\-]?\s*[^\d\n]{0,6}([0-9]{1,3}(?:,[0-9]{3})*(?:\.[0-9]{2})|[0-9]+(?:\.[0-9]{2}))/i);
        if (labelledAmt) {
            amount = labelledAmt[1].replace(/,/g, '');
        } else {
            const currencyAmt = full.match(/(?:PHP|PhP|₱)\s*([0-9]{1,3}(?:,[0-9]{3})*(?:\.[0-9]{2})?)/i);
            if (currencyAmt) {
                amount = currencyAmt[1].replace(/,/g, '');
            }
        }
    }

    // 3. Date & Time (handles "Dec 07, 2026 1:36 AM", spacing/comma OCR quirks, and split lines)
    let paidAt = '';
    const monthPattern = '(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)';
    const timePattern = '\\d{1,2}\\s*[:.]\\s*\\d{2}(?:\\s*[AP]\\.?M\\.?)?';
    const mdyRegex = new RegExp(`(${monthPattern}\\.?\\s+[\\dO]{1,2}\\s*[,.]?\\s*\\d{4}(?:\\s*(?:,|at|\\||·)?\\s*${timePattern})?)`, 'i');
    const dmyRegex = new RegExp(`([\\dO]{1,2}\\s+${monthPattern}\\.?\\s*,?\\s*\\d{4}(?:\\s*(?:,|at|\\||·)?\\s*${timePattern})?)`, 'i');
    const numericRegex = new RegExp(`(\\d{1,2}\\/\\d{1,2}\\/\\d{2,4}(?:\\s*(?:,|at|\\||·)?\\s*${timePattern})?|\\d{4}-\\d{2}-\\d{2}(?:[T\\s]+${timePattern})?)`, 'i');

    const matchedDate = normalized.match(mdyRegex) || normalized.match(dmyRegex) || normalized.match(numericRegex);
    if (matchedDate) {
        paidAt = matchedDate[1]
            .replace(/([A-Za-z]+\s+)O(\d)/g, '$10$2')
            .replace(/\s+,/g, ',')
            .replace(/\s*\.\s*(?=\d{2}\s*[AP]\.?M\.?)/gi, ':')
            .replace(/\s*:\s*/g, ':')
            .replace(/\s+/g, ' ')
            .trim();

        if (!/\d{1,2}:\d{2}/.test(paidAt)) {
            const nearbyTime = normalized.match(/\b(\d{1,2}\s*[:.]\s*\d{2}\s*[AP]\.?M\.?)\b/i);
            if (nearbyTime) {
                const cleanTime = nearbyTime[1]
                    .replace(/\s*\.\s*/g, ':')
                    .replace(/\s*:\s*/g, ':')
                    .replace(/\s+/g, ' ')
                    .trim();
                paidAt = `${paidAt} ${cleanTime}`;
            }
        }
    }

    return { refNumber, amount, paidAt };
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

        if (parsed.refNumber) {
            document.getElementById('gcash_ref_input').value = parsed.refNumber.replace(/\D+/g, '');
            statusEl.textContent = 'Auto-detected GCash Reference Number — please verify before completing payment.';
            statusEl.style.color = '#0F766E';
        } else {
            statusEl.textContent = 'Could not detect GCash Reference Number — please enter manually.';
            statusEl.style.color = '#B45309';
        }
    } catch (err) {
        statusEl.textContent = 'OCR scan failed — please enter GCash details manually.';
        statusEl.style.color = '#B91C1C';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const checkedServices = Array.from(document.querySelectorAll('.pos-service-check:checked'));
    if (checkedServices.length > 1) {
        checkedServices.slice(1).forEach((cb) => {
            cb.checked = false;
        });
    }
    toggleCustomLens();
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

        const frameSelects = Array.from(form.querySelectorAll('.pos-frame-select'));
        if (!frameSelects.some((sel) => sel.value !== '')) {
            flagMissing(frameSelects[0], 'Eyewear Frame from Inventory');
        }

        const customLensToggle = document.getElementById('custom_lens_toggle');
        const lensDesc = document.getElementById('custom_lens_description');
        const lensPrice = document.getElementById('custom_lens_price');
        if (!customLensToggle?.checked) {
            flagMissing(customLensToggle, 'Order Specialty Prescription Lens from Supplier');
        }
        if (!lensDesc || !lensDesc.value.trim()) {
            flagMissing(lensDesc, 'Lens Specs & Quote Notes');
        }
        const parsedLensPrice = parseFloat(lensPrice?.value || '');
        if (!lensPrice || lensPrice.value.trim() === '' || Number.isNaN(parsedLensPrice) || parsedLensPrice < 6000 || parsedLensPrice > 18000) {
            flagMissing(lensPrice, 'Quoted Lens Price (min ₱6,000)');
        }

        const sendToLabCheck = document.getElementById('send_to_lab_check');
        const supplierEmail = document.getElementById('supplier_email_input');
        const labVendor = document.getElementById('lab_vendor_input');
        const labNotes = document.getElementById('lab_notes_input') || form.querySelector('textarea[name="lab_notes"]');

        if (!sendToLabCheck?.checked) {
            flagMissing(sendToLabCheck, 'Dispatch Frame & Lens Request to Supplier');
        }
        const emailVal = supplierEmail?.value.trim() || '';
        const emailValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal);
        if (!emailVal || !emailValid) {
            flagMissing(supplierEmail, 'Supplier Email (Direct Request)');
        }
        if (!labVendor || !labVendor.value.trim()) {
            flagMissing(labVendor, 'Lab / Supplier Facility Name');
        }
        if (!labNotes || !labNotes.value.trim()) {
            flagMissing(labNotes, 'Fabrication & Frame-Fitting Notes');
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
            const refVal = gcashRef?.value.trim() || '';
            if (!refVal) {
                flagMissing(gcashRef, 'GCash Reference Number');
            } else if (!/^\d+$/.test(refVal)) {
                flagMissing(gcashRef, 'GCash Reference Number (numbers only)');
            }
        }

        return { missing, firstField: missing[0]?.el || null };
    };

    const clearMissingState = (event) => {
        const target = event.target;
        if (target.classList?.contains('pos-frame-select') && target.value !== '') {
            form.querySelectorAll('.pos-frame-select.is-ehr-missing').forEach((el) => el.classList.remove('is-ehr-missing'));
            return;
        }
        if (target.type === 'checkbox') {
            if (target.checked && target.classList?.contains('is-ehr-missing')) {
                target.classList.remove('is-ehr-missing');
            }
            return;
        }
        if (target.classList?.contains('is-ehr-missing') && (target.value ?? '').trim() !== '') {
            target.classList.remove('is-ehr-missing');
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
            const receiptFile = document.getElementById('gcash_receipt_input')?.files?.[0];
            paymentDetailRows = `
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">Mode of Payment</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">GCash</td></tr>
                <tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">GCash Reference No.</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${escapePosHtml(ref)}</td></tr>
                ${receiptFile ? `<tr><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;">GCash Receipt Image</td><td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;">${escapePosHtml(receiptFile.name)} (Saved to records)</td></tr>` : ''}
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

@include('partials.gcash-receipt-modal')
