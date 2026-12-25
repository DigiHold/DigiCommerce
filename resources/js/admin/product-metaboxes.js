/**
 * Boxes of a product in the classic editor: prices, files and their versions, gallery, upgrade paths.
 * The shared behaviour (switches, lists, copy) comes from metabox-kit.js.
 */
(function () {
	'use strict';

	const vars = window.digicommerceVars || { i18n: {} };
	const i18n = vars.i18n || {};
	const kit = window.digicommerceMetaboxKit;
	const SEMVER = /^\d+\.\d+\.\d+$/;
	const ACCEPT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'zip', 'rar', '7z', 'jpg', 'jpeg', 'png', 'gif', 'svg', 'mp4', 'mp3', 'wav'];
	const MAX_SIZE = 100 * 1024 * 1024;

	const format = (text, ...values) => {
		let i = 0;
		return String(text || '')
			.replace(/%(\d+)\$[sd]/g, (m, n) => values[Number(n) - 1])
			.replace(/%[sd]/g, () => values[i++]);
	};

	const parse = (json, fallback) => {
		try {
			const value = JSON.parse(json);
			return value === null || value === undefined ? fallback : value;
		} catch (e) {
			return fallback;
		}
	};

	const money = (value) => {
		const number = Number(value);
		if (value === '' || value === null || Number.isNaN(number)) {
			return '';
		}
		// Same writing as the block sidebar and the shop: symbol side and decimal separator of the settings.
		let text = Number.isInteger(number) ? String(number) : number.toFixed(2);
		if (vars.decimal_sep && '.' !== vars.decimal_sep) {
			text = text.replace('.', vars.decimal_sep);
		}
		const symbol = vars.currency || '';
		switch (vars.currency_position) {
			case 'left_space':
				return `${symbol} ${text}`;
			case 'right':
				return `${text}${symbol}`;
			case 'right_space':
				return `${text} ${symbol}`;
			default:
				return `${symbol}${text}`;
		}
	};

	// Compares two version numbers part by part: 1.10.0 is above 1.9.2.
	const compareVersions = (a, b) => {
		const left = String(a).split('.').map((part) => parseInt(part, 10) || 0);
		const right = String(b).split('.').map((part) => parseInt(part, 10) || 0);
		for (let i = 0; i < Math.max(left.length, right.length); i++) {
			const diff = (left[i] || 0) - (right[i] || 0);
			if (diff) {
				return diff;
			}
		}
		return 0;
	};

	const capitalize = (text) => (text ? text.charAt(0).toUpperCase() + text.slice(1) : '');

	// ------------------------------------------------------------------ Notes

	function note(container, message, isError) {
		const el = container ? container.querySelector('[data-dc-note]') : null;
		if (!el) {
			return;
		}
		if (!message) {
			el.hidden = true;
			el.textContent = '';
			return;
		}
		el.hidden = false;
		el.classList.toggle('is-error', !!isError);
		el.textContent = message;
	}

	// ------------------------------------------------------------------ Prices

	function field(scope, suffix) {
		return scope.querySelector('[name$="' + suffix + '"]');
	}

	// Name, amount and terms on the ruled line of a price.
	function summarizePrice(li) {
		const body = li.querySelector('.digicommerce-price-body');
		const amountEl = li.querySelector('[data-dc-amount]');
		const termsEl = li.querySelector('[data-dc-terms]');
		if (!body || !amountEl || !termsEl) {
			return;
		}
		const price = body.querySelector('[data-dc-field="price"]');
		const sale = body.querySelector('[data-dc-field="sale"]');
		const regular = money(price ? price.value || 0 : 0);
		const saleValue = sale && sale.value !== '' && Number(sale.value) > 0 ? money(sale.value) : '';
		amountEl.textContent = '';
		if (saleValue) {
			const s = document.createElement('s');
			s.textContent = regular;
			amountEl.appendChild(s);
			amountEl.appendChild(document.createTextNode(saleValue));
		} else {
			amountEl.textContent = regular;
		}

		const terms = [];
		const license = field(body, '[license_enabled]');
		if (license && license.checked) {
			const unlimited = field(body, '[license_unlimited]');
			const limit = parseInt((field(body, '[license_limit]') || {}).value, 10) || 1;
			if (unlimited && unlimited.checked) {
				terms.push(i18n.unlimitedSites);
			} else {
				terms.push(limit === 1 ? i18n.oneSite : format(i18n.sites, limit));
			}
		}
		const recurring = field(body, '[subscription_enabled]');
		if (recurring && recurring.checked) {
			const duration = parseInt((field(body, '[subscription_free_trial][duration]') || {}).value, 10) || 0;
			if (duration > 0) {
				const unit = (field(body, '[subscription_free_trial][period]') || {}).value || 'days';
				terms.push(format(i18n.trial, duration, (i18n.trialUnits || {})[unit] || unit));
			}
			const period = (field(body, '[subscription_period]') || {}).value || 'month';
			terms.push(format(i18n.renews, (i18n.periods || {})[period] || period));
		}
		termsEl.textContent = capitalize(terms.join(', '));
		termsEl.hidden = terms.length === 0;
	}

	// The direct purchase link of each price follows its position.
	function updatePriceLinks(list) {
		const postId = (document.getElementById('post_ID') || {}).value;
		if (!postId || !vars.checkout_url) {
			return;
		}
		kit.items(list).forEach((li, index) => {
			const out = li.querySelector('[data-dc-price-link]');
			if (!out) {
				return;
			}
			const url = new URL(vars.checkout_url);
			url.searchParams.set('id', postId);
			url.searchParams.set('variation', String(index + 1));
			out.textContent = url.toString();
			out.title = url.toString();
		});
	}

	function initPrices() {
		const list = document.querySelector('[data-dc-list="prices"]');
		if (!list) {
			return;
		}
		kit.items(list).forEach(summarizePrice);

		list.addEventListener('input', (e) => {
			const li = e.target.closest('[data-dc-price]');
			if (li) {
				summarizePrice(li);
			}
		});
		list.addEventListener('change', (e) => {
			const li = e.target.closest('[data-dc-price]');
			if (!li) {
				return;
			}
			// One price only is selected by default.
			if (e.target.matches('[data-dc-default]') && e.target.checked) {
				kit.items(list).forEach((other) => {
					const box = other.querySelector('[data-dc-default]');
					if (other !== li && box && box.checked) {
						box.checked = false;
						kit.applyControls(other);
					}
				});
			}
			summarizePrice(li);
		});
		list.addEventListener('dc:reindex', (e) => {
			if (e.target === list) {
				updatePriceLinks(list);
			}
		});
		list.addEventListener('dc:added', (e) => {
			if (e.target.matches('[data-dc-price]')) {
				summarizePrice(e.target);
			}
		});
	}

	// ------------------------------------------------------------------ Files

	function fileContainer(el) {
		return el.closest('[data-dc-files]');
	}

	function fileList(container) {
		return container.querySelector(':scope > [data-dc-list="files"], :scope > [data-dc-list="price-files"]');
	}

	function fileInput(container) {
		if (container.getAttribute('data-dc-files') === 'product') {
			return container.querySelector('[data-dc-files-input]');
		}
		const body = container.closest('.digicommerce-price-body');
		return body ? body.querySelector(':scope > [data-dc-files-input]') : null;
	}

	// Versions of a file entry, as stored: only numbers like 1.0.5 are kept.
	function readVersions(li) {
		const list = li.querySelector('[data-dc-list="versions"]');
		if (!list) {
			return null;
		}
		const versions = [];
		kit.items(list).forEach((row) => {
			const number = (row.querySelector('[data-dc-version-field="version"]') || {}).value || '';
			const changelog = (row.querySelector('[data-dc-version-field="changelog"]') || {}).value || '';
			if (!SEMVER.test(number.trim())) {
				return;
			}
			const original = parse(row.getAttribute('data-dc-version'), {});
			versions.push(Object.assign({}, original, {
				version: number.trim(),
				changelog: changelog.trim(),
				release_date: original.release_date || new Date().toISOString(),
			}));
		});
		return versions;
	}

	function readFile(li) {
		const data = parse(li.getAttribute('data-dc-file'), {});
		const name = li.querySelector('[data-dc-file-field="name"]');
		const item = li.querySelector('[data-dc-file-field="itemName"]');
		if (name) {
			data.name = name.value;
		}
		if (item) {
			data.itemName = item.value;
		}
		const versions = readVersions(li);
		if (versions !== null) {
			data.versions = versions;
		}
		return data;
	}

	function fileMeta(file) {
		const parts = [];
		const versions = Array.isArray(file.versions) ? file.versions : [];
		// The highest version, whatever the order of the list.
		const latest = versions.reduce((best, entry) => (entry && entry.version && (!best || compareVersions(entry.version, best) > 0) ? entry.version : best), '');
		if (latest) {
			parts.push(format(i18n.version, latest));
		}
		if (file.size) {
			parts.push(formatSize(file.size));
		}
		return parts.join(', ');
	}

	function formatSize(bytes) {
		if (!bytes) {
			return '0 B';
		}
		const sizes = ['B', 'KB', 'MB', 'GB'];
		const i = Math.min(3, Math.floor(Math.log(bytes) / Math.log(1024)));
		return parseFloat((bytes / Math.pow(1024, i)).toFixed(1)) + ' ' + sizes[i];
	}

	// Writes the files of a container into its hidden field, as JSON.
	function syncFiles(container) {
		const list = fileList(container);
		const input = fileInput(container);
		if (!list || !input) {
			return;
		}
		const files = kit.items(list).map((li) => {
			const file = readFile(li);
			const meta = li.querySelector('[data-dc-file-meta]');
			if (meta) {
				meta.textContent = fileMeta(file);
			}
			return file;
		});
		input.value = JSON.stringify(files);
	}

	function formatFileName(name) {
		return name.replace(/\.[^/.]+$/, '').replace(/-/g, ' ');
	}

	// Name for buyers of a new file: the product title for the first file of a list, else the file name.
	function buyerName(container, fileName) {
		const editor = window.wp && wp.data && wp.data.select('core/editor');
		const title = ((document.getElementById('title') || {}).value || (editor ? editor.getEditedPostAttribute('title') : '') || '').trim();
		return title && !fileList(container).querySelector('[data-dc-file]') ? title : formatFileName(fileName);
	}

	function upload(file, container) {
		const extension = file.name.split('.').pop().toLowerCase();
		if (file.size > MAX_SIZE) {
			note(container, i18n.file_too_large, true);
			return;
		}
		if (ACCEPT.indexOf(extension) === -1) {
			note(container, i18n.invalid_file, true);
			return;
		}

		const button = container.querySelector('[data-dc-upload]');
		const label = vars.s3_enabled ? i18n.s3_uploading : i18n.uploading;
		const data = new FormData();
		data.append('file', file);
		data.append('action', 'digicommerce_upload_file');
		data.append('upload_nonce', vars.upload_nonce);

		const request = new XMLHttpRequest();
		request.open('POST', vars.ajaxurl);
		request.upload.addEventListener('progress', (e) => {
			if (e.lengthComputable) {
				note(container, label + ', ' + Math.round((e.loaded / e.total) * 100) + '%');
			}
		});
		request.addEventListener('load', () => {
			button.disabled = false;
			const result = parse(request.responseText, {});
			if (!result.success || !result.data) {
				note(container, (result.data && result.data.message) || (typeof result.data === 'string' ? result.data : '') || i18n.upload_failed, true);
				return;
			}
			addFile(container, {
				id: result.data.id,
				name: formatFileName(file.name),
				file: result.data.file,
				type: file.type,
				size: file.size,
				itemName: buyerName(container, file.name),
				s3: !!vars.s3_enabled,
				versions: [],
			});
			note(container, i18n.uploaded);
		});
		request.addEventListener('error', () => {
			button.disabled = false;
			note(container, i18n.upload_failed, true);
		});
		button.disabled = true;
		note(container, label);
		request.send(data);
	}

	function addFile(container, file) {
		const list = fileList(container);
		const li = kit.addItem(list, 'digicommerce-file-template');
		if (!li) {
			return;
		}
		li.setAttribute('data-dc-file', JSON.stringify(file));
		const set = (selector, value) => {
			const el = li.querySelector(selector);
			if (el) {
				el.value = value || '';
			}
		};
		set('[data-dc-file-field="name"]', file.name);
		set('[data-dc-file-field="itemName"]', file.itemName);
		set('input[readonly]', file.file);
		const title = li.querySelector('[data-dc-title-out]');
		if (title) {
			title.textContent = file.name || i18n.unnamedFile;
		}
		const remove = li.querySelector('[data-dc-remove]');
		if (remove) {
			remove.setAttribute('aria-label', (remove.getAttribute('aria-label') || '').replace(/this file|\S+$/, file.name));
		}
		syncFiles(container);
	}

	function removeFile(li) {
		const container = fileContainer(li);
		const message = vars.s3_enabled ? i18n.removeFileConfirmS3 : i18n.removeFileConfirm;
		if (!window.confirm(message)) {
			return;
		}
		const file = readFile(li);
		note(container, i18n.deleting);
		window.wp.apiFetch({
			path: '/wp/v2/digicommerce/delete-file',
			method: 'POST',
			data: { file, is_s3: !!vars.s3_enabled },
		}).then((response) => {
			if (response && response.success) {
				kit.removeItem(li);
				syncFiles(container);
				note(container, i18n.deleted);
			} else {
				note(container, (response && response.message) || i18n.delete_failed, true);
			}
		}).catch((error) => {
			note(container, (error && error.message) || i18n.delete_failed, true);
		});
	}

	// A price leaves with its own files, deleted on the server first, as in the block editor.
	function removePrice(li) {
		const fileItems = Array.from(li.querySelectorAll('[data-dc-file]'));
		const message = fileItems.length
			? (vars.s3_enabled ? i18n.removePriceFilesConfirmS3 : i18n.removePriceFilesConfirm)
			: i18n.removePriceConfirm;
		if (!window.confirm(message || 'Remove this price?')) {
			return;
		}
		const container = fileItems.length ? fileContainer(fileItems[0]) : null;
		if (container) {
			note(container, i18n.deleting);
		}
		fileItems.reduce(
			(chain, fileLi) => chain.then(() => window.wp.apiFetch({
				path: '/wp/v2/digicommerce/delete-file',
				method: 'POST',
				data: { file: readFile(fileLi), is_s3: !!vars.s3_enabled },
			}).then((response) => {
				if (!response || !response.success) {
					throw new Error((response && response.message) || i18n.delete_failed);
				}
			})),
			Promise.resolve()
		).then(() => {
			kit.removeItem(li);
		}).catch((error) => {
			if (container) {
				note(container, (error && error.message) || i18n.delete_failed, true);
			}
		});
	}

	function initFiles() {
		document.addEventListener('click', (e) => {
			const button = e.target.closest('[data-dc-upload]');
			if (!button) {
				return;
			}
			e.preventDefault();
			const container = fileContainer(button);
			const picker = document.createElement('input');
			picker.type = 'file';
			picker.accept = ACCEPT.map((ext) => '.' + ext).join(',');
			picker.addEventListener('change', () => {
				if (picker.files[0]) {
					upload(picker.files[0], container);
				}
			});
			picker.click();
		});

		// A file leaves the list only once the server deleted it.
		document.addEventListener('dc:beforeremove', (e) => {
			const li = e.detail.item;
			if (li.hasAttribute('data-dc-file')) {
				e.preventDefault();
				removeFile(li);
			} else if (li.hasAttribute('data-dc-price')) {
				e.preventDefault();
				removePrice(li);
			}
		});

		document.addEventListener('input', (e) => {
			if (e.target.matches('[data-dc-file-field], [data-dc-version-field]')) {
				const container = fileContainer(e.target);
				if (container) {
					syncFiles(container);
				}
			}
		});

		['dc:added', 'dc:removed'].forEach((type) => {
			document.addEventListener(type, (e) => {
				const list = e.target.closest('[data-dc-list="versions"]') || (e.target.matches('[data-dc-list="versions"]') ? e.target : null);
				if (!list) {
					return;
				}
				if (type === 'dc:added' && e.target.matches('[data-dc-item]')) {
					e.target.setAttribute('data-dc-version', JSON.stringify({ release_date: new Date().toISOString() }));
				}
				const container = fileContainer(list);
				if (container) {
					syncFiles(container);
				}
			});
		});

		// A version reads as three numbers.
		document.addEventListener('focusout', (e) => {
			if (!e.target.matches('[data-dc-version-field="version"]')) {
				return;
			}
			const value = e.target.value.trim();
			const bad = value !== '' && !SEMVER.test(value);
			e.target.setAttribute('aria-invalid', bad ? 'true' : 'false');
			const container = fileContainer(e.target);
			if (bad) {
				note(container, i18n.semanticVersioning, true);
			} else if (container) {
				const el = container.querySelector('[data-dc-note]');
				if (el && el.classList.contains('is-error')) {
					note(container, '');
				}
			}
		});
	}

	// ------------------------------------------------------------------ Gallery

	function initGallery() {
		const button = document.querySelector('[data-dc-gallery-pick]');
		const input = document.getElementById('digi_gallery');
		const preview = document.querySelector('[data-dc-gallery]');
		const empty = document.querySelector('[data-dc-gallery-empty]');
		const label = document.querySelector('[data-dc-gallery-label]');
		if (!button || !input || !preview || !window.wp || !window.wp.media) {
			return;
		}
		let frame = null;

		button.addEventListener('click', (e) => {
			e.preventDefault();
			if (!frame) {
				frame = window.wp.media({
					title: i18n.selectImages,
					button: { text: i18n.useImages },
					multiple: true,
					library: { type: 'image' },
				});
				// The images already chosen come selected, to keep or to remove.
				frame.on('open', () => {
					const selection = frame.state().get('selection');
					selection.reset();
					parse(input.value, []).forEach((image) => {
						const attachment = window.wp.media.attachment(image.id);
						attachment.fetch();
						selection.add(attachment);
					});
				});
				frame.on('select', () => {
					const attachments = frame.state().get('selection').toJSON();
					const gallery = attachments.map((a) => ({
						id: a.id,
						url: a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url,
						alt: a.alt || '',
					}));
					input.value = JSON.stringify(gallery);
					preview.textContent = '';
					attachments.forEach((a) => {
						const li = document.createElement('li');
						const img = document.createElement('img');
						img.src = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
						img.alt = a.alt || '';
						li.appendChild(img);
						preview.appendChild(li);
					});
					preview.hidden = gallery.length === 0;
					if (empty) {
						empty.hidden = gallery.length > 0;
					}
					if (label) {
						label.textContent = gallery.length ? i18n.editImages : i18n.addImages;
					}
				});
			}
			frame.open();
		});
	}

	// ------------------------------------------------------------------ Upgrade paths

	function fillPrices(productSelect, priceSelect, keep) {
		const option = productSelect.options[productSelect.selectedIndex];
		const selected = keep ? priceSelect.getAttribute('data-selected') || priceSelect.value : '';
		priceSelect.textContent = '';
		const add = (value, text) => {
			const o = document.createElement('option');
			o.value = value;
			o.textContent = text;
			priceSelect.appendChild(o);
			return o;
		};
		if (!productSelect.value || !option) {
			add('', i18n.chooseProductFirst);
			priceSelect.disabled = true;
			return;
		}
		const prices = parse(option.getAttribute('data-variations'), []).filter((v) => v && v.license_enabled);
		if (!prices.length) {
			add('', i18n.noLicensedPrice);
			priceSelect.disabled = true;
			return;
		}
		priceSelect.disabled = false;
		add('', i18n.choosePrice);
		prices.forEach((v) => {
			const o = add(v.id || '', v.name || i18n.unnamedPrice);
			if (selected && String(v.id) === String(selected)) {
				o.selected = true;
			}
		});
	}

	function summarizePath(li) {
		const title = li.querySelector('[data-dc-path-title]');
		const meta = li.querySelector('[data-dc-path-meta]');
		const product = li.querySelector('.target-product-select');
		const price = li.querySelector('.target-variation-select');
		if (!title || !meta || !product) {
			return;
		}
		const option = product.options[product.selectedIndex];
		const productName = product.value && option ? option.getAttribute('data-title') || option.textContent.trim() : '';
		const priceName = price && price.value ? price.options[price.selectedIndex].textContent.trim() : '';
		if (productName && priceName) {
			title.textContent = format(i18n.pathTo, productName, priceName);
		} else if (productName) {
			title.textContent = format(i18n.pathToProduct, productName);
		} else {
			title.textContent = i18n.newPath;
		}
		const parts = [];
		const prorate = field(li, '[prorate]');
		parts.push(prorate && prorate.checked ? i18n.payDifference : i18n.fullPrice);
		const coupon = field(li, '[include_coupon]');
		const amount = field(li, '[discount_amount]');
		if (coupon && coupon.checked && amount && Number(amount.value) > 0) {
			const type = (field(li, '[discount_type]') || {}).value;
			parts.push(format(i18n.off, type === 'percentage' ? Number(amount.value) + '%' : money(amount.value)));
		}
		meta.textContent = parts.join(', ');
	}

	function initUpgradePaths() {
		const list = document.querySelector('[data-dc-list="upgrade-paths"]');
		if (!list) {
			return;
		}
		kit.items(list).forEach(summarizePath);
		list.addEventListener('change', (e) => {
			const li = e.target.closest('[data-dc-path]');
			if (!li) {
				return;
			}
			if (e.target.matches('.target-product-select')) {
				fillPrices(e.target, li.querySelector('.target-variation-select'), false);
			}
			summarizePath(li);
		});
		list.addEventListener('input', (e) => {
			const li = e.target.closest('[data-dc-path]');
			if (li) {
				summarizePath(li);
			}
		});
		list.addEventListener('dc:added', (e) => {
			if (e.target.matches('[data-dc-path]')) {
				summarizePath(e.target);
			}
		});
	}

	function init() {
		if (!kit) {
			return;
		}
		initPrices();
		initFiles();
		initGallery();
		initUpgradePaths();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
