// Takes the one click offer of DigiCommerce Pro on a thank you page, in a real browser.
// Usage: NODE_PATH=~/Documents/GitHub/DigiBlocks/node_modules node docs/tools/upsell.cjs "<thank you url with token>"
// THREEDS=complete|fail answers the bank's test check; MODE=click (default), double (two requests at once),
// accept-only (starts the payment and leaves the bank's check unanswered), abort-confirm (the browser never reports back after the check, as when the buyer closes the tab), retry (fail the
// check, then click again and complete it).
const { chromium } = require('playwright');

(async () => {
	const [url] = process.argv.slice(2);
	const mode = process.env.MODE || 'click';
	const browser = await chromium.launch();
	const page = await (await browser.newContext({ viewport: { width: 1280, height: 1000 }, userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36' })).newPage();
	const problems = [];
	const ajax = [];
	page.on('pageerror', (error) => problems.push('PAGEERROR ' + String(error).slice(0, 200)));
	page.on('console', (message) => message.type() === 'error' && problems.push(message.text().slice(0, 200)));
	page.on('requestfinished', async (request) => {
		if (!request.url().includes('admin-ajax.php')) return;
		const action = new URLSearchParams(request.postData() || '').get('action');
		const body = await (await request.response())?.text().catch(() => '');
		ajax.push(`${action} ${String(body).slice(0, 200)}`);
	});
	if (mode === 'abort-confirm') {
		await page.route('**/admin-ajax.php', (route) => (/digicommerce_upsell_confirm/.test(route.request().postData() || '') ? route.abort() : route.continue()));
	}

	await page.goto(url, { waitUntil: 'domcontentloaded' });
	const box = page.locator('.digicommerce-upsell');
	const shown = await box.count();
	if (!shown) {
		console.log(JSON.stringify({ shown: false, problems }, null, 1));
		await browser.close();
		return;
	}
	const offer = (await box.textContent()).replace(/\s+/g, ' ').trim();

	// Answers the bank's test check inside Stripe's nested frames, clicking again until the offer moves on.
	const check = async (answer) => {
		const deadline = Date.now() + 45000;
		let clicked = 'no check';
		while (Date.now() < deadline) {
			for (const child of page.frames()) {
				if (!/stripe\.com/.test(child.url())) continue;
				const button = child.locator(answer === 'fail' ? '#test-source-fail-3ds' : '#test-source-authorize-3ds');
				if (await button.count().catch(() => 0) && await button.isVisible().catch(() => false)) {
					await button.click().catch(() => {});
					clicked = 'check ' + answer;
				}
			}
			const busy = await box.locator('button').evaluate((b) => b.disabled).catch(() => false);
			if (!busy) return clicked;
			await page.waitForTimeout(500);
		}
		return clicked + ' (timed out)';
	};
	const settle = async () => {
		await page.waitForFunction(() => {
			const box = document.querySelector('.digicommerce-upsell');
			const button = box && box.querySelector('button');
			return !button || !button.disabled;
		}, null, { timeout: 45000 }).catch(() => {});
		return (await box.locator('.digicommerce-upsell__message').textContent().catch(() => '')).trim();
	};

	const steps = [];
	if (mode === 'double' || mode === 'accept-only') {
		// Two requests leave at the same moment, as from a double click on a slow phone.
		// accept-only starts the payment and walks away from the bank's check.
		const answers = await page.evaluate(async (only) => {
			const box = document.querySelector('.digicommerce-upsell');
			const body = () => new URLSearchParams({ action: 'digicommerce_upsell_accept', order_id: box.dataset.order, token: box.dataset.token, nonce: box.dataset.nonce });
			const both = await Promise.all((only ? [1] : [1, 2]).map(() => fetch(digicommerceUpsell.ajaxurl, { method: 'POST', body: body() }).then((r) => r.text())));
			return both.map((text) => text.slice(0, 200));
		}, mode === 'accept-only');
		steps.push(...answers);
	} else {
		await box.locator('button').click();
		steps.push(await check(mode === 'retry' ? 'fail' : process.env.THREEDS || 'complete'));
		steps.push(await settle());
		if (mode === 'retry') {
			await page.waitForTimeout(500);
			await box.locator('button').click();
			steps.push(await check('complete'));
			steps.push(await settle());
		}
	}
	await page.waitForTimeout(1500);
	console.log(JSON.stringify({ shown: true, offer, steps, button_left: await box.locator('button').count(), ajax, problems: [...new Set(problems)] }, null, 1));
	await browser.close();
})();
