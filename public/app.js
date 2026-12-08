const modal = (name, open) => {
    const element = document.querySelector(`[data-modal="${name}"]`);
    if (!element) return;
    if (open) {
        document.querySelectorAll(".modal-backdrop[data-modal]").forEach((backdrop) => {
            if (backdrop !== element) backdrop.hidden = true;
        });
    }
    element.hidden = !open;
    document.body.classList.toggle("modal-open", open);
};

const siteHeader = document.querySelector(".site-header");
const menuToggle = document.querySelector("[data-menu-toggle]");
const closeMenu = () => {
    siteHeader?.classList.remove("menu-open");
    menuToggle?.setAttribute("aria-expanded", "false");
    menuToggle?.setAttribute("aria-label", "Open menu");
};

menuToggle?.addEventListener("click", () => {
    const isOpen = siteHeader?.classList.toggle("menu-open") ?? false;
    menuToggle.setAttribute("aria-expanded", String(isOpen));
    menuToggle.setAttribute("aria-label", isOpen ? "Close menu" : "Open menu");
});
siteHeader?.querySelectorAll(".main-nav a, .header-actions button, .header-actions a").forEach((item) =>
    item.addEventListener("click", closeMenu),
);
document.addEventListener("click", (event) => {
    if (siteHeader?.classList.contains("menu-open") && !siteHeader.contains(event.target)) {
        closeMenu();
    }
});

const authModalBox = document.querySelector(".auth-modal");

const setPasswordToggleState = (toggle, visible) => {
    const icon = toggle.querySelector("i.bx");
    if (icon) {
        icon.classList.toggle("bx-eye", visible);
        icon.classList.toggle("bx-eye-closed", !visible);
    }
    toggle.setAttribute("aria-label", visible ? "Hide password" : "Show password");
    toggle.setAttribute("aria-pressed", String(visible));
};

const resetPasswordToggles = (scope) => {
    scope?.querySelectorAll("[data-password-toggle]").forEach((toggle) => {
        const input = toggle.closest(".password-field")?.querySelector("input");
        if (input) input.type = "password";
        setPasswordToggleState(toggle, false);
    });
};

const clearAuthFeedback = (viewName) => {
    const errorEl = document.querySelector(`[data-auth-error="${viewName}"]`);
    if (errorEl) {
        errorEl.hidden = true;
        errorEl.textContent = "";
    }
    const successEl = document.querySelector(`[data-auth-success="${viewName}"]`);
    if (successEl) {
        successEl.hidden = true;
        successEl.textContent = "";
    }
    const duplicateNote = document.querySelector(`[data-auth-duplicate-note="${viewName}"]`);
    if (duplicateNote) duplicateNote.hidden = true;
    const banner = document.querySelector(`[data-auth-banner="${viewName}"]`);
    if (banner) banner.hidden = true;
};

const switchAuthView = (viewName, { clearFeedback = true } = {}) => {
    const target = viewName || "login";
    if (authModalBox) {
        authModalBox.dataset.authActive = target;
        authModalBox.scrollTop = 0;
        resetPasswordToggles(authModalBox);
    }
    document.querySelectorAll("[data-auth-view]").forEach((view) => {
        view.hidden = view.dataset.authView !== target;
    });
    if (clearFeedback) {
        clearAuthFeedback(target);
    }
};

document.querySelectorAll("[data-open-auth]").forEach((button) =>
    button.addEventListener("click", (event) => {
        event.preventDefault();
        const targetView = button.dataset.openAuth || "login";
        switchAuthView(targetView, { clearFeedback: true });
        modal("auth", true);
    }),
);

const urlAuthParams = new URLSearchParams(window.location.search);
const isSessionReplaced = urlAuthParams.get("session_replaced") === "1";
if (urlAuthParams.get("register") === "1") {
    switchAuthView("register", { clearFeedback: false });
    modal("auth", true);
} else if (urlAuthParams.get("forgot-password") === "1") {
    switchAuthView("forgot", { clearFeedback: true });
    modal("auth", true);
} else if (urlAuthParams.get("staff-login") === "1") {
    clearAuthFeedback("staff-login");
    modal("staff-auth", true);
} else if (urlAuthParams.get("login") === "1" || isSessionReplaced) {
    switchAuthView("login", { clearFeedback: !isSessionReplaced });
    modal("auth", true);
}

document.querySelectorAll("[data-open-staff-login]").forEach((button) =>
    button.addEventListener("click", () => {
        resetPasswordToggles(document.querySelector('[data-modal="auth"]'));
        document.querySelectorAll("[data-session-replaced-banner]").forEach((el) => {
            el.hidden = true;
        });
        clearAuthFeedback("staff-login");
        modal("staff-auth", true);
    }),
);

document.querySelectorAll("[data-staff-to-auth]").forEach((button) =>
    button.addEventListener("click", () => {
        resetPasswordToggles(document.querySelector('[data-modal="staff-auth"]'));
        const target = button.dataset.staffToAuth || "login";
        switchAuthView(target, { clearFeedback: true });
        modal("auth", true);
    }),
);

document.querySelectorAll("[data-auth-switch]").forEach((button) =>
    button.addEventListener("click", () => {
        switchAuthView(button.dataset.authSwitch || "login", { clearFeedback: true });
    }),
);

document.querySelectorAll("[data-password-toggle]").forEach((toggle) =>
    toggle.addEventListener("click", () => {
        const input = toggle.closest(".password-field")?.querySelector("input");
        if (!input) return;
        const willShow = input.type === "password";
        input.type = willShow ? "text" : "password";
        setPasswordToggleState(toggle, willShow);
    }),
);

document.querySelectorAll("[data-phone-11]").forEach((phoneInput) => {
    const sanitizePhone = () => {
        const cleaned = String(phoneInput.value || "").replace(/\D+/g, "").slice(0, 11);
        if (phoneInput.value !== cleaned) {
            phoneInput.value = cleaned;
        }
    };
    phoneInput.addEventListener("input", sanitizePhone);
    phoneInput.addEventListener("change", sanitizePhone);
});

const regPasswordInput = document.querySelector('[data-auth-form="register"] [data-password]');
const regPasswordConfirmInput = document.querySelector('[data-auth-form="register"] [data-password-confirm]');
const regPhoneInput = document.querySelector('[data-auth-form="register"] [data-phone-11]');
const passwordRules = {
    length: (value) => value.length >= 8,
    uppercase: (value) => /[A-Z]/.test(value),
    number: (value) => /[0-9]/.test(value),
    special: (value) => /[^A-Za-z0-9]/.test(value),
};

regPasswordInput?.addEventListener("input", () => {
    let allValid = true;
    Object.entries(passwordRules).forEach(([name, check]) => {
        const passed = check(regPasswordInput.value);
        if (!passed) allValid = false;
        document
            .querySelector(`[data-auth-form="register"] [data-rule="${name}"]`)
            ?.classList.toggle("is-valid", passed);
    });
    document
        .querySelector('[data-auth-form="register"] [data-password-strength]')
        ?.classList.toggle("is-all-valid", allValid);
});

const regFormEl = document.querySelector('[data-auth-form="register"]');
if (regFormEl) {
    const clearMissing = (event) => {
        if (
            event.target.classList?.contains("is-ehr-missing") &&
            String(event.target.value ?? "").trim() !== ""
        ) {
            event.target.classList.remove("is-ehr-missing");
        }
    };
    regFormEl.addEventListener("input", clearMissing);
    regFormEl.addEventListener("change", clearMissing);
}

const submitAuthForm = (form, type) => {
    const submit = form.querySelector('button[type="submit"]');
    const error = document.querySelector(`[data-auth-error="${type}"]`);
    const success = document.querySelector(`[data-auth-success="${type}"]`);
    const banner = document.querySelector(`[data-auth-banner="${type}"]`);
    const bannerText = document.querySelector(`[data-auth-banner-text="${type}"]`);
    const bannerActions = document.querySelector(`[data-auth-banner-actions="${type}"]`);
    const duplicateNote = document.querySelector(`[data-auth-duplicate-note="${type}"]`);
    const payload = Object.fromEntries(new FormData(form).entries());
    const defaultLabel = submit.dataset.defaultLabel || submit.textContent;
    submit.dataset.defaultLabel = defaultLabel;

    if (error) error.hidden = true;
    if (success) success.hidden = true;
    if (banner) banner.hidden = true;
    if (duplicateNote) duplicateNote.hidden = true;

    submit.disabled = true;
    if (type === "login" || type === "staff-login") {
        submit.innerHTML =
            '<span class="lds-ellipsis" role="status" aria-label="Logging in"><div></div><div></div><div></div><div></div></span>';
    } else if (type === "register") {
        submit.textContent = "Creating account…";
    } else if (type === "forgot") {
        submit.textContent = "Sending reset link…";
    }

    const endpoint =
        type === "register"
            ? "/auth/register"
            : type === "forgot"
              ? "/auth/forgot-password"
              : "/auth/login";

    fetch(endpoint, {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
            "ngrok-skip-browser-warning": "true",
        },
        credentials: "same-origin",
        body: JSON.stringify(payload),
    })
        .then(async (response) => {
            const contentType = response.headers.get("content-type") || "";
            const data = contentType.includes("application/json")
                ? await response.json()
                : {
                      message:
                          "The server returned an unexpected response. Please refresh and try again.",
                  };
            if (!response.ok) {
                const err = new Error(
                    Object.values(data.errors || {}).flat()[0] ||
                        data.message ||
                        "Unable to complete request.",
                );
                err.errors = data.errors || {};
                throw err;
            }
            if (type === "forgot") {
                if (success) {
                    success.textContent =
                        data.message ||
                        "If an account exists with that email, a reset link has been sent.";
                    success.hidden = false;
                }
                form.reset();
                submit.textContent = defaultLabel;
                submit.disabled = false;
                return;
            }
            if (type === "register") {
                submit.textContent = "Account created";
            }
            window.location.assign(
                type === "register"
                    ? data.redirect || "/register/verify"
                    : data.redirect || "/",
            );
        })
        .catch((requestError) => {
            const errors = requestError.errors || {};
            if (type === "register" && errors.duplicate_account && banner && bannerText) {
                bannerText.textContent = Array.isArray(errors.duplicate_account)
                    ? errors.duplicate_account[0]
                    : errors.duplicate_account;
                if (bannerActions) bannerActions.hidden = false;
                banner.hidden = false;
                if (authModalBox) authModalBox.scrollTop = 0;
            } else {
                if (error) {
                    error.textContent = requestError.message;
                    error.hidden = false;
                }
                if (type === "register" && (errors.email || errors.phone) && duplicateNote) {
                    duplicateNote.hidden = false;
                }
            }
            if (type === "register" && window.turnstile) {
                window.turnstile.reset();
            }
            submit.textContent = defaultLabel;
            submit.disabled = false;
        });
};

document.querySelectorAll("[data-auth-form]").forEach((form) =>
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        const type = form.dataset.authForm;

        if (type === "register") {
            if (window.MOAFormGuard) {
                const missing = window.MOAFormGuard.collectMissingFields(form);

                if (regPhoneInput) {
                    const phoneDigits = String(regPhoneInput.value || "").replace(/\D+/g, "");
                    if (
                        regPhoneInput.value.trim() !== "" &&
                        phoneDigits.length !== 11 &&
                        !missing.some((m) => m.el === regPhoneInput)
                    ) {
                        regPhoneInput.classList.add("is-ehr-missing");
                        missing.push({
                            el: regPhoneInput,
                            label: "Mobile number (must be exactly 11 digits)",
                        });
                    }
                }

                if (regPasswordInput && regPasswordInput.value.trim() !== "") {
                    const passesAllRules = Object.values(passwordRules).every((check) =>
                        check(regPasswordInput.value),
                    );
                    if (!passesAllRules && !missing.some((m) => m.el === regPasswordInput)) {
                        regPasswordInput.classList.add("is-ehr-missing");
                        missing.push({
                            el: regPasswordInput,
                            label: "Password (8+ chars, uppercase, number, special char)",
                        });
                    }
                }

                if (
                    regPasswordConfirmInput &&
                    regPasswordConfirmInput.value.trim() !== "" &&
                    regPasswordInput &&
                    regPasswordConfirmInput.value !== regPasswordInput.value
                ) {
                    regPasswordConfirmInput.classList.add("is-ehr-missing");
                    missing.push({
                        el: regPasswordConfirmInput,
                        label: "Confirm password (must match Password)",
                    });
                }

                if (missing.length > 0) {
                    window.MOAFormGuard.openValidationModal(missing, {
                        kicker: "Incomplete Account Registration",
                        title: "Please fill all boxes",
                        subtitle:
                            "You need to fill these boxes properly before continuing to account verification.",
                    });
                    return;
                }

                window.MOAFormGuard.confirmForm(form, {
                    kicker: "Ready to Create Account",
                    title: "Confirm your account details",
                    subtitle:
                        "All required boxes are filled. Please verify your registration details below — are you sure you want to continue to verification?",
                    buttonText: "Confirm & Continue to Verification",
                    onConfirm: () => submitAuthForm(form, "register"),
                });
                return;
            }
        }

        if (!form.reportValidity()) return;
        submitAuthForm(form, type);
    }),
);
document.querySelectorAll("[data-close-modal]").forEach((button) =>
    button.addEventListener("click", () => {
        const backdrop = button.closest(".modal-backdrop");
        if (backdrop) {
            document.querySelectorAll(".modal-backdrop[data-modal]").forEach((item) => {
                item.hidden = true;
            });
            document.body.classList.remove("modal-open");
            resetPasswordToggles(backdrop);
        }
    }),
);
document.querySelectorAll(".modal-backdrop[data-modal]").forEach((backdrop) =>
    backdrop.addEventListener("click", (event) => {
        if (event.target === backdrop) {
            modal(backdrop.dataset.modal, false);
            resetPasswordToggles(backdrop);
        }
    }),
);
document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    if (
        document.querySelector(
            "#shared_form_validation_modal:not([hidden]), #shared_form_confirm_modal:not([hidden])",
        )
    ) {
        return;
    }
    const openBackdrop = document.querySelector(
        ".modal-backdrop[data-modal]:not([hidden])",
    );
    if (openBackdrop) {
        modal(openBackdrop.dataset.modal, false);
        resetPasswordToggles(openBackdrop);
    }
});

document.querySelectorAll(".filter").forEach((filter) =>
    filter.addEventListener("click", () => {
        document
            .querySelectorAll(".filter")
            .forEach((item) => item.classList.remove("active"));
        filter.classList.add("active");
        const selected = filter.dataset.filter;
        document.querySelectorAll(".product-card").forEach((card) => {
            card.hidden =
                selected !== "all" &&
                !card.dataset.category.split(" ").includes(selected);
        });
    }),
);
document.querySelectorAll(".heart").forEach((heart) =>
    heart.addEventListener("click", () => {
        heart.classList.toggle("saved");
        heart.textContent = heart.classList.contains("saved") ? "♥" : "♡";
    }),
);

document.querySelectorAll('a[href="#home"], a[href="/#home"]').forEach((link) =>
    link.addEventListener("click", (event) => {
        if (window.location.pathname === "/") {
            event.preventDefault();
            window.scrollTo({ top: 0, behavior: "smooth" });
            if (window.location.hash !== "#home") {
                history.replaceState(null, "", "#home");
            }
        }
    }),
);

document.querySelectorAll('a[href="#about"], a[href="/#about"]').forEach((link) =>
    link.addEventListener("click", (event) => {
        if (window.location.pathname === "/") {
            event.preventDefault();
            document.querySelector("#about")?.scrollIntoView({ behavior: "smooth" });
            if (window.location.hash !== "#about") {
                history.replaceState(null, "", "#about");
            }
        }
    }),
);

document.querySelectorAll('a[href="#mission-vission"], a[href="/#mission-vission"]').forEach((link) =>
    link.addEventListener("click", (event) => {
        if (window.location.pathname === "/") {
            event.preventDefault();
            window.scrollTo({ top: 825, behavior: "smooth" });
            if (window.location.hash !== "#mission-vission") {
                history.replaceState(null, "", "#mission-vission");
            }
        }
    }),
);
