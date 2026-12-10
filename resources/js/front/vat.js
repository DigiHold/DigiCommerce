class VATCalculator {
    constructor() {
        // Elements
        this.form = document.getElementById('digicommerce-checkout-form');
        this.countrySelect = document.getElementById('country');
        this.vatNumberField = document.getElementById('vat_number_field');
        this.vatNumberInput = document.getElementById('vat_number');
        this.businessCountry = digicommerceVars.businessCountry;
        // What VIES said of each number typed, so a number is checked once.
        this.vies = {};
        this.checking = null;
        this.timer = null;
        // A check asked by a blur that waits for the press under way to end.
        this.deferred = false;
        this.pressing = false;

        // Ensure all required elements are present
        if (!this.form || !this.countrySelect) {
            return;
        }
        
        // Get tax rates from data attribute
        try {
            this.taxRates = JSON.parse(this.form.dataset.taxRates || '{}');
        } catch (error) {
            console.warn('Invalid tax rates JSON:', error);
            this.taxRates = {};
        }
        
        // Initialize event listeners
        this.initializeEventListeners();
        
        // Initial calculation
        this.updateFromSubtotal();

        // A VAT number saved in the account is checked with the EU register at once.
        if (this.vatNumberInput && this.vatNumberInput.value.trim()) {
            this.checkWithVies();
        }
    }

    initializeEventListeners() {
        // Country select change event
        if (this.countrySelect) {
            this.countrySelect.addEventListener('change', () => {
                this.updateFromSubtotal();
            });
        }

        // VAT number input event: the totals follow at once, the EU register is asked once typing pauses.
        if (this.vatNumberInput) {
            this.vatNumberInput.addEventListener('input', () => {
                this.updateFromSubtotal();
                clearTimeout(this.timer);
                this.timer = setTimeout(() => { this.timer = null; this.checkWithVies(); }, 700);
            });
            // The check of a blur waits for the press that moved the focus to end, so its status line never moves the pay button away.
            this.vatNumberInput.addEventListener('blur', () => {
                this.deferred = true;
                const run = () => {
                    document.removeEventListener('pointerup', run, true);
                    document.removeEventListener('pointercancel', run, true);
                    setTimeout(() => {
                        if (!this.deferred) return;
                        this.deferred = false;
                        this.checkWithVies();
                    }, 0);
                };
                if (this.pressing) {
                    document.addEventListener('pointerup', run, true);
                    document.addEventListener('pointercancel', run, true);
                } else {
                    run();
                }
            });
            ['pointerdown', 'pointerup', 'pointercancel'].forEach((type) => {
                document.addEventListener(type, () => { this.pressing = 'pointerdown' === type; }, true);
            });
        }
        if (this.countrySelect) {
            this.countrySelect.addEventListener('change', () => this.checkWithVies());
        }
    }

    // Draws the totals again: the cart, the coupon and the country are read from the page each time.
    updateFromSubtotal() {
        this.updateVATDisplay(this.countrySelect.value);
    }

    // Greek VAT numbers start with EL.
    prefix(countryCode) {
        return 'GR' === countryCode ? 'EL' : countryCode;
    }

    viesKey(countryCode) {
        const number = this.vatNumberInput ? this.vatNumberInput.value.toUpperCase().replace(/[^A-Z0-9]/g, '') : '';
        return number ? countryCode + ':' + number : '';
    }

    // Asks the shop, which asks VIES, whether the number exists. VAT stays on the total until VIES says yes.
    checkWithVies() {
        const country = this.countrySelect?.value;
        const key = this.viesKey(country);
        const crossBorder = this.isEUCountry(country) && this.isEUCountry(this.businessCountry) && country !== this.businessCountry;
        if (!key || !crossBorder || this.vies[key] || !this.formatValid(this.vatNumberInput.value, country)) {
            this.showVies(this.vies[key]);
            return this.checking || Promise.resolve();
        }
        this.vies[key] = 'pending';
        this.showVies('pending');
        const body = new URLSearchParams({ action: 'digicommerce_check_vat', nonce: digicommerceVars.vatNonce || '', country, vat_number: this.vatNumberInput.value });
        // Never waits forever: past 15 seconds the check gives up and VAT stays on the total.
        const stop = new AbortController();
        const limit = setTimeout(() => stop.abort(), 15000);
        const request = fetch(digicommerceVars.ajaxurl, { method: 'POST', body, signal: stop.signal })
            .then((response) => response.json())
            .then((result) => { this.vies[key] = result?.data?.state || 'unknown'; })
            .catch(() => { this.vies[key] = 'unknown'; })
            .then(() => {
                clearTimeout(limit);
                // A number that VIES could not check is asked again on the next try.
                if ('unknown' === this.vies[key]) delete this.vies[key];
                const state = this.vies[key] || 'unknown';
                // Only the newest check frees the payment.
                if (this.checking === request) this.checking = null;
                if (key === this.viesKey(this.countrySelect?.value)) this.showVies(state);
                this.updateFromSubtotal();
            });
        this.checking = request;
        return request;
    }

    // Resolves once no check is running or waiting to start, so a payment starts on the final total.
    async settled() {
        if (this.timer || this.deferred) {
            clearTimeout(this.timer);
            this.timer = null;
            this.deferred = false;
            this.checkWithVies();
        }
        while (this.checking) {
            await this.checking;
        }
    }

    showVies(state) {
        if (!this.vatNumberInput) return;
        let note = document.getElementById('vat_number_status');
        if (!note) {
            note = document.createElement('p');
            note.id = 'vat_number_status';
            note.className = 'dc-help';
            note.setAttribute('role', 'status');
            this.vatNumberInput.insertAdjacentElement('afterend', note);
        }
        const texts = {
            pending: digicommerceVars.i18n.vat_checking,
            valid: digicommerceVars.i18n.vat_verified,
            invalid: digicommerceVars.i18n.vat_not_registered,
            unknown: digicommerceVars.i18n.vat_no_answer,
        };
        note.textContent = texts[state] || '';
        note.hidden = !note.textContent;
    }

    isEUCountry(countryCode) {
        return this.taxRates[countryCode]?.eu === true;
    }

    formatValid(vatNumber, countryCode) {
        const input = this.vatNumberInput;
        this.vatNumberInput = null;
        const valid = this.validateVATNumber(vatNumber, countryCode);
        this.vatNumberInput = input;
        return valid;
    }

    validateVATNumber(vatNumber, countryCode) {
        if (!vatNumber) return false;
        
        // Remove spaces and convert to uppercase
        vatNumber = vatNumber.toUpperCase().replace(/[^A-Z0-9]/g, '');
        
        // Only validate for EU countries
        if (!this.isEUCountry(countryCode)) {
            return false;
        }
        
        // Check if starts with country code (EL for Greece)
        if (!vatNumber.startsWith(this.prefix(countryCode))) {
            if (this.vatNumberInput) {
                this.vatNumberInput.setCustomValidity(digicommerceVars.i18n.vat_number);
                this.vatNumberInput.reportValidity();
            }
            return false;
        }

        // Basic format validation (EU VAT numbers are at least 8 characters)
        if (vatNumber.length < 8) {
            if (this.vatNumberInput) {
                this.vatNumberInput.setCustomValidity(digicommerceVars.i18n.vat_short);
                this.vatNumberInput.reportValidity();
            }
            return false;
        }
        
        // Country-specific format validation
        const countryFormats = {
            'AT': /^ATU[0-9]{8}$/, // Austria
            'BE': /^BE[0-9]{10}$/, // Belgium
            'BG': /^BG[0-9]{9,10}$/, // Bulgaria
            'CY': /^CY[0-9]{8}[A-Z]$/, // Cyprus
            'CZ': /^CZ[0-9]{8,10}$/, // Czech Republic
            'DE': /^DE[0-9]{9}$/, // Germany
            'DK': /^DK[0-9]{8}$/, // Denmark
            'EE': /^EE[0-9]{9}$/, // Estonia
            'EL': /^EL[0-9]{9}$/, // Greece
            'ES': /^ES[A-Z0-9][0-9]{7}[A-Z0-9]$/, // Spain
            'FI': /^FI[0-9]{8}$/, // Finland
            'FR': /^FR[0-9A-Z]{2}[0-9]{9}$/, // France
            'HR': /^HR[0-9]{11}$/, // Croatia
            'HU': /^HU[0-9]{8}$/, // Hungary
            'IE': /^IE[0-9][A-Z0-9][0-9]{5}[A-Z]$/, // Ireland
            'IT': /^IT[0-9]{11}$/, // Italy
            'LT': /^LT([0-9]{9}|[0-9]{12})$/, // Lithuania
            'LU': /^LU[0-9]{8}$/, // Luxembourg
            'LV': /^LV[0-9]{11}$/, // Latvia
            'MT': /^MT[0-9]{8}$/, // Malta
            'NL': /^NL[0-9]{9}B[0-9]{2}$/, // Netherlands
            'PL': /^PL[0-9]{10}$/, // Poland
            'PT': /^PT[0-9]{9}$/, // Portugal
            'RO': /^RO[0-9]{2,10}$/, // Romania
            'SE': /^SE[0-9]{12}$/, // Sweden
            'SI': /^SI[0-9]{8}$/, // Slovenia
            'SK': /^SK[0-9]{10}$/ // Slovakia
        };
        
        // If we have a specific format for this country, validate against it
        const format = countryFormats[this.prefix(countryCode)];
        if (format) {
            if (!format.test(vatNumber)) {
                if (this.vatNumberInput) {
                    this.vatNumberInput.setCustomValidity(digicommerceVars.i18n.vat_invalid + countryCode);
                    this.vatNumberInput.reportValidity();
                }
                return false;
            }
        }

        // Clear any previous validation messages
        if (this.vatNumberInput) {
            this.vatNumberInput.setCustomValidity('');
        }

        return true;
    }

	// VAT rate the sale pays: the seller's at home, the buyer's in the EU without a valid VAT number, none otherwise.
	appliedRate(buyerCountry = this.countrySelect?.value) {
		if (!buyerCountry) return 0;
		if (buyerCountry === this.businessCountry) {
			return parseFloat(this.taxRates[this.businessCountry]?.rate) || 0;
		}
		// EU rules apply only between two EU countries, as on the server.
		if (this.isEUCountry(buyerCountry) && this.isEUCountry(this.businessCountry)) {
			const vatNumber = this.vatNumberInput ? this.vatNumberInput.value.trim() : '';
			// No VAT only for a number the EU register confirmed, as the server decides.
			if (!(vatNumber && this.formatValid(vatNumber, buyerCountry) && 'valid' === this.vies[this.viesKey(buyerCountry)])) {
				return parseFloat(this.taxRates[buyerCountry]?.rate) || 0;
			}
		}
		return 0;
	}

	updateVATDisplay(buyerCountry) {
		const isEU = this.isEUCountry(buyerCountry) && this.isEUCountry(this.businessCountry);
		const isSameCountry = buyerCountry === this.businessCountry;

		// Show VAT number field only for EU buyers (except domestic)
		if (this.vatNumberField) {
			this.vatNumberField.hidden = !(isEU && !isSameCountry);
		}
		if (this.vatNumberInput && buyerCountry) {
			this.vatNumberInput.placeholder = this.prefix(buyerCountry) + '123456789';
		}

		// The checkout draws its totals with the rate of this country.
		if (window.digicommerceTotals) {
			window.digicommerceTotals.render();
		} else {
			document.dispatchEvent(new CustomEvent('digicommerce:totals'));
		}
	}
}

// Initialize when DOM is loaded and store the instance globally
document.addEventListener('DOMContentLoaded', () => {
    window.vatCalculator = new VATCalculator();
});