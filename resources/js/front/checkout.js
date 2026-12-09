// UI Utility Functions
const DigiUI = {
    showMessage: (element, message, isError = true) => {
        element.textContent = message;
        element.classList.remove('hidden', 'bg-green-500', 'bg-red-500');
        element.classList.add(isError ? 'bg-red-500' : 'bg-green-500', 'text-white');
    
        // Calculate the element's position
        const elementPosition = element.getBoundingClientRect().top;
        const offsetPosition = elementPosition + window.pageYOffset - 100;

        // Smoothly scroll to the message
        window.scrollTo({
            top: offsetPosition,
            behavior: 'smooth'
        });
    },

    hideMessage: (element, delay = 5000) => {
        setTimeout(() => {
            element.classList.add('hidden');
        }, delay);
    },

    toggleLoading: (overlay, show) => {
        if (show) {
            overlay.classList.remove('hidden');
            overlay.classList.add('flex');
        } else {
            overlay.classList.add('hidden');
            overlay.classList.remove('flex');
        }
    },

    resetButton: (button, originalText) => {
        button.disabled = false;
        button.textContent = originalText;
    },

    handleValidationFailure: (messageEl, loadingOverlay, submitButton, originalButtonText, message) => {
        DigiUI.showMessage(messageEl, message);
        DigiUI.toggleLoading(loadingOverlay, false);
        DigiUI.resetButton(submitButton, originalButtonText);
    }
};

// Ajax helper: posts fields to admin-ajax and returns the JSON answer.
const digiPost = (fields) => fetch(digicommerceVars.ajaxurl, {
	method: 'POST',
	headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
	body: new URLSearchParams(fields)
}).then(response => response.json());

// Message of a failed Ajax answer, sent as a string or as { message }.
const digiError = (result, fallback) => (typeof result?.data === 'string' ? result.data : result?.data?.message) || fallback;

// Stripe Payment Element, Express Checkout buttons and the one request payment.
const DigiStripe = {
	stripe: null,
	busy: false,
	elements: null,
	expressElements: null,
	mode: null,

	init(form) {
		this.form = form;
		this.stripe = Stripe(digicommerceVars.publishableKey);

		const quote = this.quote();
		this.mode = quote.total > 0 ? 'payment' : (quote.hasSubscription ? 'setup' : null);

		const container = document.getElementById('payment-element') || document.getElementById('card-element');
		if (!this.mode) {
			// Nothing to pay: the order is created without asking for a payment method.
			if (container) container.closest('div').style.display = 'none';
			return;
		}

		this.elements = this.stripe.elements(this.elementsOptions(quote));
		const payment = this.elements.create('payment', {
			layout: 'tabs',
			fields: { billingDetails: { name: 'never', email: 'never', phone: 'never', address: 'never' } }
		});
		payment.mount(container);
		payment.on('change', (event) => this.showError(event.error?.message));

		this.initExpress(quote);

		// Totals move with the country and the VAT number.
		document.addEventListener('digicommerce:totals', () => {
			if ('payment' !== this.mode) return;
			const amount = this.toMinor(this.quote().total);
			this.elements.update({ amount });
			this.expressElements?.update({ amount });
		});
	},

	elementsOptions(quote) {
		const options = {
			mode: this.mode,
			currency: digicommerceVars.stripeCurrency,
			excludedPaymentMethodTypes: digicommerceVars.stripeExcluded || [],
			appearance: digicommerceVars.stripeAppearance || { theme: 'stripe' }
		};
		if ('payment' === this.mode) {
			options.amount = this.toMinor(quote.total);
			if (quote.hasSubscription) options.setupFutureUsage = 'off_session';
		}
		return options;
	},

	// Apple Pay, Google Pay and Link above the form, shown only when the browser offers one of them.
	initExpress(quote) {
		let box = document.getElementById('express-checkout-element');
		if (!box) {
			box = document.createElement('div');
			box.id = 'express-checkout-element';
			this.form.prepend(box);
		}

		this.expressElements = this.stripe.elements(this.elementsOptions(quote));
		const express = this.expressElements.create('expressCheckout', { emailRequired: true, billingAddressRequired: true });
		express.mount(box);
		box.hidden = true;

		express.on('ready', ({ availablePaymentMethods }) => {
			box.hidden = !availablePaymentMethods;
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
			return this.complete(result.data.intent);
		}
		return result;
	},

	async complete(intent) {
		return this.answer(await digiPost({
			action: 'digicommerce_stripe_complete',
			checkout_nonce: this.nonce(),
			intent
		}));
	},

	finish(result) {
		if (result.data?.order_id) {
			localStorage.setItem('last_order_id', result.data.order_id);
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
		box.classList.toggle('hidden', !message);
		box.classList.toggle('flex', !!message);
	}
};


document.addEventListener('DOMContentLoaded', function () {
    const checkoutForm = document.getElementById('digicommerce-checkout-form');
	const urlParams = new URLSearchParams(window.location.search);
    
    // If checkout form
    if (checkoutForm) {
        if (digicommerceVars.stripeEnabled) {
            DigiStripe.init(checkoutForm);
            DigiStripe.resume();
        }

        // Initialize PayPal if enabled
        if (digicommerceVars.paypalEnabled) {
			const cartItems = JSON.parse(digicommerceVars.cartItems || '[]');
			
			// Check if any item is a subscription
			const hasSubscription = cartItems.some(item => item.subscription_enabled);
			const subscriptionItems = cartItems.filter(item => item.subscription_enabled);
			const oneTimeItems = cartItems.filter(item => !item.subscription_enabled);
		
			// Check if PayPal can handle this cart
			const paypalCanHandleCart = hasSubscription ? 
				(subscriptionItems.length === 1 && oneTimeItems.length === 0) : 
				true; // PayPal can handle all one-time products
		
			// PayPal button configuration
			const paypalConfig = {
				fundingSource: paypal.FUNDING.PAYPAL,
				style: {
					layout: 'vertical',
					shape: 'rect',
					label: hasSubscription ? 'subscribe' : 'pay'
				}
			};
		
			if (hasSubscription && paypalCanHandleCart) {
				// Handle subscription flow - only if PayPal can handle it
				paypalConfig.createSubscription = async (data, actions) => {
					try {
						if (!checkoutForm) {
							throw new Error(digicommerceVars.i18n.checkout_form_not_found);
						}
			
						const formData = new FormData(checkoutForm);
						DigiUI.toggleLoading(document.getElementById('loading-overlay'), true);
			
						// Create the PayPal plan with current pricing
						const planResponse = await fetch(digicommerceVars.ajaxurl, {
							method: 'POST',
							headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
							body: new URLSearchParams({
								action: 'digicommerce_create_paypal_plan',
								nonce: formData.get('checkout_nonce'),
								first_name: formData.get('billing_first_name'),
								last_name: formData.get('billing_last_name'),
								email: formData.get('billing_email'),
								country: formData.get('billing_country'),
								vat_number: formData.get('billing_vat_number'),
							})
						});
			
						const planResult = await planResponse.json();
			
						if (!planResult.success) {
							const errorMessage = planResult.data?.message || digicommerceVars.i18n.paypal_plan_creation_failed;
							throw new Error(errorMessage);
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
						console.error('Subscription creation error:', error);
						DigiUI.toggleLoading(document.getElementById('loading-overlay'), false);
						DigiUI.showMessage(document.getElementById('checkout-message'), error.message);
						throw error;
					}
				};
			} else {
				// Handle one-time payment flow (or mixed cart that PayPal will treat as one-time)
				paypalConfig.createOrder = createOneTimeOrder;
			}
		
			// Common one-time order creation function
			async function createOneTimeOrder(data, actions) {
				try {
					if (!checkoutForm) {
						throw new Error(digicommerceVars.i18n.checkout_form_not_found);
					}
		
					const formData = new FormData(checkoutForm);
					
					// Calculate totals properly for multiple products
					const subtotal = cartItems.reduce((sum, item) => sum + parseFloat(item.price), 0);
					
					// Calculate discount on subtotal first
					let discountAmount = 0;
					if (digicommerceVars.cartDiscount) {
						const discount = JSON.parse(digicommerceVars.cartDiscount);
						if (discount.type === 'percentage') {
							discountAmount = (subtotal * discount.amount) / 100;
						} else {
							discountAmount = Math.min(discount.amount, subtotal);
						}
					}
					
					// Calculate discounted subtotal
					const discountedSubtotal = subtotal - discountAmount;
					
					// Same VAT rule as the totals on the page and the server.
					const vatRate = window.vatCalculator?.appliedRate ? window.vatCalculator.appliedRate(formData.get('billing_country')) : 0;
		
					// Calculate VAT on discounted subtotal
					const vatAmount = discountedSubtotal * vatRate;
					
					// Calculate final total
					const finalTotal = discountedSubtotal + vatAmount;
		
					// Validate totals
					if (finalTotal <= 0) {
						throw new Error(digicommerceVars.i18n.invalid_order_total);
					}
		
					// Create PayPal order with proper breakdown
					const orderConfig = {
						purchase_units: [{
							amount: {
								currency_code: digicommerceVars.currency,
								value: finalTotal.toFixed(2),
								breakdown: {
									item_total: {
										currency_code: digicommerceVars.currency,
										value: subtotal.toFixed(2)
									}
								}
							},
							items: cartItems.map(item => ({
								name: item.name + (item.variation_name ? ` (${item.variation_name})` : ''),
								unit_amount: {
									currency_code: digicommerceVars.currency,
									value: parseFloat(item.price).toFixed(2)
								},
								quantity: 1,
								category: 'DIGITAL_GOODS'
							}))
						}]
					};
		
					// Add VAT to breakdown if applicable
					if (vatAmount > 0) {
						orderConfig.purchase_units[0].amount.breakdown.tax_total = {
							currency_code: digicommerceVars.currency,
							value: vatAmount.toFixed(2)
						};
					}
		
					// Add discount to breakdown if applicable
					if (discountAmount > 0) {
						orderConfig.purchase_units[0].amount.breakdown.discount = {
							currency_code: digicommerceVars.currency,
							value: discountAmount.toFixed(2)
						};
					}
		
					return actions.order.create(orderConfig);
				} catch (error) {
					console.error('Order creation error:', error);
					DigiUI.showMessage(document.getElementById('checkout-message'), error.message);
					throw error;
				}
			}
		
			// Common handlers for all payment types
			paypalConfig.onApprove = async (data, actions) => {
				try {
					// First, capture the PayPal order if it's a one-time payment
					let captureResult;
		
					if (data.orderID && !data.subscriptionID) {
						captureResult = await actions.order.capture();
					}
		
					const formData = new FormData(checkoutForm);
					const messageEl = document.getElementById('checkout-message');
		
					DigiUI.toggleLoading(document.getElementById('loading-overlay'), true);
		
					const checkoutData = new URLSearchParams({
						action: 'digicommerce_process_checkout',
						checkout_nonce: formData.get('checkout_nonce'),
						payment_method: 'paypal',
						paypal_order_id: data.orderID,
						paypal_subscription_id: data.subscriptionID,
						email: formData.get('billing_email'),
						first_name: formData.get('billing_first_name'),
						last_name: formData.get('billing_last_name'),
						company: formData.get('billing_company'),
						country: formData.get('billing_country'),
						address: formData.get('billing_address'),
						city: formData.get('billing_city'),
						postcode: formData.get('billing_postcode'),
						state: formData.get('billing_state'),
						phone: formData.get('billing_phone'),
						vat_number: formData.get('billing_vat_number'),
					});
		
					// Add mailing list subscription status if the checkbox exists
					const mailingListCheckbox = document.getElementById('subscribe_mailing_list');
					if (mailingListCheckbox) {
						checkoutData.append('subscribe_mailing_list', mailingListCheckbox.checked ? '1' : '0');
					}
		
					// Add abandoned cart params from URL if they exist
					if (urlParams.get('from_abandoned') === '1') {
						checkoutData.append('from_abandoned', '1');
						if (urlParams.get('coupon')) {
							checkoutData.append('recovery_coupon', urlParams.get('coupon'));
						}
					}
		
					// Process checkout with PayPal data
					const response = await fetch(digicommerceVars.ajaxurl, {
						method: 'POST',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: checkoutData
					});
		
					const result = await response.json();
					
					if (result.success && result.data.redirect) {
						if (result.data.order_id) {
							localStorage.setItem('last_order_id', result.data.order_id);
						}
						window.location.href = result.data.redirect;
					} else {
						const errorMessage = result.data?.message || digicommerceVars.i18n.paypal_processing_failed;
						throw new Error(errorMessage);
					}
		
				} catch (error) {
					console.error('PayPal payment processing error:', error);
					const errorMessage = error.message || digicommerceVars.i18n.paypal_processing_failed;
					DigiUI.showMessage(document.getElementById('checkout-message'), errorMessage);
					DigiUI.toggleLoading(document.getElementById('loading-overlay'), false);
				}
			};
		
			paypalConfig.onError = (err) => {
				console.error('PayPal error:', err);
				const errorMessage = err?.message || digicommerceVars.i18n.paypal_failed;
				DigiUI.showMessage(document.getElementById('checkout-message'), errorMessage);
				DigiUI.toggleLoading(document.getElementById('loading-overlay'), false);
			};
		
			paypalConfig.onCancel = () => {
				DigiUI.showMessage(document.getElementById('checkout-message'), digicommerceVars.i18n.paypal_cancelled);
				DigiUI.toggleLoading(document.getElementById('loading-overlay'), false);
			};
		
			// Always render PayPal buttons - let backend validation handle unsupported scenarios
			paypal.Buttons(paypalConfig).render('#paypal-button-container');
			
			// Add payment method change handler to show PayPal limitations when PayPal is selected
			const paypalRadio = document.getElementById('payment_method_paypal');
			if (paypalRadio) {
				paypalRadio.addEventListener('change', function() {
					if (this.checked && !paypalCanHandleCart) {
						const messageEl = document.getElementById('checkout-message');
						const errorMessage = subscriptionItems.length > 1 
							? digicommerceVars.i18n.multiple_subscriptions_error
							: digicommerceVars.i18n.mixed_cart_error;
						
						DigiUI.showMessage(messageEl, errorMessage);
					}
				});
			}
			
			// Clear error message when switching to Stripe
			const stripeRadio = document.getElementById('payment_method_stripe');
			if (stripeRadio) {
				stripeRadio.addEventListener('change', function() {
					if (this.checked) {
						const messageEl = document.getElementById('checkout-message');
						messageEl.classList.add('hidden');
					}
				});
			}
		}
    }

    // Country select styling
    const countrySelect = document.getElementById('country');
    if (countrySelect) {
        const choices = new Choices(countrySelect, {
            searchEnabled: true,
            searchPlaceholderValue: countrySelect.dataset.placeholder,
            searchResultLimit: -1,
        });

        const countryCode = urlParams.get('country');

        if (countryCode) {
            const optionToSelect = countrySelect.querySelector(`option[value="${countryCode}"]`);
            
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

    // Input focus
    const inputs = document.querySelectorAll('.digi__form .field input');
    if (inputs) {
        inputs.forEach(input => {
            const handleInputState = () => {
                if (input.value !== '') {
                    input.classList.add('focused');
                } else {
                    input.classList.remove('focused');
                }
            };

            // Set initial state
            handleInputState();
            
            // Handle events
            input.addEventListener('blur', handleInputState);
            input.addEventListener('input', handleInputState);
        });
    }

    // Form Validation Functions
    const DigiValidation = {
        validateCountry: (countrySelect, handlers) => {
            if (!countrySelect.value) {
                handlers.onFailure(digicommerceVars.i18n.select_country);
                return false;
            }
            return true;
        },

        validateRequiredFields: (form, handlers) => {
            const requiredFields = form.querySelectorAll('input[required]');
            let isValid = true;

            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                }
            });

            if (!isValid) {
                handlers.onFailure(digicommerceVars.i18n.required_fields);
                return false;
            }
            return true;
        },

        validateVATNumber: (form, countrySelect, handlers) => {
            if (!window.vatCalculator) return true;

            const countryCode = countrySelect.value;
            const vatNumberField = document.getElementById('vat_number');
            const vatNumberContainer = document.getElementById('vat_number_field');
            
            if (!vatNumberField || vatNumberContainer.style.display === 'none') {
                return true;
            }

            if (window.vatCalculator.isEUCountry(countryCode)) {
                const vatNumber = vatNumberField.value.trim();
                
                if (vatNumber && !window.vatCalculator.validateVATNumber(vatNumber, countryCode)) {
                    handlers.onFailure(digicommerceVars.i18n.vat_invalid || 'Invalid VAT number format');
                    vatNumberField.classList.add('border-red-500');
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
    
    // Payment method handling
    const stripeRadio = document.getElementById('payment_method_stripe');
    const paypalRadio = document.getElementById('payment_method_paypal');
    const stripeSection = document.querySelector('.digicommerce-stripe');
    const paypalSection = document.querySelector('.digicommerce-paypal');
    const checkoutButton = document.querySelector('.digicommerce-checkout-button');
    const paypalContainer = document.getElementById('paypal-button-container');

    if (stripeRadio && paypalRadio && stripeSection && paypalSection) {
        paypalSection.style.opacity = '0';
        paypalSection.style.display = 'none';
        paypalContainer.style.display = 'none';

        function togglePaymentMethod(isStripe) {
            if (isStripe) {
                paypalSection.style.opacity = '0';
                setTimeout(() => {
                    paypalSection.style.display = 'none';
                    stripeSection.style.display = 'flex';
                    checkoutButton.style.display = 'flex';
                    paypalContainer.style.display = 'none';
                    void stripeSection.offsetWidth;
                    stripeSection.style.opacity = '1';
                    checkoutButton.style.opacity = '1';
                }, 300);
            } else {
                stripeSection.style.opacity = '0';
                checkoutButton.style.opacity = '0';
                setTimeout(() => {
                    stripeSection.style.display = 'none';
                    paypalSection.style.display = 'flex';
                    checkoutButton.style.display = 'none';
                    paypalContainer.style.display = 'flex';
                    void paypalSection.offsetWidth;
                    paypalSection.style.opacity = '1';
                }, 300);
            }
        }

        stripeRadio.addEventListener('change', function() {
            if (this.checked) {
                togglePaymentMethod(true);
            }
        });

        paypalRadio.addEventListener('change', function() {
            if (this.checked) {
                togglePaymentMethod(false);
            }
        });

        if (stripeRadio.checked) {
            stripeSection.style.display = 'flex';
            stripeSection.style.opacity = '1';
            checkoutButton.style.display = 'flex';
            checkoutButton.style.opacity = '1';
            paypalContainer.style.display = 'none';
        } else if (paypalRadio.checked) {
            paypalSection.style.display = 'flex';
            paypalSection.style.opacity = '1';
            checkoutButton.style.display = 'none';
            paypalContainer.style.display = 'flex';
        }

        stripeSection.style.transition = 'opacity 300ms ease-in-out';
        paypalSection.style.transition = 'opacity 300ms ease-in-out';
        checkoutButton.style.transition = 'all 300ms ease-in-out';
    }

    // Add checkout form handler
    const loadingOverlay = document.getElementById('loading-overlay');
    const checkoutMessage = document.getElementById('checkout-message');

    if (checkoutForm && countrySelect && (digicommerceVars.stripeEnabled || digicommerceVars.paypalEnabled)) {
        countrySelect.removeAttribute('required');
        checkoutForm.setAttribute('novalidate', '');
        
        const vatNumberField = document.getElementById('vat_number');
        if (vatNumberField) {
            vatNumberField.addEventListener('input', () => {
                vatNumberField.classList.remove('border-red-500');
                checkoutMessage.classList.add('hidden');
            });
        }

        checkoutForm.addEventListener('submit', async function(e) {
            e.preventDefault();

            const submitButton = checkoutForm.querySelector('button.digicommerce-checkout-button .text');
            const originalButtonText = submitButton.textContent;

            DigiUI.toggleLoading(loadingOverlay, true);
            submitButton.disabled = true;
            submitButton.textContent = digicommerceVars.i18n.processing_payment;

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
                DigiUI.handleValidationFailure(
                    checkoutMessage,
                    loadingOverlay,
                    submitButton,
                    originalButtonText,
                    digicommerceVars.i18n.invalid_email
                );
                return;
            }

            checkoutMessage.classList.add('hidden');

            if (!digicommerceVars.stripeEnabled || DigiStripe.busy) {
                return;
            }

            // One payment at a time, even when Enter is pressed twice.
            DigiStripe.busy = true;
            try {
                DigiStripe.finish(await DigiStripe.pay());
            } catch (error) {
                DigiStripe.busy = false;
                DigiUI.showMessage(checkoutMessage, error.message);
                DigiUI.resetButton(submitButton, originalButtonText);
                DigiUI.toggleLoading(loadingOverlay, false);
            }
        });

        // Form validation
        checkoutForm.querySelectorAll('input[required]').forEach(input => {
            input.addEventListener('invalid', function(event) {
                event.preventDefault();
                input.classList.add('invalid');
            });

            input.addEventListener('input', function() {
                input.classList.remove('invalid');
            });
        });
    }
});