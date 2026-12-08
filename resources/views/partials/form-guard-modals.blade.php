<div class="modal-backdrop req-modal-backdrop" id="shared_form_validation_modal" hidden>
    <section class="modal req-modal ehr-incomplete-modal" role="dialog" aria-modal="true" aria-labelledby="shared_form_validation_title" aria-describedby="shared_form_validation_desc">
        <button class="modal-close" type="button" data-close-shared-validation aria-label="Close alert">&times;</button>
        <div class="ehr-modal-kicker" id="shared_form_validation_kicker">
            <i class="bx bx-error-circle"></i> <span>Incomplete Form</span>
        </div>
        <h2 id="shared_form_validation_title">Please fill all boxes</h2>
        <p id="shared_form_validation_desc" class="req-modal-sub">
            You need to fill these boxes before saving and submitting the details.
        </p>

        <div class="ehr-missing-box">
            <strong id="shared_form_validation_count">Unfilled boxes remaining:</strong>
            <ul id="shared_form_validation_list" class="ehr-missing-list"></ul>
        </div>

        <div class="req-modal-actions">
            <button type="button" class="button button-teal arrivals-btn-solid" id="shared_form_validation_focus_btn">
                <i class="bx bx-edit-alt"></i> Fill Missing Boxes
            </button>
        </div>
    </section>
</div>

<div class="modal-backdrop req-modal-backdrop" id="shared_form_confirm_modal" hidden>
    <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="shared_form_confirm_title" aria-describedby="shared_form_confirm_desc" style="max-width: 600px; max-height: 90vh; overflow-y: auto;">
        <button class="modal-close" type="button" data-close-shared-confirm aria-label="Close confirmation dialog">&times;</button>
        <div class="ehr-modal-kicker" id="shared_form_confirm_kicker" style="background: #dcfce7; color: #166534;">
            <i class="bx bx-check-shield"></i> <span>Ready to Submit</span>
        </div>
        <h2 id="shared_form_confirm_title">Confirm all details</h2>
        <p id="shared_form_confirm_desc" class="req-modal-sub">
            All required boxes are filled. Please review the details listed below — are you sure you want to confirm and submit?
        </p>

        <div class="ehr-missing-box" id="shared_form_confirm_summary" style="max-height: 320px; overflow-y: auto;"></div>

        <div class="req-modal-actions">
            <button type="button" class="button button-quiet" data-close-shared-confirm>Review Details</button>
            <button type="button" class="button button-teal arrivals-btn-solid" id="shared_form_confirm_submit_btn">
                <i class="bx bx-check-circle"></i> <span id="shared_form_confirm_btn_label">Confirm &amp; Submit</span>
            </button>
        </div>
    </section>
</div>

<script>
(() => {
    const validationModal = document.getElementById('shared_form_validation_modal');
    const validationKicker = document.getElementById('shared_form_validation_kicker')?.querySelector('span');
    const validationTitle = document.getElementById('shared_form_validation_title');
    const validationDesc = document.getElementById('shared_form_validation_desc');
    const validationCount = document.getElementById('shared_form_validation_count');
    const validationList = document.getElementById('shared_form_validation_list');
    const validationFocusBtn = document.getElementById('shared_form_validation_focus_btn');

    const confirmModal = document.getElementById('shared_form_confirm_modal');
    const confirmKicker = document.getElementById('shared_form_confirm_kicker')?.querySelector('span');
    const confirmTitle = document.getElementById('shared_form_confirm_title');
    const confirmDesc = document.getElementById('shared_form_confirm_desc');
    const confirmSummary = document.getElementById('shared_form_confirm_summary');
    const confirmSubmitBtn = document.getElementById('shared_form_confirm_submit_btn');
    const confirmBtnLabel = document.getElementById('shared_form_confirm_btn_label');

    if (!validationModal || !confirmModal) return;

    let activeFocusTarget = null;
    let activeConfirmForm = null;
    let activeOnConfirm = null;

    const escapeHtml = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    const openBackdrop = (modal, focusEl) => {
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        requestAnimationFrame(() => {
            modal.classList.add('is-open');
            focusEl?.focus();
        });
    };

    const closeBackdrop = (modal, afterClose) => {
        if (!modal || modal.hidden) return;
        modal.classList.remove('is-open');
        document.body.style.overflow = '';
        window.setTimeout(() => {
            if (!modal.classList.contains('is-open')) {
                modal.hidden = true;
                if (typeof afterClose === 'function') afterClose();
            }
        }, 220);
    };

    const humanizeName = (name) => String(name || 'Field')
        .replace(/\[\]$/, '')
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (c) => c.toUpperCase());

    const getFieldLabel = (el, form, fieldLabels = null) => {
        if (!el) return 'Field';
        if (el.dataset.guardLabel) return el.dataset.guardLabel;
        if (fieldLabels && el.name && fieldLabels[el.name]) return fieldLabels[el.name];

        let labelEl = el.closest('label');
        if (!labelEl && el.id && form) {
            labelEl = form.querySelector(`label[for="${CSS.escape(el.id)}"]`);
        }

        if (labelEl) {
            const clone = labelEl.cloneNode(true);
            clone.querySelectorAll('input, select, textarea, button, small, .auth-error, .field-error').forEach((child) => child.remove());
            const text = clone.textContent.replace(/\*/g, '').replace(/\s+/g, ' ').trim();
            if (text) return text;
        }

        const cell = el.closest('td');
        const row = cell?.closest('tr');
        const table = row?.closest('table');
        if (cell && row && table) {
            const cellIndex = Array.from(row.children).indexOf(cell);
            const headers = table.querySelectorAll('thead th');
            const colTitle = headers[cellIndex]?.textContent?.replace(/\s+/g, ' ').trim();
            const rowTitle = row.children[0] !== cell
                ? row.children[0]?.textContent?.replace(/\s+/g, ' ').trim()
                : '';
            if (colTitle && colTitle.toLowerCase() !== 'eye') {
                return rowTitle ? `${rowTitle} ${colTitle}` : colTitle;
            }
        }

        const aria = el.getAttribute('aria-label');
        if (aria) return aria.trim();
        return humanizeName(el.name);
    };

    const isElementVisible = (el) => {
        if (el.type === 'hidden') return false;
        if (el.closest('[hidden]')) return false;
        return el.offsetParent !== null || el.getClientRects().length > 0;
    };

    const conditionMatches = (form, expr) => {
        if (!expr) return false;
        const [fieldName, expected] = expr.split('=');
        if (!fieldName) return false;
        const target = form.querySelector(`[name="${CSS.escape(fieldName.trim())}"]`);
        if (!target) return false;
        if (target.type === 'checkbox') {
            return expected === '1' ? target.checked : !target.checked;
        }
        return String(target.value ?? '') === String(expected ?? '');
    };

    const collectMissingFields = (form) => {
        form.querySelectorAll('.is-ehr-missing').forEach((el) => el.classList.remove('is-ehr-missing'));

        const missing = [];
        const checkedRadioGroups = new Set();
        const extraRequired = (form.dataset.guardRequiredNames || '')
            .split(',')
            .map((s) => s.trim())
            .filter(Boolean);

        extraRequired.forEach((name) => {
            const hiddenEl = form.querySelector(`[name="${CSS.escape(name)}"]`);
            if (hiddenEl && String(hiddenEl.value ?? '').trim() === '') {
                missing.push({
                    el: hiddenEl,
                    label: hiddenEl.dataset.guardLabel || humanizeName(name),
                });
            }
        });

        const controls = Array.from(
            form.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="file"]):not([type="reset"]), select, textarea')
        );

        controls.forEach((el) => {
            if (!isElementVisible(el)) return;

            const isConditionallyRequired = el.dataset.guardRequiredWhen
                ? conditionMatches(form, el.dataset.guardRequiredWhen)
                : false;
            const mustCheck = el.required || el.hasAttribute('data-guard-required') || isConditionallyRequired || form.dataset.guardAll === '1';

            if (!mustCheck) return;
            if (el.disabled && el.dataset.guardCheckDisabled !== '1') return;

            if (el.type === 'radio') {
                if (checkedRadioGroups.has(el.name)) return;
                checkedRadioGroups.add(el.name);
                const checked = form.querySelector(`input[type="radio"][name="${CSS.escape(el.name)}"]:checked`);
                if (!checked) {
                    missing.push({ el, label: getFieldLabel(el, form) });
                }
                return;
            }

            if (el.type === 'checkbox') {
                if (!el.checked) {
                    el.classList.add('is-ehr-missing');
                    missing.push({ el, label: getFieldLabel(el, form) });
                }
                return;
            }

            const val = String(el.value ?? '').trim();
            if (val === '' || el.disabled) {
                el.classList.add('is-ehr-missing');
                missing.push({ el, label: getFieldLabel(el, form) });
                return;
            }

            if (!el.checkValidity()) {
                el.classList.add('is-ehr-missing');
                const label = getFieldLabel(el, form);
                const reason = el.validity.tooShort
                    ? `${label} (min ${el.minLength} chars)`
                    : (el.validity.rangeUnderflow
                        ? `${label} (min ${el.min})`
                        : (el.validity.rangeOverflow ? `${label} (max ${el.max})` : `${label} (invalid)`));
                missing.push({ el, label: reason });
            }
        });

        return missing;
    };

    const buildSummaryRows = (form, fieldLabels = null) => {
        const rows = [];
        const seenGroups = new Set();
        const controls = Array.from(
            form.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="reset"]), select, textarea')
        );

        controls.forEach((el) => {
            if (el.disabled || el.hasAttribute('data-summary-skip')) return;
            if (el.name === '_token' || el.name === '_method') return;
            if (!isElementVisible(el)) return;

            if (el.type === 'radio') {
                if (seenGroups.has(el.name)) return;
                seenGroups.add(el.name);
                const checked = form.querySelector(`input[type="radio"][name="${CSS.escape(el.name)}"]:checked`);
                if (checked) {
                    rows.push({
                        label: humanizeName(el.name),
                        value: getFieldLabel(checked, form, fieldLabels),
                    });
                }
                return;
            }

            if (el.type === 'checkbox') {
                rows.push({
                    label: getFieldLabel(el, form, fieldLabels),
                    value: el.checked ? 'Yes' : 'No',
                });
                return;
            }

            if (el.type === 'file') {
                const count = el.files?.length || 0;
                if (count > 0) {
                    rows.push({
                        label: getFieldLabel(el, form, fieldLabels),
                        value: el.files[0].name,
                    });
                }
                return;
            }

            const raw = String(el.value ?? '').trim();
            if (raw === '') return;

            let displayValue = raw;
            if (el.type === 'password') {
                displayValue = '••••••••';
            } else if (el.tagName === 'SELECT') {
                displayValue = el.selectedOptions?.[0]?.textContent?.trim() || raw;
            }

            rows.push({
                label: getFieldLabel(el, form, fieldLabels),
                value: displayValue,
            });
        });

        if (rows.length === 0) {
            return '<div style="font-size: 12.5px; color: #5b6b92;">Ready to submit changes.</div>';
        }

        return `
            <table style="width:100%;border-collapse:collapse;font-size:12.5px;">
                <thead>
                    <tr>
                        <th style="text-align:left;padding:7px 10px;border:1px solid #e1e8f7;background:#f4f7ff;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.4px;color:#031273;width:42%;">Field</th>
                        <th style="text-align:left;padding:7px 10px;border:1px solid #e1e8f7;background:#f4f7ff;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.4px;color:#031273;">Entered Value</th>
                    </tr>
                </thead>
                <tbody>
                    ${rows.map(({ label, value }) => `
                        <tr>
                            <td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;font-weight:600;width:42%;color:#031273;">${escapeHtml(label)}</td>
                            <td style="padding:6px 10px;border:1px solid #e1e8f7;background:#fff;color:#364772;word-break:break-word;">${escapeHtml(value)}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        `;
    };

    const openValidationModal = (missing, options = {}) => {
        activeFocusTarget = missing[0]?.el || null;
        if (validationKicker) validationKicker.textContent = options.kicker || 'Incomplete Form';
        if (validationTitle) validationTitle.textContent = options.title || 'Please fill all boxes';
        if (validationDesc) validationDesc.textContent = options.subtitle || 'You need to fill these boxes before saving and submitting the details.';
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
        openBackdrop(validationModal, validationFocusBtn);
    };

    const confirmForm = (form, options = {}) => {
        activeConfirmForm = form;
        activeOnConfirm = typeof options.onConfirm === 'function' ? options.onConfirm : null;

        if (confirmKicker) confirmKicker.textContent = options.kicker || form.dataset.confirmKicker || 'Ready to Submit';
        if (confirmTitle) confirmTitle.textContent = options.title || form.dataset.confirmTitle || 'Confirm all details';
        if (confirmDesc) confirmDesc.textContent = options.subtitle || form.dataset.confirmSubtitle || 'All required boxes are filled. Please review the details listed below — are you sure you want to confirm and submit?';
        if (confirmBtnLabel) confirmBtnLabel.textContent = options.buttonText || form.dataset.confirmButton || 'Confirm & Submit';
        if (confirmSummary) {
            confirmSummary.innerHTML = options.summaryHtml || buildSummaryRows(form, options.fieldLabels || null);
        }

        openBackdrop(confirmModal, confirmSubmitBtn);
    };

    window.MOAFormGuard = {
        collectMissingFields,
        openValidationModal,
        confirmForm,
    };

    validationFocusBtn?.addEventListener('click', () => {
        closeBackdrop(validationModal, () => {
            if (activeFocusTarget && typeof activeFocusTarget.focus === 'function') {
                if (activeFocusTarget.type !== 'hidden') {
                    activeFocusTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    activeFocusTarget.focus({ preventScroll: true });
                }
            }
        });
    });

    validationModal.querySelectorAll('[data-close-shared-validation]').forEach((btn) => {
        btn.addEventListener('click', () => closeBackdrop(validationModal));
    });

    validationModal.addEventListener('click', (event) => {
        if (event.target === validationModal) closeBackdrop(validationModal);
    });

    confirmSubmitBtn?.addEventListener('click', () => {
        const targetForm = activeConfirmForm;
        const customConfirm = activeOnConfirm;
        closeBackdrop(confirmModal, () => {
            if (customConfirm) {
                customConfirm();
            } else if (targetForm) {
                targetForm.dataset.guardConfirmed = '1';
                targetForm.submit();
            }
        });
    });

    confirmModal.querySelectorAll('[data-close-shared-confirm]').forEach((btn) => {
        btn.addEventListener('click', () => closeBackdrop(confirmModal));
    });

    confirmModal.addEventListener('click', (event) => {
        if (event.target === confirmModal) closeBackdrop(confirmModal);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            if (!validationModal.hidden) closeBackdrop(validationModal);
            if (!confirmModal.hidden) closeBackdrop(confirmModal);
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('form[data-form-guard]').forEach((form) => {
            form.noValidate = true;

            const clearMissing = (event) => {
                if (event.target.classList?.contains('is-ehr-missing') && String(event.target.value ?? '').trim() !== '') {
                    event.target.classList.remove('is-ehr-missing');
                }
            };
            form.addEventListener('input', clearMissing);
            form.addEventListener('change', clearMissing);

            form.addEventListener('submit', (event) => {
                if (form.dataset.guardConfirmed === '1') {
                    return;
                }

                event.preventDefault();

                const missing = collectMissingFields(form);
                if (missing.length > 0) {
                    openValidationModal(missing, {
                        kicker: form.dataset.guardKicker,
                        title: form.dataset.guardTitle,
                        subtitle: form.dataset.guardSubtitle,
                    });
                    return;
                }

                confirmForm(form);
            });
        });
    });
})();
</script>
