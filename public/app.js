const modal = (name, open) => {
    const element = document.querySelector(`[data-modal="${name}"]`);
    if (!element) return;
    if (open) {
        document.querySelectorAll(".modal-backdrop").forEach((backdrop) => {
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
siteHeader?.querySelectorAll(".main-nav a, .header-actions button").forEach((item) =>
    item.addEventListener("click", closeMenu),
);
document.addEventListener("click", (event) => {
    if (siteHeader?.classList.contains("menu-open") && !siteHeader.contains(event.target)) {
        closeMenu();
    }
});

document
    .querySelectorAll("[data-open-auth]")
    .forEach((button) =>
        button.addEventListener("click", () => modal("auth", true)),
    );
if (new URLSearchParams(window.location.search).get("login") === "1") {
    modal("auth", true);
}
document.querySelectorAll("[data-auth-switch]").forEach((button) =>
    button.addEventListener("click", () => {
        document.querySelectorAll("[data-auth-view]").forEach((view) => {
            view.hidden = view.dataset.authView !== button.dataset.authSwitch;
        });
    }),
);
document.querySelectorAll("[data-auth-form]").forEach((form) =>
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        const type = form.dataset.authForm;
        const submit = form.querySelector('button[type="submit"]');
        const error = document.querySelector(`[data-auth-error="${type}"]`);
        const payload = Object.fromEntries(new FormData(form).entries());
        const defaultLabel = submit.textContent;
        error.hidden = true;
        submit.disabled = true;
        if (type === "login") {
            submit.innerHTML =
                '<span class="lds-ellipsis" role="status" aria-label="Logging in"><div></div><div></div><div></div><div></div></span>';
        }
        fetch(type === "register" ? "/auth/register" : "/auth/login", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-CSRF-TOKEN": document.querySelector(
                    'meta[name="csrf-token"]',
                ).content,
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
                if (!response.ok)
                    throw new Error(
                        Object.values(data.errors || {}).flat()[0] ||
                            data.message ||
                            "Unable to complete authentication.",
                    );
                if (type === "register") {
                    submit.textContent = "Account created";
                }
                window.location.assign(
                    type === "register"
                        ? "/register/verify"
                        : data.redirect || "/",
                );
            })
            .catch((requestError) => {
                error.textContent = requestError.message;
                error.hidden = false;
                submit.textContent = defaultLabel;
                submit.disabled = false;
            });
    }),
);
document.querySelectorAll("[data-close-modal]").forEach((button) =>
    button.addEventListener("click", () => {
        const backdrop = button.closest(".modal-backdrop");
        if (backdrop) {
            document.querySelectorAll(".modal-backdrop").forEach((item) => {
                item.hidden = true;
            });
            document.body.classList.remove("modal-open");
        }
    }),
);
document.querySelectorAll(".modal-backdrop").forEach((backdrop) =>
    backdrop.addEventListener("click", (event) => {
        if (event.target === backdrop) modal(backdrop.dataset.modal, false);
    }),
);
document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    const openBackdrop = document.querySelector(
        ".modal-backdrop:not([hidden])",
    );
    if (openBackdrop) modal(openBackdrop.dataset.modal, false);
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
