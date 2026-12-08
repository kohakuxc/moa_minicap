@extends('admin.layout')

@section('title', 'Staff & Administrator Governance')

@section('content')
<div class="admin-page-head">
    <div>
        <h1>Clinic staff & <em>admin governance.</em></h1>
        <p>Register accredited clinic personnel, grant administrative access, update staff credentials, and enforce role permissions.</p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center;">
        <button type="button" class="button button-teal" onclick="document.getElementById('add-staff-modal').hidden = false;">
            <i class="bx bx-user-plus"></i> {{ $currentUser->isOriginalAdmin() ? 'Add Staff / Admin' : 'Add Staff' }}
        </button>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation" role="alert" style="margin-bottom: 20px;">
        <strong>Please check staff inputs:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- Staff Metric KPI Cards -->
<div class="kpi-grid-5" style="margin-bottom: 24px;">
    <div class="kpi-card-custom kpi-appointments">
        <div class="kpi-header"><span>Total Staff</span><i class="bx bx-group"></i></div>
        <div class="kpi-value">{{ $stats['total_staff'] }}</div>
        <div class="kpi-sub">Authorized clinic personnel</div>
    </div>
    <div class="kpi-card-custom kpi-revenue">
        <div class="kpi-header"><span>Administrators</span><i class="bx bx-shield-quarter"></i></div>
        <div class="kpi-value">{{ $stats['total_admins'] }}</div>
        <div class="kpi-sub">Executive & system control</div>
    </div>
    <div class="kpi-card-custom kpi-lab">
        <div class="kpi-header"><span>Clinical Optometry</span><i class="bx bx-pulse"></i></div>
        <div class="kpi-value">{{ $stats['total_clinical'] }}</div>
        <div class="kpi-sub">Exam & prescription issuers</div>
    </div>
    <div class="kpi-card-custom kpi-inventory">
        <div class="kpi-header"><span>Reception & Dispensing</span><i class="bx bx-id-card"></i></div>
        <div class="kpi-value">{{ $stats['total_reception'] }}</div>
        <div class="kpi-sub">Check-in, queue, dispensing & lab orders</div>
    </div>
</div>

<!-- Staff Directory Section -->
<section class="admin-panel" style="margin-top: 0;">
    <div class="admin-section-head">
        <div>
            <h2>Authorized staff directory</h2>
            <p>Active medical professionals, receptionists, and clinic directors.</p>
        </div>
    </div>

    <div class="admin-record-list">
        @forelse($staffMembers as $staff)
        <article class="admin-patient" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px;">
            <div style="display: flex; align-items: center; gap: 14px; flex: 1.5;">
                <div class="patient-avatar" style="background: {{ $staff->isAdmin() ? '#9F652C' : '#64BCB4' }}; color: #fff;">
                    {{ strtoupper(substr($staff->name, 0, 1)) }}
                </div>
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <h3 style="margin: 0; font-size: 16px;">{{ $staff->name }}</h3>
                        @if($staff->isOriginalAdmin())
                            <span class="staff-role-badge" style="background: rgba(240, 186, 127, 0.4); color: #7A5530; border: 1px solid var(--moa-gold);">
                                <i class="bx bxs-badge-check"></i> Admin
                            </span>
                        @else
                            <span class="staff-role-badge">
                                {{ $staff->role === 'doctor' ? 'Optometrist' : ucfirst($staff->role) }}
                            </span>
                        @endif

                        @if($staff->id === $currentUser->id)
                            <span style="font-size: 10px; background: rgba(100, 188, 180, 0.15); color: #164e63; padding: 2px 6px; border-radius: 4px; font-weight: 700;">
                                (You)
                            </span>
                        @endif
                    </div>
                    <p style="margin: 3px 0 0; font-size: 13px; color: var(--moa-slate);">
                        {{ $staff->email }} · {{ $staff->phone ?: 'No direct phone' }}
                    </p>
                </div>
            </div>

            <!-- Management Actions -->
            <div style="display: flex; gap: 8px; align-items: center;">
                <!-- Edit Button (Opens Modal) -->
                <button type="button" class="button button-quiet" style="font-size: 12px; padding: 6px 14px;"
                    onclick="openEditModal({{ json_encode([
                        'id' => $staff->id,
                        'name' => $staff->name,
                        'email' => $staff->email,
                        'phone' => $staff->phone ?? '',
                        'role' => $staff->role,
                        'is_original' => $staff->isOriginalAdmin(),
                    ]) }})">
                    <i class="bx bx-edit-alt"></i> Edit Info
                </button>

                @if(! $staff->isOriginalAdmin() && $staff->id !== $currentUser->id && ($currentUser->isOriginalAdmin() || ! $staff->isAdmin()))
                    <button type="button" class="button"
                        onclick="openArchiveModal({{ json_encode([
                            'action' => route('admin.staff.archive', $staff),
                            'name' => $staff->name,
                            'email' => $staff->email,
                            'role' => $staff->role === 'doctor' ? 'Optometrist' : ucfirst($staff->role),
                        ]) }})"
                        style="background: rgba(224, 86, 76, 0.12); color: #C53030; border: 1px solid rgba(224, 86, 76, 0.3); font-size: 12px; padding: 6px 12px;">
                        <i class="bx bx-archive-in"></i> Archive
                    </button>
                @endif
            </div>
        </article>
        @empty
        <div class="admin-empty">No staff members found.</div>
        @endforelse
    </div>
</section>

@if(isset($archivedStaff) && $archivedStaff->isNotEmpty())
<section class="admin-panel" style="margin-top: 24px;">
    <div class="admin-section-head">
        <div>
            <h2>Archived staff accounts ({{ $archivedStaff->count() }})</h2>
            <p>Deactivated staff accounts cannot log in or access clinic tools. Historical records stay preserved.</p>
        </div>
    </div>

    <div class="admin-record-list">
        @foreach($archivedStaff as $archived)
        <article class="admin-patient" style="display: flex; justify-content: space-between; align-items: center; padding: 14px 20px; background: #FAF8F5;">
            <div style="display: flex; align-items: center; gap: 14px; flex: 1.5;">
                <div class="patient-avatar" style="background: #959192; color: #fff;">
                    {{ strtoupper(substr($archived->name, 0, 1)) }}
                </div>
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <h3 style="margin: 0; font-size: 15px; color: #555;">{{ $archived->name }}</h3>
                        <span class="staff-role-badge" style="background: #E2E8F0; color: #475569;">
                            Archived · {{ $archived->role === 'doctor' ? 'Optometrist' : ucfirst($archived->role) }}
                        </span>
                    </div>
                    <p style="margin: 3px 0 0; font-size: 12.5px; color: var(--moa-slate);">
                        {{ $archived->email }}
                        @if($archived->archived_at)
                            · Archived {{ $archived->archived_at->format('M d, Y g:i A') }}
                        @endif
                    </p>
                </div>
            </div>

            <div style="display: flex; gap: 8px; align-items: center;">
                @if($currentUser->isOriginalAdmin() || ! $archived->isAdmin())
                    <button type="button" class="button button-quiet"
                        onclick="openRestoreModal({{ json_encode([
                            'action' => route('admin.staff.restore', $archived),
                            'name' => $archived->name,
                            'email' => $archived->email,
                            'role' => $archived->role === 'doctor' ? 'Optometrist' : ucfirst($archived->role),
                        ]) }})"
                        style="font-size: 12px; padding: 6px 12px; color: #0F766E; border-color: rgba(15, 118, 110, 0.3);">
                        <i class="bx bx-revision"></i> Restore Account
                    </button>
                @endif
            </div>
        </article>
        @endforeach
    </div>
</section>
@endif
@endsection

@push('modals')
<!-- 1. Add New Staff / Admin Modal -->
<div class="modal-backdrop" id="add-staff-modal" hidden>
    <section class="modal" role="dialog" aria-modal="true" style="max-width: 480px; width: 100%; border-radius: 12px; padding: 28px;">
        <button class="modal-close" type="button" onclick="document.getElementById('add-staff-modal').hidden = true;" aria-label="Close dialog">×</button>
        <div style="margin-bottom: 20px;">
            <h2 style="font-size: 22px; margin: 4px 0 0;">{{ $currentUser->isOriginalAdmin() ? 'Add new staff or admin' : 'Add new staff' }}</h2>
            <p style="font-size: 13px; color: var(--moa-slate); margin: 4px 0 0;">Provision account credentials and allocate clinic role privileges.</p>
        </div>

        <form method="POST" action="{{ route('admin.staff.store') }}" data-form-guard data-guard-kicker="Incomplete Staff Account" data-confirm-title="Confirm new staff account" data-confirm-button="Create Account" style="display: flex; flex-direction: column; gap: 14px;">
            @csrf
            <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                <span class="required">Full Name & Professional Title</span>
                <input type="text" name="name" placeholder="e.g. Dr. Jane Smith, OD" required style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
            </label>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                    <span class="required">Email Address</span>
                    <input type="email" name="email" placeholder="staff@moa.clinic" required style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                </label>
                <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                    Phone Number
                    <input type="text" name="phone" placeholder="e.g. 555-0199" style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                </label>
            </div>

            <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                <span class="required">Assigned Role & Privileges</span>
                <select name="role" required style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                    @if($currentUser->isOriginalAdmin())
                        <option value="admin">Admin (Full System &amp; User Control)</option>
                    @endif
                    <option value="optometrist">Optometrist (Consultations, Clinical EHR, Examinations, Rx)</option>
                    <option value="receptionist">Receptionist (Front-Desk, Queue, Dispensing, Lab Orders)</option>
                </select>
            </label>

            <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                <span class="required">Initial Password</span>
                <input type="password" name="password" placeholder="At least 8 characters" required minlength="8" style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
            </label>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 12px;">
                <button type="button" class="button button-quiet" onclick="document.getElementById('add-staff-modal').hidden = true;">
                    Cancel
                </button>
                <button type="submit" class="button button-teal">
                    <i class="bx bx-check"></i> Create Account
                </button>
            </div>
        </form>
    </section>
</div>

<!-- 2. Edit Staff Member Modal -->
<div class="modal-backdrop" id="edit-staff-modal" hidden>
    <section class="modal" role="dialog" aria-modal="true" style="max-width: 480px; width: 100%; border-radius: 12px; padding: 28px;">
        <button class="modal-close" type="button" onclick="document.getElementById('edit-staff-modal').hidden = true;" aria-label="Close dialog">×</button>
        <div style="margin-bottom: 20px;">
            <h2 style="font-size: 22px; margin: 4px 0 0;" id="edit-modal-title">Edit staff member</h2>
            <p style="font-size: 13px; color: var(--moa-slate); margin: 4px 0 0;">Update contact information, reassign role, or reset password.</p>
        </div>

        <form method="POST" id="edit-staff-form" action="" data-form-guard data-guard-kicker="Incomplete Staff Profile" data-confirm-title="Confirm staff changes" data-confirm-button="Save Changes" style="display: flex; flex-direction: column; gap: 14px;">
            @csrf
            @method('PATCH')

            <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                <span class="required">Full Name & Title</span>
                <input type="text" name="name" id="edit-name" required style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
            </label>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                    <span class="required">Email Address</span>
                    <input type="email" name="email" id="edit-email" required style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                    <small id="original-admin-email-note" style="color: var(--moa-bronze); font-size: 11px; display: none;">* Primary Admin email cannot be modified.</small>
                </label>
                <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                    Phone Number
                    <input type="text" name="phone" id="edit-phone" style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                </label>
            </div>

            <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                <span class="required">Assigned Role</span>
                <select name="role" id="edit-role" required style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                    @if($currentUser->isOriginalAdmin())
                        <option value="admin">Admin (Full System &amp; User Control)</option>
                    @endif
                    <option value="optometrist">Optometrist (Consultations, Clinical EHR, Examinations, Rx)</option>
                    <option value="receptionist">Receptionist (Front-Desk, Queue, Dispensing, Lab Orders)</option>
                </select>
                <input type="hidden" name="role" id="edit-role-hidden" value="admin" disabled>
                <div id="edit-role-readonly" style="display: none; padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px; background-color: #f5f0ea; color: #7A5530; font-weight: 700;">Admin</div>
                <small id="original-admin-role-note" style="color: var(--moa-bronze); font-size: 11px; display: none;">* Admin account role is permanent and cannot be changed.</small>
            </label>

            <div style="border-top: 1px dashed #D5CBC0; padding-top: 12px; margin-top: 4px;">
                <label style="display: flex; flex-direction: column; gap: 4px; font-weight: 600; font-size: 13px;">
                    Reset Password (Optional)
                    <input type="password" name="password" placeholder="Leave blank to keep current password" minlength="8" style="padding: 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
                </label>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 12px;">
                <button type="button" class="button button-quiet" onclick="document.getElementById('edit-staff-modal').hidden = true;">
                    Cancel
                </button>
                <button type="submit" class="button button-teal">
                    <i class="bx bx-check"></i> Save Changes
                </button>
            </div>
        </form>
    </section>
</div>

<!-- 3. Archive Staff Account Confirmation Modal -->
<div class="modal-backdrop req-modal-backdrop" id="archive-staff-modal" hidden>
    <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="archive-staff-title" aria-describedby="archive-staff-desc">
        <button class="modal-close" type="button" data-close-archive-modal aria-label="Close archive confirmation dialog">&times;</button>
        <div class="req-modal-kicker">
            <i class="bx bx-archive-in"></i> Archive Account
        </div>
        <h2 id="archive-staff-title">Archive this staff account?</h2>
        <p id="archive-staff-desc" class="req-modal-sub">
            This account will be archived and lose all login and clinic access immediately. Past clinical and billing records will remain intact, and you can restore it anytime.
        </p>

        <div class="req-modal-summary">
            <strong id="archive-staff-name">Staff Member</strong>
            <span id="archive-staff-role">Role</span>
            <small id="archive-staff-email">email@example.com</small>
        </div>

        <form method="POST" id="archive-staff-form" action="">
            @csrf
            @method('PATCH')
            <div class="req-modal-actions">
                <button type="button" class="button button-quiet" data-close-archive-modal>Keep Active</button>
                <button type="submit" class="button req-btn-cancel-confirm">
                    <i class="bx bx-archive-in"></i> Archive Account
                </button>
            </div>
        </form>
    </section>
</div>

<!-- 4. Restore Archived Account Confirmation Modal -->
<div class="modal-backdrop req-modal-backdrop" id="restore-staff-modal" hidden>
    <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="restore-staff-title" aria-describedby="restore-staff-desc">
        <button class="modal-close" type="button" data-close-restore-modal aria-label="Close restore confirmation dialog">&times;</button>
        <div class="ehr-modal-kicker" style="background: #dcfce7; color: #166534;">
            <i class="bx bx-revision"></i> Restore Archived Account
        </div>
        <h2 id="restore-staff-title">Restore staff account?</h2>
        <p id="restore-staff-desc" class="req-modal-sub">
            This account will regain login and clinic access under its assigned role.
        </p>

        <div class="req-modal-summary">
            <strong id="restore-staff-name">Staff Member</strong>
            <span id="restore-staff-role">Role</span>
            <small id="restore-staff-email">email@example.com</small>
        </div>

        <form method="POST" id="restore-staff-form" action="">
            @csrf
            @method('PATCH')
            <div class="req-modal-actions">
                <button type="button" class="button button-quiet" data-close-restore-modal>Cancel</button>
                <button type="submit" class="button button-teal arrivals-btn-solid">
                    <i class="bx bx-check-circle"></i> Restore Account
                </button>
            </div>
        </form>
    </section>
</div>
@endpush

@push('scripts')
<script>
function openEditModal(staff) {
    const form = document.getElementById('edit-staff-form');
    form.action = '/admin/staff/' + staff.id;

    document.getElementById('edit-name').value = staff.name;
    document.getElementById('edit-email').value = staff.email;
    document.getElementById('edit-phone').value = staff.phone || '';

    const emailInput = document.getElementById('edit-email');
    const roleSelect = document.getElementById('edit-role');
    const roleHidden = document.getElementById('edit-role-hidden');
    const roleReadonly = document.getElementById('edit-role-readonly');
    const emailNote = document.getElementById('original-admin-email-note');
    const roleNote = document.getElementById('original-admin-role-note');

    const hasAdminOption = Boolean(roleSelect.querySelector('option[value="admin"]'));

    if (staff.is_original) {
        emailInput.readOnly = true;
        emailInput.style.backgroundColor = '#f5f0ea';
        emailNote.style.display = 'block';

        roleSelect.style.display = 'none';
        roleSelect.disabled = true;
        if (roleHidden) roleHidden.disabled = false;
        if (roleReadonly) roleReadonly.style.display = 'block';
        roleNote.style.display = 'block';
    } else if (staff.role === 'admin' && !hasAdminOption) {
        emailInput.readOnly = false;
        emailInput.style.backgroundColor = '';
        emailNote.style.display = 'none';

        roleSelect.style.display = 'none';
        roleSelect.disabled = true;
        if (roleHidden) roleHidden.disabled = false;
        if (roleReadonly) roleReadonly.style.display = 'block';
        roleNote.style.display = 'none';
    } else {
        emailInput.readOnly = false;
        emailInput.style.backgroundColor = '';
        emailNote.style.display = 'none';

        roleSelect.style.display = '';
        roleSelect.disabled = false;
        roleSelect.value = staff.role === 'doctor' ? 'optometrist' : staff.role;
        if (roleHidden) roleHidden.disabled = true;
        if (roleReadonly) roleReadonly.style.display = 'none';
        roleNote.style.display = 'none';
    }

    document.getElementById('edit-staff-modal').hidden = false;
}

const archiveModal = document.getElementById('archive-staff-modal');
const archiveForm = document.getElementById('archive-staff-form');
const archiveName = document.getElementById('archive-staff-name');
const archiveRole = document.getElementById('archive-staff-role');
const archiveEmail = document.getElementById('archive-staff-email');

function openArchiveModal(staff) {
    if (!archiveModal || !archiveForm) return;
    archiveForm.action = staff.action || '';
    if (archiveName) archiveName.textContent = staff.name || 'Staff Member';
    if (archiveRole) archiveRole.textContent = staff.role || 'Staff';
    if (archiveEmail) archiveEmail.textContent = staff.email || '';

    archiveModal.hidden = false;
    document.body.style.overflow = 'hidden';
    requestAnimationFrame(() => {
        archiveModal.classList.add('is-open');
        archiveModal.querySelector('[data-close-archive-modal]:not(.modal-close)')?.focus();
    });
}

function closeArchiveModal() {
    if (!archiveModal || archiveModal.hidden) return;
    archiveModal.classList.remove('is-open');
    document.body.style.overflow = '';
    window.setTimeout(() => {
        if (!archiveModal.classList.contains('is-open')) {
            archiveModal.hidden = true;
        }
    }, 220);
}

archiveModal?.querySelectorAll('[data-close-archive-modal]').forEach((btn) => {
    btn.addEventListener('click', closeArchiveModal);
});

archiveModal?.addEventListener('click', (event) => {
    if (event.target === archiveModal) {
        closeArchiveModal();
    }
});

const restoreModal = document.getElementById('restore-staff-modal');
const restoreForm = document.getElementById('restore-staff-form');
const restoreName = document.getElementById('restore-staff-name');
const restoreRole = document.getElementById('restore-staff-role');
const restoreEmail = document.getElementById('restore-staff-email');

function openRestoreModal(staff) {
    if (!restoreModal || !restoreForm) return;
    restoreForm.action = staff.action || '';
    if (restoreName) restoreName.textContent = staff.name || 'Staff Member';
    if (restoreRole) restoreRole.textContent = staff.role || 'Staff';
    if (restoreEmail) restoreEmail.textContent = staff.email || '';

    restoreModal.hidden = false;
    document.body.style.overflow = 'hidden';
    requestAnimationFrame(() => {
        restoreModal.classList.add('is-open');
        restoreModal.querySelector('[data-close-restore-modal]:not(.modal-close)')?.focus();
    });
}

function closeRestoreModal() {
    if (!restoreModal || restoreModal.hidden) return;
    restoreModal.classList.remove('is-open');
    document.body.style.overflow = '';
    window.setTimeout(() => {
        if (!restoreModal.classList.contains('is-open')) {
            restoreModal.hidden = true;
        }
    }, 220);
}

restoreModal?.querySelectorAll('[data-close-restore-modal]').forEach((btn) => {
    btn.addEventListener('click', closeRestoreModal);
});

restoreModal?.addEventListener('click', (event) => {
    if (event.target === restoreModal) {
        closeRestoreModal();
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        if (archiveModal && !archiveModal.hidden) closeArchiveModal();
        if (restoreModal && !restoreModal.hidden) closeRestoreModal();
    }
});
</script>
@endpush
