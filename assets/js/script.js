
/* =====================================
   CONFIRM DELETE
===================================== */

function confirmDelete() {
    return confirm(
        "Are you sure you want to delete this record?"
    );
}


/* =====================================
   CONFIRM LOGOUT
===================================== */

function confirmLogout() {
    return confirm(
        "Are you sure you want to logout?"
    );
}


/* =====================================
   SHOW / HIDE PASSWORD
===================================== */

function togglePassword(inputId) {

    const passwordInput = document.getElementById(inputId);

    if (!passwordInput) {
        return;
    }

    if (passwordInput.type === "password") {
        passwordInput.type = "text";
    } else {
        passwordInput.type = "password";
    }
}


/* =====================================
   FORM VALIDATION
===================================== */

function validatePassword() {

    const password = document.getElementById("password");
    const confirmPassword = document.getElementById("confirm_password");

    if (!password || !confirmPassword) {
        return true;
    }

    if (password.value !== confirmPassword.value) {

        alert("Passwords do not match!");

        return false;
    }

    return true;
}


/* =====================================
   ALERTS
   - Success messages fade out after 5 seconds.
   - Error messages stay until closed, so users don't miss them.
   - Every alert gets a close (x) button.
===================================== */

document.addEventListener("DOMContentLoaded", function () {

    const alerts = document.querySelectorAll(".alert");

    alerts.forEach(function (alert) {

        const closeButton = document.createElement("button");
        closeButton.type = "button";
        closeButton.className = "alert-close";
        closeButton.setAttribute("aria-label", "Close message");
        closeButton.innerHTML = "&times;";
        closeButton.addEventListener("click", function () {
            alert.remove();
        });
        alert.appendChild(closeButton);

        if (alert.classList.contains("alert-success")) {

            setTimeout(function () {

                alert.style.opacity = "0";

                setTimeout(function () {
                    alert.remove();
                }, 400);

            }, 5000);
        }

    });

});


/* =====================================
   SIDEBAR (mobile: slide-in menu)
===================================== */

document.addEventListener("DOMContentLoaded", function () {

    const toggle = document.querySelector(".nav-toggle");
    const sidebar = document.getElementById("sidebar");
    const backdrop = document.querySelector(".sidebar-backdrop");

    if (!toggle || !sidebar) {
        return;
    }

    function setOpen(isOpen) {
        document.body.classList.toggle("sidebar-open", isOpen);
        toggle.setAttribute("aria-expanded", isOpen ? "true" : "false");
        toggle.setAttribute("aria-label", isOpen ? "Close menu" : "Open menu");

        if (backdrop) {
            backdrop.hidden = !isOpen;
        }
    }

    toggle.addEventListener("click", function () {
        setOpen(!document.body.classList.contains("sidebar-open"));
    });

    if (backdrop) {
        backdrop.addEventListener("click", function () {
            setOpen(false);
        });
    }

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            setOpen(false);
        }
    });

});


/* =====================================
   CONFIRM POP-UP
   Replaces the browser's grey confirm() box.

   Usage in HTML (on a <form>, <button> or <a>):
     data-confirm="Are you sure?"        message (required)
     data-confirm-title="Delete Book"    title (optional)
     data-confirm-ok="Delete"            OK button text (optional)
     data-confirm-danger                 red OK button (optional)
===================================== */

const ConfirmDialog = (function () {

    let overlay = null;
    let onConfirm = null;
    let lastFocused = null;

    function build() {

        overlay = document.createElement("div");
        overlay.className = "modal-overlay";
        overlay.hidden = true;
        overlay.innerHTML =
            '<div class="modal" role="alertdialog" aria-modal="true" ' +
            'aria-labelledby="modal-title" aria-describedby="modal-message">' +
            '  <div class="modal-icon" aria-hidden="true"></div>' +
            '  <h3 id="modal-title"></h3>' +
            '  <p id="modal-message"></p>' +
            '  <div class="modal-actions">' +
            '    <button type="button" class="btn btn-secondary" data-modal-cancel>Cancel</button>' +
            '    <button type="button" class="btn" data-modal-ok>OK</button>' +
            '  </div>' +
            '</div>';

        document.body.appendChild(overlay);

        overlay.querySelector("[data-modal-cancel]").addEventListener("click", close);
        overlay.querySelector("[data-modal-ok]").addEventListener("click", function () {
            const callback = onConfirm;
            close();
            if (callback) {
                callback();
            }
        });

        // Click outside the box = cancel
        overlay.addEventListener("click", function (event) {
            if (event.target === overlay) {
                close();
            }
        });

        overlay.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                close();
            }

            // Keep Tab focus inside the pop-up
            if (event.key === "Tab") {
                const buttons = overlay.querySelectorAll("button");
                const first = buttons[0];
                const last = buttons[buttons.length - 1];

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        });
    }

    function open(options) {

        if (!overlay) {
            build();
        }

        const danger = !!options.danger;
        const okButton = overlay.querySelector("[data-modal-ok]");

        overlay.querySelector("#modal-title").textContent = options.title || "Please confirm";
        overlay.querySelector("#modal-message").textContent = options.message || "Are you sure?";
        overlay.querySelector(".modal-icon").textContent = danger ? "!" : "?";
        overlay.querySelector(".modal").classList.toggle("is-danger", danger);

        okButton.textContent = options.ok || "OK";
        okButton.className = "btn " + (danger ? "btn-danger" : "btn-primary");

        onConfirm = options.onConfirm;
        lastFocused = document.activeElement;

        overlay.hidden = false;
        document.body.classList.add("modal-open");

        // Focus Cancel for dangerous actions, OK otherwise
        (danger ? overlay.querySelector("[data-modal-cancel]") : okButton).focus();
    }

    function close() {

        if (!overlay) {
            return;
        }

        overlay.hidden = true;
        document.body.classList.remove("modal-open");
        onConfirm = null;

        if (lastFocused && lastFocused.focus) {
            lastFocused.focus();
        }
    }

    return { open: open, close: close };

})();

function confirmOptions(element, onConfirm) {
    return {
        message: element.getAttribute("data-confirm"),
        title: element.getAttribute("data-confirm-title"),
        ok: element.getAttribute("data-confirm-ok"),
        danger: element.hasAttribute("data-confirm-danger"),
        onConfirm: onConfirm
    };
}


/* =====================================
   CONFIRM ON LINKS AND BUTTONS
   e.g. Logout link, "Save changes" button
===================================== */

document.addEventListener("click", function (event) {

    const element = event.target.closest("a[data-confirm], button[data-confirm]");

    if (!element || element.dataset.confirmed === "yes") {
        return;
    }

    event.preventDefault();

    ConfirmDialog.open(confirmOptions(element, function () {

        if (element.tagName === "A") {
            window.location.href = element.href;
            return;
        }

        // A submit button: submit its form as if it was clicked
        element.dataset.confirmed = "yes";

        if (element.form) {
            submitForm(element.form, element);
        }

        delete element.dataset.confirmed;
    }));

});


/* =====================================
   FORMS: confirm + prevent double submit
   - Forms with data-confirm ask first.
   - After a POST form is sent, its buttons show "Processing..."
     and further clicks are ignored, so nothing is sent twice
     (e.g. paying twice, borrowing the same book twice).
===================================== */

function submitForm(form, submitter) {
    if (typeof form.requestSubmit === "function") {
        form.requestSubmit(submitter || undefined);
    } else {
        form.submit();
    }
}

document.addEventListener("submit", function (event) {

    const form = event.target;
    const submitter = event.submitter || null;

    // 1. Already sending: ignore extra clicks
    if (form.dataset.submitting === "yes") {
        event.preventDefault();
        return;
    }

    // 2. Ask for confirmation first
    if (form.hasAttribute("data-confirm") && form.dataset.confirmed !== "yes") {

        event.preventDefault();

        ConfirmDialog.open(confirmOptions(form, function () {
            form.dataset.confirmed = "yes";
            submitForm(form, submitter);
        }));

        return;
    }

    delete form.dataset.confirmed;

    // 3. Only POST forms change data; search (GET) forms are left alone
    if ((form.getAttribute("method") || "get").toLowerCase() !== "post") {
        return;
    }

    form.dataset.submitting = "yes";

    // Show a spinner on the clicked button. We do NOT disable buttons,
    // because a disabled button's name/value would not be sent to PHP.
    const buttons = form.querySelectorAll("button[type=submit], button:not([type]), input[type=submit]");

    buttons.forEach(function (button) {
        button.classList.add("is-busy");
        button.setAttribute("aria-disabled", "true");
    });

    const clicked = submitter || buttons[0];

    if (clicked && clicked.tagName === "BUTTON") {
        clicked.dataset.originalHtml = clicked.innerHTML;
        clicked.innerHTML = '<span class="spinner" aria-hidden="true"></span> Processing...';
    }

});

// When the user comes back with the browser's Back button,
// the page may be restored from cache: reset the buttons.
window.addEventListener("pageshow", function () {

    document.querySelectorAll("form[data-submitting]").forEach(function (form) {
        delete form.dataset.submitting;
    });

    document.querySelectorAll(".is-busy").forEach(function (button) {
        button.classList.remove("is-busy");
        button.removeAttribute("aria-disabled");

        if (button.dataset.originalHtml) {
            button.innerHTML = button.dataset.originalHtml;
            delete button.dataset.originalHtml;
        }
    });

});


/* =====================================
   PRINT RECEIPT
===================================== */

function printReceipt() {
    window.print();
}


/* =====================================
   SHOW / HIDE PASSWORD (eye button)
   Every password box on every page gets an eye button automatically.
===================================== */

document.addEventListener("DOMContentLoaded", function () {

    const eyeOpen =
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
        '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';

    const eyeClosed =
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
        '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-6.5 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94"/>' +
        '<path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19"/>' +
        '<path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>';

    document.querySelectorAll('input[type="password"]').forEach(function (input) {

        if (input.closest(".password-field")) {
            return;
        }

        // Wrap the input so the button can sit inside it on the right.
        const wrapper = document.createElement("span");
        wrapper.className = "password-field";
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        const button = document.createElement("button");
        button.type = "button";
        button.className = "password-toggle";
        button.setAttribute("aria-label", "Show password");
        button.setAttribute("aria-pressed", "false");
        button.innerHTML = eyeOpen;
        wrapper.appendChild(button);

        button.addEventListener("click", function () {
            const show = input.type === "password";

            input.type = show ? "text" : "password";
            button.innerHTML = show ? eyeClosed : eyeOpen;
            button.setAttribute("aria-label", show ? "Hide password" : "Show password");
            button.setAttribute("aria-pressed", show ? "true" : "false");

            // Keep the cursor in the box.
            input.focus();
        });
    });

    // Hide the password again before the form is sent.
    document.addEventListener("submit", function (event) {
        event.target.querySelectorAll(".password-field input").forEach(function (input) {
            input.type = "password";
        });
    }, true);

});


/* =====================================
   PHOTO VIEWER (book photos, issue photos ...)
   Usage:
   <button class="thumb" data-gallery='["a.jpg","b.jpg"]' data-gallery-title="The King">
   Click opens a full-screen viewer with previous / next (also arrow keys, Esc).
===================================== */

(function () {

    let modal = null;
    let photos = [];
    let index = 0;
    let title = "";
    let lastFocus = null;

    function build() {
        modal = document.createElement("div");
        modal.className = "gallery-modal";
        modal.hidden = true;
        modal.setAttribute("role", "dialog");
        modal.setAttribute("aria-modal", "true");
        modal.innerHTML =
            '<img alt="">' +
            '<button type="button" class="gallery-btn gallery-close" aria-label="Close">&times;</button>' +
            '<button type="button" class="gallery-btn gallery-prev" aria-label="Previous photo">&#10094;</button>' +
            '<button type="button" class="gallery-btn gallery-next" aria-label="Next photo">&#10095;</button>' +
            '<div class="gallery-caption"></div>';
        document.body.appendChild(modal);

        modal.addEventListener("click", function (event) {
            if (event.target === modal || event.target.closest(".gallery-close")) {
                close();
            } else if (event.target.closest(".gallery-prev")) {
                show(index - 1);
            } else if (event.target.closest(".gallery-next")) {
                show(index + 1);
            }
        });
    }

    function show(newIndex) {
        index = (newIndex + photos.length) % photos.length;

        const many = photos.length > 1;
        modal.querySelector("img").src = photos[index];
        modal.querySelector("img").alt = title;
        modal.querySelector(".gallery-prev").hidden = !many;
        modal.querySelector(".gallery-next").hidden = !many;
        modal.querySelector(".gallery-caption").textContent =
            (title ? title + "  ·  " : "") + "Photo " + (index + 1) + " of " + photos.length;
    }

    function open(list, start, caption) {
        if (!modal) {
            build();
        }

        photos = list;
        title = caption || "";
        lastFocus = document.activeElement;
        show(start || 0);
        modal.hidden = false;
        modal.querySelector(".gallery-close").focus();
    }

    function close() {
        modal.hidden = true;
        modal.querySelector("img").removeAttribute("src");

        if (lastFocus) {
            lastFocus.focus();
        }
    }

    document.addEventListener("click", function (event) {
        const trigger = event.target.closest("[data-gallery]");

        if (!trigger) {
            return;
        }

        event.preventDefault();

        let list = [];

        try {
            list = JSON.parse(trigger.dataset.gallery);
        } catch (e) {
            list = [];
        }

        if (list.length) {
            open(list, parseInt(trigger.dataset.galleryStart || "0", 10), trigger.dataset.galleryTitle);
        }
    });

    document.addEventListener("keydown", function (event) {
        if (!modal || modal.hidden) {
            return;
        }

        if (event.key === "Escape") close();
        if (event.key === "ArrowLeft") show(index - 1);
        if (event.key === "ArrowRight") show(index + 1);
    });

})();


/* =====================================
   PHOTO PICKER PREVIEW (Add / Edit Book)
   Shows the chosen picture straight away in its slot.
===================================== */

document.addEventListener("change", function (event) {
    const input = event.target;

    if (!input.matches('.photo-slot input[type="file"]')) {
        return;
    }

    const preview = document.querySelector('[data-photo-preview-for="' + input.id + '"]');

    if (!preview) {
        return;
    }

    if (!preview.dataset.original) {
        preview.dataset.original = preview.innerHTML;
    }

    const file = input.files && input.files[0];

    if (!file) {
        preview.innerHTML = preview.dataset.original;
        return;
    }

    const img = document.createElement("img");
    img.alt = "";
    img.src = URL.createObjectURL(file);
    preview.innerHTML = "";
    preview.appendChild(img);

    // A new photo replaces the old one, so "Remove" no longer applies.
    const remove = input.parentNode.querySelector(".photo-remove input");
    if (remove) {
        remove.checked = false;
    }
});
