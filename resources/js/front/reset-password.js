document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('digicommerce-reset-password-form');
    if (!form) return;

    const vars = window.digicommerceVars || {};
    const i18n = vars.i18n || {};
    const messageEl = document.getElementById('reset-password-message');
    const passwordInput = document.getElementById('password');
    const strength = document.getElementById('password-strength');

    // Show or hide the typed password.
    form.querySelectorAll('.dc-password button[aria-controls]').forEach((button) => {
        if (button.dataset.bound) {
            return;
        }
        button.dataset.bound = '1';
        button.addEventListener('click', () => {
            const input = document.getElementById(button.getAttribute('aria-controls'));
            input.type = input.type === 'password' ? 'text' : 'password';
            button.textContent = input.type === 'password' ? button.dataset.show : button.dataset.hide;
        });
    });

    // The rules turn green as the password meets them, and the strength is a word.
    const tests = {
        length: /.{8,}/,
        uppercase: /[A-Z]/,
        lowercase: /[a-z]/,
        number: /[0-9]/,
        special: /[^A-Za-z0-9]/,
    };

    const checkPasswordStrength = (password) => {
        let met = 0;
        form.querySelectorAll('[data-requirement]').forEach((rule) => {
            const test = tests[rule.dataset.requirement];
            const ok = test ? test.test(password) : false;
            rule.classList.toggle('is-met', ok);
            met += ok ? 1 : 0;
        });
        if (strength) {
            const level = password === '' ? 'empty' : met < 3 ? 'weak' : met < 5 ? 'medium' : 'strong';
            const word = strength.querySelector('span');
            word.textContent = strength.dataset[level] || '';
            word.className = 'dc-status' + (level === 'weak' ? ' is-alert' : level === 'empty' ? ' is-quiet' : '');
        }
        return met === Object.keys(tests).length;
    };

    passwordInput.addEventListener('input', () => {
        checkPasswordStrength(passwordInput.value);
    });

    const showMessage = (message, isError = true) => {
        messageEl.textContent = message;
        messageEl.classList.remove('is-error', 'is-success');
        messageEl.classList.add(isError ? 'is-error' : 'is-success');
        messageEl.hidden = false;
    };

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        if (!checkPasswordStrength(passwordInput.value)) {
            showMessage(i18n.password_requirements);
            return;
        }

        const submitBtn = form.querySelector('button[type="submit"]');
        const submitText = submitBtn.querySelector('.text') || submitBtn;
        const originalText = submitText.textContent;

        try {
            submitBtn.disabled = true;
            submitText.textContent = i18n.resetting;

            const formData = new FormData(form);
            formData.append('action', 'digicommerce_reset_password');
            formData.append('nonce', form.querySelector('#digicommerce_reset_password_nonce').value);

            const response = await fetch(vars.ajaxurl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            });

            if (!response.ok) {
                throw new Error(i18n.server_error);
            }

            const data = await response.json();

            if (!data.success) {
                throw new Error((data.data && data.data.message) || i18n.unknown_error);
            }

            showMessage(data.data.message, false);
            submitText.textContent = originalText;

            if (data.data.redirect_url) {
                setTimeout(() => {
                    window.location.href = data.data.redirect_url;
                }, 2000);
            }
        } catch (error) {
            showMessage(error.message);
            submitBtn.disabled = false;
            submitText.textContent = originalText;
        }
    });
});
