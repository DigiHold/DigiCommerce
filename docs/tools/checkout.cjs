// Pays on the checkout page in a real browser with a Stripe test card, and times each step.
// Usage: NODE_PATH=~/Documents/GitHub/DigiBlocks/node_modules node docs/tools/checkout.cjs <checkout url> [card] [country] [vat number]
// Cards: 4242424242424242 (success), 4000002760003184 (3D Secure), 4000000000009995 (declined), none (a free order).
// COUPON=<code> applies a DigiCommerce Pro coupon before paying; AFFILIATE=<affiliate id> arrives as that affiliate's visitor.
// RAW_URL=1 prints the thank you page address with its token, for docs/tools/upsell.cjs.
const { chromium } = require('playwright');

(async () => {
	const [url, card = '4242424242424242', country = 'FR', vat = ''] = process.argv.slice(2);
	const browser = await chromium.launch();
	// A plain Chrome user agent, so Stripe's bot checks treat the run like a buyer.
	const page = await (await browser.newContext({ viewport: { width: 1280, height: 1000 }, userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36' })).newPage();
	const problems = [];
	const ajax = [];
	page.on('pageerror', (error) => problems.push('PAGEERROR ' + String(error).slice(0, 200)));
	page.on('console', (message) => (message.type() === 'error' || message.text().startsWith('[digi]')) && problems.push(message.text().slice(0, 200)));
	page.on('requestfinished', async (request) => {
		if (!request.url().includes('admin-ajax.php')) return;
		const timing = request.timing();
		const action = new URLSearchParams(request.postData() || '').get('action');
		const body = await (await request.response())?.text().catch(() => '');
		ajax.push(`${action} ${Math.round(timing.responseEnd)}ms ${String(body).slice(0, 160)}`);
	});

	const stripeCalls = [];
	page.on('response', (response) => {
		if (/api\.stripe\.com\/v1\/(confirmation_tokens|payment_intents|setup_intents|elements)/.test(response.url())) stripeCalls.push(response.status() + ' ' + response.url().split('?')[0].replace('https://api.stripe.com/v1/', ''));
	});
	if (process.env.AFFILIATE) await page.context().addCookies([{ name: 'digicommerce_affiliate', value: process.env.AFFILIATE, url: new URL(url).origin }]);
	const started = Date.now();
	await page.goto(url, { waitUntil: 'domcontentloaded' });
	const frame = page.frameLocator('#payment-element iframe').first();
	if (card !== 'none') await frame.locator('input[name="number"]').waitFor({ timeout: 30000 });
	const loaded = Date.now();

	// A cookie banner may cover the form.
	await page.locator('button:has-text("Ok For Me"), button:has-text("Accept")').first().click({ timeout: 1500 }).catch(() => {});

	const fill = async (selector, value) => { if (await page.locator(selector).count()) await page.fill(selector, value); };
	await fill('#billing_email', `buyer+${Date.now()}@example.com`);
	await fill('#billing_first_name', 'Test');
	await fill('#billing_last_name', 'Buyer');
	await fill('#billing_phone', '0600000000');
	await fill('#billing_address', '1 rue de Test');
	await fill('#billing_postcode', '75001');
	await fill('#billing_city', 'Paris');
	await fill('#billing_state', 'IDF');
	await page.evaluate(({ country, vat }) => {
		const select = document.getElementById('country');
		if (select) {
			select.value = country;
			select.dispatchEvent(new Event('change', { bubbles: true }));
		}
		const number = document.getElementById('vat_number');
		if (number && vat) {
			number.value = vat;
			number.dispatchEvent(new Event('input', { bubbles: true }));
		}
	}, { country, vat });
	await page.waitForTimeout(300);

	let coupon = '';
	if (process.env.COUPON) {
		await page.locator('.coupon-text a').click();
		await page.fill('#coupon_code', process.env.COUPON);
		await page.click('#apply-coupon');
		await page.locator('#coupon-message:not(.hidden), .applied-coupon-wrap:not(.hidden)').first().waitFor({ timeout: 10000 }).catch(() => {});
		await page.waitForTimeout(800);
		coupon = ((await page.locator('#coupon-message').textContent().catch(() => '')) || (await page.locator('#applied-coupon').textContent().catch(() => '')) || '').trim();
	}

	const total = await page.locator('#cart-total .total-price .price').first().textContent().catch(() => '?');
	// Types the card, and types it again if Stripe swallowed keys while it was still busy.
	const type = async (name, value) => {
		const input = frame.locator(`input[name="${name}"]`);
		for (let attempt = 0; attempt < 3; attempt++) {
			await input.click();
			await input.fill('');
			await input.pressSequentially(value, { delay: 40 });
			if ((await input.inputValue()).replace(/\D/g, '') === value) return;
			await page.waitForTimeout(500);
		}
	};
	if (card !== 'none') {
		await type('number', card);
		await type('expiry', '1234');
		await type('cvc', '123');
		// Leave the field as a buyer does before reaching the button.
		await frame.locator('input[name="cvc"]').press('Tab');
	}

	if (process.env.SHOT) await page.screenshot({ path: process.env.SHOT, fullPage: true });
	// Link grows under the card once it is complete, so wait for the layout to settle before clicking.
	await page.waitForTimeout(2000);
	await page.locator('button.digicommerce-checkout-button').scrollIntoViewIfNeeded();
	if (process.env.DEBUG) {
		console.error('HIT', await page.evaluate(() => {
			const box = document.querySelector('button.digicommerce-checkout-button').getBoundingClientRect();
			const hit = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
			return `${box.x},${box.y},${box.width}x${box.height} -> ${hit?.tagName}.${hit?.className} ${hit?.id}`.slice(0, 200);
		}));
	}
	if (process.env.PE) {
		await page.locator('#payment-element').screenshot({ path: process.env.PE });
		console.error('VALUES', await frame.locator('input[name="number"]').inputValue(), '|', await frame.locator('input[name="expiry"]').inputValue());
	}
	const totalAtPay = await page.locator('#cart-total .total-price .price').first().textContent().catch(() => '?');
	const vatStatus = await page.locator('#vat_number_status').textContent().catch(() => '');
	const clicked = Date.now();
	await page.click('button.digicommerce-checkout-button');
	if (process.env.SHOT) await page.waitForTimeout(6000).then(() => page.screenshot({ path: process.env.SHOT.replace('.png', '-after.png'), fullPage: false }));

	// 3D Secure: press Complete in the Stripe test challenge, inside its nested frames, until the page moves on.
	let threeds = '';
	const deadline = Date.now() + 60000;
	while (Date.now() < deadline && !/order_id=/.test(page.url())) {
		for (const child of page.frames()) {
			if (!/stripe\.com/.test(child.url()) || !/3ds|challenge|authorize/i.test(child.url())) continue;
			const button = child.locator('#test-source-authorize-3ds');
			if (await button.count().catch(() => 0) && await button.isVisible().catch(() => false)) {
				await button.click().catch(() => {});
				threeds = 'challenge completed';
			}
		}
		if (process.env.DEBUG) console.error(page.frames().map((f) => f.url().slice(0, 90)).filter((u) => u.includes('stripe')).join(' | '));
		const failed = await page.locator('#checkout-message.bg-red-500:not(.hidden)').count().catch(() => 0);
		if (failed && !threeds) break;
		await page.waitForTimeout(500);
	}
	const outcome = /order_id=/.test(page.url()) ? 'success' : 'no success page';
	const done = Date.now();
	const message = await page.locator('#checkout-message').textContent().catch(() => '');

	console.log(JSON.stringify({
		total,
		total_at_pay: totalAtPay,
		vat_status: vatStatus,
		coupon,
		outcome,
		threeds,
		page_load_ms: loaded - started,
		click_to_success_ms: done - clicked,
		final_url: process.env.RAW_URL ? page.url() : page.url().replace(/token=[^&]+/, 'token=…'),
		message: (message || '').trim().slice(0, 200),
		ajax,
		stripe: stripeCalls.slice(-8),
		problems: [...new Set(problems)],
	}, null, 1));
	await browser.close();
})();
