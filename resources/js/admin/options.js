// Settings screen of DigiCommerce: tab select, conditional rows, save bar, secrets, copy, images, lists, searchable selects.
(function () {
	'use strict';

	const config = window.digiCommerceAdmin || {};
	const i18n = config.i18n || {};

	const Admin = {
		changed: false,

		init() {
			this.form = document.querySelector('[data-digicommerce-form]');
			this.initTabSelect();
			this.initSearchableSelects();
			this.initConditionalFields();
			this.initSecrets();
			this.initCopy();
			this.initMedia();
			this.initColors();
			this.initRepeaters();
			this.initSaveBar();
		},

		// Narrow screens: the list of tabs is a select that opens the chosen tab.
		initTabSelect() {
			document.querySelectorAll('[data-tab-select]').forEach((select) => {
				select.addEventListener('change', () => {
					window.location.href = select.value;
				});
			});
		},

		initSearchableSelects() {
			if (typeof window.Choices === 'undefined') {
				return;
			}

			document.querySelectorAll('select[data-search]').forEach((select) => {
				const choices = new window.Choices(select, {
					searchPlaceholderValue: i18n.search,
					noResultsText: i18n.noResults,
					itemSelectText: '',
					shouldSort: false,
					allowHTML: false,
				});
				select.addEventListener('change', () => this.markChanged());
				return choices;
			});
		},

		// The value a condition reads: the field of that setting in the form.
		controlValue(key) {
			const checkbox = document.querySelector(`input[type="checkbox"][name="${key}"]`);
			if (checkbox) {
				return checkbox.checked ? '1' : '0';
			}
			const radio = document.querySelector(`input[type="radio"][name="${key}"]:checked`);
			if (radio) {
				return radio.value;
			}
			const field = document.querySelector(`select[name="${key}"], input[name="${key}"]:not([type="hidden"])`);
			return field ? field.value : null;
		},

		// Rows and sections with data-show-when show while another field has a value.
		initConditionalFields() {

			// A field inside a hidden row or section counts as off, so conditions can chain.
			const hiddenControl = (key) => {
				const control = document.querySelector(`[name="${key}"]:not([type="hidden"])`);
				return control && control.closest('[data-show-when]:not(.digicommerce-field-visible)');
			};

			// Read on each pass: items added to a list bring their own conditions.
			const update = () => {
				document.querySelectorAll('[data-show-when]').forEach((field) => {
					const value = this.controlValue(field.dataset.showWhen);
					if (value === null) {
						return;
					}

					if (hiddenControl(field.dataset.showWhen)) {
						field.classList.remove('digicommerce-field-visible');
						return;
					}

					let show;
					if (field.dataset.showValue !== undefined) {
						show = field.dataset.showValue.split(',').includes(value);
					} else if (field.dataset.showNot !== undefined) {
						show = value !== field.dataset.showNot && value !== '';
					} else {
						show = value !== '' && value !== '0';
					}

					field.classList.toggle('digicommerce-field-visible', show);
				});
			};

			// Two passes settle a condition that depends on a field further down.
			const settle = () => {
				update();
				update();
			};

			this.refreshConditions = settle;
			document.addEventListener('change', settle);
			settle();
		},

		// A secret shows as dots, with a Show button once it holds something.
		initSecrets(scope = document) {
			scope.querySelectorAll('[data-show-secret]').forEach((button) => {
				const field = document.getElementById(button.dataset.showSecret);

				field.addEventListener('input', () => {
					button.hidden = field.value === '';
				});

				button.addEventListener('click', () => {
					const shown = field.type === 'text';
					field.type = shown ? 'password' : 'text';
					button.textContent = shown ? i18n.show : i18n.hide;
					button.setAttribute('aria-pressed', String(!shown));
				});
			});
		},

		initCopy() {
			document.querySelectorAll('[data-copy]').forEach((button) => {
				button.addEventListener('click', () => {
					const source = document.getElementById(button.dataset.copy);
					navigator.clipboard.writeText(source.textContent.trim()).then(() => {
						button.textContent = i18n.copied;
						setTimeout(() => {
							button.textContent = i18n.copy;
						}, 1600);
					});
				});
			});
		},

		// An image of the media library, stored as its attachment id.
		initMedia() {
			document.querySelectorAll('[data-media]').forEach((box) => {
				const input = box.querySelector('[data-media-input]');
				const preview = box.querySelector('[data-media-preview]');
				const remove = box.querySelector('[data-media-remove]');

				const set = (id, url) => {
					input.value = id;
					preview.replaceChildren();
					if (url) {
						const image = document.createElement('img');
						image.src = url;
						image.alt = '';
						preview.appendChild(image);
					}
					preview.hidden = !url;
					remove.hidden = !id;
					this.markChanged();
				};

				box.querySelector('[data-media-choose]').addEventListener('click', () => {
					if (!window.wp || !window.wp.media) {
						return;
					}
					const frame = window.wp.media({
						title: i18n.chooseImage,
						button: { text: i18n.useImage },
						multiple: false,
						library: { type: 'image' },
					});
					frame.on('select', () => {
						const attachment = frame.state().get('selection').first().toJSON();
						const size = attachment.sizes && (attachment.sizes.medium || attachment.sizes.full);
						set(attachment.id, size ? size.url : attachment.url);
					});
					frame.open();
				});

				remove.addEventListener('click', () => set('', ''));
			});
		},

		// A native colour picker writes its value beside it.
		initColors() {
			document.querySelectorAll('.digicommerce-color-field input[type="color"]').forEach((input) => {
				const label = input.nextElementSibling;
				input.addEventListener('input', () => {
					label.textContent = input.value.toUpperCase();
				});
			});
		},

		// Lists the owner builds: add an item from the template, remove one, keep the indexes in order.
		initRepeaters(scope = document) {
			scope.querySelectorAll('[data-repeater]').forEach((repeater) => {
				if (repeater.dataset.ready) {
					return;
				}
				repeater.dataset.ready = '1';

				const list = repeater.querySelector('[data-repeater-list]');
				const template = repeater.querySelector('template[data-repeater-template]');

				const reindex = () => {
					Array.from(list.children).forEach((item, index) => {
						item.querySelectorAll('[name]').forEach((field) => {
							field.name = field.name.replace(/\[(\d+|__INDEX__)\]/, `[${index}]`);
						});
						item.querySelectorAll('[id]').forEach((field) => {
							field.id = field.id.replace(/_(\d+|__INDEX__)_/, `_${index}_`);
						});
						item.querySelectorAll('[aria-labelledby]').forEach((field) => {
							field.setAttribute('aria-labelledby', field.getAttribute('aria-labelledby').replace(/_(\d+|__INDEX__)_/, `_${index}_`));
						});
						item.querySelectorAll('[for]').forEach((label) => {
							label.htmlFor = label.htmlFor.replace(/_(\d+|__INDEX__)_/, `_${index}_`);
						});
						item.querySelectorAll('[data-show-when]').forEach((field) => {
							field.dataset.showWhen = field.dataset.showWhen.replace(/\[(\d+|__INDEX__)\]/, `[${index}]`);
						});
						item.querySelectorAll('[data-show-secret]').forEach((button) => {
							button.dataset.showSecret = button.dataset.showSecret.replace(/_(\d+|__INDEX__)_/, `_${index}_`);
						});
						item.querySelectorAll('[data-index]').forEach((field) => {
							field.textContent = String(index + 1);
						});
					});
				};

				repeater.addEventListener('click', (event) => {
					const add = event.target.closest('[data-repeater-add]');
					const remove = event.target.closest('[data-repeater-remove]');

					if (add && add.closest('[data-repeater]') === repeater) {
						list.appendChild(template.content.cloneNode(true));
						reindex();
						this.initRepeaters(list.lastElementChild);
						this.initSecrets(list.lastElementChild);
						this.refreshConditions();
						this.markChanged();
						const first = list.lastElementChild.querySelector('input, select, textarea');
						if (first) {
							first.focus();
						}
					} else if (remove && remove.closest('[data-repeater]') === repeater) {
						remove.closest('[data-repeater-item]').remove();
						reindex();
						this.markChanged();
					}
				});
			});
		},

		// The button that saves is quiet until a field changes, and leaving asks before changes are lost.
		initSaveBar() {
			const button = this.form && this.form.querySelector('[data-save-button]');
			if (!button) {
				return;
			}

			this.status = this.form.querySelector('[data-save-status]');
			this.button = button;
			button.disabled = true;

			const mark = () => this.markChanged();
			this.form.addEventListener('input', mark);
			this.form.addEventListener('change', mark);

			// Rich text editors change outside the events of the form.
			if (window.tinymce) {
				window.tinymce.on('AddEditor', ({ editor }) => editor.on('input change undo redo', mark));
				window.tinymce.editors.forEach((editor) => editor.on('input change undo redo', mark));
			}

			this.form.addEventListener('submit', () => {
				this.changed = false;
			});

			window.addEventListener('beforeunload', (event) => {
				if (this.changed) {
					event.preventDefault();
					event.returnValue = '';
				}
			});
		},

		markChanged() {
			if (this.changed || !this.button) {
				return;
			}
			this.changed = true;
			this.button.disabled = false;
			this.status.textContent = i18n.changes;
		},
	};

	// DigiCommerce Pro reads this object.
	window.DigiCommerceAdmin = Admin;

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', () => Admin.init());
	} else {
		Admin.init();
	}
})();
