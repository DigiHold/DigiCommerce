/**
 * Behaviour shared by the DigiCommerce boxes of the classic editor (free and Pro post types).
 *
 * Markup contract, everything inside a .digicommerce-editor wrapper:
 * - [data-dc-control="key"] on a checkbox, a select, or a group of radios: elements with
 *   [data-dc-show="key:value other"] show only for those values, [data-dc-enable="key:value"]
 *   are disabled for the others. A checkbox gives "on" or "off". The lookup stays inside the
 *   closest [data-dc-scope] (each list entry is a scope), or the whole page without one.
 * - [data-dc-list="key"] holds entries [data-dc-item]; field names "key[3]" or "[key][3]" are
 *   renumbered after every change, [data-dc-number] shows the position from 1.
 *   [data-dc-add] adds an entry from the template named by data-dc-template ({{INDEX}}, {{NUMBER}},
 *   {{KEY}}, {{TIMESTAMP}}), into the list named by its value; [data-dc-remove] removes its entry
 *   after a confirmation. [data-dc-empty="key"] shows while that list is empty.
 *   A list with data-dc-sortable reorders by dragging the .digicommerce-grip of an entry, or with
 *   the arrow keys on it.
 * - [data-dc-title] fields write their value into [data-dc-title-out] of their entry.
 * - [data-dc-copy] copies the value of the field it ends.
 */
(function () {
	'use strict';

	const vars = window.digicommerceKitVars || { i18n: {} };
	const t = (key, fallback) => (vars.i18n && vars.i18n[key]) || fallback;

	let keyCounter = 0;

	// The closest scope of an element, or the document.
	function scopeOf(el) {
		return el.closest('[data-dc-scope]') || document;
	}

	// Current value of a controller: checkbox on or off, the checked radio, or the select value.
	function controlValue(control) {
		if (control.matches('input[type="checkbox"]')) {
			return control.checked ? 'on' : 'off';
		}
		if (control.matches('select, input')) {
			return control.value;
		}
		const checked = control.querySelector('input[type="radio"]:checked');
		return checked ? checked.value : '';
	}

	// Shows, hides, enables and disables what a controller drives.
	function applyControl(control) {
		const key = control.getAttribute('data-dc-control');
		const value = controlValue(control);
		const scope = scopeOf(control);
		const matches = (attr) => {
			const parts = attr.split(':');
			return parts[0] === key ? parts.slice(1).join(':').split(' ').indexOf(value) !== -1 : null;
		};
		scope.querySelectorAll('[data-dc-show]').forEach((el) => {
			if (scopeOf(el) !== scope) {
				return;
			}
			const show = matches(el.getAttribute('data-dc-show'));
			if (show !== null) {
				el.hidden = !show;
			}
		});
		scope.querySelectorAll('[data-dc-enable]').forEach((el) => {
			if (scopeOf(el) !== scope) {
				return;
			}
			const enable = matches(el.getAttribute('data-dc-enable'));
			if (enable !== null) {
				el.disabled = !enable;
			}
		});
	}

	function applyControls(root) {
		root.querySelectorAll('[data-dc-control]').forEach(applyControl);
	}

	// Renumbers the field names and positions of a list.
	function reindex(list) {
		const key = list.getAttribute('data-dc-name') || list.getAttribute('data-dc-list');
		const pattern = new RegExp('(^' + key + '|\\[' + key + '\\])\\[\\d+\\]');
		// Radios pass through a name of their own first: two entries never share a group, which would clear a choice.
		list.querySelectorAll('input[type="radio"][name]').forEach((radio) => {
			radio.name = 'dc-move-' + radio.name;
		});
		items(list).forEach((item, index) => {
			item.querySelectorAll('[name]').forEach((field) => {
				field.name = field.name.replace(/^dc-move-/, '').replace(pattern, '$1[' + index + ']');
			});
			item.querySelectorAll('[data-dc-number]').forEach((el) => {
				if (el.closest('[data-dc-item]') === item) {
					el.textContent = String(index + 1);
				}
			});
			item.setAttribute('data-index', String(index));
		});
		updateEmpty(list);
		list.dispatchEvent(new CustomEvent('dc:reindex', { bubbles: true }));
	}

	function items(list) {
		return Array.from(list.children).filter((el) => el.hasAttribute('data-dc-item'));
	}

	// Shows the empty line of a list while it has no entry.
	function updateEmpty(list) {
		const key = list.getAttribute('data-dc-list');
		const scope = list.parentElement ? scopeOf(list.parentElement) : document;
		const count = items(list).length;
		scope.querySelectorAll('[data-dc-empty="' + key + '"]').forEach((el) => {
			if (scopeOf(el) === scope) {
				el.hidden = count > 0;
			}
		});
		list.hidden = count === 0;
	}

	// Builds an entry from a template.
	function fromTemplate(templateId, list) {
		const template = document.getElementById(templateId);
		if (!template) {
			return null;
		}
		const index = items(list).length;
		keyCounter += 1;
		const html = template.innerHTML
			.replace(/\{\{INDEX\}\}/g, String(index))
			.replace(/\{\{NUMBER\}\}/g, String(index + 1))
			.replace(/\{\{KEY\}\}/g, 'k' + Date.now().toString(36) + keyCounter)
			.replace(/\{\{TIMESTAMP\}\}/g, String(Math.floor(Date.now() / 1000) + keyCounter));
		const holder = document.createElement('div');
		holder.innerHTML = html.trim();
		return holder.firstElementChild;
	}

	// Adds an entry to a list and opens it.
	function addItem(list, templateId) {
		const item = fromTemplate(templateId, list);
		if (!item) {
			return null;
		}
		list.appendChild(item);
		reindex(list);
		applyControls(item);
		item.dispatchEvent(new CustomEvent('dc:added', { bubbles: true }));
		const details = item.querySelector('details');
		if (details) {
			details.open = true;
		}
		const first = item.querySelector('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), textarea, select');
		if (first) {
			first.focus();
		}
		return item;
	}

	// Removes an entry, then renumbers its list.
	function removeItem(item) {
		const list = item.parentElement;
		const next = item.nextElementSibling || item.previousElementSibling;
		item.remove();
		if (list) {
			reindex(list);
			list.dispatchEvent(new CustomEvent('dc:removed', { bubbles: true }));
			const focusTarget = next && next.querySelector ? next.querySelector('summary, input, select, textarea, button') : null;
			if (focusTarget) {
				focusTarget.focus();
			}
		}
	}

	function listFor(button) {
		const key = button.getAttribute('data-dc-add');
		let scope = button.parentElement;
		while (scope) {
			const list = scope.querySelector('[data-dc-list="' + key + '"]');
			if (list) {
				return list;
			}
			scope = scope.parentElement;
		}
		return null;
	}

	// Copies a value with the clipboard, or the selection where the clipboard is missing.
	function copy(button) {
		const box = button.closest('.digicommerce-joined-field');
		const field = box ? box.querySelector('output, input') : null;
		if (!field) {
			return;
		}
		const text = field.value || field.textContent || '';
		const done = () => {
			button.textContent = t('copied', 'Copied');
			setTimeout(() => {
				button.textContent = t('copy', 'Copy');
			}, 1500);
		};
		const fallback = () => {
			const area = document.createElement('textarea');
			area.value = text;
			area.setAttribute('readonly', '');
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild(area);
			area.select();
			try {
				if (document.execCommand('copy')) {
					done();
				}
			} catch (e) {
				// The text stays visible for a manual copy.
			}
			area.remove();
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done).catch(fallback);
			return;
		}
		fallback();
	}

	// Writes the value of a title field into the summary of its entry.
	function syncTitle(field) {
		const item = field.closest('[data-dc-item]');
		const out = item ? item.querySelector('[data-dc-title-out]') : null;
		if (!out || out.closest('[data-dc-item]') !== item) {
			return;
		}
		const value = field.matches('select') ? (field.value ? field.options[field.selectedIndex].text.trim() : '') : field.value.trim();
		out.textContent = value || out.getAttribute('data-dc-fallback') || '';
	}

	// Drag to reorder: an entry becomes draggable while its grip is held.
	let dragged = null;

	function moveItem(item, offset) {
		const list = item.parentElement;
		const all = items(list);
		const target = all.indexOf(item) + offset;
		if (target < 0 || target >= all.length) {
			return;
		}
		if (offset < 0) {
			list.insertBefore(item, all[target]);
		} else {
			list.insertBefore(item, all[target].nextSibling);
		}
		reindex(list);
		list.dispatchEvent(new CustomEvent('dc:sorted', { bubbles: true }));
	}

	document.addEventListener('pointerdown', (e) => {
		const grip = e.target.closest('.digicommerce-grip');
		const item = grip ? grip.closest('[data-dc-item]') : null;
		if (item && item.parentElement.hasAttribute('data-dc-sortable')) {
			item.setAttribute('draggable', 'true');
		}
	});

	document.addEventListener('pointerup', () => {
		document.querySelectorAll('[data-dc-item][draggable="true"]').forEach((el) => {
			if (el !== dragged) {
				el.removeAttribute('draggable');
			}
		});
	});

	document.addEventListener('dragstart', (e) => {
		const item = e.target.closest && e.target.closest('[data-dc-item][draggable="true"]');
		if (!item) {
			return;
		}
		dragged = item;
		item.classList.add('is-dragging');
		e.dataTransfer.effectAllowed = 'move';
		e.dataTransfer.setData('text/plain', '');
	});

	document.addEventListener('dragover', (e) => {
		if (!dragged) {
			return;
		}
		const over = e.target.closest && e.target.closest('[data-dc-item]');
		if (!over || over === dragged || over.parentElement !== dragged.parentElement) {
			return;
		}
		e.preventDefault();
		const rect = over.getBoundingClientRect();
		const after = e.clientY > rect.top + rect.height / 2;
		dragged.parentElement.querySelectorAll('.is-drop-target, .is-drop-after').forEach((el) => el.classList.remove('is-drop-target', 'is-drop-after'));
		over.classList.add(after ? 'is-drop-after' : 'is-drop-target');
	});

	document.addEventListener('drop', (e) => {
		if (!dragged) {
			return;
		}
		const over = e.target.closest && e.target.closest('[data-dc-item]');
		if (over && over !== dragged && over.parentElement === dragged.parentElement) {
			e.preventDefault();
			const rect = over.getBoundingClientRect();
			const list = over.parentElement;
			list.insertBefore(dragged, e.clientY > rect.top + rect.height / 2 ? over.nextSibling : over);
			reindex(list);
			list.dispatchEvent(new CustomEvent('dc:sorted', { bubbles: true }));
		}
	});

	document.addEventListener('dragend', () => {
		if (!dragged) {
			return;
		}
		const list = dragged.parentElement;
		dragged.classList.remove('is-dragging');
		dragged.removeAttribute('draggable');
		if (list) {
			list.querySelectorAll('.is-drop-target, .is-drop-after').forEach((el) => el.classList.remove('is-drop-target', 'is-drop-after'));
		}
		dragged = null;
	});

	document.addEventListener('keydown', (e) => {
		const grip = e.target.closest && e.target.closest('button.digicommerce-grip');
		if (!grip || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) {
			return;
		}
		const item = grip.closest('[data-dc-item]');
		if (!item || !item.parentElement.hasAttribute('data-dc-sortable')) {
			return;
		}
		e.preventDefault();
		moveItem(item, e.key === 'ArrowUp' ? -1 : 1);
		grip.focus();
	});

	document.addEventListener('click', (e) => {
		const add = e.target.closest('[data-dc-add]');
		if (add && add.closest('.digicommerce-editor')) {
			e.preventDefault();
			const list = listFor(add);
			if (list) {
				addItem(list, add.getAttribute('data-dc-template'));
			}
			return;
		}

		const remove = e.target.closest('[data-dc-remove]');
		if (remove && remove.closest('.digicommerce-editor')) {
			e.preventDefault();
			const item = remove.closest('[data-dc-item]');
			if (!item) {
				return;
			}
			const before = new CustomEvent('dc:beforeremove', { bubbles: true, cancelable: true, detail: { item } });
			if (!item.dispatchEvent(before)) {
				return;
			}
			if (remove.hasAttribute('data-dc-noconfirm') || window.confirm(remove.getAttribute('data-dc-confirm') || t('removeConfirm', 'Remove this entry?'))) {
				removeItem(item);
			}
			return;
		}

		const copyButton = e.target.closest('[data-dc-copy]');
		if (copyButton) {
			e.preventDefault();
			copy(copyButton);
		}
	});

	document.addEventListener('change', (e) => {
		const control = e.target.closest('[data-dc-control]');
		if (control) {
			applyControl(control);
		}
		if (e.target.matches('select[data-dc-title]')) {
			syncTitle(e.target);
		}
	});

	document.addEventListener('input', (e) => {
		if (e.target.matches('[data-dc-title]')) {
			syncTitle(e.target);
		}
	});

	// A number saved by the other editor can break the rules of its field (below the minimum, cents in a whole
	// number). Inside a closed price or a hidden mode the browser would then refuse Update without a word, so
	// such values are brought into range on load, the way the server saves them anyway.
	function normalizeNumbers(root) {
		root.querySelectorAll('input[type="number"]').forEach((field) => {
			if ('' === field.value || field.checkValidity()) {
				return;
			}
			let value = parseFloat(field.value);
			if (Number.isNaN(value)) {
				field.value = '';
				return;
			}
			const step = parseFloat(field.step);
			if (field.validity.stepMismatch && step > 0) {
				value = Math.round(value / step) * step;
				value = parseFloat(value.toFixed(10));
			}
			if ('' !== field.min && value < parseFloat(field.min)) {
				value = parseFloat(field.min);
			}
			if ('' !== field.max && value > parseFloat(field.max)) {
				value = parseFloat(field.max);
			}
			field.value = String(value);
		});
	}

	// Any other field the browser refuses gets its closed price opened, so its message can show.
	document.addEventListener(
		'invalid',
		(e) => {
			if (!e.target.closest || !e.target.closest('.digicommerce-editor')) {
				return;
			}
			let parent = e.target.parentElement;
			while (parent) {
				if ('DETAILS' === parent.tagName && !parent.open) {
					parent.open = true;
				}
				parent = parent.parentElement;
			}
		},
		true
	);

	function init() {
		document.querySelectorAll('.digicommerce-editor').forEach((root) => {
			normalizeNumbers(root);
			applyControls(root);
			root.querySelectorAll('[data-dc-list]').forEach(updateEmpty);
		});
	}

	window.digicommerceMetaboxKit = { reindex, addItem, removeItem, applyControls, items, updateEmpty, moveItem, t };

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
