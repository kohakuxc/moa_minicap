@auth
<div class="modal-backdrop logout-modal-backdrop" id="single_session_displaced_modal" hidden style="z-index: 9999;">
    <section class="modal logout-modal" role="dialog" aria-modal="true" aria-labelledby="single_session_displaced_title" aria-describedby="single_session_displaced_desc" style="max-width: 440px;">
        <div style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: #FEE2E2; color: #991B1B; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 10px;">
            <i class="bx bx-shield-x"></i> Session Ended
        </div>
        <h2 id="single_session_displaced_title" style="margin-top: 0;">Signed Out on This Device</h2>
        <p id="single_session_displaced_desc" style="color: #44403C; line-height: 1.55;">
            {{ \App\Http\Middleware\EnforceSingleSession::DISPLACED_MESSAGE }}
        </p>
        <div class="logout-actions" style="margin-top: 18px;">
            <a href="/?login=1&session_replaced=1" id="single_session_login_btn" class="button button-teal">
                <i class="bx bx-log-in"></i> Log in Again
            </a>
        </div>
    </section>
</div>

<script>
(() => {
    if (window.__moaSingleSessionGuardActive) return;
    window.__moaSingleSessionGuardActive = true;

    const modalEl = document.getElementById('single_session_displaced_modal');
    const descEl = document.getElementById('single_session_displaced_desc');
    const loginBtn = document.getElementById('single_session_login_btn');
    if (!modalEl) return;

    let displaced = false;
    let pollTimer = null;

    const showDisplacedModal = (message, redirectUrl) => {
        if (displaced) return;
        displaced = true;
        if (pollTimer) {
            window.clearInterval(pollTimer);
            pollTimer = null;
        }
        if (descEl && message) descEl.textContent = message;
        if (loginBtn && redirectUrl) loginBtn.setAttribute('href', redirectUrl);
        modalEl.hidden = false;
        modalEl.classList.add('is-open');
        document.body.style.overflow = 'hidden';
        loginBtn?.focus();
    };

    const checkSession = async () => {
        if (displaced) return;
        try {
            const response = await fetch('{{ route('auth.session-status', [], false) }}', {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                cache: 'no-store',
            });
            if (response.status === 401) {
                const payload = await response.json().catch(() => ({}));
                if (payload.replaced) {
                    showDisplacedModal(payload.message, payload.redirect);
                }
            }
        } catch (_) {
            // Ignore transient network errors; next check or navigation will verify session.
        }
    };

    pollTimer = window.setInterval(checkSession, 5000);
    window.addEventListener('focus', checkSession);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            checkSession();
        }
    });
})();
</script>
@endauth
