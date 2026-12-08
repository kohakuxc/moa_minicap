    <div class="modal-backdrop req-modal-backdrop" data-patient-notif-modal hidden>
        <section class="modal req-modal" role="dialog" aria-modal="true" aria-labelledby="patient_notif_modal_title"
            aria-describedby="patient_notif_modal_message" style="max-width: 480px;">
            <button class="modal-close" type="button" data-close-patient-notif aria-label="Close notification">&times;</button>
            <div class="req-modal-kicker" data-patient-notif-kicker>
                <i class="bx bx-bell"></i> <span>Clinic Notification</span>
            </div>
            <h2 id="patient_notif_modal_title" data-patient-notif-title style="margin-bottom: 4px;">Notification</h2>
            <small data-patient-notif-time style="display: block; color: var(--moa-slate, #6b7280); font-size: 12px; margin-bottom: 12px;"></small>

            <div class="req-modal-summary" style="margin-bottom: 12px;">
                <p id="patient_notif_modal_message" data-patient-notif-message style="margin: 0; font-size: 13.5px; line-height: 1.55; color: #1f2937;"></p>
                <div data-patient-notif-reason-box hidden style="margin-top: 10px; padding: 8px 10px; border-radius: 6px; background: #fff6f5; border: 1px solid #fecaca; color: #7a2d23; font-size: 12.5px;">
                    <strong>Reason:</strong> <span data-patient-notif-reason></span>
                </div>
            </div>

            <div class="req-modal-actions">
                <button type="button" class="button button-quiet" data-close-patient-notif>Close</button>
                <a href="{{ route('dashboard', [], false) }}" class="button button-teal" data-patient-notif-action>
                    <i class="bx bx-right-arrow-alt"></i> <span data-patient-notif-action-label>View</span>
                </a>
            </div>
        </section>
    </div>

    <div class="modal-backdrop logout-modal-backdrop" data-logout-modal hidden>
        <section class="modal logout-modal" role="dialog" aria-modal="true" aria-labelledby="logout-title"
            aria-describedby="logout-description">
            <button class="modal-close" type="button" data-close-logout aria-label="Close logout dialog">×</button>
            <h2 id="logout-title">Leave the portal?</h2>
            <p id="logout-description">You will need to sign in again to manage your appointments and care history.</p>
            <div class="logout-actions">
                <button class="button button-quiet" type="button" data-close-logout>Stay signed in</button>
                <form method="POST" action="{{ route('auth.logout', [], false) }}">@csrf<button
                        class="button button-dark" type="submit">Log out</button></form>
            </div>
        </section>
    </div>
    <script>
        @if($bindMenu ?? true)const topbar = document.querySelector('[data-topbar]'); const menuToggle = document.querySelector('[data-menu-toggle]'); menuToggle?.addEventListener('click', () => { const open = topbar.classList.toggle('menu-open'); menuToggle.setAttribute('aria-expanded', open); });@endif
        const accountMenu = document.querySelector('[data-account-menu]');
        const notifMenu = document.querySelector('[data-notif-menu]');
        accountMenu?.addEventListener('toggle', () => { if (accountMenu.open) notifMenu?.removeAttribute('open'); });
        notifMenu?.addEventListener('toggle', () => { if (notifMenu.open) accountMenu?.removeAttribute('open'); });
        document.addEventListener('click', (event) => {
            if (accountMenu && !accountMenu.contains(event.target)) accountMenu.removeAttribute('open');
            if (notifMenu && !notifMenu.contains(event.target)) notifMenu.removeAttribute('open');
        });
        const notifModal = document.querySelector('[data-patient-notif-modal]');
        const closeNotifModal = () => {
            if (!notifModal || notifModal.hidden) return;
            notifModal.classList.remove('is-open');
            document.body.style.overflow = '';
            window.setTimeout(() => {
                if (!notifModal.classList.contains('is-open')) notifModal.hidden = true;
            }, 220);
        };
        const syncUnreadBadges = (unreadCount) => {
            const bellDot = document.querySelector('[data-notif-unread-dot]');
            const countPill = document.querySelector('.notif-count-pill');
            const markAllBtn = document.querySelector('.notif-mark-all-btn');
            if (unreadCount <= 0) {
                bellDot?.remove();
                countPill?.remove();
                markAllBtn?.closest('form')?.remove();
            } else if (countPill) {
                countPill.textContent = `${unreadCount} unread`;
            }
        };
        const openNotifModal = (trigger) => {
            if (!notifModal || !trigger) return;
            const titleEl = notifModal.querySelector('[data-patient-notif-title]');
            const timeEl = notifModal.querySelector('[data-patient-notif-time]');
            const msgEl = notifModal.querySelector('[data-patient-notif-message]');
            const reasonBox = notifModal.querySelector('[data-patient-notif-reason-box]');
            const reasonEl = notifModal.querySelector('[data-patient-notif-reason]');
            const kickerEl = notifModal.querySelector('[data-patient-notif-kicker]');
            const actionLink = notifModal.querySelector('[data-patient-notif-action]');
            const actionLabelEl = notifModal.querySelector('[data-patient-notif-action-label]');

            const isCancelled = trigger.dataset.notifStatus === 'cancelled';
            if (titleEl) titleEl.textContent = trigger.dataset.notifTitle || 'Clinic Notification';
            if (timeEl) timeEl.textContent = trigger.dataset.notifTime || '';
            if (msgEl) msgEl.textContent = trigger.dataset.notifMessage || '';

            const reason = (trigger.dataset.notifReason || '').trim();
            if (reasonBox && reasonEl) {
                reasonBox.hidden = reason === '';
                reasonEl.textContent = reason;
            }

            if (kickerEl) {
                kickerEl.innerHTML = isCancelled
                    ? '<i class="bx bx-calendar-x"></i> <span>Appointment Update</span>'
                    : '<i class="bx bx-calendar-check"></i> <span>Clinic Notification</span>';
            }

            if (actionLink && trigger.dataset.notifActionUrl) {
                actionLink.setAttribute('href', trigger.dataset.notifActionUrl);
            }
            if (actionLabelEl && trigger.dataset.notifActionLabel) {
                actionLabelEl.textContent = trigger.dataset.notifActionLabel;
            }

            notifMenu?.removeAttribute('open');
            notifModal.hidden = false;
            document.body.style.overflow = 'hidden';
            requestAnimationFrame(() => {
                notifModal.classList.add('is-open');
                notifModal.querySelector('[data-close-patient-notif]:not(.modal-close)')?.focus();
            });

            if (trigger.dataset.notifUnread === '1' && trigger.dataset.notifReadUrl) {
                trigger.dataset.notifUnread = '0';
                trigger.classList.remove('is-unread');
                trigger.querySelector('[data-notif-item-dot]')?.remove();
                trigger.querySelector('.notif-mark-read-btn')?.closest('form')?.remove();

                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                fetch(trigger.dataset.notifReadUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                    },
                })
                    .then((res) => (res.ok ? res.json() : null))
                    .then((payload) => {
                        if (payload && typeof payload.unread_count === 'number') {
                            syncUnreadBadges(payload.unread_count);
                        }
                    })
                    .catch(() => {});
            }
        };
        document.querySelectorAll('[data-notif-trigger]').forEach((item) => {
            item.addEventListener('click', (event) => {
                if (event.target.closest('form, button, a')) return;
                openNotifModal(item);
            });
            item.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    openNotifModal(item);
                }
            });
        });
        notifModal?.querySelectorAll('[data-close-patient-notif]').forEach((btn) => btn.addEventListener('click', closeNotifModal));
        notifModal?.addEventListener('click', (event) => { if (event.target === notifModal) closeNotifModal(); });

        const logoutModal = document.querySelector('[data-logout-modal]'); const logoutTrigger = document.querySelector('[data-open-logout]'); const closeLogout = () => { logoutModal.hidden = true; logoutTrigger?.focus(); }; logoutTrigger?.addEventListener('click', () => { accountMenu?.removeAttribute('open'); notifMenu?.removeAttribute('open'); logoutModal.hidden = false; logoutModal.querySelector('[data-close-logout]')?.focus(); }); logoutModal?.querySelectorAll('[data-close-logout]').forEach((button) => button.addEventListener('click', closeLogout)); logoutModal?.addEventListener('click', (event) => { if (event.target === logoutModal) closeLogout(); }); document.addEventListener('keydown', (event) => { if (event.key === 'Escape') { if (notifModal && !notifModal.hidden) closeNotifModal(); else if (logoutModal && !logoutModal.hidden) closeLogout(); else { accountMenu?.removeAttribute('open'); notifMenu?.removeAttribute('open'); } } });
    </script>
