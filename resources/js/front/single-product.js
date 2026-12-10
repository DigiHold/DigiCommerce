// Product pages: the chosen price fills the page, the buyer's own price is checked as it is typed, the form adds to the cart.

// Formats an amount in the shop's currency settings, given by the server on the price field.
const formatAmount = (value, format) => {
	const fixed = Number(value).toFixed(format.decimals);
	const [whole, part] = fixed.split('.');
	const number = whole.replace(/\B(?=(\d{3})+(?!\d))/g, format.thousand) + (part ? format.decimal + part : '');
	switch (format.position) {
		case 'left_space':
			return `${format.symbol} ${number}`;
		case 'right':
			return `${number}${format.symbol}`;
		case 'right_space':
			return `${number} ${format.symbol}`;
		default:
			return `${format.symbol}${number}`;
	}
};

// Text that goes inside an element, safe to set as HTML.
const escapeText = (text) => {
	const span = document.createElement('span');
	span.textContent = text;
	return span.innerHTML;
};

const setupForm = (form) => {
	const productId = form.querySelector('input[name="product_id"]')?.value;
	const hero = productId ? document.querySelector(`[data-dc-hero="${productId}"]`) : null;
	const button = form.querySelector('button[type="submit"]');
	const after = form.querySelector('.dc-buy-after');
	const note = form.querySelector('.dc-buy-note');
	const radios = form.querySelectorAll('input[name="price_variation"]');
	const nameInput = form.querySelector('input[name="variation_name"]');
	const idInput = form.querySelector('input[name="variation_id"]');
	const priceInput = form.querySelector('input[name="variation_price"]');
	const chosen = form.querySelector('input[name="chosen_price"]');

	if (!button) {
		return;
	}

	const showNote = (text, type) => {
		if (!note) {
			return;
		}
		note.classList.remove('is-success', 'is-error');
		note.classList.add(type === 'error' ? 'is-error' : 'is-success');
		note.hidden = false;
		note.textContent = text;
	};

	// A price choice: the hidden fields, the large price, the button and the line under it follow it.
	const choose = (radio) => {
		if (priceInput) {
			priceInput.value = radio.value;
		}
		if (nameInput) {
			nameInput.value = radio.dataset.name || '';
		}
		if (idInput) {
			idInput.value = radio.dataset.id || '';
		}
		if (hero && radio.dataset.hero) {
			hero.innerHTML = radio.dataset.hero;
		}
		if (radio.dataset.button) {
			button.textContent = radio.dataset.button;
		}
		if (after) {
			after.textContent = radio.dataset.after || '';
			after.hidden = !radio.dataset.after;
		}
		button.disabled = false;
	};

	if (radios.length) {
		radios.forEach((radio) => radio.addEventListener('change', () => choose(radio)));
		const checked = Array.from(radios).find((radio) => radio.checked);
		if (checked) {
			choose(checked);
		} else {
			button.disabled = true;
		}
	}

	// The buyer's own price: under the minimum the field says so and the button waits.
	if (chosen) {
		const help = form.querySelector(`#${chosen.getAttribute('aria-describedby')}`);
		let format = null;
		try {
			format = JSON.parse(chosen.dataset.format || 'null');
		} catch (error) {
			format = null;
		}
		const check = () => {
			const value = parseFloat(chosen.value);
			const min = parseFloat(chosen.min) || 0;
			const valid = !Number.isNaN(value) && value >= min;
			if (help) {
				help.hidden = valid;
			}
			chosen.setAttribute('aria-invalid', valid ? 'false' : 'true');
			button.disabled = !valid;
			if (valid && hero && format) {
				const words = value === format.suggested ? format.words.suggested : format.words.yours;
				hero.innerHTML = `${escapeText(formatAmount(value, format))}<small>${escapeText(words)}</small>`;
			}
		};
		chosen.addEventListener('input', check);
	}

	form.addEventListener('submit', async (event) => {
		event.preventDefault();
		if (button.disabled) {
			return;
		}

		const formData = new FormData(form);
		button.disabled = true;
		if (note) {
			note.hidden = true;
		}

		// No side cart opening by itself: the buyer goes on to the checkout.
		const shouldRedirect = () => !digicommerceVars.proVersion || !digicommerceVars.enableSideCart || !digicommerceVars.autoOpen;

		try {
			const response = await fetch(digicommerceVars.ajaxurl, {
				method: 'POST',
				body: new URLSearchParams({
					action: 'digicommerce_add_to_cart',
					product_id: formData.get('product_id'),
					product_price: formData.get('product_price') || '',
					variation_name: formData.get('variation_name') || '',
					variation_id: formData.get('variation_id') || '',
					variation_price: formData.get('variation_price') || '',
					...(formData.has('chosen_price') ? { chosen_price: formData.get('chosen_price') } : {}),
					nonce: formData.get('cart_nonce'),
				}),
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded',
				},
				credentials: 'same-origin',
			});
			const result = await response.json();

			if (!result.success) {
				showNote(result.data?.message || form.dataset.error, 'error');
				button.disabled = false;
				return;
			}

			if (digicommerceVars.proVersion && digicommerceVars.enableSideCart) {
				document.dispatchEvent(new CustomEvent('digicommerce_cart_updated', { detail: { source: 'add_to_cart' } }));
			}

			if (shouldRedirect() && result.data?.redirect) {
				window.location.href = result.data.redirect;
				return;
			}

			showNote(form.dataset.added, 'success');
		} catch (error) {
			showNote(form.dataset.error, 'error');
		}
		button.disabled = false;
	});
};

document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('.digicommerce-add-to-cart').forEach(setupForm);

	// Share links open in a small window; the email link opens the mail app.
	document.querySelectorAll('.share-link').forEach((link) => {
		if (link.href.startsWith('mailto:')) {
			return;
		}
		link.addEventListener('click', (event) => {
			event.preventDefault();
			const width = Math.min(600, window.innerWidth * 0.9);
			const height = Math.min(400, window.innerHeight * 0.8);
			const left = window.innerWidth / 2 - width / 2;
			const top = window.innerHeight / 2 - height / 2;
			window.open(link.href, 'shareWindow', `width=${width},height=${height},top=${top},left=${left},resizable=yes,scrollbars=yes`);
		});
	});
});
