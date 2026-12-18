/**
 * BankSphere — Lightweight Client-Side Form Validation Helpers
 *
 * Complements (never replaces) server-side validation and CSRF checks.
 */

document.addEventListener('DOMContentLoaded', () => {
    const forms = document.querySelectorAll('form[data-validate-form]');

    forms.forEach((form) => {
        const passwordInput = form.querySelector('[data-password-source]');
        const confirmInput = form.querySelector('[data-password-confirm]');

        function syncPasswordMatch() {
            if (!passwordInput || !confirmInput) return;
            if (confirmInput.value !== '' && passwordInput.value !== confirmInput.value) {
                confirmInput.setCustomValidity('Passwords do not match.');
            } else {
                confirmInput.setCustomValidity('');
            }
        }

        if (passwordInput && confirmInput) {
            passwordInput.addEventListener('input', syncPasswordMatch);
            confirmInput.addEventListener('input', syncPasswordMatch);
        }

        form.addEventListener('submit', (event) => {
            syncPasswordMatch();
            if (!form.checkValidity()) {
                event.preventDefault();
                form.reportValidity();
            }
        });
    });
});
