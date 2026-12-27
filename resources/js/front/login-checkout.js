document.addEventListener('DOMContentLoaded', function () {
	const loginForm = document.getElementById('digicommerce-login-checkout');
	const loginLinks = document.querySelectorAll('.login-checkout-link');

	// Show or hide the password typed.
	document.querySelectorAll('.digicommerce-checkout .pass__icon').forEach(button => {
		const input = button.parentElement.querySelector('input');
		if (!input) return;

		button.addEventListener('click', (e) => {
			e.preventDefault();
			const show = input.type === 'password';
			input.type = show ? 'text' : 'password';
			button.setAttribute('aria-pressed', show ? 'true' : 'false');
			if (button.dataset.show && button.dataset.hide) {
				button.textContent = show ? button.dataset.hide : button.dataset.show;
			}
		});
	});

	// A message under the login form.
	const showMessage = (element, message, isError = true) => {
		if (!element) return;
		element.textContent = message;
		element.hidden = false;
		element.classList.toggle('is-error', isError);
		element.classList.toggle('is-success', !isError);
	};

	// The link opens the login form, and closes it.
	if (loginForm) {
		loginLinks.forEach(link => {
			link.addEventListener('click', function (e) {
				e.preventDefault();
				loginForm.hidden = !loginForm.hidden;
				loginLinks.forEach(other => other.setAttribute('aria-expanded', loginForm.hidden ? 'false' : 'true'));
				if (!loginForm.hidden) {
					loginForm.querySelector('#username')?.focus();
				}
			});
		});
	}

	// Login form submission
	if (loginForm) {
		loginForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const submitBtn = loginForm.querySelector('button[type="submit"]');
			const submitText = submitBtn.querySelector('.text') || submitBtn;
			const originalText = submitText.textContent;
			const loginMessage = document.getElementById('login-message');

			try {
				submitBtn.disabled = true;
				submitText.textContent = digicommerceVars.i18n.logging_in;

				// Use FormData to gather all form fields
				const formData = new FormData(loginForm);

				// Add required fields for WordPress AJAX
				formData.append('action', 'digicommerce_login_checkout');

				// Get the nonce from the form
				const nonceInput = loginForm.querySelector('input[name="digicommerce_login_checkout_nonce"]');
				if (!nonceInput) {
					throw new Error(digicommerceVars.i18n.error);
				}

				// Add the nonce
				formData.append('nonce', nonceInput.value);

				// Add reCAPTCHA token if enabled
				if (digicommerceVars.recaptcha_site_key && typeof grecaptcha !== 'undefined') {
					try {
						const token = await grecaptcha.execute(digicommerceVars.recaptcha_site_key, {
							action: 'login'
						});
						formData.append('recaptcha_token', token);
					} catch (error) {
						// The server answers when reCAPTCHA could not run.
					}
				}

				// Make the AJAX request
				const response = await fetch(digicommerceVars.ajaxurl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				});

				// A page in place of JSON says nothing a customer can use.
				const data = await response.json().catch(() => {
					throw new Error(digicommerceVars.i18n.server_error || digicommerceVars.i18n.error);
				});

				if (data.success) {
					showMessage(loginMessage, data.data.message, false);

					if (data.data.redirect_url) {
						setTimeout(() => {
							window.location.href = data.data.redirect_url;
						}, 1000);
					}
				} else {
					throw new Error(data.data ? data.data.message : digicommerceVars.i18n.error);
				}

			} catch (error) {
				showMessage(loginMessage, error.message);
				const password = loginForm.querySelector('#password');
				if (password) password.value = '';
			} finally {
				submitBtn.disabled = false;
				submitText.textContent = originalText;
			}
		});
	}
});
