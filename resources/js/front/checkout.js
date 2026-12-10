// UI Utility Functions
const DigiUI = {
	showMessage: (element, message, isError = true) => {
		if (!element) return;
		element.textContent = message;
		element.hidden = false;
		element.classList.toggle('is-error', isError);
		element.classList.toggle('is-success', !isError);

		// Smoothly scroll to the message
		const offsetPosition = element.getBoundingClientRect().top + window.pageYOffset - 100;
		window.scrollTo({ top: offsetPosition, behavior: 'smooth' });
	},

	hideMessage: (element, delay = 5000) => {
		setTimeout(() => {
			if (element) element.hidden = true;
		}, delay);
	},

	toggleLoading: (overlay, show) => {
		if (overlay) overlay.hidden = !show;
	},

	resetButton: (button, originalHtml) => {
		const target = button?.closest('button') || button;
		if (!target) return;
		target.disabled = false;
		const text = target.querySelector('.text') || target;
		text.innerHTML = originalHtml;
		// The pay button names the total of now, which can change while the button was busy.
		const total = document.getElementById('cart-total')?.dataset.currentTotal;
		if (undefined !== total && target.matches('.digicommerce-checkout-button')) DigiTotals.label(parseFloat(total) || 0);
	},

	handleValidationFailure: (messageEl, loadingOverlay, submitButton, originalButtonText, message) => {
		DigiUI.showMessage(messageEl, message);
		DigiUI.toggleLoading(loadingOverlay, false);
		DigiUI.resetButton(submitButton, originalButtonText);
	}
};

// Ajax helper: posts fields to admin-ajax and returns the JSON answer. A lost or broken answer throws a plain sentence.
const digiPost = (fields) => fetch(digicommerceVars.ajaxurl, {
	method: 'POST',
	headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
	body: new URLSearchParams(fields)
}).then(response => response.json()).catch(() => {
	throw new Error(digicommerceVars.i18n.server_error);
});

// Message of a failed Ajax answer, sent as a string or as { message }.
const digiError = (result, fallback) => (typeof result?.data === 'string' ? result.data : result?.data?.message) || fallback;

// Totals of the checkout, drawn again whenever the country, the VAT number, a coupon or the cart changes.
const DigiTotals = {
	round: (value) => Math.round(value * 100) / 100,

	// A number in the format of the shop: its decimals and its separators.
	money(amount) {
		const list = document.getElementById('dc-totals');
		let format = { decimals: 2, dec: '.', thou: ',' };
		try {
			format = Object.assign(format, JSON.parse(list?.dataset.money || '{}'));
		} catch (e) {}
		const [whole, cents] = Math.abs(amount).toFixed(format.decimals).split('.');
		const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, format.thou);
		return (amount < 0 ? '-' : '') + grouped + (cents ? format.dec + cents : '');
	},

	setPrice(element, amount) {
		const price = element?.querySelector('.price');
		if (price) price.textContent = this.money(amount);
	},

	render() {
		const list = document.getElementById('dc-totals');
		const totalEl = document.getElementById('cart-total');
		if (!list || !totalEl) return null;

		const today = parseFloat(list.dataset.today) || 0;
		const amount = parseFloat(totalEl.dataset.discountRaw) || 0;
		const type = totalEl.dataset.discountType || 'fixed';
		const off = amount > 0 ? ('percentage' === type ? this.round(today * amount / 100) : Math.min(amount, today)) : 0;
		const rate = window.vatCalculator?.appliedRate ? window.vatCalculator.appliedRate() : 0;
		const vat = this.round((today - off) * rate);
		const total = this.round(today - off + vat);

		// The coupon line shows only while a coupon takes something off.
		document.querySelectorAll('[data-dc-discount]').forEach(row => { row.hidden = off <= 0; });
		this.setPrice(document.getElementById('cart-discount'), off);

		this.setPrice(document.getElementById('cart-vat'), vat);
		const rateEl = document.getElementById('vat_rate');
		if (rateEl) rateEl.textContent = `${parseFloat((rate * 100).toFixed(3))}%`;

		document.querySelectorAll('[data-dc-total]').forEach(el => this.setPrice(el, total));
		totalEl.dataset.currentTotal = total;
		document.querySelectorAll('[data-dc-recurring]').forEach(el => this.setPrice(el, this.round((parseFloat(el.dataset.amount) || 0) * (1 + rate))));

		const vatField = document.getElementById('calculated_vat');
		const totalField = document.getElementById('calculated_total');
		if (vatField) vatField.value = vat;
		if (totalField) totalField.value = total;

		this.label(total);
		this.paySum();
		document.dispatchEvent(new CustomEvent('digicommerce:totals'));
		return { off, vat, total };
	},

	// The line over the pay button follows the summary: its total label, and what follows when one subscription does.
	paySum() {
		const sum = document.querySelector('.dc-pay-sum');
		if (!sum) return;
		const label = sum.querySelector('[data-dc-pay-label]');
		const then = sum.querySelector('[data-dc-then]');
		const totalLabel = document.querySelector('#dc-totals dt.is-total');
		if (label && totalLabel) label.textContent = totalLabel.textContent.trim();
		if (!then) return;
		const next = document.querySelectorAll('#dc-summary .dc-receipt-next strong');
		then.textContent = '';
		if (1 !== next.length) return;
		const parts = (sum.dataset.then || '%s').split('%s');
		then.append(parts[0], ...Array.from(next[0].childNodes).map(node => node.cloneNode(true)), parts.slice(1).join(''));
	},

	// Pay with the amount, start the trial, or place a free order.
	label(total) {
		const button = document.querySelector('button.digicommerce-checkout-button');
		const text = button?.querySelector('.text');
		if (!text || button.disabled) return;
		if (total > 0) {
			const parts = (button.dataset.labelPay || '%s').split('%s');
			const price = document.getElementById('cart-total')?.querySelector('.price-wrapper')?.cloneNode(true);
			text.textContent = parts[0];
			if (price) text.append(price);
			text.append(parts.slice(1).join(''));
		} else {
			text.textContent = document.querySelector('#dc-totals .is-discount:not([data-dc-discount])') ? button.dataset.labelTrial : button.dataset.labelFree;
		}
	}
};
window.digicommerceTotals = DigiTotals;

// Stripe Payment Element, Express Checkout buttons and the one request payment.
const DigiStripe = {
	stripe: null,
	busy: false,
	elements: null,
	expressElements: null,
	payment: null,
	express: null,
	mode: null,
	// Intent the bank approved whose order did not come back: the next press finishes it instead of paying again.
	approved: '',

	init(form) {
		this.form = form;
		this.stripe = Stripe(digicommerceVars.publishableKey);
		this.container = document.getElementById('payment-element') || document.getElementById('card-element');
		this.setMode(this.quote());

		// Totals move with the country, the VAT number and coupons.
		document.addEventListener('digicommerce:totals', () => this.setMode(this.quote()));
	},

	// The form the total needs: a payment, a card saved for a subscription that starts free, or nothing to ask.
	setMode(quote) {
		const mode = quote.total > 0 ? 'payment' : (quote.hasSubscription ? 'setup' : null);
		if (mode === this.mode && (this.elements || !mode)) {
			if ('payment' === mode) {
				const amount = this.toMinor(quote.total);
				this.elements.update({ amount });
				this.expressElements?.update({ amount });
			}
			return;
		}

		// Stripe does not promise that a mode changes in place, so the form is built again.
		this.payment?.destroy();
		this.express?.destroy();
		this.elements = this.expressElements = this.payment = this.express = null;
		this.mode = mode;

		this.expressBox()?.setAttribute('hidden', '');
		const body = this.container?.closest('.digicommerce-stripe');
		if (body) body.classList.toggle('is-empty', !mode);
		if (this.container) this.container.hidden = !mode;
		this.showError('');
		// Nothing to pay: the order is created without asking for a payment method.
		if (!mode || !this.container) return;

		this.elements = this.stripe.elements(this.elementsOptions(quote));
		this.payment = this.elements.create('payment', {
			layout: 'tabs',
			fields: { billingDetails: { name: 'never', email: 'never', phone: 'never', address: 'never' } }
		});
		this.payment.mount(this.container);
		this.payment.on('change', (event) => this.showError(event.error?.message));

		this.initExpress(quote);
	},

	elementsOptions(quote) {
		const options = {
			mode: this.mode,
			currency: digicommerceVars.stripeCurrency,
			excludedPaymentMethodTypes: digicommerceVars.stripeExcluded || [],
			appearance: this.appearance()
		};
		const fonts = this.fonts();
		if (fonts.length) options.fonts = fonts;
		if ('payment' === this.mode) {
			options.amount = this.toMinor(quote.total);
			if (quote.hasSubscription) options.setupFutureUsage = 'off_session';
			// An offer follows the payment: the server keeps the card for the thank you page, the form says the same.
			else if (digicommerceVars.stripeSaveCard) options.setupFutureUsage = 'on_session';
		}
		return options;
	},

	// A colour token of the page as #rrggbb, the only form Stripe takes for its colours.
	token(name, fallback) {
		const scope = this.form?.closest('.dc') || document.body;
		const probe = document.createElement('span');
		probe.style.color = getComputedStyle(scope).getPropertyValue(name).trim() || fallback;
		scope.appendChild(probe);
		const rgb = getComputedStyle(probe).color.match(/\d+(\.\d+)?/g) || [];
		probe.remove();
		if (rgb.length < 3) return fallback;
		return '#' + rgb.slice(0, 3).map(value => Math.round(parseFloat(value)).toString(16).padStart(2, '0')).join('');
	},

	// The card fields drawn like the fields of the page: its font, its ink, its lines, a 4px radius.
	appearance() {
		const scope = this.form?.closest('.dc') || document.body;
		const ink = this.token('--dc-ink', '#111111');
		const line = this.token('--dc-line-strong', '#cdcdcd');
		const ring = '0 0 0 3px rgba(17, 17, 17, 0.14)';
		// The one column checkout groups the card fields in one box, as its card box is drawn.
		const condensed = !!this.form?.closest('.dc-checkout-minimal');
		const own = {
			theme: 'stripe',
			inputs: condensed ? 'condensed' : 'spaced',
			labels: condensed ? 'auto' : 'above',
			variables: {
				fontFamily: getComputedStyle(scope).fontFamily,
				fontSizeBase: '16px',
				colorPrimary: ink,
				colorText: ink,
				colorTextSecondary: this.token('--dc-muted', '#6b6b6b'),
				colorTextPlaceholder: '#9b99ab',
				colorBackground: '#ffffff',
				colorDanger: this.token('--dc-alert', '#c62828'),
				borderRadius: '4px',
				focusBoxShadow: ring,
				focusOutline: 'none'
			},
			rules: {
				'.Label': condensed ? { color: this.token('--dc-muted', '#6b6b6b'), fontWeight: '400' } : { color: ink, fontSize: '15px', fontWeight: '600' },
				'.Input': { border: `1px solid ${line}`, boxShadow: 'none', padding: '13px 14px' },
				'.Input:focus': { borderColor: ink, boxShadow: ring },
				'.Tab': { border: `1px solid ${line}`, boxShadow: 'none' },
				'.Tab:hover': { borderColor: ink },
				'.Tab--selected, .Tab--selected:hover': { borderColor: ink, boxShadow: `0 0 0 1px ${ink}` }
			}
		};
		// A theme or plugin that set its own appearance through the digicommerce_stripe_appearance filter keeps it.
		const given = digicommerceVars.stripeAppearance || {};
		return Object.assign({}, own, given, {
			variables: Object.assign({}, own.variables, given.variables || {}),
			rules: Object.assign({}, own.rules, given.rules || {})
		});
	},

	// The font files of the theme's font, for the frames of Stripe when the site lets them load.
	fonts() {
		const scope = this.form?.closest('.dc') || document.body;
		const family = (getComputedStyle(scope).fontFamily.split(',')[0] || '').replace(/["']/g, '').trim();
		const sources = [];
		if (!family) return sources;
		Array.from(document.styleSheets).forEach(sheet => {
			let rules = [];
			try {
				rules = Array.from(sheet.cssRules || []);
			} catch (e) {
				return;
			}
			rules.forEach(rule => {
				if (!(rule instanceof CSSFontFaceRule) || sources.length >= 4) return;
				if (rule.style.getPropertyValue('font-family').replace(/["']/g, '').trim() !== family) return;
				const url = (rule.style.getPropertyValue('src').match(/url\(["']?([^"')]+)["']?\)/) || [])[1];
				if (!url) return;
				// Stripe loads font files over HTTPS only: any other address would leave its fields blank.
				const href = new URL(url, sheet.href || window.location.href).href;
				if (!href.startsWith('https://')) return;
				sources.push({
					family,
					src: `url(${href})`,
					weight: rule.style.getPropertyValue('font-weight') || '400',
					style: rule.style.getPropertyValue('font-style') || 'normal'
				});
			});
		});
		return sources;
	},

	expressBox() {
		const box = document.getElementById('express-checkout-element');
		return box ? (box.closest('[data-dc-express]') || box) : null;
	},

	// Apple Pay, Google Pay and Link above the form, shown only when the browser offers one of them.
	initExpress(quote) {
		let box = document.getElementById('express-checkout-element');
		if (!box) {
			box = document.createElement('div');
			box.id = 'express-checkout-element';
			this.form.prepend(box);
		}
		const wrap = this.expressBox();

		this.expressElements = this.stripe.elements(this.elementsOptions(quote));
		const express = this.express = this.expressElements.create('expressCheckout', {
			emailRequired: true,
			billingAddressRequired: true,
			buttonHeight: 48,
			buttonTheme: { applePay: 'white-outline', googlePay: 'white' },
			layout: { maxColumns: 2, maxRows: 1, overflow: 'auto' }
		});
		express.mount(box);
		// Out of sight until Stripe knows which buttons the browser offers, but kept in the layout: a box without width
		// would get buttons too narrow for their words.
		wrap.hidden = false;
		wrap.classList.add('is-loading');

		express.on('ready', ({ availablePaymentMethods }) => {
			// A form replaced since then stays hidden.
			if (this.express !== express) return;
			wrap.classList.remove('is-loading');
			wrap.hidden = !availablePaymentMethods;
		});

		express.on('click', (event) => {
			// VAT depends on the country, so the amount in the wallet needs it first.
			const country = document.getElementById('country');
			if (!digicommerceVars.removeTaxes && country && !country.value) {
				DigiUI.showMessage(document.getElementById('checkout-message'), digicommerceVars.i18n.select_country);
				return;
			}
			event.resolve();
		});

		express.on('confirm', async (event) => {
			if (this.busy) return;
			this.busy = true;
			const overlay = document.getElementById('loading-overlay');
			DigiUI.toggleLoading(overlay, true);
			try {
				// The buyer approved this total in the wallet: if a VAT number check changes it, the payment stops.
				const approved = this.quote().total;
				await window.vatCalculator?.settled?.();
				if (Math.abs(this.quote().total - approved) > 0.001) throw new Error(digicommerceVars.i18n.vat_total_changed);
				const fields = this.fields(event.billingDetails);
				const { error: submitError } = await this.expressElements.submit();
				if (submitError) throw new Error(submitError.message);

				const { error, confirmationToken } = await this.stripe.createConfirmationToken({
					elements: this.expressElements,
					params: { return_url: digicommerceVars.stripeReturnUrl }
				});
				if (error) throw new Error(error.message);

				this.finish(await this.send(fields, confirmationToken.id));
			} catch (error) {
				this.busy = false;
				event.paymentFailed?.({ reason: 'fail' });
				DigiUI.toggleLoading(overlay, false);
				DigiUI.showMessage(document.getElementById('checkout-message'), error.message);
			}
		});
	},

	// Pays with the Payment Element, or creates a free order.
	async pay() {
		// A VAT number still being checked with the EU register decides the total first.
		await window.vatCalculator?.settled?.();
		const fields = this.fields();
		if (!this.mode) return this.send(fields);

		const { error: submitError } = await this.elements.submit();
		if (submitError) throw new Error(submitError.message);

		const { error, confirmationToken } = await this.stripe.createConfirmationToken({
			elements: this.elements,
			params: {
				return_url: digicommerceVars.stripeReturnUrl,
				payment_method_data: { billing_details: this.billingDetails(fields) }
			}
		});
		if (error) throw new Error(error.message);

		return this.send(fields, confirmationToken.id);
	},

	async send(fields, token = '') {
		const result = await digiPost({
			action: 'digicommerce_process_stripe_payment',
			checkout_nonce: this.nonce(),
			confirmation_token: token,
			...fields
		});
		return this.answer(result);
	},

	// Follows the answer of the server: 3D Secure or a bank page when asked, then the order.
	async answer(result) {
		if (!result.success) throw new Error(digiError(result, digicommerceVars.i18n.payment_error));

		if (result.data.requiresAction) {
			// Redirect payment methods leave the page here and come back to the checkout.
			const { error } = await this.stripe.handleNextAction({ clientSecret: result.data.clientSecret });
			if (error) throw new Error(error.message);
			this.approved = result.data.intent;
			return this.complete(result.data.intent);
		}
		return result;
	},

	async complete(intent) {
		const result = await digiPost({
			action: 'digicommerce_stripe_complete',
			checkout_nonce: this.nonce(),
			intent
		});
		// Only a lost answer keeps the intent for the next press; an answer of the server decides by itself.
		if (!result?.success) this.approved = '';
		return this.answer(result);
	},

	finish(result) {
		if (result.data?.order_id) {
			try {
				localStorage.setItem('last_order_id', result.data.order_id);
			} catch (e) {}
		}
		window.location.href = result.data?.redirect || digicommerceVars.payment_success_page;
	},

	// Back from a bank page: finish the payment it started.
	async resume() {
		const params = new URLSearchParams(window.location.search);
		if ('1' !== params.get('digicommerce_stripe_return')) return;

		const intent = params.get('payment_intent') || params.get('setup_intent');
		const status = params.get('redirect_status');
		['digicommerce_stripe_return', 'payment_intent', 'payment_intent_client_secret', 'setup_intent', 'setup_intent_client_secret', 'redirect_status'].forEach(key => params.delete(key));
		window.history.replaceState(null, '', window.location.pathname + (params.toString() ? '?' + params : ''));

		const message = document.getElementById('checkout-message');
		if (!intent || 'failed' === status) {
			DigiUI.showMessage(message, digicommerceVars.i18n.payment_error);
			return;
		}

		const overlay = document.getElementById('loading-overlay');
		DigiUI.toggleLoading(overlay, true);
		this.approved = intent;
		try {
			this.finish(await this.complete(intent));
		} catch (error) {
			DigiUI.toggleLoading(overlay, false);
			DigiUI.showMessage(message, error.message);
		}
	},

	// What is charged today: one time products, subscriptions without trial and signup fees, less the discount, plus VAT. Same rule as the server.
	quote() {
		const items = JSON.parse(digicommerceVars.cartItems || '[]');
		let base = 0;
		let hasSubscription = false;
		items.forEach(item => {
			const price = parseFloat(item.price) || 0;
			if (item.subscription_enabled) {
				hasSubscription = true;
				base += parseFloat(item.subscription_signup_fee) || 0;
				if (!(parseInt(item.subscription_free_trial?.duration, 10) > 0)) base += price;
			} else {
				base += price;
			}
		});

		const round = (value) => Math.round(value * 100) / 100;
		const discount = digicommerceVars.cartDiscount ? JSON.parse(digicommerceVars.cartDiscount) : null;
		let off = 0;
		if (discount) {
			off = 'percentage' === discount.type ? round(base * discount.amount / 100) : Math.min(parseFloat(discount.amount) || 0, base);
		}
		const subtotal = base - off;
		const rate = window.vatCalculator?.appliedRate ? window.vatCalculator.appliedRate() : 0;
		return { total: round(subtotal + round(subtotal * rate)), hasSubscription };
	},

	// Amount in the smallest unit Stripe counts for the store currency.
	toMinor(amount) {
		switch (digicommerceVars.stripeAmountMode) {
			case 'zero': return Math.round(amount);
			case 'three': return Math.round(amount * 100) * 10;
			case 'whole': return Math.round(amount) * 100;
			default: return Math.round(amount * 100);
		}
	},

	// Checkout fields, completed by the wallet when the buyer pays with Apple Pay, Google Pay or Link.
	fields(wallet = null) {
		const fields = DigiStripe.getFormFields(new FormData(this.form));
		if (wallet) {
			const [first, ...rest] = (wallet.name || '').trim().split(/\s+/);
			const fill = {
				email: wallet.email,
				first_name: first,
				last_name: rest.join(' '),
				phone: wallet.phone,
				address: [wallet.address?.line1, wallet.address?.line2].filter(Boolean).join(', '),
				city: wallet.address?.city,
				postcode: wallet.address?.postal_code,
				state: wallet.address?.state,
				country: wallet.address?.country
			};
			Object.keys(fill).forEach(key => {
				if (!fields[key] && fill[key]) fields[key] = fill[key];
			});
		}
		return fields;
	},

	billingDetails(fields) {
		return {
			name: `${fields.first_name} ${fields.last_name}`.trim(),
			email: fields.email,
			phone: fields.phone || '',
			address: {
				line1: fields.address || '',
				line2: '',
				city: fields.city || '',
				postal_code: fields.postcode || '',
				state: fields.state || '',
				country: fields.country || ''
			}
		};
	},

	getFormFields(formData) {
		const fields = {
			first_name: formData.get('billing_first_name') || '',
			last_name: formData.get('billing_last_name') || '',
			email: formData.get('billing_email') || '',
			phone: formData.get('billing_phone') || '',
			company: formData.get('billing_company') || '',
			address: formData.get('billing_address') || '',
			city: formData.get('billing_city') || '',
			postcode: formData.get('billing_postcode') || '',
			state: formData.get('billing_state') || '',
			country: formData.get('billing_country') || '',
			vat_number: formData.get('billing_vat_number') || '',
			order_notes: formData.get('order_notes') || ''
		};

		const mailingListCheckbox = document.getElementById('subscribe_mailing_list');
		if (mailingListCheckbox) {
			fields.subscribe_mailing_list = mailingListCheckbox.checked ? '1' : '0';
		}

		const urlParams = new URLSearchParams(window.location.search);
		if (urlParams.get('from_abandoned') === '1') {
			fields.from_abandoned = '1';
			if (urlParams.get('coupon')) {
				fields.recovery_coupon = urlParams.get('coupon');
			}
		}

		return fields;
	},

	nonce() {
		return this.form.querySelector('[name="checkout_nonce"]')?.value || '';
	},

	showError(message) {
		const box = document.getElementById('card-errors');
		if (!box) return;
		box.textContent = message || '';
		box.hidden = !message;
	}
};


document.addEventListener('DOMContentLoaded', function () {
	const checkoutForm = document.getElementById('digicommerce-checkout-form');
	const urlParams = new URLSearchParams(window.location.search);

	// The totals of the page follow the country chosen before any other script reads them.
	DigiTotals.render();

	// Buttons that open a part of the form: the company fields, the coupon field.
	document.addEventListener('click', (event) => {
		const toggle = event.target.closest('.digicommerce-checkout [data-dc-toggle]');
		if (!toggle) return;
		const target = document.getElementById(toggle.dataset.dcToggle);
		if (!target) return;
		target.hidden = !target.hidden;
		toggle.setAttribute('aria-expanded', target.hidden ? 'false' : 'true');
		if (!target.hidden) target.querySelector('input, select')?.focus();
	});

	// On phones the order folds behind its total.
	const orderToggle = document.querySelector('.dc-order-toggle');
	if (orderToggle) {
		orderToggle.addEventListener('click', () => {
			const side = orderToggle.closest('.dc-checkout-side');
			const open = side.classList.toggle('is-open');
			orderToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			orderToggle.firstElementChild.textContent = open ? orderToggle.dataset.hide : orderToggle.dataset.show;
		});
	}

	// If checkout form
	if (checkoutForm) {
		if (digicommerceVars.stripeEnabled) {
			DigiStripe.init(checkoutForm);
			DigiStripe.resume();
		}

		// Initialize PayPal if enabled
		if (digicommerceVars.paypalEnabled && typeof paypal !== 'undefined') {
			const cartItems = JSON.parse(digicommerceVars.cartItems || '[]');

			// Check if any item is a subscription
			const hasSubscription = cartItems.some(item => item.subscription_enabled);
			const subscriptionItems = cartItems.filter(item => item.subscription_enabled);
			const oneTimeItems = cartItems.filter(item => !item.subscription_enabled);

			// Check if PayPal can handle this cart
			const paypalCanHandleCart = hasSubscription ?
				(subscriptionItems.length === 1 && oneTimeItems.length === 0) :
				true; // PayPal can handle all one-time products

			// PayPal button configuration: the height and the corners of the other buttons of the page.
			const paypalConfig = {
				fundingSource: paypal.FUNDING.PAYPAL,
				style: {
					layout: 'vertical',
					shape: 'rect',
					height: 48,
					label: hasSubscription ? 'subscribe' : 'pay'
				}
			};

			if (hasSubscription && paypalCanHandleCart) {
				// Handle subscription flow - only if PayPal can handle it
				paypalConfig.createSubscription = async (data, actions) => {
					await window.vatCalculator?.settled?.();
					try {
						if (!checkoutForm) {
							throw new Error(digicommerceVars.i18n.checkout_form_not_found);
						}

						const formData = new FormData(checkoutForm);
						DigiUI.toggleLoading(document.getElementById('loading-overlay'), true);

						// Create the PayPal plan with current pricing
						const planResult = await digiPost({
							action: 'digicommerce_create_paypal_plan',
							nonce: formData.get('checkout_nonce'),
							first_name: formData.get('billing_first_name') || '',
							last_name: formData.get('billing_last_name') || '',
							email: formData.get('billing_email') || '',
							country: formData.get('billing_country') || '',
							vat_number: formData.get('billing_vat_number') || '',
						});

						if (!planResult.success) {
							throw new Error(planResult.data?.message || digicommerceVars.i18n.paypal_plan_creation_failed);
						}

						if (!planResult.data.plan_id) {
							throw new Error(digicommerceVars.i18n.paypal_plan_creation_failed);
						}

						// Create subscription configuration
						const subscriptionConfig = {
							plan_id: planResult.data.plan_id,
							application_context: {
								shipping_preference: 'NO_SHIPPING'
							},
							subscriber: {
								name: {
									given_name: formData.get('billing_first_name'),
									surname: formData.get('billing_last_name')
								},
								email_address: formData.get('billing_email')
							}
						};

						// Create the subscription
						DigiUI.toggleLoading(document.getElementById('loading-overlay'), false);
						return await actions.subscription.create(subscriptionConfig);

					} catch (error) {
						DigiUI.toggleLoading(document.getElementById('loading-overlay'), false);
						DigiUI.showMessage(document.getElementById('checkout-message'), error.message);
						throw error;
					}
				};
			} else {
				// Handle one-time payment flow (or mixed cart that PayPal will treat as one-time)
				paypalConfig.createOrder = createOneTimeOrder;
			}

			// The server creates the PayPal order for the total it computes.
			async function createOneTimeOrder() {
				await window.vatCalculator?.settled?.();
				const formData = new FormData(checkoutForm);
				const result = await digiPost({
					action: 'digicommerce_paypal_checkout_order',
					nonce: formData.get('checkout_nonce'),
					email: formData.get('billing_email') || '',
					country: formData.get('billing_country') || '',
					vat_number: formData.get('billing_vat_number') || ''
				});
				if (!result.success) {
					const message = digiError(result, digicommerceVars.i18n.paypal_failed);
					DigiUI.showMessage(document.getElementById('checkout-message'), message);
					throw new Error(message);
				}
				return result.data.id;
			}

			// Common handlers for all payment types
			paypalConfig.onApprove = async (data) => {
				try {
					// The server captures the order once it checked its amount.
					const formData = new FormData(checkoutForm);

					DigiUI.toggleLoading(document.getElementById('loading-overlay'), true);

					const checkoutData = {
						action: 'digicommerce_process_checkout',
						checkout_nonce: formData.get('checkout_nonce'),
						payment_method: 'paypal',
						paypal_order_id: data.orderID,
						paypal_subscription_id: data.subscriptionID,
						email: formData.get('billing_email') || '',
						first_name: formData.get('billing_first_name') || '',
						last_name: formData.get('billing_last_name') || '',
						company: formData.get('billing_company') || '',
						country: formData.get('billing_country') || '',
						address: formData.get('billing_address') || '',
						city: formData.get('billing_city') || '',
						postcode: formData.get('billing_postcode') || '',
						state: formData.get('billing_state') || '',
						phone: formData.get('billing_phone') || '',
						vat_number: formData.get('billing_vat_number') || '',
					};

					// Add mailing list subscription status if the checkbox exists
					const mailingListCheckbox = document.getElementById('subscribe_mailing_list');
					if (mailingListCheckbox) {
						checkoutData.subscribe_mailing_list = mailingListCheckbox.checked ? '1' : '0';
					}

					// Add abandoned cart params from URL if they exist
					if (urlParams.get('from_abandoned') === '1') {
						checkoutData.from_abandoned = '1';
						if (urlParams.get('coupon')) {
							checkoutData.recovery_coupon = urlParams.get('coupon');
						}
					}

					// Process checkout with PayPal data
					const result = await digiPost(checkoutData);

					if (result.success && result.data.redirect) {
						if (result.data.order_id) {
							try {
								localStorage.setItem('last_order_id', result.data.order_id);
							} catch (e) {}
						}
						window.location.href = result.data.redirect;
					} else {
						throw new Error(result.data?.message || digicommerceVars.i18n.paypal_processing_failed);
					}

				} catch (error) {
					DigiUI.showMessage(document.getElementById('checkout-message'), error.message || digicommerceVars.i18n.paypal_processing_failed);
					DigiUI.toggleLoading(document.getElementById('loading-overlay'), false);
				}
			};

			paypalConfig.onError = (err) => {
				DigiUI.showMessage(document.getElementById('checkout-message'), err?.message || digicommerceVars.i18n.paypal_failed);
				DigiUI.toggleLoading(document.getElementById('loading-overlay'), false);
			};

			paypalConfig.onCancel = () => {
				DigiUI.showMessage(document.getElementById('checkout-message'), digicommerceVars.i18n.paypal_cancelled);
				DigiUI.toggleLoading(document.getElementById('loading-overlay'), false);
			};

			// PayPal takes a subscription only alone in the cart: the buyer reads why instead of buttons that cannot work.
			const paypalBox = document.getElementById('paypal-button-container');
			if (paypalCanHandleCart) {
				paypal.Buttons(paypalConfig).render('#paypal-button-container');
			} else if (paypalBox) {
				const note = document.createElement('p');
				note.className = 'dc-note';
				note.textContent = subscriptionItems.length > 1
					? digicommerceVars.i18n.multiple_subscriptions_error
					: digicommerceVars.i18n.mixed_cart_error;
				paypalBox.appendChild(note);
			}
		}
	}

	// Country select styling: the searchable list needs the styles of the shop, a plain list serves without them.
	const countrySelect = document.getElementById('country');
	if (countrySelect && typeof Choices !== 'undefined' && document.getElementById('digicommerce-shop-css')) {
		const choices = new Choices(countrySelect, {
			searchEnabled: true,
			searchPlaceholderValue: countrySelect.dataset.search,
			searchResultLimit: -1,
			shouldSort: false,
			itemSelectText: '',
		});

		// The label opens the list, as it would focus a plain select.
		document.querySelector('label[for="country"]')?.addEventListener('click', (event) => {
			event.preventDefault();
			choices.showDropdown();
		});

		const countryCode = urlParams.get('country');

		if (countryCode) {
			const optionToSelect = countrySelect.querySelector(`option[value="${CSS.escape(countryCode)}"]`);

			if (optionToSelect) {
				choices.setChoiceByValue(countryCode);
				countrySelect.value = countryCode;

				setTimeout(() => {
					if (window.vatCalculator) {
						window.vatCalculator.updateFromSubtotal();
					}
				}, 0);
			}
		}
	}

	// Form Validation Functions
	const DigiValidation = {
		validateCountry: (countrySelect, handlers) => {
			if (!countrySelect || !countrySelect.value) {
				handlers.onFailure(digicommerceVars.i18n.select_country);
				return false;
			}
			return true;
		},

		validateRequiredFields: (form, handlers) => {
			let firstEmpty = null;

			form.querySelectorAll('input[required]').forEach(field => {
				const empty = !field.value.trim();
				field.setAttribute('aria-invalid', empty ? 'true' : 'false');
				if (empty && !firstEmpty) firstEmpty = field;
			});

			if (firstEmpty) {
				handlers.onFailure(digicommerceVars.i18n.required_fields);
				firstEmpty.focus({ preventScroll: true });
				return false;
			}
			return true;
		},

		validateVATNumber: (form, countrySelect, handlers) => {
			if (!window.vatCalculator) return true;

			const countryCode = countrySelect.value;
			const vatNumberField = document.getElementById('vat_number');
			const vatNumberContainer = document.getElementById('vat_number_field');

			if (!vatNumberField || !vatNumberContainer || vatNumberContainer.hidden) {
				return true;
			}

			if (window.vatCalculator.isEUCountry(countryCode)) {
				const vatNumber = vatNumberField.value.trim();

				if (vatNumber && !window.vatCalculator.validateVATNumber(vatNumber, countryCode)) {
					handlers.onFailure(digicommerceVars.i18n.vat_invalid || 'Invalid VAT number format');
					vatNumberField.setAttribute('aria-invalid', 'true');
					return false;
				}
			}

			return true;
		},

		validateForm: (form, countrySelect, handlers) => {
			return DigiValidation.validateCountry(countrySelect, handlers) &&
				DigiValidation.validateVATNumber(form, countrySelect, handlers) &&
				DigiValidation.validateRequiredFields(form, handlers);
		}
	};

	// Payment method handling: the card fields and the pay button, or the PayPal buttons.
	const stripeRadio = document.getElementById('payment_method_stripe');
	const paypalRadio = document.getElementById('payment_method_paypal');
	const stripeSection = document.querySelector('.digicommerce-stripe');
	const paypalSection = document.querySelector('.digicommerce-paypal');
	const checkoutButton = document.querySelector('.digicommerce-checkout-button');
	const paypalContainer = document.getElementById('paypal-button-container');
	const checkoutMessage = document.getElementById('checkout-message');

	if (stripeRadio && paypalRadio && stripeSection && paypalSection) {
		const togglePaymentMethod = (isStripe) => {
			stripeSection.hidden = !isStripe;
			paypalSection.hidden = isStripe;
			if (checkoutButton) checkoutButton.hidden = !isStripe;
			if (paypalContainer) paypalContainer.hidden = isStripe;
			document.querySelectorAll('[data-dc-method]').forEach(link => {
				link.hidden = link.dataset.dcMethod === (isStripe ? 'stripe' : 'paypal');
			});
			if (isStripe && checkoutMessage) checkoutMessage.hidden = true;
		};

		stripeRadio.addEventListener('change', function () {
			if (this.checked) togglePaymentMethod(true);
		});

		paypalRadio.addEventListener('change', function () {
			if (this.checked) togglePaymentMethod(false);
		});

		// The quiet links of the one column checkout pick the method too.
		document.querySelectorAll('[data-dc-method]').forEach(link => {
			link.addEventListener('click', () => {
				const radio = 'paypal' === link.dataset.dcMethod ? paypalRadio : stripeRadio;
				radio.checked = true;
				radio.dispatchEvent(new Event('change', { bubbles: true }));
				document.querySelector('[data-dc-method]:not([hidden])')?.focus();
			});
		});

		togglePaymentMethod(!paypalRadio.checked);
	}

	// Add checkout form handler
	const loadingOverlay = document.getElementById('loading-overlay');

	if (checkoutForm && countrySelect && (digicommerceVars.stripeEnabled || digicommerceVars.paypalEnabled)) {
		countrySelect.removeAttribute('required');
		checkoutForm.setAttribute('novalidate', '');

		const vatNumberField = document.getElementById('vat_number');
		if (vatNumberField) {
			vatNumberField.addEventListener('input', () => {
				vatNumberField.removeAttribute('aria-invalid');
				if (checkoutMessage) checkoutMessage.hidden = true;
			});
		}

		checkoutForm.addEventListener('submit', async function (e) {
			e.preventDefault();

			const submitButton = checkoutForm.querySelector('button.digicommerce-checkout-button');
			if (!submitButton || submitButton.hidden) return;
			const buttonText = submitButton.querySelector('.text') || submitButton;
			const originalButtonText = buttonText.innerHTML;

			DigiUI.toggleLoading(loadingOverlay, true);
			submitButton.disabled = true;
			buttonText.textContent = digicommerceVars.i18n.processing_payment;

			const validationHandlers = {
				onFailure: (message) => {
					DigiUI.handleValidationFailure(
						checkoutMessage,
						loadingOverlay,
						submitButton,
						originalButtonText,
						message
					);
				}
			};

			if (!DigiValidation.validateForm(checkoutForm, countrySelect, validationHandlers)) {
				return;
			}

			const emailField = checkoutForm.querySelector('input[name="billing_email"]');
			const emailValue = emailField?.value.trim();

			if (!emailValue || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailValue)) {
				emailField?.setAttribute('aria-invalid', 'true');
				DigiUI.handleValidationFailure(
					checkoutMessage,
					loadingOverlay,
					submitButton,
					originalButtonText,
					digicommerceVars.i18n.invalid_email
				);
				return;
			}

			if (checkoutMessage) checkoutMessage.hidden = true;

			if (!digicommerceVars.stripeEnabled || DigiStripe.busy) {
				DigiUI.toggleLoading(loadingOverlay, false);
				DigiUI.resetButton(submitButton, originalButtonText);
				return;
			}

			// One payment at a time, even when Enter is pressed twice. A payment the bank approved is finished, never paid again.
			DigiStripe.busy = true;
			try {
				DigiStripe.finish(await (DigiStripe.approved ? DigiStripe.complete(DigiStripe.approved) : DigiStripe.pay()));
			} catch (error) {
				DigiStripe.busy = false;
				// The bank approved the payment and only the answer was lost: the next press finishes it without a new charge.
				DigiUI.showMessage(checkoutMessage, DigiStripe.approved && digicommerceVars.i18n.payment_approved_retry ? digicommerceVars.i18n.payment_approved_retry : error.message);
				DigiUI.resetButton(submitButton, originalButtonText);
				DigiUI.toggleLoading(loadingOverlay, false);
			}
		});

		// Form validation
		checkoutForm.querySelectorAll('input[required]').forEach(input => {
			input.addEventListener('invalid', function (event) {
				event.preventDefault();
				input.setAttribute('aria-invalid', 'true');
			});

			input.addEventListener('input', function () {
				input.removeAttribute('aria-invalid');
			});
		});
	}
});
