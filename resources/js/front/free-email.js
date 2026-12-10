// A free product given for an email: the server sends the download link by email. Works on product pages and anywhere its block shows.
document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('.digicommerce-free-email').forEach((form) => {
		const button = form.querySelector('button[type="submit"]');
		const message = form.querySelector('.digicommerce-free-email__message');
		const email = form.querySelector('input[type="email"]');

		const show = (text, success) => {
			message.classList.remove('is-success', 'is-error');
			message.classList.add(success ? 'is-success' : 'is-error');
			message.hidden = false;
			message.textContent = text;
		};

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			const data = new FormData(form);
			data.append('action', 'digicommerce_free_for_email');
			data.append('product_id', form.dataset.product);
			button.disabled = true;
			try {
				const result = await (await fetch(form.dataset.ajax, { method: 'POST', body: data, credentials: 'same-origin' })).json();
				show(result.data?.message || form.dataset.error, Boolean(result.success));
				if (result.success) {
					email.value = '';
				} else {
					email.focus();
				}
			} catch (error) {
				show(form.dataset.error, false);
			}
			button.disabled = false;
		});
	});
});
