@extends('admin.layout')

@section('title', 'EHR & Digital Refraction Builder')

@section('content')
<div class="admin-page-head">
    <div>
        <h1>EHR clinical examination & <em>refraction builder.</em></h1>
        <p>Comprehensive patient visual assessment, binocular refraction, tonometry, fundus observations, and tamper-evident digital prescriptions.</p>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert">
        <strong>Please check clinical inputs:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Queue Patient Quick Picker -->
@if($queuePatients->isNotEmpty())
<div style="background: rgba(240, 186, 127, 0.18); border: 1px solid var(--moa-gold); border-radius: 12px; padding: 14px 18px; margin-bottom: 22px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
    <div>
        <strong style="color: var(--moa-bronze);">Patients In Queue Awaiting Exam:</strong>
        <span style="font-size: 13px; color: #555; margin-left: 6px;">Select to load patient chart into the clinical builder:</span>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        @foreach($queuePatients as $qp)
        <a href="{{ route('admin.clinical', ['patient_id' => $qp->patient_id, 'appointment_id' => $qp->appointment_id]) }}" class="button button-quiet" style="font-size: 12px; padding: 5px 12px; background: #fff; border-color: var(--moa-gold); {{ $selectedPatient && $selectedPatient->id == $qp->patient_id ? 'font-weight: bold; border-color: var(--moa-bronze); color: var(--moa-bronze);' : '' }}">
            <span class="ticket-badge" style="font-size: 11px; padding: 2px 5px; margin-right: 4px;">{{ $qp->ticket_number }}</span>
            {{ $qp->patient_name }}
        </a>
        @endforeach
    </div>
</div>
@endif

<!-- Recent Examinations Log -->
<section class="admin-panel" style="margin-top: 24px;">
    <div class="admin-section-head">
        <div>
            <h2>Recent clinical examinations</h2>
            <p>Archived examination records and digitally signed refractive data.</p>
        </div>
    </div>

    <div class="admin-record-list">
        @forelse($recentExaminations as $exam)
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: flex-start;">
            <div style="flex: 1;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <strong style="font-size: 15px;">{{ $exam->patient->name }}</strong>
                    <span class="staff-role-badge">Exam #{{ $exam->id }}</span>
                    <span style="font-size: 12px; color: var(--moa-slate);">
                        by Dr. {{ $exam->optometrist->name }} on {{ $exam->created_at->format('M d, Y · g:i A') }}
                    </span>
                </div>
                <p style="margin: 6px 0 4px; font-size: 13px;">
                    <strong>OD:</strong> SPH {{ $exam->sph_od ?? '—' }} · CYL {{ $exam->cyl_od ?? '—' }} · AXIS {{ $exam->axis_od ?? '—' }} | 
                    <strong>OS:</strong> SPH {{ $exam->sph_os ?? '—' }} · CYL {{ $exam->cyl_os ?? '—' }} · AXIS {{ $exam->axis_os ?? '—' }} | 
                    <strong>PD:</strong> {{ $exam->pd ?? '—' }} mm | 
                    <strong>IOP:</strong> {{ $exam->iop_od ?? '—' }}/{{ $exam->iop_os ?? '—' }} mmHg
                </p>
                @if($exam->diagnosis)
                    <div style="font-size: 12px; color: #555;"><em>Diagnosis: {{ $exam->diagnosis }}</em></div>
                @endif
                @if($exam->digital_signature_token)
                    <small style="color: var(--moa-slate); font-family: monospace; font-size: 11px;">
                        Token: {{ substr($exam->digital_signature_token, 0, 24) }}...
                    </small>
                @endif
            </div>
            <div style="text-align: right;">
                <span class="record-status" style="background: rgba(100, 188, 180, 0.15); color: #164e63;">
                    <i class="bx bx-check-shield"></i> Signed
                </span>
            </div>
        </div>
        @empty
        <div class="admin-empty">No clinical examinations recorded yet.</div>
        @endforelse
    </div>
    {{ $recentExaminations->links() }}
</section>
@endsection

@push('modals')
<div class="modal-backdrop req-modal-backdrop" data-ehr-incomplete-modal hidden>
    <section class="modal req-modal ehr-incomplete-modal" role="dialog" aria-modal="true" aria-labelledby="ehr-incomplete-title" aria-describedby="ehr-incomplete-desc">
        <button class="modal-close" type="button" data-close-ehr-modal aria-label="Close alert">&times;</button>
        <div class="ehr-modal-kicker">
            <i class="bx bx-error-circle"></i> Incomplete Clinical Record
        </div>
        <h2 id="ehr-incomplete-title">Please fill all text boxes</h2>
        <p id="ehr-incomplete-desc" class="req-modal-sub">
            All clinical examination fields and text boxes must be filled in before you can sign and record this examination.
        </p>

        <div class="ehr-missing-box">
            <strong data-ehr-missing-count>Empty fields remaining:</strong>
            <ul class="ehr-missing-list" data-ehr-missing-list></ul>
        </div>

        <div class="req-modal-actions">
            <button type="button" class="button button-teal arrivals-btn-solid" data-close-ehr-modal>
                <i class="bx bx-edit-alt"></i> Fill Missing Fields
            </button>
        </div>
    </section>
</div>
@endpush

@push('scripts')
<script>
    (() => {
        const form = document.querySelector('[data-ehr-form]');
        const backdrop = document.querySelector('[data-ehr-incomplete-modal]');
        if (!form || !backdrop) return;

        const missingList = backdrop.querySelector('[data-ehr-missing-list]');
        const missingCount = backdrop.querySelector('[data-ehr-missing-count]');
        let firstMissingField = null;

        const FIELD_LABELS = {
            sph_od: 'OD Sphere (SPH)',
            cyl_od: 'OD Cylinder (CYL)',
            axis_od: 'OD Axis (0-180°)',
            add_od: 'OD Add (ADD)',
            sph_os: 'OS Sphere (SPH)',
            cyl_os: 'OS Cylinder (CYL)',
            axis_os: 'OS Axis (0-180°)',
            add_os: 'OS Add (ADD)',
        };

        const getFieldLabel = (el) => {
            if (FIELD_LABELS[el.name]) return FIELD_LABELS[el.name];
            const label = el.closest('label');
            if (!label) return el.name || 'Field';
            const clone = label.cloneNode(true);
            clone.querySelectorAll('input, select, textarea').forEach((child) => child.remove());
            return clone.textContent.replace(/\s+/g, ' ').trim() || el.name;
        };

        const getRequiredFields = () => Array.from(
            form.querySelectorAll('select[name="patient_id"], input[type="text"], input[type="number"], textarea')
        );

        const openModal = (missing) => {
            firstMissingField = missing[0]?.el || null;
            if (missingCount) {
                missingCount.textContent = `${missing.length} empty ${missing.length === 1 ? 'field' : 'fields'} remaining:`;
            }
            if (missingList) {
                missingList.innerHTML = '';
                missing.forEach(({ label }) => {
                    const li = document.createElement('li');
                    li.textContent = label;
                    missingList.appendChild(li);
                });
            }

            backdrop.hidden = false;
            document.body.style.overflow = 'hidden';
            requestAnimationFrame(() => {
                backdrop.classList.add('is-open');
                backdrop.querySelector('[data-close-ehr-modal]:not(.modal-close)')?.focus();
            });
        };

        const closeModal = () => {
            backdrop.classList.remove('is-open');
            document.body.style.overflow = '';
            window.setTimeout(() => {
                if (!backdrop.classList.contains('is-open')) {
                    backdrop.hidden = true;
                    if (firstMissingField) {
                        firstMissingField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        firstMissingField.focus({ preventScroll: true });
                    }
                }
            }, 220);
        };

        form.addEventListener('submit', (event) => {
            if (form.dataset.guardConfirmed === '1') {
                return;
            }

            const missing = [];

            getRequiredFields().forEach((el) => {
                const isEmpty = (el.value ?? '').trim() === '';
                el.classList.toggle('is-ehr-missing', isEmpty);
                if (isEmpty) {
                    missing.push({ el, label: getFieldLabel(el) });
                }
            });

            if (missing.length > 0) {
                event.preventDefault();
                openModal(missing);
                return;
            }

            if (window.MOAFormGuard) {
                event.preventDefault();
                window.MOAFormGuard.confirmForm(form, {
                    kicker: 'Sign Clinical Examination',
                    title: 'Confirm clinical details',
                    subtitle: 'All clinical text boxes are filled. Please confirm all examination details before signing and saving.',
                    buttonText: 'Confirm & Sign Record',
                    onConfirm: () => {
                        form.dataset.guardConfirmed = '1';
                        form.submit();
                    },
                });
            }
        });

        form.addEventListener('input', (event) => {
            if (event.target.classList?.contains('is-ehr-missing') && event.target.value.trim() !== '') {
                event.target.classList.remove('is-ehr-missing');
            }
        });

        form.addEventListener('change', (event) => {
            if (event.target.classList?.contains('is-ehr-missing') && event.target.value.trim() !== '') {
                event.target.classList.remove('is-ehr-missing');
            }
        });

        backdrop.querySelectorAll('[data-close-ehr-modal]').forEach((btn) => {
            btn.addEventListener('click', closeModal);
        });

        backdrop.addEventListener('click', (event) => {
            if (event.target === backdrop) {
                closeModal();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !backdrop.hidden) {
                closeModal();
            }
        });
    })();
</script>
@endpush

