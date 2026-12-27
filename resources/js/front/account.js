document.addEventListener('DOMContentLoaded', () => {
    const vars = window.digicommerceVars || {};
    const i18n = vars.i18n || {};

    const loginForm = document.getElementById('digicommerce-login-form');
    const codeForm = document.getElementById('digicommerce-code-form');
    const registerForm = document.getElementById('digicommerce-register-form');
    const lostPasswordForm = document.getElementById('digicommerce-lost-password-form');
    const magicForm = document.getElementById('digicommerce-magic-link-form');
    const magicOpen = document.getElementById('magic-open');

    // WordPress shows this page in a popup when a session ends on an admin screen.
    const inSessionPopup = !!window.frameElement && window.frameElement.id === 'wp-auth-check-frame';

    // A note under or above a form: the answer of the server, green when it worked.
    const showMessage = (element, message, isError = true) => {
        if (!element) {
            return;
        }
        element.textContent = message;
        element.classList.remove('is-error', 'is-success');
        element.classList.add(isError ? 'is-error' : 'is-success');
        element.hidden = false;
    };

    const hideMessages = () => {
        document.querySelectorAll('#login-message, #register-message, #lost-password-message, #magic-link-message').forEach((element) => {
            element.hidden = true;
        });
    };

    // The sign in link opens under the log in form.
    const toggleMagic = (open) => {
        if (!magicForm || !magicOpen) {
            return;
        }
        magicForm.hidden = !open;
        magicOpen.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    let title = document.querySelector('.dc-auth-head h1');

    // Log in, Create an account and Reset password swap in place, with the one h1 of the page; each has its own address.
    const showForm = (name) => {
        if (!loginForm || (name === 'register' && !registerForm) || (name === 'lostpassword' && !lostPasswordForm)) {
            return;
        }
        loginForm.hidden = name !== 'login';
        if (registerForm) {
            registerForm.hidden = name !== 'register';
        }
        if (lostPasswordForm) {
            lostPasswordForm.hidden = name !== 'lostpassword';
        }
        const form = { login: loginForm, register: registerForm, lostpassword: lostPasswordForm }[name];
        // The h1 is replaced, not moved: a theme script that animates the first one would put its old text back. A log in
        // template copied into a theme before 1.4.2 has a title in each form.
        if (title && form.dataset.title && !form.contains(title)) {
            const next = document.createElement('h1');
            next.className = title.className;
            next.textContent = form.dataset.title;
            title.remove();
            form.querySelector('.dc-auth-head').prepend(next);
            title = next;
        }
        if (name !== 'login') {
            toggleMagic(false);
        }
        hideMessages();
    };

    const action = new URLSearchParams(window.location.search).get('action');
    if (action === 'lostpassword' || action === 'register') {
        showForm(action);
    }

    const bindSwitch = (id, name) => {
        const link = document.getElementById(id);
        if (link) {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                showForm(name);
                const form = { login: loginForm, register: registerForm, lostpassword: lostPasswordForm }[name];
                const field = form && form.querySelector('input:not([type="hidden"])');
                if (field) {
                    field.focus();
                }
            });
        }
    };
    bindSwitch('show-register', 'register');
    bindSwitch('show-login', 'login');
    bindSwitch('show-lost-password', 'lostpassword');
    bindSwitch('back-to-login', 'login');

    // A log in template copied into a theme before 1.4.0 has no button to open the form, so it shows at once.
    if (magicForm && !magicOpen) {
        magicForm.hidden = false;
    }

    if (magicOpen) {
        magicOpen.addEventListener('click', () => {
            toggleMagic(magicForm.hidden);
            if (!magicForm.hidden) {
                magicForm.querySelector('input[type="email"]').focus();
            }
        });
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

    // Sends a form to its AJAX action, with the reCAPTCHA token when the shop uses it.
    const handleSubmit = async (form, formAction, messageElement) => {
        const submitBtn = form.querySelector('button[type="submit"]');
        const submitText = submitBtn.querySelector('.text') || submitBtn;
        const originalText = submitText.textContent;
        const busy = { login: i18n.logging_in, register: i18n.registering_in, lost_password: i18n.sending_email };

        try {
            submitBtn.disabled = true;
            submitText.textContent = busy[formAction] || originalText;
            if (messageElement) {
                messageElement.hidden = true;
            }

            const formData = new FormData(form);
            formData.append('action', `digicommerce_${formAction}`);

            const nonceInput = form.querySelector(`input[name="digicommerce_${formAction}_nonce"]`);
            if (!nonceInput) {
                throw new Error(i18n.error);
            }
            formData.append('nonce', nonceInput.value);
            if (inSessionPopup) {
                formData.append('interim-login', '1');
            }

            if (vars.recaptcha_site_key && window.grecaptcha) {
                try {
                    const token = await window.grecaptcha.execute(vars.recaptcha_site_key, { action: formAction });
                    formData.append('recaptcha_token', token);
                } catch (error) {
                    // The server refuses the form without a token and says so.
                }
            }

            const response = await fetch(vars.ajaxurl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            });

            // A page in place of JSON says nothing a customer can use.
            const data = await response.json().catch(() => {
                throw new Error(i18n.server_error || i18n.error);
            });

            if (!data.success) {
                throw new Error(data.data ? data.data.message : i18n.error);
            }

            // An app was set up: its backup codes take the place of the form, with a button that goes on.
            if (data.data.codes) {
                document.querySelector('.dc-auth-back')?.remove();
                if (inSessionPopup) {
                    // WordPress closes its popup by itself soon after the sign in. It leaves alone one that has this class.
                    const popup = window.frameElement.closest('#wp-auth-check-wrap');
                    popup.classList.add('hidden');
                    popup.style.display = 'block';
                }
                form.innerHTML = data.data.codes;
                form.querySelector('a').focus();
                return;
            }

            const sent = messageElement && messageElement.dataset.sent;
            showMessage(messageElement, sent || data.data.message, false);
            if (data.data.redirect_url) {
                setTimeout(() => {
                    window.location.href = data.data.redirect_url;
                }, 1000);
            }
        } catch (error) {
            showMessage(messageElement, error.message || i18n.error);
            if (formAction === 'login') {
                form.querySelector('#password, #login_code').value = '';
            }
        } finally {
            submitBtn.disabled = false;
            submitText.textContent = originalText;
        }
    };

    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            await handleSubmit(loginForm, 'login', document.getElementById('login-message'));
        });
    }

    // The code of a two factor login, asked once the password was right.
    if (codeForm) {
        codeForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            await handleSubmit(codeForm, 'login', document.getElementById('login-message'));
        });
    }

    if (registerForm) {
        registerForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            await handleSubmit(registerForm, 'register', document.getElementById('register-message'));
        });
    }

    if (lostPasswordForm) {
        lostPasswordForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            await handleSubmit(lostPasswordForm, 'lost_password', document.getElementById('lost-password-message'));
        });
    }

    // Sign in with a link sent by email: the same answer whether the address has an account or not.
    if (magicForm) {
        magicForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const button = magicForm.querySelector('button[type="submit"]');
            const message = document.getElementById('magic-link-message');
            const data = new FormData(magicForm);
            data.append('action', 'digicommerce_magic_link');
            button.disabled = true;
            try {
                const result = await (await fetch(vars.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })).json();
                showMessage(message, (result.data && result.data.message) || i18n.error, !result.success);
            } catch (error) {
                showMessage(message, i18n.error);
            }
            button.disabled = false;
        });
    }
});
