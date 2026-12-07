// Screenshots of admin screens, with the console errors and failed requests of each.
// Usage: COOKIES="$(docs/tools/cookies.sh)" W=1440 node docs/tools/screens.cjs <base url> <output prefix> <path> [path...]
const { chromium } = require('playwright');

(async () => {
	const [base, prefix, ...paths] = process.argv.slice(2);
	const width = parseInt(process.env.W || '1440', 10);
	const browser = await chromium.launch();
	const context = await browser.newContext({ viewport: { width, height: 1000 } });
	await context.addCookies(Object.entries(JSON.parse(process.env.COOKIES)).map(([name, value]) => ({ name, value, url: base })));
	const page = await context.newPage();
	let index = 0;
	for (const path of paths) {
		index++;
		const problems = [];
		page.removeAllListeners('console');
		page.removeAllListeners('pageerror');
		page.removeAllListeners('response');
		page.on('console', (message) => message.type() === 'error' && problems.push(message.text().slice(0, 160)));
		page.on('pageerror', (error) => problems.push('PAGEERROR ' + String(error).slice(0, 160)));
		page.on('response', (response) => response.status() >= 400 && problems.push(response.status() + ' ' + response.url().slice(0, 120)));
		const response = await page.goto(base + path, { waitUntil: 'networkidle' });
		await page.waitForTimeout(400);
		const file = `${prefix}-${width}-${String(index).padStart(2, '0')}.png`;
		await page.screenshot({ path: file, fullPage: process.env.FULL === '1' });
		const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
		console.log(file.split('/').pop(), response.status(), path, overflow ? 'HORIZONTAL SCROLL' : '', problems.length ? JSON.stringify([...new Set(problems)]) : '');
	}
	await browser.close();
})();
