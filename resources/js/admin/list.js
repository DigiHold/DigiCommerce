/**
 * Lists of DigiCommerce and DigiCommerce Pro: the actions on the checked entries show once one is checked,
 * as words instead of a select; the export menu closes when the owner clicks elsewhere.
 */
(function () {
	const i18n = (window.digicommerceList && window.digicommerceList.i18n) || {};

	function setup(bulk) {
		const form = bulk.closest('form');
		const select = bulk.querySelector('select');
		const table = form ? form.querySelector('table') : null;
		if (!form || !select || !table) {
			return;
		}

		bulk.classList.add('is-ready');

		const count = document.createElement('span');
		count.className = 'digicommerce-list-selected';
		bulk.prepend(count);

		Array.from(select.options).forEach((option) => {
			if ('-1' === option.value || '' === option.value) {
				return;
			}
			const button = document.createElement('button');
			button.type = 'button';
			button.className = 'digicommerce-link-button';
			if (/delete/.test(option.value)) {
				button.classList.add('is-danger');
			}
			button.textContent = option.textContent.trim();
			button.addEventListener('click', () => {
				if (/delete/.test(option.value) && i18n.confirmDelete && !window.confirm(i18n.confirmDelete)) {
					return;
				}
				select.value = option.value;
				if ('function' === typeof form.requestSubmit) {
					form.requestSubmit();
				} else {
					form.submit();
				}
			});
			bulk.append(button);
		});

		const clear = document.createElement('button');
		clear.type = 'button';
		clear.className = 'digicommerce-link-button is-quiet';
		clear.textContent = i18n.clear || 'Clear';
		clear.addEventListener('click', () => {
			boxes().forEach((box) => {
				box.checked = false;
			});
			heads().forEach((box) => {
				box.checked = false;
			});
			refresh();
		});
		bulk.append(clear);

		function boxes() {
			return Array.from(table.querySelectorAll('tbody input[type="checkbox"]')).filter((box) => !box.disabled);
		}

		function heads() {
			return Array.from(table.querySelectorAll('thead input[type="checkbox"], tfoot input[type="checkbox"]'));
		}

		function refresh() {
			const all = boxes();
			const checked = all.filter((box) => box.checked);
			bulk.hidden = 0 === checked.length;
			count.textContent = (i18n.selected || '%d selected').replace('%d', checked.length);
			all.forEach((box) => {
				const row = box.closest('tr');
				if (row) {
					row.classList.toggle('is-selected', box.checked);
				}
			});
			heads().forEach((box) => {
				box.checked = all.length > 0 && checked.length === all.length;
				box.indeterminate = checked.length > 0 && checked.length < all.length;
			});
		}

		table.addEventListener('click', (event) => {
			const box = event.target.closest('input[type="checkbox"]');
			if (!box) {
				return;
			}
			if (box.closest('thead, tfoot')) {
				boxes().forEach((item) => {
					item.checked = box.checked;
				});
			}
			window.requestAnimationFrame(refresh);
		});
		table.addEventListener('change', () => window.requestAnimationFrame(refresh));

		refresh();
	}

	function closeMenus(event) {
		document.querySelectorAll('.digicommerce-menu[open]').forEach((menu) => {
			if (!event || !menu.contains(event.target)) {
				menu.removeAttribute('open');
			}
		});
	}

	document.addEventListener('DOMContentLoaded', () => {
		document.querySelectorAll('.digicommerce-list-bulk').forEach(setup);
		document.addEventListener('click', closeMenus);
		document.addEventListener('keydown', (event) => {
			if ('Escape' === event.key) {
				closeMenus();
			}
		});
	});
})();
