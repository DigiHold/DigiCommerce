// Pays on the checkout page with PayPal in a real browser, through the sandbox buyer account, and times each step.
// Usage: PAYPAL_EMAIL=... PAYPAL_PASSWORD=... NODE_PATH=~/Documents/GitHub/DigiBlocks/node_modules node docs/tools/paypal.cjs <checkout url> [country]
const { chromium } = require('playwright');

(async () => {
	const [url, country = 'FR'] = process.argv.slice(2);
	const browser = await chromium.launch();
	const context = await browser.newContext({ viewport: { width: 1280, height: 1000 }, userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36' });
	const page = await context.newPage();
	const problems = [];
	const ajax = [];
	page.on('pageerror', (error) => problems.push('PAGEERROR ' + String(error).slice(0, 200)));
	page.on('requestfinished', async (request) => {
		if (!request.url().includes('admin-ajax.php')) return;
		const action = new URLSearchParams(request.postData() || '').get('action');
		const body = await (await request.response())?.text().catch(() => '');
		ajax.push(`${action} ${Math.round(request.timing().responseEnd)}ms ${String(body).slice(0, 160)}`);
	});

	await page.goto(url, { waitUntil: 'domcontentloaded' });
	await page.locator('button:has-text("Ok For Me")').first().click({ timeout: 10000 }).catch(() => {});
	const fill = async (selector, value) => { if (await page.locator(selector).count()) await page.fill(selector, value); };
	await fill('#billing_email', `buyer+${Date.now()}@example.com`);
	await fill('#billing_first_name', 'Test');
	await fill('#billing_last_name', 'Buyer');
	await fill('#billing_phone', '0600000000');
	await fill('#billing_address', '1 rue de Test');
	await fill('#billing_postcode', '75001');
	await fill('#billing_city', 'Paris');
	await fill('#billing_state', 'IDF');
	await page.evaluate((code) => {
		const select = document.getElementById('country');
		select.value = code;
		select.dispatchEvent(new Event('change', { bubbles: true }));
	}, country);
	await page.waitForTimeout(300);
	// VAT=<number> types an EU VAT number and lets the EU register answer.
	if (process.env.VAT && await page.locator('#vat_number').count()) {
		await page.fill('#vat_number', process.env.VAT);
		await page.locator('#vat_number').blur();
		await page.locator('#vat_number_status').filter({ hasText: /verified|not registered|did not answer/ }).waitFor({ timeout: 20000 }).catch(() => {});
	}
	// COUPON=<code> applies a DigiCommerce Pro coupon before paying.
	if (process.env.COUPON) {
		await page.locator('.coupon-text a').click();
		await page.fill('#coupon_code', process.env.COUPON);
		await page.click('#apply-coupon');
		await page.locator('#coupon-message:not(.hidden), .applied-coupon-wrap:not(.hidden)').first().waitFor({ timeout: 10000 }).catch(() => {});
		await page.waitForTimeout(800);
	}
	const total = await page.locator('#cart-total .total-price .price').first().textContent().catch(() => '?');

	if (await page.locator('#payment_method_paypal').count()) {
		await page.locator('label[for="payment_method_paypal"]').click();
	}
	const button = page.frameLocator('#paypal-button-container iframe').first().locator('[data-funding-source="paypal"], div[role="link"]').first();
	await button.waitFor({ timeout: 30000 });

	let step = 'popup';
	try {
	const [popup] = await Promise.all([page.waitForEvent('popup', { timeout: 30000 }), button.click()]);
	const opened = Date.now();
	await popup.waitForLoadState('domcontentloaded');
	if (process.env.POPSHOT) await popup.waitForTimeout(8000).then(() => popup.screenshot({ path: process.env.POPSHOT })).then(() => console.error('POPUP', popup.url().slice(0, 120)));
	// PayPal changes its login screen from time to time: the fields are found by type, the buttons by their words.
	await popup.locator('#email, input[type="email"], input[name="login_email"], input[autocomplete="username"]').first().fill(process.env.PAYPAL_EMAIL, { timeout: 60000 });
	await popup.locator('#email, input[type="email"], input[name="login_email"], input[autocomplete="username"]').first().press('Enter');
	if (process.env.POPSHOT) await popup.waitForTimeout(6000).then(() => popup.screenshot({ path: process.env.POPSHOT.replace('.png', '-2.png') })).then(async () => console.error('INPUTS', (await popup.locator('input:visible').evaluateAll((l) => l.map((i) => i.type + '#' + i.id + '@' + i.name))).join(' '), 'BUTTONS', (await popup.locator('button:visible').allInnerTexts()).join(' | ').slice(0, 200)));
	await popup.locator('#password, input[type="password"]').first().fill(process.env.PAYPAL_PASSWORD, { timeout: 30000 });
	await popup.locator('#password, input[type="password"]').first().press('Enter');
	// The sandbox page may come in French, behind its own cookie question.
	await popup.locator('#acceptAllButton, button:text-is("Accepter"), button:text-is("Accept")').first().click({ timeout: 8000 }).catch(() => {});
	const approve = popup.locator('[data-testid="submit-button-initial"], #payment-submit-btn, #confirmButtonTop, button:has-text("Accepter et"), button:has-text("Complete Purchase"), button:has-text("Pay Now"), button:has-text("Agree & Subscribe"), button:has-text("Continue")').first();
	await approve.waitFor({ timeout: 60000 }).catch(async (error) => {
		if (process.env.SHOT) await popup.screenshot({ path: process.env.SHOT, fullPage: true });
		console.error('BUTTONS', (await popup.locator('button').allInnerTexts()).join(' | ').slice(0, 300));
		throw error;
	});
	await approve.click();
	const approved = Date.now();

	step = 'success page';
	const outcome = await page.waitForURL(/order_id=/, { timeout: 90000 }).then(() => 'success').catch(() => 'no success page');
	const done = Date.now();
	const message = await page.locator('#checkout-message').textContent().catch(() => '');

	console.log(JSON.stringify({
		total,
		outcome,
		popup_ms: approved - opened,
		approve_to_success_ms: done - approved,
		final_url: page.url().replace(/token=[^&]+/, 'token=…'),
		message: (message || '').trim().slice(0, 200),
		ajax,
		problems: [...new Set(problems)],
	}, null, 1));
	} catch (error) {
		console.log(JSON.stringify({ failed_at: step, error: error.message.split('\n')[0], message: await page.locator('#checkout-message').textContent().catch(() => ''), ajax, problems }, null, 1));
	}
	await browser.close();
})();
