// Email offer: the box unlocks the button, the answer shows in the card, "No thanks" hides it.
(function () {
	'use strict';

	document.querySelectorAll('[data-digicommerce-optin]').forEach((card) => {
		const form = card.querySelector('form');
		const consent = form.elements.consent;
		const submit = form.querySelector('[type="submit"]');
		const status = card.querySelector('[data-optin-status]');

		const post = (action, data = {}) =>
			fetch(card.dataset.ajax, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				body: new URLSearchParams({ action, nonce: card.dataset.nonce, ...data }),
			})
				.then((response) => response.json())
				.catch(() => ({}));

		const say = (text, isError) => {
			status.textContent = text;
			status.classList.toggle('is-error', isError);
		};

		consent.addEventListener('change', () => {
			submit.disabled = !consent.checked;
		});

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (!consent.checked) {
				return;
			}

			submit.disabled = true;
			say('', false);
			const result = await post('digicommerce_optin_signup', { email: form.elements.email.value.trim(), consent: '1' });
			const message = (result && result.data && result.data.message) || card.dataset.error;

			if (result && result.success) {
				card.querySelector('[data-optin-fields]').hidden = true;
				say(message, false);
				return;
			}
			submit.disabled = !consent.checked;
			say(message, true);
		});

		card.querySelector('[data-optin-decline]').addEventListener('click', () => {
			card.hidden = true;
			post('digicommerce_optin_decline', { place: card.dataset.place });
		});
	});
})();
