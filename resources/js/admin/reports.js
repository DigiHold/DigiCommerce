/**
 * DigiCommerce reports: the figures, the revenue chart and one table per tab, for the chosen period.
 */
document.addEventListener('DOMContentLoaded', () => {
	const settings = window.digicommerceReports;
	const i18n = settings.i18n;
	const money = settings.money;

	const body = document.querySelector('.digicommerce-report-body');
	const figures = document.querySelector('.stats-overview');
	const chartBox = document.querySelector('.charts-container');
	const tabContent = document.querySelector('.tab-content');
	const canvas = document.getElementById('revenueChart');
	const rangeSelect = document.querySelector('.digi-date-range');
	const customRange = document.querySelector('.custom-date-range');
	const startDate = document.querySelector('.start-date');
	const endDate = document.querySelector('.end-date');
	const applyRange = document.querySelector('.apply-custom-range');
	const tabs = Array.from(document.querySelectorAll('.digicommerce-tab'));

	let chart = null;
	let currentTab = new URLSearchParams(window.location.search).get('tab') || 'overview';
	let currentRange = rangeSelect.value;
	let custom = null;
	let request = 0;

	const today = new Date();
	startDate.valueAsDate = new Date(today.getFullYear(), today.getMonth(), 1);
	endDate.valueAsDate = today;

	// Text from the database never reaches the page as markup.
	function esc(value) {
		return String(null === value || undefined === value ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	// Same format as the prices of the shop.
	function formatCurrency(amount, decimals = money.decimals) {
		const value = Number(amount) || 0;
		const fixed = Math.abs(value).toFixed(decimals);
		const [whole, fraction] = fixed.split('.');
		const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, money.thousand);
		const number = (value < 0 ? '-' : '') + grouped + (fraction ? money.decimal + fraction : '');
		switch (money.position) {
			case 'right':
				return number + money.symbol;
			case 'right_space':
				return number + ' ' + money.symbol;
			case 'left_space':
				return money.symbol + ' ' + number;
			default:
				return money.symbol + number;
		}
	}

	function formatNumber(value) {
		return (Number(value) || 0).toLocaleString(settings.locale);
	}

	function formatDate(value) {
		const date = new Date(String(value).replace(' ', 'T'));
		return isNaN(date) ? '' : date.toLocaleDateString(settings.locale, { year: 'numeric', month: 'short', day: 'numeric' });
	}

	function figuresBlock(items) {
		const size = 4 === items.length ? '' : ` is-${items.length}`;
		return `<div class="digicommerce-figures${size}">${items
			.map(([name, value]) => `<div><span class="digicommerce-figure-name">${esc(name)}</span><p class="digicommerce-figure-value">${esc(value)}</p></div>`)
			.join('')}</div>`;
	}

	// columns: [label, alignEnd], rows: arrays of already escaped cells.
	function tableBlock(title, columns, rows) {
		const head = columns.map(([label, end]) => `<th scope="col"${end ? ' class="is-end"' : ''}>${esc(label)}</th>`).join('');
		const lines = rows.length
			? rows.map((cells) => `<tr>${cells.map((cell, index) => `<td${columns[index][1] ? ' class="is-figure"' : ''}>${cell}</td>`).join('')}</tr>`).join('')
			: `<tr class="is-empty"><td colspan="${columns.length}">${esc(i18n.no_data)}</td></tr>`;
		return `<section class="digicommerce-report-section"><h2>${esc(title)}</h2><div class="digicommerce-table-wrap"><table class="digicommerce-table is-report"><thead><tr>${head}</tr></thead><tbody>${lines}</tbody></table></div></section>`;
	}

	function updateStats(data) {
		const values = {
			revenue: formatCurrency(data.revenue),
			net: formatCurrency(data.net),
			orders: formatNumber(data.orders),
			average: formatCurrency(data.average),
		};
		Object.keys(values).forEach((key) => {
			const element = figures.querySelector(`.${key}-amount`);
			if (element) {
				element.textContent = values[key];
			}
			const change = figures.querySelector(`[data-figure="${key}"]`);
			if (change && data.previous) {
				const now = Number(data[key]) || 0;
				const before = Number(data.previous[key]) || 0;
				change.classList.remove('is-down');
				if (!before) {
					change.textContent = now ? i18n.previous_none : i18n.previous_same;
				} else {
					const percent = Math.round(((now - before) / before) * 1000) / 10;
					change.textContent = 0 === percent ? i18n.previous_same : i18n.previous_change.replace('%s', `${percent > 0 ? '+' : ''}${percent.toLocaleString(settings.locale)}%`);
					change.classList.toggle('is-down', percent < 0);
				}
			}
		});
	}

	function updateChart(data) {
		const styles = getComputedStyle(document.querySelector('.digicommerce-admin-wrap'));
		const ink = styles.getPropertyValue('--da-ink').trim() || '#09053a';
		const muted = styles.getPropertyValue('--da-muted').trim() || '#67647c';
		const line = styles.getPropertyValue('--da-line-soft').trim() || '#f2f2f6';
		const font = styles.getPropertyValue('--da-font').trim();
		const config = {
			type: 'bar',
			data: {
				labels: data.labels,
				datasets: [
					{
						label: i18n.revenue,
						data: data.revenue,
						backgroundColor: ink,
						hoverBackgroundColor: '#2a2566',
						borderRadius: 3,
						borderSkipped: 'bottom',
						maxBarThickness: 28,
						categoryPercentage: 0.7,
						barPercentage: 0.9,
						minBarLength: 0,
					},
				],
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				animation: { duration: 250 },
				layout: { padding: { top: 6 } },
				scales: {
					y: {
						beginAtZero: true,
						border: { display: false },
						grid: { color: line, drawTicks: false },
						ticks: {
							color: muted,
							font: { family: font, size: 12 },
							padding: 10,
							maxTicksLimit: 5,
							callback: (value) => formatCurrency(value, Number.isInteger(value) ? 0 : money.decimals),
						},
					},
					x: {
						border: { display: false },
						grid: { display: false },
						ticks: {
							color: muted,
							font: { family: font, size: 12 },
							maxRotation: 0,
							autoSkipPadding: 18,
						},
					},
				},
				plugins: {
					legend: { display: false },
					tooltip: {
						backgroundColor: ink,
						titleColor: '#fff',
						bodyColor: '#fff',
						titleFont: { family: font, size: 12, weight: '500' },
						bodyFont: { family: font, size: 13, weight: '600' },
						padding: 10,
						cornerRadius: 8,
						displayColors: false,
						callbacks: { label: (item) => formatCurrency(item.raw) },
					},
				},
				interaction: { intersect: false, mode: 'index' },
			},
		};

		if (chart) {
			chart.destroy();
		}
		chart = new window.Chart(canvas, config);
	}

	function updateProductsTable(products) {
		tabContent.innerHTML = tableBlock(
			i18n.top_products,
			[[i18n.product], [i18n.orders_header, true], [i18n.revenue_header, true]],
			products.map((product) => [esc(product.name), esc(formatNumber(product.orders)), esc(formatCurrency(product.revenue))])
		);
	}

	function updateTaxesTable(taxes) {
		tabContent.innerHTML = tableBlock(
			i18n.vat_by_country,
			[[i18n.country], [i18n.vat_rate, true], [i18n.orders_header, true], [i18n.vat_amount, true], [i18n.total_amount, true]],
			taxes.map((tax) => {
				const country = settings.countries[tax.country];
				const rate = Number(tax.vat_rate) <= 1 ? Number(tax.vat_rate) * 100 : Number(tax.vat_rate);
				return [
					esc(country ? country.name : tax.country),
					esc(`${Math.round(rate * 100) / 100}%`),
					esc(formatNumber(tax.orders)),
					esc(formatCurrency(tax.vat_amount)),
					esc(formatCurrency(tax.total_amount)),
				];
			})
		);
	}

	function updateCustomersTable(data) {
		tabContent.innerHTML =
			figuresBlock([
				[i18n.avg_lifetime, formatCurrency(data.lifetime_value.avg_lifetime_value)],
				[i18n.max_lifetime, formatCurrency(data.lifetime_value.max_lifetime_value)],
			]) +
			tableBlock(
				i18n.top_customers,
				[[i18n.customer], [i18n.orders_header, true], [i18n.total_spent, true], [i18n.last_order, true]],
				(data.top_customers || []).map((customer) => [
					`${esc(customer.name)}${customer.email && customer.email !== customer.name ? `<span class="is-second">${esc(customer.email)}</span>` : ''}`,
					esc(formatNumber(customer.orders)),
					esc(formatCurrency(customer.total_spent)),
					esc(formatDate(customer.last_order)),
				])
			);
	}

	function updateCouponsTable(data) {
		tabContent.innerHTML = tableBlock(
			i18n.coupons_used,
			[[i18n.coupon_code], [i18n.usage_count, true], [i18n.total_discount, true]],
			(data.usage || []).map((coupon) => [`<span class="is-mono">${esc(coupon.code)}</span>`, esc(formatNumber(coupon.usage_count)), esc(formatCurrency(coupon.total_discount))])
		);
	}

	function updateSubscriptionsStats(data) {
		const stats = data.stats || {};
		tabContent.innerHTML =
			figuresBlock([
				[i18n.subscription_count, formatNumber(stats.total_subscriptions)],
				[i18n.active_subscriptions, formatNumber(stats.active_subscriptions)],
				[i18n.mrr, formatCurrency(stats.mrr)],
				[i18n.churn_rate, `${Number(stats.churn_rate) || 0}%`],
			]) +
			tableBlock(
				i18n.by_status,
				[[i18n.subscription_status], [i18n.subscription_count, true], [i18n.revenue, true]],
				(stats.status_breakdown || []).map((status) => [
					esc(String(status.status).charAt(0).toUpperCase() + String(status.status).slice(1)),
					esc(formatNumber(status.count)),
					esc(formatCurrency(status.revenue)),
				])
			);
	}

	function updateAbandonedCartTable(data) {
		const stats = data.stats || {};
		tabContent.innerHTML =
			figuresBlock([
				[i18n.total_abandoned, formatNumber(stats.total_abandoned)],
				[i18n.total_recovered, formatNumber(stats.total_recovered)],
				[i18n.recovery_rate, `${Number(stats.recovery_rate) || 0}%`],
			]) +
			tableBlock(
				i18n.recovered_carts,
				[[i18n.customer_email], [i18n.order_id, true], [i18n.recovered_date, true], [i18n.revenue, true], [i18n.coupon_used, true]],
				(stats.recovered_carts || []).map((cart) => [
					esc(cart.email),
					esc(`#${cart.order_id}`),
					esc(formatDate(cart.recovered_at)),
					esc(formatCurrency(cart.total)),
					cart.coupon_used ? `<span class="is-mono">${esc(cart.coupon_used)}</span>` : '',
				])
			);
	}

	function showTab() {
		const overview = 'overview' === currentTab;
		figures.hidden = !overview;
		chartBox.hidden = !overview;
		if (!overview && chart) {
			chart.destroy();
			chart = null;
		}
		tabs.forEach((tab) => {
			const current = tab.dataset.tab === currentTab;
			tab.classList.toggle('is-current', current);
			tab.setAttribute('aria-selected', current ? 'true' : 'false');
		});
	}

	function fetchReportData() {
		const ticket = ++request;
		const tab = currentTab;
		const data = {
			action: `digicommerce_reports_${tab}`,
			nonce: settings.nonce,
			range: custom ? 'custom' : 'custom' === currentRange ? 'this_month' : currentRange,
		};
		if (custom) {
			data.start_date = custom.start;
			data.end_date = custom.end;
		}

		body.setAttribute('aria-busy', 'true');
		if ('overview' !== tab && !tabContent.innerHTML) {
			tabContent.innerHTML = `<p class="digicommerce-report-message">${esc(i18n.loading)}</p>`;
		}

		fetch(settings.ajaxurl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: new URLSearchParams(data),
		})
			.then((response) => response.json())
			.then((response) => {
				// The owner moved on to another tab or period: this answer is old.
				if (ticket !== request) {
					return;
				}
				if (!response.success) {
					throw new Error('report');
				}
				const result = response.data;
				if ('overview' === tab) {
					tabContent.innerHTML = '';
					if (result.summary) {
						updateStats(result.summary);
						if (result.summary.chart) {
							updateChart(result.summary.chart);
						}
					}
				} else if ('products' === tab && Array.isArray(result)) {
					updateProductsTable(result);
				} else if ('customers' === tab && result) {
					updateCustomersTable(result);
				} else if ('taxes' === tab && result.vat_totals) {
					updateTaxesTable(result.vat_totals);
				} else if ('coupons' === tab && result) {
					updateCouponsTable(result);
				} else if ('subscriptions' === tab && result) {
					updateSubscriptionsStats(result);
				} else if ('abandoned_cart' === tab && result) {
					updateAbandonedCartTable(result);
				}
			})
			.catch(() => {
				if (ticket !== request) {
					return;
				}
				tabContent.innerHTML = `<div class="digicommerce-notice is-error"><p>${esc(i18n.error_loading)}</p></div>`;
			})
			.finally(() => {
				if (ticket === request) {
					body.removeAttribute('aria-busy');
				}
			});
	}

	function openTab(tab) {
		currentTab = tab;
		tabContent.innerHTML = '';
		showTab();
		fetchReportData();
	}

	rangeSelect.addEventListener('change', () => {
		currentRange = rangeSelect.value;
		customRange.hidden = 'custom' !== currentRange;
		if ('custom' === currentRange) {
			startDate.focus();
			return;
		}
		custom = null;
		fetchReportData();
	});

	applyRange.addEventListener('click', () => {
		if (!startDate.value || !endDate.value) {
			return;
		}
		custom = startDate.value <= endDate.value ? { start: startDate.value, end: endDate.value } : { start: endDate.value, end: startDate.value };
		fetchReportData();
	});

	tabs.forEach((tab) => {
		tab.addEventListener('click', (event) => {
			event.preventDefault();
			if (tab.dataset.tab === currentTab) {
				return;
			}
			const url = new URL(window.location);
			url.searchParams.set('tab', tab.dataset.tab);
			window.history.pushState({}, '', url);
			openTab(tab.dataset.tab);
		});
	});

	window.addEventListener('popstate', () => {
		openTab(new URLSearchParams(window.location.search).get('tab') || 'overview');
	});

	if (!tabs.some((tab) => tab.dataset.tab === currentTab)) {
		currentTab = 'overview';
	}
	showTab();
	fetchReportData();
});
