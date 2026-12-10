document.addEventListener('DOMContentLoaded', () => {
    const vars = window.digicommerceVars || {};
    const i18n = vars.i18n || {};

    // On a phone the nav scrolls sideways: the current section is brought into view.
    const navItem = document.querySelector('.dc-account-nav [aria-current]');
    if (navItem && window.matchMedia('(max-width: 960px)').matches) {
        const navBox = navItem.closest('.dc-account-nav');
        navBox.scrollLeft += navItem.getBoundingClientRect().left - navBox.getBoundingClientRect().left - 16;
    }

    // Show or hide the typed password.
    document.querySelectorAll('.dc-password button[aria-controls]').forEach((button) => {
        if (button.dataset.bound) {
            return;
        }
        button.dataset.bound = '1';
        button.addEventListener('click', () => {
            const input = document.getElementById(button.getAttribute('aria-controls'));
            if (!input) {
                return;
            }
            input.type = input.type === 'password' ? 'text' : 'password';
            button.textContent = input.type === 'password' ? button.dataset.show : button.dataset.hide;
        });
    });

    // The rules turn green as the new password meets them, and the strength is a word.
    const tests = {
        length: /.{8,}/,
        uppercase: /[A-Z]/,
        lowercase: /[a-z]/,
        number: /[0-9]/,
        special: /[^A-Za-z0-9]/,
    };
    const passwordInput = document.getElementById('new_password');
    const strength = document.getElementById('password-strength');

    const checkPassword = (value) => {
        let met = 0;
        document.querySelectorAll('[data-requirement]').forEach((rule) => {
            const test = tests[rule.dataset.requirement];
            const ok = test ? test.test(value) : false;
            rule.classList.toggle('is-met', ok);
            met += ok ? 1 : 0;
        });
        if (strength) {
            const level = value === '' ? 'empty' : met < 3 ? 'weak' : met < 5 ? 'medium' : 'strong';
            const word = strength.querySelector('span');
            word.textContent = strength.dataset[level] || '';
            word.className = 'dc-status' + (level === 'weak' ? ' is-alert' : level === 'empty' ? ' is-quiet' : '');
        }
        return met === Object.keys(tests).length;
    };

    if (passwordInput) {
        passwordInput.addEventListener('input', () => checkPassword(passwordInput.value));
    }

    // The answer shows next to the button: the saved words of the page, or the error the server gives.
    const showMessage = (element, message, isError) => {
        if (!element) {
            return;
        }
        element.textContent = message;
        element.className = 'dc-status ' + (isError ? 'is-alert' : 'is-quiet');
        element.hidden = false;
    };

    const handleSubmit = async (form, action, messageElement) => {
        const submitBtn = form.querySelector('button[type="submit"]');
        const submitText = submitBtn.querySelector('.text') || submitBtn;
        const originalText = submitText.textContent;
        submitBtn.disabled = true;
        submitText.textContent = action === 'update_profile' ? i18n.saving : i18n.updating;
        if (messageElement) {
            messageElement.hidden = true;
        }

        try {
            const formData = new FormData(form);
            formData.append('action', `digicommerce_${action}`);
            formData.append('nonce', form.querySelector(`#digicommerce_${action}_nonce`).value);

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

            showMessage(messageElement, (messageElement && messageElement.dataset.saved) || data.data.message, false);

            // A changed password empties the fields and the rules.
            if (action === 'change_password') {
                form.querySelector('#current_password').value = '';
                form.querySelector('#new_password').value = '';
                checkPassword('');
            }

            if (data.data.redirect_url) {
                setTimeout(() => {
                    window.location.href = data.data.redirect_url;
                }, 1500);
            }
        } catch (error) {
            showMessage(messageElement, error.message || i18n.error, true);
        } finally {
            submitBtn.disabled = false;
            submitText.textContent = originalText;
        }
    };

    const profileForm = document.getElementById('digicommerce-profile-form');
    if (profileForm) {
        profileForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            await handleSubmit(profileForm, 'update_profile', document.getElementById('profile-message'));
        });
    }

    const passwordForm = document.getElementById('digicommerce-password-form');
    if (passwordForm) {
        passwordForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const message = document.getElementById('password-message');
            if (!checkPassword(passwordForm.querySelector('#new_password').value)) {
                showMessage(message, i18n.password_requirements, true);
                return;
            }
            await handleSubmit(passwordForm, 'change_password', message);
        });
    }
});
