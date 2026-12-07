// Opens each settings tab and saves it without touching a field. Compare the stored options before and after:
// they must be identical, which proves that saving a tab loses nothing.
// Usage: COOKIES="$(docs/tools/cookies.sh)" node docs/tools/save-each-tab.cjs <base url> <form selector> <path> [path...]
const { chromium } = require('playwright');

(async () => {
	const [base, formSelector, ...paths] = process.argv.slice(2);
	const browser = await chromium.launch();
	const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
	await context.addCookies(Object.entries(JSON.parse(process.env.COOKIES)).map(([name, value]) => ({ name, value, url: base })));
	const page = await context.newPage();
	for (const path of paths) {
		await page.goto(base + path, { waitUntil: 'networkidle' });
		const form = page.locator(formSelector).first();
		if (!(await form.count())) {
			console.log('NO FORM', path);
			continue;
		}
		const submit = form.locator('[type="submit"]').first();
		await Promise.all([
			page.waitForNavigation({ waitUntil: 'networkidle' }),
			submit.evaluate((button) => {
				button.disabled = false;
				button.form.requestSubmit(button);
			}),
		]);
		console.log('SAVED', path, '->', page.url().replace(base, '').slice(0, 110));
	}
	await browser.close();
})();
