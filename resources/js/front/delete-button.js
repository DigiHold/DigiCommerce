document.addEventListener('DOMContentLoaded', function () {
	// Listen for cart updates from DigiBlocks mini cart
	document.addEventListener('digicommerce_cart_updated', function (e) {
		// Only refresh if the event is coming from outside the checkout page
		if (e.detail && e.detail.source !== 'checkout_page') {
			// Simple approach: reload the page to refresh cart data
			setTimeout(() => {
				window.location.reload();
			}, 200);
		}
	});

	// Function to check if PayPal is the selected payment method
	function isPayPalSelected() {
		const paypalRadio = document.getElementById('payment_method_paypal');
		return paypalRadio && paypalRadio.checked;
	}

	// PayPal builds its buttons for the cart of the page, so it needs the page again.
	function paypalNeedsReload() {
		return isPayPalSelected() || (digicommerceVars.paypalEnabled && !digicommerceVars.stripeEnabled);
	}

	// The address without the purchase link, and without the recovery link once the cart is empty, so a reload adds nothing back.
	function addressWithoutLink(empty) {
		const params = new URLSearchParams(window.location.search);
		['id', 'variation', 'price'].concat(empty ? ['from_abandoned', 'recovery', 'coupon'] : []).forEach(key => params.delete(key));
		const query = params.toString();
		return window.location.pathname + (query ? '?' + query : '') + window.location.hash;
	}

	// Lines are known by their place in the cart, so one removal runs at a time and every Remove button waits for it.
	let removing = false;
	const removeButtons = () => document.querySelectorAll('.digicommerce-checkout .remove-item-btn');

	// The summary is drawn again after each removal, so one listener serves every Remove button.
	document.addEventListener('click', async function (event) {
		const button = event.target.closest('.digicommerce-checkout .remove-item-btn');
		if (!button) return;
		event.preventDefault();
		if (removing) return;
		removing = true;

		const index = button.dataset.index;
		const line = button.closest('.cart-item');
		const message = document.getElementById('checkout-message');
		removeButtons().forEach(other => { other.disabled = true; });
		line?.classList.add('is-removing');

		try {
			// Get current country and VAT number from form
			const countrySelect = document.getElementById('country');
			const vatNumberField = document.getElementById('vat_number');

			// A lost or broken answer reads as the plain error, never as the text of a script error.
			const response = await fetch(digicommerceVars.ajaxurl, {
				method: 'POST',
				body: new URLSearchParams({
					action: 'digicommerce_remove_cart_item',
					index: index,
					nonce: digicommerceVars.order_nonce,
					country: countrySelect ? countrySelect.value : '',
					vat_number: vatNumberField ? vatNumberField.value : '',
				}),
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded',
				},
			}).catch(() => null);
			const result = response ? await response.json().catch(() => null) : null;

			if (!result?.success || !result.data) {
				throw new Error(result?.data?.message || digicommerceVars.i18n.error);
			}

			const left = typeof result.data.count === 'number' ? result.data.count : document.querySelectorAll('.cart-item').length - 1;

			// PayPal builds its buttons for the cart of the page, so the page loads again, without the purchase link.
			if (paypalNeedsReload()) {
				window.location.href = addressWithoutLink(!left);
				return;
			}
			window.history.replaceState(window.history.state, '', addressWithoutLink(!left));

			if (!left) {
				// Replace entire checkout content with empty cart template
				const checkoutContainer = document.querySelector('.digicommerce-checkout');
				if (checkoutContainer && digicommerceVars.empty_cart_template) {
					checkoutContainer.classList.remove('dc-checkout-minimal');
					checkoutContainer.innerHTML = digicommerceVars.empty_cart_template;
					window.scrollTo({ top: 0, behavior: 'smooth' });
				} else {
					window.location.reload();
				}
			} else {
				// The lines and the totals as the server computes them, then the rate of the country chosen here.
				const summary = document.getElementById('dc-summary');
				if (summary && result.data.html) {
					summary.innerHTML = result.data.html;
				} else {
					line?.remove();
					// The lines that are left take their new places in the cart.
					removeButtons().forEach((other, place) => {
						other.dataset.index = place;
						other.disabled = false;
					});
				}

				// The payment form prices the cart that is left.
				if (result.data.cart_items) {
					digicommerceVars.cartItems = result.data.cart_items;
				}

				if (window.digicommerceTotals) {
					window.digicommerceTotals.render();
				} else if (window.vatCalculator) {
					window.vatCalculator.updateFromSubtotal();
				}

				// Focus stays in the list for keyboard users.
				document.querySelector('#dc-summary .remove-item-btn')?.focus();
			}

			// Dispatch cart updated event with detailed information
			document.dispatchEvent(new CustomEvent('digicommerce_cart_updated', {
				detail: {
					source: 'checkout_page',
					action: 'remove',
					itemIndex: index,
					data: result.data
				}
			}));

			// Dispatch specific remove event
			document.dispatchEvent(new CustomEvent('digicommerce_removed_from_cart', {
				detail: {
					source: 'checkout_page',
					itemIndex: index,
					data: result.data
				}
			}));
		} catch (error) {
			removeButtons().forEach(other => { other.disabled = false; });
			line?.classList.remove('is-removing');
			if (message) {
				message.textContent = error.message || digicommerceVars.i18n.error;
				message.className = 'dc-note is-error';
				message.hidden = false;
			}
		} finally {
			removing = false;
		}
	});
});
