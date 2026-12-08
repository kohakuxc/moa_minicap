@extends('admin.layout')

@section('title', 'Patients Directory')

@section('content')
<style>
    .pat-dir-card {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
        padding: 16px 4px;
        border-top: 1px solid var(--line);
    }
    .pat-dir-card:first-child {
        border-top: 0;
    }
    .pat-dir-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
        width: 100%;
    }
    .pat-btn-secondary {
        gap: 5px;
        padding: 7px 12px;
        font-size: 12px;
        font-weight: 600;
        border-radius: 8px;
        background: #FAF7F2;
        color: var(--ink);
        border: 1px solid #D5CBC0;
        white-space: nowrap;
    }
    .pat-btn-primary {
        gap: 6px;
        padding: 7px 13px;
        font-size: 12px;
        font-weight: 600;
        border-radius: 8px;
        white-space: nowrap;
    }
    .pat-dir-card .prescription-form-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
</style>

<div class="admin-page-head" style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 18px;">
    <div>
        <h1>Patients <em>directory &amp; records.</em></h1>
        <p>Search patients by name or contact number, inspect demographics and last visits, or launch clinical and billing workflows.</p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('admin.consultations.index') }}" class="button pat-btn-secondary" style="padding: 9px 15px; font-size: 13px;">
            <i class="bx bx-clipboard"></i> Consultations
        </a>
        <a href="{{ route('admin.clinical') }}" class="button button-teal pat-btn-primary" style="padding: 9px 16px; font-size: 13px;">
            <i class="bx bx-pulse"></i> Launch Clinical EHR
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
        <strong>Check patient entry:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head">
        <div>
            <h2>Registered Patients ({{ $stats['total_patients'] }})</h2>
            <p>{{ $stats['with_phone'] }} patients with contact numbers on file.</p>
        </div>
    </div>

    <!-- Search Bar for Name and Contact Number -->
    <form method="GET" action="{{ route('admin.patients.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 18px;">
        <label style="flex: 1; min-width: 260px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
            Search by Patient Name or Contact Number
            <input type="text" name="q" value="{{ $search }}" placeholder="Type patient name, 09XX..., +63..., or email..." style="padding: 10px 12px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13.5px;">
        </label>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="button button-teal pat-btn-primary" style="padding: 10px 18px; min-height: 40px; font-size: 13px;">
                <i class="bx bx-search"></i> Search
            </button>
            @if($search !== '')
                <a href="{{ route('admin.patients.index') }}" class="button pat-btn-secondary" style="padding: 10px 14px; min-height: 40px; font-size: 13px;">Clear</a>
            @endif
        </div>
    </form>

    <div class="admin-record-list">
        @forelse($patients as $patient)
        @php
            $lastVisit = $patient->last_visit_at ? \Carbon\Carbon::parse($patient->last_visit_at) : null;
        @endphp
        <article class="pat-dir-card">
            <div class="pat-dir-row">
                <div style="display: flex; gap: 14px; align-items: flex-start; flex: 1 1 320px; min-width: 0;">
                    <div class="patient-avatar" style="width: 38px; height: 38px; font-size: 14px; margin-top: 2px;">{{ strtoupper(substr($patient->name, 0, 1)) }}</div>
                    <div style="min-width: 0;">
                        <h3 style="margin: 0 0 4px; font-size: 17px; line-height: 1.2;">
                            <a href="{{ route('admin.patients.show', $patient) }}" style="color: inherit; text-decoration: none;">
                                {{ $patient->name }}
                            </a>
                        </h3>
                        <div style="font-size: 12.5px; color: var(--moa-slate); display: flex; gap: 12px; flex-wrap: wrap;">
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
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px;">
                            <span class="staff-role-badge" style="margin-top: 0;">
                                Last Visit: {{ $lastVisit ? $lastVisit->format('M j, Y') : 'None yet' }}
                            </span>
                            <span class="staff-role-badge" style="margin-top: 0; background: rgba(100, 188, 180, 0.16); color: #164e63;">
                                {{ $patient->active_prescriptions_count }} Active Rx
                            </span>
                            <span class="staff-role-badge" style="margin-top: 0; background: #F5F2ED; color: #52483F;">
                                {{ $patient->appointments_count }} Visit(s)
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Quick-Action Buttons -->
                <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap; flex-shrink: 0;">
                    <a href="{{ route('admin.patients.show', $patient) }}" class="button button-teal pat-btn-primary">
                        <i class="bx bx-folder-open"></i> Full Record
                    </a>
                    <a href="{{ route('admin.clinical', ['patient_id' => $patient->id]) }}" class="button pat-btn-secondary">
                        EHR Exam
                    </a>
                    <a href="{{ route('admin.consultations.index', ['q' => $patient->name]) }}" class="button pat-btn-secondary">
                        Consultation
                    </a>
                    <a href="{{ route('admin.dispensing', ['patient_id' => $patient->id]) }}" class="button pat-btn-secondary">
                        POS
                    </a>
                    @can('create', \App\Models\Prescription::class)
                    <details style="position: relative;">
                        <summary class="button pat-btn-secondary" style="cursor: pointer; list-style: none;">Quick Rx</summary>
                        <div style="position: absolute; right: 0; top: 100%; width: min(360px, calc(100vw - 32px)); background: #fff; border: 1px solid #E5DFD7; border-radius: 12px; padding: 14px; box-shadow: 0 8px 24px rgba(0,0,0,0.12); z-index: 20; margin-top: 6px;">
                            <form method="POST" action="{{ route('admin.prescriptions.store', $patient) }}" class="prescription-form" data-admin-form data-form-guard data-guard-kicker="Incomplete Prescription" data-confirm-title="Confirm prescription details" data-confirm-button="Save & Sign Rx">
                                @csrf
                                <div class="prescription-form-grid">
                                    <label>Eye<select name="eye" required><option value="OD">OD · Right</option><option value="OS">OS · Left</option></select></label>
                                    <label>Sphere<input type="number" step="0.25" min="-30" max="30" name="sphere"></label>
                                    <label>Cylinder<input type="number" step="0.25" min="-30" max="0" name="cylinder"></label>
                                    <label>Axis<input type="number" name="axis" min="0" max="180"></label>
                                    <label>PD<input type="number" step="0.1" min="20" max="100" name="pd"></label>
                                    <label>Issued<input type="date" name="issued_at" value="{{ now()->toDateString() }}" required></label>
                                    <label>Expires<input type="date" name="expires_at" value="{{ now()->addYears(2)->toDateString() }}"></label>
                                </div>
                                <button class="button button-teal" type="submit" data-admin-submit style="margin-top: 8px; width: 100%;">Save &amp; Sign Rx</button>
                            </form>
                        </div>
                    </details>
                    @endcan
                </div>
            </div>
        </article>
        @empty
        <div class="admin-empty">
            {{ $search !== '' ? 'No patients matched "' . $search . '".' : 'No patients registered yet.' }}
        </div>
        @endforelse
    </div>

    <div style="margin-top: 16px;">
        {{ $patients->links() }}
    </div>
</section>
@endsection
