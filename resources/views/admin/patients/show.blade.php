@extends('admin.layout')

@section('title', $patient->name . ' · Patient Record')

@section('content')
<div class="admin-page-head" style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 18px;">
    <div style="display: flex; align-items: center; gap: 14px; min-width: 260px;">
        <div class="patient-avatar" style="width: 48px; height: 48px; font-size: 18px;">{{ strtoupper(substr($patient->name, 0, 1)) }}</div>
        <div>
            <h1 style="margin: 0 0 6px; font-size: clamp(24px, 2.5vw, 32px); line-height: 1.1;">{{ $patient->name }}</h1>
            <div style="font-size: 13px; color: var(--moa-slate); display: flex; gap: 12px; flex-wrap: wrap;">
                <span><i class="bx bx-phone"></i> {{ $patient->phone ?: 'No contact number' }}</span>
                <span><i class="bx bx-envelope"></i> {{ $patient->email }}</span>
                <span>
                    <i class="bx bx-cake"></i>
                    @if($patient->date_of_birth)
                        {{ $patient->date_of_birth->format('M j, Y') }} ({{ $patient->date_of_birth->age }} yrs)
                    @else
                        DOB not set
                    @endif
                </span>
            </div>
        </div>
    </div>
    <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('admin.patients.index') }}" class="button button-quiet" style="gap: 6px; padding: 9px 14px; font-size: 12.5px; border-radius: 8px; background: #FAF7F2; color: var(--ink); border: 1px solid #D5CBC0;">
            <i class="bx bx-arrow-back"></i> All Patients
        </a>
        <a href="{{ route('admin.clinical', ['patient_id' => $patient->id]) }}" class="button button-quiet" style="gap: 6px; padding: 9px 14px; font-size: 12.5px; border-radius: 8px; background: #FAF7F2; color: var(--ink); border: 1px solid #D5CBC0;">
            EHR Exam
        </a>
        <a href="{{ route('admin.consultations.index', ['q' => $patient->name]) }}" class="button button-quiet" style="gap: 6px; padding: 9px 14px; font-size: 12.5px; border-radius: 8px; background: #FAF7F2; color: var(--ink); border: 1px solid #D5CBC0;">
            Consultations
        </a>
        <a href="{{ route('admin.dispensing', ['patient_id' => $patient->id]) }}" class="button button-teal" style="gap: 6px; padding: 9px 14px; font-size: 12.5px; border-radius: 8px;">
            <i class="bx bx-cart"></i> Open POS
        </a>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Check record action:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Tabbed Record Navigation -->
<div style="display: flex; gap: 8px; flex-wrap: wrap; padding: 6px; margin-bottom: 18px; background: #fff; border: 1px solid #E5DFD7; border-radius: 14px;">
    <a href="{{ route('admin.patients.show', [$patient, 'tab' => 'appointments']) }}"
        class="button {{ $activeTab === 'appointments' ? 'button-teal' : 'button-quiet' }}" style="flex: 1; justify-content: center; border-radius: 8px;">
        <i class="bx bx-calendar"></i> Appointments ({{ $appointments->count() }})
    </a>
    <a href="{{ route('admin.patients.show', [$patient, 'tab' => 'clinical']) }}"
        class="button {{ $activeTab === 'clinical' ? 'button-teal' : 'button-quiet' }}" style="flex: 1; justify-content: center; border-radius: 8px;">
        <i class="bx bx-pulse"></i> Consultations &amp; EHR ({{ $consultations->count() + $examinations->count() }})
    </a>
    <a href="{{ route('admin.patients.show', [$patient, 'tab' => 'prescriptions']) }}"
        class="button {{ $activeTab === 'prescriptions' ? 'button-teal' : 'button-quiet' }}" style="flex: 1; justify-content: center; border-radius: 8px;">
        <i class="bx bx-file-blank"></i> Prescriptions ({{ $prescriptions->count() }})
    </a>
    <a href="{{ route('admin.patients.show', [$patient, 'tab' => 'invoices']) }}"
        class="button {{ $activeTab === 'invoices' ? 'button-teal' : 'button-quiet' }}" style="flex: 1; justify-content: center; border-radius: 8px;">
        <i class="bx bx-receipt"></i> Invoices &amp; Payments ({{ $invoices->count() }})
    </a>
</div>

@if($activeTab === 'appointments')
<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head">
        <div>
            <h2>Appointment History</h2>
            <p>All past, upcoming, and cancelled appointments for {{ $patient->name }}.</p>
        </div>
    </div>
    <div class="admin-record-list">
        @forelse($appointments as $appt)
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
            <div>
                <strong>{{ $appt->service }}</strong>
                <div style="font-size: 12.5px; color: var(--moa-slate);">
                    {{ $appt->starts_at->format('M j, Y · g:i A') }}
                    {{ $appt->doctor ? ' · Dr./Opt. ' . $appt->doctor->name : '' }}
                </div>
                @if($appt->notes)
                    <div style="font-size: 12px; margin-top: 4px;"><em>Notes: {{ $appt->notes }}</em></div>
                @endif
                @if($appt->reason)
                    <div style="font-size: 12px; color: #B91C1C; margin-top: 2px;">Reason: {{ $appt->reason }}</div>
                @endif
            </div>
            <span class="record-status status-{{ $appt->status }}">{{ ucfirst(str_replace('_', ' ', $appt->status)) }}</span>
        </div>
        @empty
        <div class="admin-empty">No appointments recorded for this patient.</div>
        @endforelse
    </div>
</section>
@elseif($activeTab === 'clinical')
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 20px;">
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>Optometry Consultations ({{ $consultations->count() }})</h2>
                <p>Structured consultation forms and refraction measurements.</p>
            </div>
        </div>
        <div class="admin-record-list">
            @forelse($consultations as $consult)
            <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                <div>
                    <strong>{{ $consult->record_number ?? 'Consultation #' . $consult->id }}</strong>
                    <div style="font-size: 12px; color: var(--moa-slate);">
                        {{ $consult->consultation_date?->format('M j, Y') ?? $consult->created_at?->format('M j, Y') }}
                        · {{ ucfirst((string) $consult->status) }}
                        {{ $consult->optometrist ? ' · ' . $consult->optometrist->name : '' }}
                    </div>
                    @if($consult->chief_complaint)
                        <div style="font-size: 12px; margin-top: 3px;">Complaint: {{ $consult->chief_complaint }}</div>
                    @endif
                </div>
                <a href="{{ route('admin.consultations.print', $consult) }}" target="_blank" class="button button-quiet" style="font-size: 11px; padding: 5px 10px;">
                    <i class="bx bx-printer"></i> Print
                </a>
            </div>
            @empty
            <div class="admin-empty">No consultation forms recorded.</div>
            @endforelse
        </div>
    </section>

    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>EHR Clinical Examinations ({{ $examinations->count() }})</h2>
                <p>Detailed visual acuity, tonometry, and slit-lamp / fundus exams.</p>
            </div>
        </div>
        <div class="admin-record-list">
            @forelse($examinations as $exam)
            <div class="admin-record">
                <strong>Exam #{{ $exam->id }} — {{ ($exam->signed_at ?? $exam->created_at)?->format('M j, Y · g:i A') }}</strong>
                <div style="font-size: 12px; color: var(--moa-slate);">
                    Examiner: {{ $exam->optometrist?->name ?? 'Clinic Doctor' }}
                </div>
                @if($exam->diagnosis || $exam->chief_complaint)
                    <div style="font-size: 12.5px; margin-top: 4px;">
                        {{ $exam->chief_complaint ? 'CC: ' . $exam->chief_complaint . ' · ' : '' }}
                        {{ $exam->diagnosis ? 'Diagnosis: ' . $exam->diagnosis : '' }}
                    </div>
                @endif
            </div>
            @empty
            <div class="admin-empty">No EHR clinical examinations recorded.</div>
            @endforelse
        </div>
    </section>
</div>
@elseif($activeTab === 'prescriptions')
<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head">
        <div>
            <h2>Issued Prescriptions</h2>
            <p>All spectacle and contact lens prescriptions with prescriber and validity details.</p>
        </div>
    </div>

    @can('create', \App\Models\Prescription::class)
    <details style="margin-bottom: 16px; background: #FAF7F2; border: 1px solid #E5DFD7; border-radius: 10px; padding: 12px 14px;">
        <summary style="cursor: pointer; font-weight: 700; color: var(--moa-bronze); font-size: 13px;">
            + Issue New Quick Prescription for {{ $patient->name }}
        </summary>
        <form method="POST" action="{{ route('admin.prescriptions.store', $patient) }}" class="prescription-form" data-admin-form data-form-guard data-guard-kicker="Incomplete Prescription" data-confirm-title="Confirm prescription details" data-confirm-button="Save & Sign Prescription" style="margin-top: 12px;">
            @csrf
            <div class="prescription-form-grid">
                <label>Eye<select name="eye" required><option value="OD">OD · Right</option><option value="OS">OS · Left</option></select></label>
                <label>Type<select name="rx_type"><option value="spectacle">Spectacle</option><option value="contact_lens">Contact Lens</option></select></label>
                <label>Sphere<input type="number" step="0.25" min="-30" max="30" name="sphere"></label>
                <label>Cylinder<input type="number" step="0.25" min="-30" max="0" name="cylinder"></label>
                <label>Axis<input type="number" name="axis" min="0" max="180"></label>
                <label>Add<input type="number" step="0.25" min="0" max="10" name="add"></label>
                <label>PD<input type="number" step="0.1" min="20" max="100" name="pd"></label>
                <label>Issued<input type="date" name="issued_at" value="{{ now()->toDateString() }}" required></label>
                <label>Expires<input type="date" name="expires_at" value="{{ now()->addYears(2)->toDateString() }}"></label>
            </div>
            <textarea name="notes" rows="2" placeholder="Clinical notes (optional)" style="width: 100%; margin-top: 8px; padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 12.5px;"></textarea>
            <button class="button button-teal" type="submit" data-admin-submit style="margin-top: 8px;">Save &amp; Sign Prescription</button>
        </form>
    </details>
    @endcan

    <div class="admin-record-list">
        @forelse($prescriptions as $rx)
        <div class="admin-prescription" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div style="display: flex; align-items: flex-start; gap: 12px;">
                <span class="prescription-eye">{{ $rx->eye }}</span>
                <div>
                    <h3 style="margin: 0;">{{ ucfirst(str_replace('_', ' ', (string) $rx->rx_type)) }} Prescription</h3>
                    <p style="margin: 4px 0;">
                        SPH {{ $rx->sphere ?? '—' }} · CYL {{ $rx->cylinder ?? '—' }} · AXIS {{ $rx->axis ?? '—' }} · ADD {{ $rx->add ?? '—' }} · PD {{ $rx->pd ?? '—' }}
                    </p>
                    <small style="color: var(--moa-slate);">
                        Prescribed by <strong>{{ $rx->doctor?->name ?? 'Clinic Optometrist' }}</strong> on {{ $rx->issued_at->format('M j, Y') }}
                        @if($rx->expires_at) · Expires {{ $rx->expires_at->format('M j, Y') }} @endif
                    </small>
                </div>
            </div>
            <a href="{{ route('admin.prescriptions.print', $rx) }}" target="_blank" class="button button-quiet" style="font-size: 12px; padding: 6px 12px;">
                <i class="bx bx-printer"></i> Print Rx
            </a>
        </div>
        @empty
        <div class="admin-empty">No prescriptions on file for this patient.</div>
        @endforelse
    </div>
</section>
@elseif($activeTab === 'invoices')
<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head">
        <div>
            <h2>Invoices &amp; Payment History</h2>
            <p>Services, frames, Cash/GCash receipts, and lab job status for {{ $patient->name }}.</p>
        </div>
    </div>
    <div class="admin-record-list">
        @forelse($invoices as $inv)
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
            <div>
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <strong>{{ $inv->invoice_number }}</strong>
                    <span class="staff-role-badge" style="margin-top: 0;">{{ $inv->paymentMethodLabel() }}</span>
                    <span class="record-status" style="font-size: 10px;">{{ ucfirst($inv->payment_status) }}</span>
                </div>
                <div style="font-size: 12px; color: var(--moa-slate); margin: 4px 0;">
                    {{ $inv->created_at->format('M j, Y · g:i A') }} · Cashier: {{ $inv->creator?->name ?? 'Staff' }}
                    @if($inv->payment_method === 'gcash' && $inv->gcash_reference_number)
                        · GCash Ref: <strong>{{ $inv->gcash_reference_number }}</strong>
                    @endif
                </div>
                <div style="font-size: 12px;">
                    @foreach($inv->items as $item)
                        <div>• {{ $item->description }} (Qty: {{ $item->quantity }}) — ₱{{ number_format($item->line_total, 2) }}</div>
                    @endforeach
                </div>
            </div>
            <div style="text-align: right;">
                <div style="font: 700 18px/1 'Alegreya SC', serif; color: var(--moa-bronze);">₱{{ number_format($inv->patient_payable_amount, 2) }}</div>
                @if($inv->hasGcashReceipt())
                    <a href="{{ route('admin.billing.gcash-receipt', $inv) }}" target="_blank" style="font-size: 11px; color: #1E40AF; text-decoration: underline;">View GCash Screenshot</a>
                @endif
            </div>
        </div>
        @empty
        <div class="admin-empty">No invoices recorded for this patient.</div>
        @endforelse
    </div>
</section>
@endif
@endsection
