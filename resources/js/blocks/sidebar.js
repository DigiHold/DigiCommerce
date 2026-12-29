// Product details sidebar of the block editor: prices, files, gallery, texts, features, upgrade paths, API data and bundle.
(function () {
	const { registerPlugin } = wp.plugins;
	const { PluginSidebar, PluginSidebarMoreMenuItem } = wp.editor;
	const { MediaUpload, MediaUploadCheck } = wp.blockEditor;
	const { PanelBody, Slot, Modal } = wp.components;
	const { useSelect, useDispatch } = wp.data;
	const { useState, useEffect, useRef } = wp.element;
	const { __, _x, _n, sprintf } = wp.i18n;

	const vars = window.digicommerceVars || {};
	const symbol = vars.currency_symbol || '$';
	const allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'zip', 'rar', '7z', 'jpg', 'jpeg', 'png', 'gif', 'svg', 'mp4', 'mp3', 'wav'];
	const maxUploadSize = 100 * 1024 * 1024;

	// Icons of the kit: 16px, stroke 1.6, round caps.
	const Svg = ({ className, children, strokeWidth = '1.6' }) => (
		<svg className={className} viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" strokeWidth={strokeWidth} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
			{children}
		</svg>
	);
	const IconPlus = () => <Svg><path d="M8 3v10M3 8h10" /></Svg>;
	const IconPen = () => <Svg strokeWidth="1.5"><path d="M3 13l1-3.5 6.5-6.5 2.5 2.5L6.5 12z" /></Svg>;
	const IconX = () => <Svg><path d="m4 4 8 8M12 4l-8 8" /></Svg>;
	const IconNext = ({ className }) => <Svg className={className}><path d="m6 4 4 4-4 4" /></Svg>;
	const IconBack = () => <Svg><path d="m10 4-4 4 4 4" /></Svg>;
	// The grip of a row is a button: the mouse drags the row, the arrow keys move it.
	const GripButton = (props) => (
		<button type="button" className="digicommerce-grip" {...props}>
			<svg viewBox="0 0 14 14" width="14" height="14" fill="currentColor" aria-hidden="true" focusable="false">
				<circle cx="5" cy="3" r="1.2" /><circle cx="9" cy="3" r="1.2" /><circle cx="5" cy="7" r="1.2" /><circle cx="9" cy="7" r="1.2" /><circle cx="5" cy="11" r="1.2" /><circle cx="9" cy="11" r="1.2" />
			</svg>
		</button>
	);

	// Edited meta of the post, read at the moment of a change that ends after an upload or a request.
	const freshMeta = () => wp.data.select('core/editor').getEditedPostAttribute('meta') || {};

	// Title of the product being edited, the name for buyers of its first file.
	const productTitle = () => String(wp.data.select('core/editor').getEditedPostAttribute('title') || '').trim();

	// Name of an uploaded file without its extension, hyphens turned to spaces.
	const formatFileName = (fileName) => String(fileName || '').replace(/\.[^/.]+$/, '').replace(/-/g, ' ');

	const formatFileSize = (bytes) => {
		const size = Number(bytes);
		if (!size) {
			return '';
		}
		const units = [__('bytes', 'digicommerce'), 'KB', 'MB', 'GB'];
		const step = Math.min(Math.floor(Math.log(size) / Math.log(1024)), units.length - 1);
		const value = size / Math.pow(1024, step);
		return `${0 === step ? value : value.toFixed(1).replace(/\.0$/, '')} ${units[step]}`;
	};

	// An amount with the currency of the shop, without forced decimals.
	const formatAmount = (value) => {
		const number = parseFloat(value) || 0;
		let text = Number.isInteger(number) ? String(number) : number.toFixed(2);
		if (vars.decimal_sep && '.' !== vars.decimal_sep) {
			text = text.replace('.', vars.decimal_sep);
		}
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

	// The sale price when it is a real discount, else null.
	const realSale = (price, sale) => {
		const regular = parseFloat(price) || 0;
		const discounted = parseFloat(sale) || 0;
		return discounted > 0 && discounted < regular ? discounted : null;
	};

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

	const latestVersion = (versions) => (Array.isArray(versions) ? versions : []).reduce(
		(best, entry) => (entry && entry.version && (!best || compareVersions(entry.version, best) > 0) ? entry.version : best),
		''
	);

	// Titles of the REST API come with HTML entities.
	const decodeEntities = (text) => {
		const area = document.createElement('textarea');
		area.innerHTML = String(text || '');
		return area.value;
	};

	const moveItem = (list, from, to) => {
		const next = [...list];
		const [item] = next.splice(from, 1);
		next.splice(to, 0, item);
		return next;
	};

	const firstUpper = (text) => (text ? text.charAt(0).toUpperCase() + text.slice(1) : text);

	const everyPeriod = (period) => ({
		day: __('every day', 'digicommerce'),
		week: __('every week', 'digicommerce'),
		month: __('every month', 'digicommerce'),
		year: __('every year', 'digicommerce'),
	}[period] || __('every month', 'digicommerce'));

	// An amount and how often it renews, like "$20 a month".
	const amountPer = (amount, period) => sprintf({
		/* translators: %s: amount */
		day: __('%s a day', 'digicommerce'),
		/* translators: %s: amount */
		week: __('%s a week', 'digicommerce'),
		/* translators: %s: amount */
		month: __('%s a month', 'digicommerce'),
		/* translators: %s: amount */
		year: __('%s a year', 'digicommerce'),
	}[period] || __('%s a month', 'digicommerce'), amount);

	const trialText = (trial) => {
		const duration = parseInt(trial && trial.duration, 10) || 0;
		if (!duration) {
			return '';
		}
		const unit = (trial && trial.period) || 'days';
		/* translators: %d: number of weeks */
		if ('weeks' === unit) return sprintf(_n('%d week free', '%d weeks free', duration, 'digicommerce'), duration);
		/* translators: %d: number of months */
		if ('months' === unit) return sprintf(_n('%d month free', '%d months free', duration, 'digicommerce'), duration);
		/* translators: %d: number of days */
		return sprintf(_n('%d day free', '%d days free', duration, 'digicommerce'), duration);
	};

	// Terms of a price, from the data of Pro: sites per key, renewal, trial, signup fee.
	const priceTerms = (variation) => {
		const parts = [];
		if (vars.pro_active && variation.license_enabled) {
			// A limit of 0 lets a key work on any number of sites; a limit never saved is one site.
			const sites = parseInt(variation.license_limit, 10);
			if (0 === sites) {
				parts.push(__('unlimited sites', 'digicommerce'));
			} else {
				/* translators: %d: number of sites a license key works on */
				parts.push(sprintf(_n('%d site', '%d sites', sites || 1, 'digicommerce'), sites || 1));
			}
		}
		if (vars.pro_active && variation.subscription_enabled) {
			const trial = trialText(variation.subscription_free_trial);
			const every = everyPeriod(variation.subscription_period);
			/* translators: 1: free trial, like "14 days free", 2: renewal, like "every year" */
			parts.push(trial ? sprintf(__('%1$s, then %2$s', 'digicommerce'), trial, every) : sprintf(__('renews %s', 'digicommerce'), every));
			const fee = parseFloat(variation.subscription_signup_fee) || 0;
			if (fee > 0) {
				/* translators: %s: signup fee amount */
				parts.push(sprintf(__('%s signup fee', 'digicommerce'), formatAmount(fee)));
			}
		}
		return parts.length ? firstUpper(parts.join(', ')) : __('One payment', 'digicommerce');
	};

	// Products of the shop, fetched once for the upgrade paths and the bundle, 100 a page as the REST API allows.
	const fetchAllProducts = async () => {
		const all = [];
		for (let page = 1; page <= 50; page++) {
			let list;
			try {
				list = await wp.apiFetch({ path: `/wp/v2/digi_product?per_page=100&page=${page}&status=publish&_fields=id,title,meta` });
			} catch (error) {
				// A page past the last one is refused: the list is complete.
				if (1 === page) {
					throw error;
				}
				break;
			}
			if (!Array.isArray(list)) {
				break;
			}
			all.push(...list);
			if (list.length < 100) {
				break;
			}
		}
		return all;
	};

	let productsRequest = null;
	const useProducts = () => {
		const [products, setProducts] = useState(null);
		useEffect(() => {
			let live = true;
			if (!productsRequest) {
				productsRequest = fetchAllProducts().catch(() => {
					productsRequest = null;
					return [];
				});
			}
			productsRequest.then((list) => {
				if (live) {
					setProducts(Array.isArray(list) ? list : []);
				}
			});
			return () => {
				live = false;
			};
		}, []);
		return products;
	};

	// Says a sentence to screen readers, in the polite live region of WordPress.
	const speak = (text) => {
		if (wp.a11y && wp.a11y.speak) {
			wp.a11y.speak(text, 'polite');
		}
	};

	// Drag to reorder: the row moves to the place of the row it is dropped on. On its grip, the arrow keys move the
	// row one place, the focus stays on the grip of the moved row and the new position is read out.
	const useDragList = (onMove) => {
		const dragged = useRef(null);
		const [dragging, setDragging] = useState(null);
		const [over, setOver] = useState(null);
		const listRef = useRef(null);
		const focusAt = useRef(null);
		useEffect(() => {
			if (null === focusAt.current || !listRef.current) {
				return;
			}
			const grip = listRef.current.querySelectorAll(':scope > li > .digicommerce-grip')[focusAt.current];
			focusAt.current = null;
			if (grip) {
				grip.focus();
			}
		});
		const gripProps = (index, count, name) => ({
			/* translators: %s: name of a list entry */
			'aria-label': sprintf(__('Move %s with the arrow keys', 'digicommerce'), name),
			onKeyDown: (event) => {
				const to = { ArrowUp: index - 1, ArrowDown: index + 1 }[event.key];
				if (undefined === to || to < 0 || to >= count) {
					return;
				}
				event.preventDefault();
				focusAt.current = to;
				onMove(index, to);
				/* translators: 1: name of a list entry, 2: its new position, 3: number of entries */
				speak(sprintf(__('%1$s moved to position %2$d of %3$d.', 'digicommerce'), name, to + 1, count));
			},
		});
		const reset = () => {
			dragged.current = null;
			setDragging(null);
			setOver(null);
		};
		const rowProps = (index, enabled = true) => (enabled ? {
			draggable: true,
			onDragStart: (event) => {
				dragged.current = index;
				event.dataTransfer.effectAllowed = 'move';
				event.dataTransfer.setData('text/plain', String(index));
				setTimeout(() => setDragging(index), 0);
			},
			onDragOver: (event) => {
				if (null === dragged.current) {
					return;
				}
				event.preventDefault();
				event.dataTransfer.dropEffect = 'move';
				if (over !== index) {
					setOver(index);
				}
			},
			onDrop: (event) => {
				if (null === dragged.current) {
					return;
				}
				event.preventDefault();
				const from = dragged.current;
				reset();
				if (from !== index) {
					onMove(from, index);
				}
			},
			onDragEnd: reset,
		} : {});
		const rowClass = (index) => (dragging === index ? ' is-dragging' : '') + (over === index && dragging !== index && null !== dragging ? ' is-drop-target' : '');
		return { rowProps, rowClass, listRef, gripProps };
	};

	const toText = (value, zeroAsEmpty) => (
		null === value || undefined === value || '' === value || (zeroAsEmpty && 0 === Number(value)) ? '' : String(value)
	);

	// A number field that keeps what is typed while it has the focus; onDone returns the value to show after the blur.
	const NumberInput = ({ value, onValue, onDone, zeroAsEmpty = false, ...rest }) => {
		const [text, setText] = useState(toText(value, zeroAsEmpty));
		const editing = useRef(false);
		useEffect(() => {
			if (!editing.current) {
				setText(toText(value, zeroAsEmpty));
			}
		}, [value, zeroAsEmpty]);
		return (
			<input
				type="number"
				{...rest}
				value={text}
				onFocus={() => {
					editing.current = true;
				}}
				onChange={(event) => {
					setText(event.target.value);
					if (onValue) {
						onValue(event.target.value);
					}
				}}
				onBlur={(event) => {
					editing.current = false;
					const shown = onDone ? onDone(event.target.value) : undefined;
					setText(toText(undefined !== shown ? shown : value, zeroAsEmpty));
				}}
			/>
		);
	};

	const Money = ({ children }) => (
		<div className={'digicommerce-money' + (symbol.length > 1 ? ' is-long' : '')}>
			<span>{symbol}</span>
			{children}
		</div>
	);

	const Switch = ({ id, checked, onChange }) => (
		<span className="digicommerce-toggle-switch">
			<input type="checkbox" role="switch" id={id} checked={!!checked} onChange={(event) => onChange(event.target.checked)} />
			<span className="digicommerce-toggle-slider" />
		</span>
	);

	const PanelTitle = ({ name, sum }) => (
		<span className="digicommerce-panel-title">
			<span className="digicommerce-panel-name">{name}</span>
			{sum ? <span className="digicommerce-panel-sum">{sum}</span> : null}
		</span>
	);

	const Note = ({ note }) => (note ? (
		<p className={'digicommerce-editor-note' + (note.error ? ' is-error' : '')} role={note.error ? 'alert' : 'status'}>{note.text}</p>
	) : null);

	// The direct purchase link, copied with one click.
	const LinkField = ({ id, url }) => {
		const [copied, setCopied] = useState(false);
		const copy = () => {
			const done = () => {
				setCopied(true);
				setTimeout(() => setCopied(false), 1500);
			};
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(url).then(done).catch(() => {});
				return;
			}
			const area = document.createElement('textarea');
			area.value = url;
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
				// The address stays visible and can be selected by hand.
			}
			document.body.removeChild(area);
		};
		return (
			<div className="digicommerce-field">
				<label htmlFor={id}>{__('Direct purchase link', 'digicommerce')}</label>
				<div className="digicommerce-joined-field">
					<output id={id} title={url}>{url.replace(/^https?:\/\//, '')}</output>
					<button type="button" onClick={copy}>{copied ? __('Copied', 'digicommerce') : __('Copy', 'digicommerce')}</button>
				</div>
			</div>
		);
	};

	const checkoutLink = (args) => (vars.checkout_page_id && vars.checkout_url ? wp.url.addQueryArgs(vars.checkout_url, args) : '');

	// A window that asks before an action that cannot be undone.
	const ConfirmModal = ({ title, text, confirmLabel, onConfirm, onCancel }) => (
		<Modal title={title} onRequestClose={onCancel} className="digicommerce-editor-modal">
			<div className="digicommerce-editor">
				<p className="digicommerce-modal-text">{text}</p>
				<div className="digicommerce-modal-actions">
					<button type="button" className="digicommerce-modal-button" onClick={onCancel}>{__('Cancel', 'digicommerce')}</button>
					<button type="button" className="digicommerce-modal-button is-remove" onClick={onConfirm}>{confirmLabel}</button>
				</div>
			</div>
		</Modal>
	);

	// Deletes a stored file from the server or from S3, as the product forgets it.
	const deleteStoredFile = (file) => wp.apiFetch({
		path: '/wp/v2/digicommerce/delete-file',
		method: 'POST',
		data: {
			file,
			is_s3: file.s3 || vars.s3_enabled,
		},
	}).then(
		(response) => ({ ok: !!(response && response.success), status: response && response.status, message: response && response.message }),
		(error) => ({ ok: false, message: (error && error.message) || '' })
	);

	// Window of a file: its names and, with license keys, its versions with their changelog.
	const FileModal = ({ file, onClose, onSave }) => {
		const [name, setName] = useState(file.name || '');
		const [itemName, setItemName] = useState(file.itemName || '');
		const [versions, setVersions] = useState(Array.isArray(file.versions) ? file.versions : []);
		const [entry, setEntry] = useState(null);
		const [error, setError] = useState('');

		const openEntry = (index) => {
			const current = null === index ? { version: '', changelog: '' } : versions[index];
			setEntry({ index, version: current.version || '', changelog: current.changelog || '' });
			setError('');
		};

		const saveEntry = () => {
			const version = entry.version.trim();
			if (!version) {
				setError(__('Type a version number, like 1.0.5.', 'digicommerce'));
				return;
			}
			if (!/^\d+\.\d+\.\d+$/.test(version)) {
				setError(__('Use three numbers with dots between them, like 1.0.5.', 'digicommerce'));
				return;
			}
			const kept = null === entry.index ? null : versions[entry.index];
			const saved = {
				version,
				changelog: entry.changelog.trim(),
				release_date: kept && kept.release_date ? kept.release_date : new Date().toISOString(),
			};
			setVersions(null === entry.index ? [...versions, saved] : versions.map((item, i) => (i === entry.index ? saved : item)));
			setEntry(null);
		};

		const save = () => {
			const next = { ...file };
			if (name !== (file.name || '')) {
				next.name = name;
			}
			if (itemName !== (file.itemName || '')) {
				next.itemName = itemName;
			}
			if (JSON.stringify(versions) !== JSON.stringify(Array.isArray(file.versions) ? file.versions : [])) {
				next.versions = versions;
			}
			onSave(JSON.stringify(next) === JSON.stringify(file) ? null : next);
		};

		return (
			<Modal title={file.name || __('File', 'digicommerce')} onRequestClose={onClose} className="digicommerce-editor-modal">
				<div className="digicommerce-editor">
					{entry ? (
						<div className="digicommerce-group">
							<div className="digicommerce-field">
								<label htmlFor="digi-version-number">{__('Version', 'digicommerce')}</label>
								<input type="text" id="digi-version-number" value={entry.version} placeholder="1.0.0" autoFocus onChange={(event) => { setEntry({ ...entry, version: event.target.value }); setError(''); }} />
							</div>
							<div className="digicommerce-field">
								<label htmlFor="digi-version-changelog">{__('Changelog', 'digicommerce')}</label>
								<textarea id="digi-version-changelog" rows={5} value={entry.changelog} onChange={(event) => setEntry({ ...entry, changelog: event.target.value })} />
							</div>
							{error ? <Note note={{ error: true, text: error }} /> : null}
							<div className="digicommerce-modal-actions">
								<button type="button" className="digicommerce-modal-button" onClick={() => setEntry(null)}>{__('Back to the file', 'digicommerce')}</button>
								<button type="button" className="digicommerce-modal-button is-primary" onClick={saveEntry}>
									{null === entry.index ? __('Add the version', 'digicommerce') : __('Keep the changes', 'digicommerce')}
								</button>
							</div>
						</div>
					) : (
						<>
							<div className="digicommerce-group">
								<div className="digicommerce-field">
									<label htmlFor="digi-file-name">{__('File name', 'digicommerce')}</label>
									<input type="text" id="digi-file-name" value={name} onChange={(event) => setName(event.target.value)} />
									<p className="digicommerce-help">{__('The name the file gets when a buyer downloads it.', 'digicommerce')}</p>
								</div>
								<div className="digicommerce-field">
									<label htmlFor="digi-file-item">{__('Name for buyers', 'digicommerce')}</label>
									<input type="text" id="digi-file-item" value={itemName} onChange={(event) => setItemName(event.target.value)} />
									<p className="digicommerce-help">{__('Shown on the download link of the order.', 'digicommerce')}</p>
								</div>
								<p className="digicommerce-help">
									{/* translators: %s: path of the file in the storage */}
									{sprintf(file.s3 ? __('Stored in Amazon S3 as %s', 'digicommerce') : __('Stored on your server as %s', 'digicommerce'), file.file || '')}
								</p>
							</div>
							{vars.license_enabled ? (
								<div className="digicommerce-group">
									<div className="digicommerce-prop is-parent is-alone"><span className="digicommerce-label">{__('Versions', 'digicommerce')}</span></div>
									{versions.length ? (
										<ul className="digicommerce-rows">
											{versions.map((item, index) => (
												<li key={index} className="digicommerce-row">
													<div className="digicommerce-row-main">
														{/* translators: %s: version number */}
														<button type="button" className="digicommerce-row-title" onClick={() => openEntry(index)}>{sprintf(__('Version %s', 'digicommerce'), item.version)}</button>
														<div className="digicommerce-row-meta">{item.changelog ? item.changelog.split('\n')[0] : __('No changelog', 'digicommerce')}</div>
													</div>
													{/* translators: %s: version number */}
													<button type="button" className="digicommerce-x" aria-label={sprintf(__('Remove version %s', 'digicommerce'), item.version)} onClick={() => setVersions(versions.filter((_, i) => i !== index))}><IconX /></button>
												</li>
											))}
										</ul>
									) : (
										<p className="digicommerce-empty">{__('No version yet, so update checks find nothing new.', 'digicommerce')}</p>
									)}
									<button type="button" className="digicommerce-add" onClick={() => openEntry(null)}><IconPlus />{__('Add a version', 'digicommerce')}</button>
								</div>
							) : null}
							<div className="digicommerce-modal-actions">
								<button type="button" className="digicommerce-modal-button" onClick={onClose}>{__('Cancel', 'digicommerce')}</button>
								<button type="button" className="digicommerce-modal-button is-primary" onClick={save}>{__('Save', 'digicommerce')}</button>
							</div>
						</>
					)}
				</div>
			</Modal>
		);
	};

	// Files of the product or of one price: ruled rows, the title opens the file, the x deletes it after a confirm.
	const FileList = ({ files, commit, empty }) => {
		const [progress, setProgress] = useState(null);
		const [note, setNote] = useState(null);
		const [editing, setEditing] = useState(null);
		const [removing, setRemoving] = useState(null);
		const { rowProps, rowClass, listRef, gripProps } = useDragList((from, to) => commit((list) => moveItem(list, from, to)));
		const storage = vars.s3_enabled ? __('Amazon S3', 'digicommerce') : __('your server', 'digicommerce');

		const upload = () => {
			const input = document.createElement('input');
			input.type = 'file';
			input.addEventListener('change', () => {
				const file = input.files && input.files[0];
				if (!file) {
					return;
				}
				if (file.size > maxUploadSize) {
					/* translators: %s: file name */
					setNote({ error: true, text: sprintf(__('%s is over 100 MB, the largest file an upload takes.', 'digicommerce'), file.name) });
					return;
				}
				if (!allowedExtensions.includes(file.name.split('.').pop().toLowerCase())) {
					/* translators: %s: file name */
					setNote({ error: true, text: sprintf(__('%s is not a type of file the shop sells. Upload a PDF, Word, Excel, text, ZIP, RAR, 7z, image, MP4, MP3 or WAV file.', 'digicommerce'), file.name) });
					return;
				}

				const form = new FormData();
				form.append('action', 'digicommerce_upload_file');
				form.append('file', file);
				form.append('upload_nonce', vars.upload_nonce);

				const request = new XMLHttpRequest();
				request.open('POST', vars.ajaxurl);
				request.upload.addEventListener('progress', (event) => {
					if (event.lengthComputable) {
						setProgress(event.loaded / event.total);
					}
				});
				request.addEventListener('load', () => {
					setProgress(null);
					let data = null;
					try {
						data = JSON.parse(request.responseText);
					} catch (e) {
						data = null;
					}
					if (request.status >= 200 && request.status < 300 && data && data.success && data.data) {
						const saved = data.data;
						commit((list) => [...list, {
							name: saved.name,
							file: saved.file,
							id: saved.id,
							type: saved.type,
							size: saved.size,
							itemName: !list.length && productTitle() ? productTitle() : formatFileName(saved.name),
							s3: saved.s3 || false,
						}]);
						/* translators: 1: file name, 2: "Amazon S3" or "your server" */
						setNote({ text: sprintf(__('%1$s was uploaded to %2$s.', 'digicommerce'), saved.name, storage) });
						return;
					}
					const reason = data && data.data && data.data.message;
					let text = reason
						/* translators: 1: file name, 2: reason given by the server */
						? sprintf(__('%1$s was not uploaded: %2$s', 'digicommerce'), file.name, reason)
						/* translators: %s: file name */
						: sprintf(__('%s was not uploaded, try again in a moment.', 'digicommerce'), file.name);
					if (413 === request.status) {
						/* translators: %s: file name */
						text = sprintf(__('%s is larger than your server accepts in one upload.', 'digicommerce'), file.name);
					}
					setNote({ error: true, text });
				});
				request.addEventListener('error', () => {
					setProgress(null);
					/* translators: %s: file name */
					setNote({ error: true, text: sprintf(__('The upload of %s stopped, check your connection and try again.', 'digicommerce'), file.name) });
				});
				/* translators: 1: file name, 2: "Amazon S3" or "your server" */
				setNote({ text: sprintf(__('Uploading %1$s to %2$s', 'digicommerce'), file.name, storage) });
				setProgress(0);
				request.send(form);
			});
			input.click();
		};

		const remove = (index) => {
			const file = files[index];
			setRemoving(null);
			deleteStoredFile(file).then((result) => {
				const name = file.name || file.file;
				if (!result.ok) {
					/* translators: 1: file name, 2: reason */
					setNote({ error: true, text: sprintf(__('%1$s was not deleted, it stays in the list. %2$s', 'digicommerce'), name, result.message || '') });
					return;
				}
				commit((list) => {
					const at = list[index] && list[index].file === file.file ? index : list.findIndex((item) => item.file === file.file && item.id === file.id);
					return at < 0 ? list : list.filter((_, i) => i !== at);
				});
				setNote({
					text: 'not_found' === result.status
						/* translators: 1: file name, 2: "Amazon S3" or "your server" */
						? sprintf(__('%1$s removed, it was already gone from %2$s.', 'digicommerce'), name, storage)
						/* translators: 1: file name, 2: "Amazon S3" or "your server" */
						: sprintf(__('%1$s removed and deleted from %2$s.', 'digicommerce'), name, storage),
				});
			});
		};

		const percent = null === progress ? 0 : Math.round(progress * 100);

		return (
			<>
				{files.length ? (
					<ul className="digicommerce-rows" ref={listRef}>
						{files.map((file, index) => {
							const version = latestVersion(file.versions);
							/* translators: %s: version number */
							const meta = [version ? sprintf(__('Version %s', 'digicommerce'), version) : '', formatFileSize(file.size)].filter(Boolean).join(', ');
							const name = file.name || file.itemName || file.file;
							return (
								<li key={file.id ? `${file.id}-${index}` : index} className={'digicommerce-row' + rowClass(index)} {...rowProps(index, files.length > 1)}>
									{files.length > 1 ? <GripButton {...gripProps(index, files.length, name)} /> : null}
									<div className="digicommerce-row-main">
										<button type="button" className="digicommerce-row-title" onClick={() => setEditing(index)}>{name}</button>
										<div className="digicommerce-row-meta">{meta || file.file}</div>
									</div>
									{/* translators: %s: file name */}
									<button type="button" className="digicommerce-x" aria-label={sprintf(__('Remove %s and delete it', 'digicommerce'), name)} onClick={() => setRemoving(index)}><IconX /></button>
								</li>
							);
						})}
					</ul>
				) : (
					empty ? <p className="digicommerce-help">{empty}</p> : null
				)}
				{null !== progress ? (
					<div className="digicommerce-progress" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={percent}>
						<span style={{ width: `${percent}%` }} />
					</div>
				) : null}
				<Note note={note} />
				<button type="button" className="digicommerce-add" disabled={null !== progress} onClick={upload}><IconPlus />{__('Add a file', 'digicommerce')}</button>
				{null !== editing && files[editing] ? (
					<FileModal
						file={files[editing]}
						onClose={() => setEditing(null)}
						onSave={(next) => {
							const index = editing;
							setEditing(null);
							if (next) {
								commit((list) => list.map((item, i) => (i === index ? next : item)));
							}
						}}
					/>
				) : null}
				{null !== removing && files[removing] ? (
					<ConfirmModal
						/* translators: %s: file name */
						title={sprintf(__('Remove %s?', 'digicommerce'), files[removing].name || files[removing].file)}
						text={vars.s3_enabled
							? __('The file is also deleted from your Amazon S3 bucket, so no one can download it again.', 'digicommerce')
							: __('The file is also deleted from your server, so no one can download it again.', 'digicommerce')}
						confirmLabel={__('Remove and delete', 'digicommerce')}
						onCancel={() => setRemoving(null)}
						onConfirm={() => remove(removing)}
					/>
				) : null}
			</>
		);
	};

	// Two fields side by side: the price and the sale price, with the check that the sale is lower.
	const PriceFields = ({ idPrefix, price, sale, onPrice, onSale, onClearSale }) => {
		const [cleared, setCleared] = useState(false);
		const tooHigh = null === realSale(price, sale) && (parseFloat(sale) || 0) > 0;
		const check = (regular, discounted) => {
			const pv = parseFloat(regular) || 0;
			const sv = parseFloat(discounted) || 0;
			if (sv > 0 && sv >= pv) {
				onClearSale();
				setCleared(true);
				return true;
			}
			return false;
		};
		return (
			<>
				<div className="digicommerce-pair">
					<div className="digicommerce-field">
						<label htmlFor={`${idPrefix}-price`}>{__('Price', 'digicommerce')}</label>
						<Money>
							<NumberInput
								id={`${idPrefix}-price`}
								value={price}
								min="0"
								step="0.01"
								inputMode="decimal"
								onValue={(raw) => {
									setCleared(false);
									const number = parseFloat(raw);
									if ('' !== raw && !isNaN(number)) {
										onPrice(number);
									}
								}}
								onDone={(raw) => {
									const number = parseFloat(raw) || 0;
									if (number !== price) {
										onPrice(number);
									}
									check(number, sale);
									return number;
								}}
							/>
						</Money>
					</div>
					<div className="digicommerce-field">
						<label htmlFor={`${idPrefix}-sale`}>{__('Sale price', 'digicommerce')}</label>
						<Money>
							<NumberInput
								id={`${idPrefix}-sale`}
								value={sale}
								zeroAsEmpty
								min="0"
								step="0.01"
								inputMode="decimal"
								placeholder={_x('None', 'sale price', 'digicommerce')}
								aria-invalid={tooHigh || cleared}
								onValue={(raw) => {
									setCleared(false);
									if ('' === raw) {
										onSale(null);
										return;
									}
									const number = parseFloat(raw);
									if (!isNaN(number)) {
										onSale(number);
									}
								}}
								onDone={(raw) => (check(price, raw) ? null : undefined)}
							/>
						</Money>
					</div>
				</div>
				{cleared ? (
					<p className="digicommerce-editor-note is-error" role="alert">{__('The sale price must be lower than the price, so it was cleared.', 'digicommerce')}</p>
				) : null}
				{!cleared && tooHigh ? (
					<p className="digicommerce-editor-note is-error" role="alert">{__('The sale price must be lower than the price.', 'digicommerce')}</p>
				) : null}
			</>
		);
	};

	// The last day of a sale, the same for every price of the product. Without a sale there is nothing to end.
	const SaleEnd = ({ meta, edit, onSale }) => {
		if (!onSale && !meta.digi_sale_end) {
			return null;
		}
		return (
			<div className="digicommerce-field">
				<label htmlFor="digi-sale-end">{__('Last day of the sale', 'digicommerce')}</label>
				<input
					type="date"
					id="digi-sale-end"
					value={meta.digi_sale_end || ''}
					aria-describedby="digi-sale-end-help"
					onChange={(event) => edit({ digi_sale_end: event.target.value })}
				/>
				<p className="digicommerce-help" id="digi-sale-end-help">{__('The sale price is removed at the end of that day. Leave it empty for a sale with no end.', 'digicommerce')}</p>
			</div>
		);
	};

	// One price: price, sale price, the buyer's price, free for an email, the fields of Pro and the link.
	const SinglePrice = ({ meta, edit, postId }) => {
		const pwyw = !!meta.digi_pwyw;
		const priceValue = parseFloat(meta.digi_price) || 0;
		const showFreeForEmail = 0 === priceValue || !!meta.digi_free_for_email;
		const link = checkoutLink({ id: postId });
		return (
			<div>
				<div className="digicommerce-group">
					<PriceFields
						idPrefix="digi-single"
						price={meta.digi_price}
						sale={meta.digi_sale_price}
						onPrice={(value) => edit({ digi_price: value })}
						onSale={(value) => edit({ digi_sale_price: value })}
						onClearSale={() => edit({ digi_sale_price: null })}
					/>
					<SaleEnd meta={meta} edit={edit} onSale={null !== realSale(meta.digi_price, meta.digi_sale_price)} />
				</div>

				<div className="digicommerce-group">
					<div className="digicommerce-prop is-parent">
						<label htmlFor="digi-pwyw">{__('Buyers name the price', 'digicommerce')}</label>
						<Switch id="digi-pwyw" checked={pwyw} onChange={(checked) => edit({ digi_pwyw: checked })} />
						<p className="digicommerce-help">{__('Buyers pay what they want, never less than your minimum. The price and sale price are then not used.', 'digicommerce')}</p>
					</div>
					{pwyw ? (
						<div className="digicommerce-depends">
							<div className="digicommerce-pair">
								<div className="digicommerce-field">
									<label htmlFor="digi-pwyw-min">{__('Minimum price', 'digicommerce')}</label>
									<Money>
										<NumberInput
											id="digi-pwyw-min"
											value={meta.digi_pwyw_min || 0}
											min="0"
											step="0.01"
											inputMode="decimal"
											onValue={(raw) => {
												const number = parseFloat(raw);
												if (!isNaN(number) && number >= 0) {
													edit({ digi_pwyw_min: number });
												}
											}}
										/>
									</Money>
								</div>
								<div className="digicommerce-field">
									<label htmlFor="digi-pwyw-suggested">{__('Suggested price', 'digicommerce')}</label>
									<Money>
										<NumberInput
											id="digi-pwyw-suggested"
											value={meta.digi_pwyw_suggested || 0}
											min="0"
											step="0.01"
											inputMode="decimal"
											onValue={(raw) => {
												const number = parseFloat(raw);
												if (!isNaN(number) && number >= 0) {
													edit({ digi_pwyw_suggested: number });
												}
											}}
											onDone={(raw) => {
												// The suggestion never sits under the minimum.
												const min = parseFloat(meta.digi_pwyw_min) || 0;
												if ((parseFloat(raw) || 0) < min) {
													edit({ digi_pwyw_suggested: min });
													return min;
												}
												return undefined;
											}}
										/>
									</Money>
								</div>
							</div>
							<p className="digicommerce-help">{__('A minimum of 0 lets buyers get it free. The suggested price fills the field for the buyer, who can change it.', 'digicommerce')}</p>
						</div>
					) : null}
				</div>

				{showFreeForEmail ? (
					<div className="digicommerce-group">
						<div className="digicommerce-prop is-parent">
							<label htmlFor="digi-free-email">{__('Free for an email', 'digicommerce')}</label>
							<Switch id="digi-free-email" checked={!!meta.digi_free_for_email} onChange={(checked) => edit({ digi_free_for_email: checked })} />
							<p className="digicommerce-help">{__('With a price of 0, visitors type only their email and receive the download link there, without the checkout.', 'digicommerce')}</p>
							<p className="digicommerce-help">{__('It works only when buyers do not name the price and the payment does not recur.', 'digicommerce')}</p>
						</div>
					</div>
				) : null}

				<Slot name="DigiCommerceSinglePriceAfter" />

				{link ? (
					<div className="digicommerce-group">
						<LinkField id="digi-single-link" url={link} />
					</div>
				) : null}
			</div>
		);
	};

	// A price in its own view: name, amounts, the fields of Pro, default, files, link, removal.
	const PriceView = ({ variation, index, onUpdate, onBack, onRemove, postId }) => {
		const files = Array.isArray(variation.files) ? variation.files : [];
		const link = checkoutLink({ id: postId, variation: index + 1 });
		const priceId = variation.id;
		const commitFiles = (change) => {
			const variations = freshMeta().digi_price_variations || [];
			// The price is found again by its id: prices can be reordered or removed while a file uploads.
			const at = priceId ? variations.findIndex((item) => item && item.id === priceId) : index;
			const current = at >= 0 ? variations[at] : null;
			if (current) {
				onUpdate(at, { ...current, files: change(Array.isArray(current.files) ? current.files : []) });
			}
		};
		return (
			<div className="digicommerce-view">
				<div className="digicommerce-view-head">
					<button type="button" className="digicommerce-back" onClick={onBack} autoFocus><IconBack />{__('All prices', 'digicommerce')}</button>
				</div>

				<div className="digicommerce-group">
					<div className="digicommerce-field">
						<label htmlFor={`digi-price-${index}-name`}>{__('Name', 'digicommerce')}</label>
						<input type="text" id={`digi-price-${index}-name`} value={variation.name || ''} onChange={(event) => onUpdate(index, { ...variation, name: event.target.value })} />
					</div>
					<PriceFields
						idPrefix={`digi-price-${index}`}
						price={variation.price}
						sale={variation.salePrice}
						onPrice={(value) => onUpdate(index, { ...(freshMeta().digi_price_variations || [])[index], price: value })}
						onSale={(value) => onUpdate(index, { ...(freshMeta().digi_price_variations || [])[index], salePrice: value })}
						onClearSale={() => onUpdate(index, { ...(freshMeta().digi_price_variations || [])[index], salePrice: null })}
					/>
				</div>

				<Slot
					name={`DigiCommerceVariablePriceAfter-${index}`}
					fillProps={{
						variation,
						index,
						onUpdate,
					}}
				/>

				<div className="digicommerce-group">
					<div className="digicommerce-prop">
						<label htmlFor={`digi-price-${index}-default`}>{__('Selected by default', 'digicommerce')}</label>
						<Switch id={`digi-price-${index}-default`} checked={!!variation.isDefault} onChange={(checked) => onUpdate(index, { ...variation, isDefault: checked })} />
					</div>
				</div>

				<div className="digicommerce-group">
					<div className="digicommerce-prop is-parent is-alone"><span className="digicommerce-label">{__('Files of this price', 'digicommerce')}</span></div>
					<FileList
						files={files}
						commit={commitFiles}
						empty={__('None yet, so buyers of this price get the files of the product.', 'digicommerce')}
					/>
				</div>

				{link ? (
					<div className="digicommerce-group">
						<LinkField id={`digi-price-${index}-link`} url={link} />
					</div>
				) : null}

				<div className="digicommerce-group">
					<button type="button" className="digicommerce-remove" onClick={onRemove}>{__('Remove this price', 'digicommerce')}</button>
				</div>
			</div>
		);
	};

	// Features of the product page: a name and a text each, edited in their row.
	const FeaturesList = ({ features, edit }) => {
		const [open, setOpen] = useState(null);
		const commit = (next) => edit({ digi_features: next });
		const { rowProps, rowClass, listRef, gripProps } = useDragList((from, to) => {
			setOpen(null);
			commit(moveItem(features, from, to));
		});
		return (
			<div className="digicommerce-stack">
				{features.length ? (
					<ul className="digicommerce-rows" ref={listRef}>
						{features.map((feature, index) => {
							const isOpen = open === index;
							const label = feature.name || __('Unnamed feature', 'digicommerce');
							return (
								<li key={index} className={'digicommerce-row' + (isOpen ? ' is-open' : '') + rowClass(index)} {...rowProps(index, !isOpen && features.length > 1)}>
									{!isOpen && features.length > 1 ? <GripButton {...gripProps(index, features.length, label)} /> : null}
									<div className="digicommerce-row-main">
										{isOpen ? (
											<div className="digicommerce-entry">
												<div className="digicommerce-field">
													<label htmlFor={`digi-feature-${index}-name`}>{__('Name', 'digicommerce')}</label>
													<input type="text" id={`digi-feature-${index}-name`} value={feature.name || ''} autoFocus onChange={(event) => commit(features.map((item, i) => (i === index ? { ...item, name: event.target.value } : item)))} />
												</div>
												<div className="digicommerce-field">
													<label htmlFor={`digi-feature-${index}-text`}>{__('Text', 'digicommerce')}</label>
													<input type="text" id={`digi-feature-${index}-text`} value={feature.text || ''} onChange={(event) => commit(features.map((item, i) => (i === index ? { ...item, text: event.target.value } : item)))} />
												</div>
												<button type="button" className="digicommerce-add" onClick={() => setOpen(null)}>{__('Done', 'digicommerce')}</button>
											</div>
										) : (
											<>
												<button type="button" className="digicommerce-row-title" onClick={() => setOpen(index)}>{label}</button>
												{feature.text ? <div className="digicommerce-row-meta">{feature.text}</div> : null}
											</>
										)}
									</div>
									{/* translators: %s: feature name */}
									<button type="button" className="digicommerce-x" aria-label={sprintf(__('Remove %s', 'digicommerce'), label)} onClick={() => {
										setOpen(null);
										commit(features.filter((_, i) => i !== index));
									}}><IconX /></button>
								</li>
							);
						})}
					</ul>
				) : (
					<p className="digicommerce-empty">{__('No feature yet on the product page.', 'digicommerce')}</p>
				)}
				<button type="button" className="digicommerce-add" onClick={() => {
					commit([...features, { name: '', text: '' }]);
					setOpen(features.length);
				}}><IconPlus />{__('Add a feature', 'digicommerce')}</button>
			</div>
		);
	};

	const upgradeMeta = (path) => {
		const parts = [];
		if (path.prorate) {
			parts.push(__('Prorated', 'digicommerce'));
		}
		const off = parseFloat(path.discount_amount) || 0;
		if (path.include_coupon && off > 0) {
			/* translators: %s: discount, like "20%" or "$10" */
			parts.push(sprintf(__('%s off', 'digicommerce'), 'percentage' === path.discount_type ? `${off}%` : formatAmount(off)));
		}
		return parts.length ? parts.join(', ') : __('Full price', 'digicommerce');
	};

	// Upgrade paths of a product with license keys: the product and price a buyer moves to, and what it costs.
	const UpgradePaths = ({ paths, edit }) => {
		const products = useProducts();
		const [open, setOpen] = useState(null);
		const licensed = (products || []).filter((product) => product.meta && (true === product.meta.digi_license_enabled
			|| (Array.isArray(product.meta.digi_price_variations) && product.meta.digi_price_variations.some((variation) => variation.license_enabled))));
		const commit = (next) => edit({ digi_upgrade_paths: next });
		const update = (index, field, value) => commit(paths.map((path, i) => (i === index ? { ...path, [field]: value } : path)));
		const findProduct = (id) => (products || []).find((product) => product.id === parseInt(id, 10));

		const titleOf = (path) => {
			const product = findProduct(path.product_id);
			if (!path.product_id) {
				return __('No product chosen', 'digicommerce');
			}
			/* translators: %s: product ID */
			const name = product ? decodeEntities(product.title.rendered) : sprintf(__('Product #%s', 'digicommerce'), path.product_id);
			const variation = product && path.variation_id && Array.isArray(product.meta.digi_price_variations)
				? product.meta.digi_price_variations.find((item) => item.id === path.variation_id)
				: null;
			/* translators: 1: product name, 2: price name */
			return variation ? sprintf(__('To %1$s, %2$s', 'digicommerce'), name, variation.name) : sprintf(__('To %s', 'digicommerce'), name);
		};

		return (
			<div className="digicommerce-stack">
				{paths.length ? (
					<ul className="digicommerce-rows">
						{paths.map((path, index) => {
							const isOpen = open === index;
							const target = findProduct(path.product_id);
							const targetVariations = target && 'variations' === target.meta.digi_price_mode && Array.isArray(target.meta.digi_price_variations)
								? target.meta.digi_price_variations.filter((variation) => variation.license_enabled)
								: null;
							return (
								<li key={index} className={'digicommerce-row' + (isOpen ? ' is-open' : '')}>
									<div className="digicommerce-row-main">
										{isOpen ? (
											<div className="digicommerce-entry">
												<div className="digicommerce-field">
													<label htmlFor={`digi-upgrade-${index}-product`}>{__('Upgrade to', 'digicommerce')}</label>
													<select id={`digi-upgrade-${index}-product`} value={path.product_id || ''} autoFocus onChange={(event) => commit(paths.map((item, i) => (i === index ? { ...item, product_id: event.target.value, variation_id: '' } : item)))}>
														<option value="">{null === products ? __('Loading the products', 'digicommerce') : __('Choose a product', 'digicommerce')}</option>
														{licensed.map((product) => <option key={product.id} value={product.id.toString()}>{decodeEntities(product.title.rendered)}</option>)}
													</select>
												</div>
												{targetVariations ? (
													<div className="digicommerce-field">
														<label htmlFor={`digi-upgrade-${index}-variation`}>{__('Price', 'digicommerce')}</label>
														<select id={`digi-upgrade-${index}-variation`} value={path.variation_id || ''} onChange={(event) => update(index, 'variation_id', event.target.value)}>
															<option value="">{__('Choose a price', 'digicommerce')}</option>
															{targetVariations.map((variation, i) => <option key={variation.id || i} value={variation.id}>{variation.name}</option>)}
														</select>
													</div>
												) : null}
												<div className="digicommerce-prop">
													<label htmlFor={`digi-upgrade-${index}-prorate`}>{__('Prorate', 'digicommerce')}</label>
													<Switch id={`digi-upgrade-${index}-prorate`} checked={!!path.prorate} onChange={(checked) => update(index, 'prorate', checked)} />
													<p className="digicommerce-help">{__('Buyers pay the new price minus what they already paid.', 'digicommerce')}</p>
												</div>
												<div className="digicommerce-prop is-parent">
													<label htmlFor={`digi-upgrade-${index}-coupon`}>{__('Discount', 'digicommerce')}</label>
													<Switch id={`digi-upgrade-${index}-coupon`} checked={!!path.include_coupon} onChange={(checked) => update(index, 'include_coupon', checked)} />
												</div>
												{path.include_coupon ? (
													<div className="digicommerce-depends">
														<div className="digicommerce-button-group" role="radiogroup" aria-label={__('Discount type', 'digicommerce')}>
															<label><input type="radio" name={`digi-upgrade-${index}-type`} value="fixed" checked={'percentage' !== path.discount_type} onChange={() => update(index, 'discount_type', 'fixed')} /><span>{__('Fixed amount', 'digicommerce')}</span></label>
															<label><input type="radio" name={`digi-upgrade-${index}-type`} value="percentage" checked={'percentage' === path.discount_type} onChange={() => update(index, 'discount_type', 'percentage')} /><span>{__('Percentage', 'digicommerce')}</span></label>
														</div>
														<div className="digicommerce-prop">
															<label htmlFor={`digi-upgrade-${index}-amount`}>{__('Amount', 'digicommerce')}</label>
															{'percentage' === path.discount_type ? (
																<div className="digicommerce-unit-field">
																	<input type="number" id={`digi-upgrade-${index}-amount`} min="0" step="1" inputMode="decimal" value={path.discount_amount || ''} onChange={(event) => update(index, 'discount_amount', event.target.value)} />
																	<span>%</span>
																</div>
															) : (
																<Money>
																	<input type="number" id={`digi-upgrade-${index}-amount`} min="0" step="0.01" inputMode="decimal" value={path.discount_amount || ''} onChange={(event) => update(index, 'discount_amount', event.target.value)} />
																</Money>
															)}
														</div>
													</div>
												) : null}
												<button type="button" className="digicommerce-add" onClick={() => setOpen(null)}>{__('Done', 'digicommerce')}</button>
											</div>
										) : (
											<>
												<button type="button" className="digicommerce-row-title" onClick={() => setOpen(index)}>{titleOf(path)}</button>
												<div className="digicommerce-row-meta">{upgradeMeta(path)}</div>
											</>
										)}
									</div>
									<button type="button" className="digicommerce-x" aria-label={__('Remove this upgrade path', 'digicommerce')} onClick={() => {
										setOpen(null);
										commit(paths.filter((_, i) => i !== index));
									}}><IconX /></button>
								</li>
							);
						})}
					</ul>
				) : (
					<p className="digicommerce-empty">{__('No upgrade path yet for this product.', 'digicommerce')}</p>
				)}
				<button type="button" className="digicommerce-add" onClick={() => {
					commit([...paths, {
						product_id: '',
						variation_id: '',
						prorate: false,
						include_coupon: false,
						discount_type: 'fixed',
						discount_amount: '',
					}]);
					setOpen(paths.length);
				}}><IconPlus />{__('Add an upgrade path', 'digicommerce')}</button>
			</div>
		);
	};

	const emptyApiData = () => ({
		homepage: '',
		author: '',
		requires: '',
		requires_php: '',
		tested: '',
		description: '',
		installation: '',
		upgrade_notice: '',
		icons: {
			default: '',
		},
		banners: {
			low: '',
			high: '',
		},
		contributors: [],
	});

	// Window of the API data: what WordPress shows about the plugin when it checks for an update.
	const ApiDataModal = ({ initialData, onClose, onSave }) => {
		const start = () => ({ ...emptyApiData(), ...(initialData && 'object' === typeof initialData && !Array.isArray(initialData) ? initialData : {}) });
		const [data, setData] = useState(start);
		const set = (field, value) => setData({ ...data, [field]: value });
		const contributors = Array.isArray(data.contributors) ? data.contributors : [];
		const setContributor = (index, field, value) => set('contributors', contributors.map((item, i) => (i === index ? { ...item, [field]: value } : item)));
		const text = (field, label, help, type = 'text') => (
			<div className="digicommerce-field">
				<label htmlFor={`digi-api-${field}`}>{label}</label>
				<input type={type} id={`digi-api-${field}`} value={data[field] || ''} onChange={(event) => set(field, event.target.value)} />
				{help ? <p className="digicommerce-help">{help}</p> : null}
			</div>
		);
		const area = (field, label, help, rows) => (
			<div className="digicommerce-field">
				<label htmlFor={`digi-api-${field}`}>{label}</label>
				<textarea id={`digi-api-${field}`} rows={rows} value={data[field] || ''} onChange={(event) => set(field, event.target.value)} />
				{help ? <p className="digicommerce-help">{help}</p> : null}
			</div>
		);
		return (
			<Modal title={__('API data', 'digicommerce')} onRequestClose={onClose} className="digicommerce-editor-modal">
				<div className="digicommerce-editor">
					<div className="digicommerce-group">
						{text('homepage', __('Homepage', 'digicommerce'), '', 'url')}
						{text('author', __('Author', 'digicommerce'), __('Your name, or a link to your site with your name inside.', 'digicommerce'))}
					</div>
					<div className="digicommerce-group">
						<div className="digicommerce-pair">
							{text('requires', __('Requires WordPress', 'digicommerce'))}
							{text('requires_php', __('Requires PHP', 'digicommerce'))}
						</div>
						{text('tested', __('Tested up to', 'digicommerce'), __('The latest WordPress version you tested the plugin with.', 'digicommerce'))}
					</div>
					<div className="digicommerce-group">
						{area('description', __('Description', 'digicommerce'), __('The full description, HTML is allowed in it.', 'digicommerce'), 4)}
						{area('installation', __('Installation', 'digicommerce'), __('How to install the plugin, HTML is allowed in it.', 'digicommerce'), 4)}
						{area('upgrade_notice', __('Upgrade notice', 'digicommerce'), __('A message for your users about this update.', 'digicommerce'), 2)}
					</div>
					<div className="digicommerce-group">
						<div className="digicommerce-field">
							<label htmlFor="digi-api-icon">{__('Icon', 'digicommerce')}</label>
							<input type="url" id="digi-api-icon" value={(data.icons && data.icons.default) || ''} onChange={(event) => set('icons', { default: event.target.value })} />
							<p className="digicommerce-help">{__('Address of a square image of 256 by 256 pixels.', 'digicommerce')}</p>
						</div>
						<div className="digicommerce-field">
							<label htmlFor="digi-api-banner-low">{__('Banner', 'digicommerce')}</label>
							<input type="url" id="digi-api-banner-low" value={(data.banners && data.banners.low) || ''} onChange={(event) => set('banners', { ...data.banners, low: event.target.value })} />
							<p className="digicommerce-help">{__('Address of an image of 772 by 250 pixels.', 'digicommerce')}</p>
						</div>
						<div className="digicommerce-field">
							<label htmlFor="digi-api-banner-high">{__('Large banner', 'digicommerce')}</label>
							<input type="url" id="digi-api-banner-high" value={(data.banners && data.banners.high) || ''} onChange={(event) => set('banners', { ...data.banners, high: event.target.value })} />
							<p className="digicommerce-help">{__('Address of an image of 1544 by 500 pixels, for sharp screens.', 'digicommerce')}</p>
						</div>
					</div>
					<div className="digicommerce-group">
						<div className="digicommerce-prop is-parent is-alone"><span className="digicommerce-label">{__('Contributors', 'digicommerce')}</span></div>
						{contributors.map((contributor, index) => (
							<div key={index} className="digicommerce-contributor">
								<input type="text" aria-label={__('WordPress.org username', 'digicommerce')} placeholder={__('WordPress.org username', 'digicommerce')} value={contributor.username || ''} onChange={(event) => setContributor(index, 'username', event.target.value)} />
								<input type="text" aria-label={__('Name', 'digicommerce')} placeholder={__('Name', 'digicommerce')} value={contributor.name || ''} onChange={(event) => setContributor(index, 'name', event.target.value)} />
								<input type="url" aria-label={__('Avatar address', 'digicommerce')} placeholder={__('Avatar address', 'digicommerce')} value={contributor.avatar || ''} onChange={(event) => setContributor(index, 'avatar', event.target.value)} />
								{/* translators: %s: contributor username */}
								<button type="button" className="digicommerce-x" aria-label={sprintf(__('Remove %s', 'digicommerce'), contributor.username || __('this contributor', 'digicommerce'))} onClick={() => set('contributors', contributors.filter((_, i) => i !== index))}><IconX /></button>
							</div>
						))}
						<button type="button" className="digicommerce-add" onClick={() => set('contributors', [...contributors, { username: '', avatar: '', name: '' }])}><IconPlus />{__('Add a contributor', 'digicommerce')}</button>
					</div>
					<div className="digicommerce-modal-actions">
						<button type="button" className="digicommerce-modal-button" onClick={onClose}>{__('Cancel', 'digicommerce')}</button>
						<button type="button" className="digicommerce-modal-button is-primary" onClick={() => onSave(JSON.stringify(data) === JSON.stringify(start()) ? null : data)}>{__('Save', 'digicommerce')}</button>
					</div>
				</div>
			</Modal>
		);
	};

	const ApiData = ({ apiData, edit }) => {
		const [isOpen, setIsOpen] = useState(false);
		const data = apiData && 'object' === typeof apiData && !Array.isArray(apiData) ? apiData : {};
		const contributors = Array.isArray(data.contributors) ? data.contributors.length : 0;
		const facts = [
			[__('Requires WordPress', 'digicommerce'), data.requires],
			[__('Requires PHP', 'digicommerce'), data.requires_php],
			[__('Tested up to', 'digicommerce'), data.tested],
			[__('Contributors', 'digicommerce'), contributors ? String(contributors) : ''],
		].filter((fact) => fact[1]);
		const hasData = Object.keys(data).length > 0;
		return (
			<div className="digicommerce-stack">
				{facts.length ? (
					<dl className="digicommerce-editor-facts">
						{facts.map((fact) => [<dt key={`${fact[0]}-name`}>{fact[0]}</dt>, <dd key={`${fact[0]}-value`}>{fact[1]}</dd>])}
					</dl>
				) : (
					<p className="digicommerce-help">{__('What WordPress shows about your plugin when it finds an update.', 'digicommerce')}</p>
				)}
				<button type="button" className="digicommerce-add" onClick={() => setIsOpen(true)}>
					{hasData ? <IconPen /> : <IconPlus />}
					{hasData ? __('Edit the API data', 'digicommerce') : __('Add the API data', 'digicommerce')}
				</button>
				{isOpen ? (
					<ApiDataModal
						initialData={apiData}
						onClose={() => setIsOpen(false)}
						onSave={(next) => {
							if (next) {
								edit({ digi_api_data: next });
							}
							setIsOpen(false);
						}}
					/>
				) : null}
			</div>
		);
	};

	// Products whose downloads come with this one.
	const Bundle = ({ bundle, edit, postId }) => {
		const products = useProducts();
		const [adding, setAdding] = useState(false);
		const others = (products || []).filter((product) => product.id !== postId);
		const chosen = bundle.filter((id) => id && '' !== id);
		const available = others.filter((product) => !chosen.includes(String(product.id)));
		const commit = (next) => edit({ digi_bundle_products: next });
		return (
			<div className="digicommerce-stack">
				{chosen.length ? (
					<ul className="digicommerce-rows">
						{bundle.map((id, index) => {
							if (!id) {
								return null;
							}
							const product = others.find((item) => item.id === parseInt(id, 10));
							/* translators: %s: product ID */
							const name = product ? decodeEntities(product.title.rendered) : sprintf(__('Product #%s', 'digicommerce'), id);
							const count = product && Array.isArray(product.meta.digi_files) ? product.meta.digi_files.length : 0;
							return (
								<li key={`${id}-${index}`} className="digicommerce-row">
									<div className="digicommerce-row-main">
										<span className="digicommerce-row-title">{name}</span>
										{/* translators: %d: number of files */}
										<div className="digicommerce-row-meta">{count ? sprintf(_n('%d file', '%d files', count, 'digicommerce'), count) : __('No file of its own', 'digicommerce')}</div>
									</div>
									{/* translators: %s: product name */}
									<button type="button" className="digicommerce-x" aria-label={sprintf(__('Remove %s from the bundle', 'digicommerce'), name)} onClick={() => commit(bundle.filter((_, i) => i !== index))}><IconX /></button>
								</li>
							);
						})}
					</ul>
				) : null}
				<p className="digicommerce-help">
					{__('Buyers get the downloads of every product you add here.', 'digicommerce')}
					{vars.license_enabled ? ' ' + __('With license keys on, one key works for every product of the bundle.', 'digicommerce') : ''}
				</p>
				{adding ? (
					<div className="digicommerce-field">
						<label htmlFor="digi-bundle-add">{__('Product to add', 'digicommerce')}</label>
						<select
							id="digi-bundle-add"
							value=""
							autoFocus
							onChange={(event) => {
								if (event.target.value) {
									commit([...bundle, event.target.value]);
								}
								setAdding(false);
							}}
							onBlur={() => setAdding(false)}
						>
							<option value="">{null === products ? __('Loading the products', 'digicommerce') : __('Choose a product', 'digicommerce')}</option>
							{available.map((product) => <option key={product.id} value={product.id.toString()}>{decodeEntities(product.title.rendered)}</option>)}
						</select>
					</div>
				) : (
					<button type="button" className="digicommerce-add" onClick={() => setAdding(true)}><IconPlus />{__('Add a product', 'digicommerce')}</button>
				)}
			</div>
		);
	};

	// The sidebar: panels with a summary while closed, or one price in its own view.
	const ProductSidebar = () => {
		const meta = useSelect((select) => select('core/editor').getEditedPostAttribute('meta')) || {};
		const postId = useSelect((select) => select('core/editor').getCurrentPostId());
		const { editPost } = useDispatch('core/editor');
		const edit = (changes) => editPost({ meta: changes });
		const [panels, setPanels] = useState({ pricing: true });
		const [priceIndex, setPriceIndex] = useState(null);
		const [pricingNote, setPricingNote] = useState(null);
		const [removingPrice, setRemovingPrice] = useState(null);
		const backTo = useRef(null);

		const priceMode = meta.digi_price_mode || 'single';
		const variations = Array.isArray(meta.digi_price_variations) ? meta.digi_price_variations : [];
		const files = Array.isArray(meta.digi_files) ? meta.digi_files : [];
		const gallery = Array.isArray(meta.digi_gallery) ? meta.digi_gallery : [];
		const features = Array.isArray(meta.digi_features) ? meta.digi_features : [];
		const paths = Array.isArray(meta.digi_upgrade_paths) ? meta.digi_upgrade_paths : [];
		const bundle = Array.isArray(meta.digi_bundle_products) ? meta.digi_bundle_products : [];
		const apiData = meta.digi_api_data && 'object' === typeof meta.digi_api_data && !Array.isArray(meta.digi_api_data) ? meta.digi_api_data : {};

		const licenseOn = !!(vars.pro_active && vars.license_enabled);
		const productLicensed = !!meta.digi_license_enabled || variations.some((variation) => variation.license_enabled);

		const { rowProps, rowClass, listRef, gripProps } = useDragList((from, to) => edit({ digi_price_variations: moveItem(variations, from, to) }));

		// Back from a price, the focus returns to its line.
		useEffect(() => {
			if (null === priceIndex && null !== backTo.current) {
				const index = backTo.current;
				backTo.current = null;
				// The panels reach the document a frame later than this effect.
				window.requestAnimationFrame(() => {
					const line = document.querySelector(`.digi-product-sidebar [data-price-index="${index}"]`);
					if (line) {
						line.focus();
					}
				});
			}
		}, [priceIndex]);

		const panel = (key) => ({
			opened: !!panels[key],
			onToggle: () => setPanels({ ...panels, [key]: !panels[key] }),
		});

		const updateVariation = (index, updated) => {
			const current = freshMeta().digi_price_variations || [];
			// One default price at a time: choosing one as default clears the others.
			const becomesDefault = !!updated.isDefault && !(current[index] && current[index].isDefault);
			const list = current.map((item, i) => {
				if (i === index) {
					return updated;
				}
				return becomesDefault && item && item.isDefault ? { ...item, isDefault: false } : item;
			});
			edit({ digi_price_variations: list });
		};

		const addVariation = () => {
			const uniqueId = Date.now().toString() + Math.random().toString(36).substr(2, 5);
			edit({
				digi_price_variations: [...variations, {
					id: uniqueId,
					name: '',
					price: 0,
					salePrice: null,
					files: [],
					subscription_enabled: false,
					subscription_period: 'month',
					subscription_free_trial: { duration: 0, period: 'days' },
					subscription_signup_fee: 0,
				}],
			});
			setPricingNote(null);
			setPriceIndex(variations.length);
		};

		const removeVariation = (index) => {
			const variation = variations[index];
			const ownFiles = Array.isArray(variation.files) ? variation.files : [];
			setRemovingPrice(null);
			backTo.current = null;
			setPriceIndex(null);
			Promise.all(ownFiles.map(deleteStoredFile)).then((results) => {
				const list = (freshMeta().digi_price_variations || []).filter((item, i) => (variation.id ? item.id !== variation.id : i !== index));
				edit({ digi_price_variations: list });
				const name = variation.name || __('The price', 'digicommerce');
				if (results.some((result) => !result.ok)) {
					/* translators: %s: price name */
					setPricingNote({ error: true, text: sprintf(__('%s was removed, but some of its files could not be deleted from the server.', 'digicommerce'), name) });
				} else if (ownFiles.length) {
					/* translators: %s: price name */
					setPricingNote({ text: sprintf(__('%s was removed and its files deleted.', 'digicommerce'), name) });
				}
			});
		};

		// Summaries of the closed panels.
		const pricingSum = (() => {
			if ('variations' === priceMode) {
				/* translators: %d: number of prices */
				return variations.length ? sprintf(_n('%d price', '%d prices', variations.length, 'digicommerce'), variations.length) : __('No price', 'digicommerce');
			}
			if (meta.digi_pwyw) {
				return __('Buyers name it', 'digicommerce');
			}
			const value = realSale(meta.digi_price, meta.digi_sale_price) || parseFloat(meta.digi_price) || 0;
			if (!value) {
				return meta.digi_free_for_email ? __('Free for an email', 'digicommerce') : __('Free', 'digicommerce');
			}
			return vars.pro_active && meta.digi_subscription_enabled ? amountPer(formatAmount(value), meta.digi_subscription_period) : formatAmount(value);
		})();
		/* translators: %d: number of files */
		const filesSum = files.length ? sprintf(_n('%d file', '%d files', files.length, 'digicommerce'), files.length) : __('No file', 'digicommerce');
		/* translators: %d: number of images */
		const gallerySum = gallery.length ? sprintf(_n('%d image', '%d images', gallery.length, 'digicommerce'), gallery.length) : __('No image', 'digicommerce');
		const writtenSum = (value) => (value && String(value).trim() ? __('Written', 'digicommerce') : __('Empty', 'digicommerce'));
		/* translators: %d: number of features */
		const featuresSum = features.length ? sprintf(_n('%d feature', '%d features', features.length, 'digicommerce'), features.length) : _x('None', 'product features', 'digicommerce');
		/* translators: %d: number of upgrade paths */
		const pathsSum = paths.length ? sprintf(_n('%d path', '%d paths', paths.length, 'digicommerce'), paths.length) : _x('None', 'upgrade paths', 'digicommerce');
		/* translators: %s: WordPress version */
		const apiSum = apiData.requires ? sprintf(__('WordPress %s', 'digicommerce'), apiData.requires) : (Object.keys(apiData).length ? __('Written', 'digicommerce') : __('Empty', 'digicommerce'));
		const bundleCount = bundle.filter(Boolean).length;
		/* translators: %d: number of products */
		const bundleSum = bundleCount ? sprintf(_n('%d product', '%d products', bundleCount, 'digicommerce'), bundleCount) : __('Not a bundle', 'digicommerce');

		const openVariation = null !== priceIndex && 'variations' === priceMode ? variations[priceIndex] : null;

		return (
			<>
				<PluginSidebarMoreMenuItem target="product-details">{__('Product details', 'digicommerce')}</PluginSidebarMoreMenuItem>
				<PluginSidebar name="product-details" title={__('Product details', 'digicommerce')} className="digi-product-sidebar digicommerce-editor">
					{openVariation ? (
						<PriceView
							variation={openVariation}
							index={priceIndex}
							postId={postId}
							onUpdate={updateVariation}
							onBack={() => {
								backTo.current = priceIndex;
								setPriceIndex(null);
							}}
							onRemove={() => {
								if ((Array.isArray(openVariation.files) ? openVariation.files : []).length) {
									setRemovingPrice(priceIndex);
								} else {
									removeVariation(priceIndex);
								}
							}}
						/>
					) : (
						<>
							<PanelBody title={<PanelTitle name={__('Pricing', 'digicommerce')} sum={pricingSum} />} {...panel('pricing')}>
								<div className="digicommerce-stack">
									<div className="digicommerce-button-group" role="radiogroup" aria-label={__('Pricing', 'digicommerce')}>
										<label>
											<input type="radio" name="digi-price-mode" value="single" checked={'variations' !== priceMode} onChange={() => edit({ digi_price_mode: 'single' })} />
											<span>{__('One price', 'digicommerce')}</span>
										</label>
										<label>
											<input type="radio" name="digi-price-mode" value="variations" checked={'variations' === priceMode} onChange={() => edit({ digi_price_mode: 'variations' })} />
											<span>{__('Several prices', 'digicommerce')}</span>
										</label>
									</div>
									{'variations' === priceMode ? (
										<>
											{variations.length ? (
												<ol className="digicommerce-prices" ref={listRef}>
													{variations.map((variation, index) => {
														const sale = realSale(variation.price, variation.salePrice);
														const priceName = variation.name || __('Unnamed price', 'digicommerce');
														return (
															<li key={index} className={'digicommerce-price' + rowClass(index)} {...rowProps(index, variations.length > 1)}>
																{variations.length > 1 ? <GripButton {...gripProps(index, variations.length, priceName)} /> : null}
																<button type="button" className="digicommerce-price-line" data-price-index={index} onClick={() => {
																	setPricingNote(null);
																	setPriceIndex(index);
																}}>
																	<span className="digicommerce-price-name">
																		<span className="digicommerce-price-label">{priceName}</span>
																		{variation.isDefault ? ' ' : null}
																		{variation.isDefault ? <span className="digicommerce-price-default">{__('Default', 'digicommerce')}</span> : null}
																	</span>
																	<span className="digicommerce-price-amount">
																		{null !== sale ? <s>{formatAmount(variation.price)}</s> : null}
																		{formatAmount(null !== sale ? sale : variation.price)}
																	</span>
																	<IconNext className="digicommerce-price-go" />
																	<span className="digicommerce-price-terms">{priceTerms(variation)}</span>
																</button>
															</li>
														);
													})}
												</ol>
											) : (
												<p className="digicommerce-empty">{__('This product has no price yet.', 'digicommerce')}</p>
											)}
											<Note note={pricingNote} />
											<button type="button" className="digicommerce-add" onClick={addVariation}><IconPlus />{__('Add a price', 'digicommerce')}</button>
											<SaleEnd meta={meta} edit={edit} onSale={variations.some((variation) => null !== realSale(variation.price, variation.salePrice))} />
										</>
									) : (
										<SinglePrice meta={meta} edit={edit} postId={postId} />
									)}
								</div>
							</PanelBody>

							<PanelBody title={<PanelTitle name={__('Files', 'digicommerce')} sum={filesSum} />} {...panel('files')}>
								<div className="digicommerce-stack">
									<FileList
										files={files}
										commit={(change) => edit({ digi_files: change(Array.isArray(freshMeta().digi_files) ? freshMeta().digi_files : []) })}
										empty={__('No file yet for this product.', 'digicommerce')}
									/>
								</div>
							</PanelBody>

							<PanelBody title={<PanelTitle name={__('Gallery', 'digicommerce')} sum={gallerySum} />} {...panel('gallery')}>
								<MediaUploadCheck>
									<MediaUpload
										onSelect={(media) => {
											const galleryImages = media.map((image) => ({
												id: image.id,
												url: (image.sizes && image.sizes.medium && image.sizes.medium.url) || image.url,
												alt: image.alt || '',
											}));
											edit({ digi_gallery: galleryImages });
										}}
										allowedTypes={['image']}
										multiple={true}
										gallery={true}
										value={gallery.map((image) => image.id)}
										render={({ open }) => (
											<div className="digicommerce-stack">
												{gallery.length ? (
													<ul className="digicommerce-gallery">
														{gallery.map((image, index) => (
															<li key={`${image.id}-${index}`}>
																<img src={image.url} alt={image.alt || ''} />
																<button
																	type="button"
																	className="digicommerce-gallery-x"
																	/* translators: %d: position of the image in the gallery */
																	aria-label={sprintf(__('Remove image %d', 'digicommerce'), index + 1)}
																	onClick={() => edit({ digi_gallery: gallery.filter((_, i) => i !== index) })}
																>
																	<IconX />
																</button>
															</li>
														))}
													</ul>
												) : (
													<p className="digicommerce-empty">{__('No image yet on the product page.', 'digicommerce')}</p>
												)}
												<button type="button" className="digicommerce-add" onClick={open}>
													<IconPlus />
													{gallery.length ? __('Add or remove images', 'digicommerce') : __('Add images', 'digicommerce')}
												</button>
											</div>
										)}
									/>
								</MediaUploadCheck>
							</PanelBody>

							<PanelBody title={<PanelTitle name={__('Description', 'digicommerce')} sum={writtenSum(meta.digi_product_description)} />} {...panel('description')}>
								<div className="digicommerce-field">
									<textarea aria-label={__('Description', 'digicommerce')} rows={4} value={meta.digi_product_description || ''} onChange={(event) => edit({ digi_product_description: event.target.value })} />
									<p className="digicommerce-help">{__('Shown on the product page and in the shop, under the title.', 'digicommerce')}</p>
								</div>
							</PanelBody>

							<PanelBody title={<PanelTitle name={__('Features', 'digicommerce')} sum={featuresSum} />} {...panel('features')}>
								<FeaturesList features={features} edit={edit} />
							</PanelBody>

							<PanelBody title={<PanelTitle name={__('Download instructions', 'digicommerce')} sum={writtenSum(meta.digi_instructions)} />} {...panel('instructions')}>
								<div className="digicommerce-field">
									<textarea aria-label={__('Download instructions', 'digicommerce')} rows={4} value={meta.digi_instructions || ''} onChange={(event) => edit({ digi_instructions: event.target.value })} />
									<p className="digicommerce-help">{__('For buyers, about how to install or use what they download.', 'digicommerce')}</p>
								</div>
							</PanelBody>

							{licenseOn && productLicensed ? (
								<PanelBody title={<PanelTitle name={__('Upgrade paths', 'digicommerce')} sum={pathsSum} />} {...panel('upgrades')}>
									<UpgradePaths paths={paths} edit={edit} />
								</PanelBody>
							) : null}

							{licenseOn ? (
								<PanelBody title={<PanelTitle name={__('API data', 'digicommerce')} sum={apiSum} />} {...panel('api')}>
									<ApiData apiData={meta.digi_api_data} edit={edit} />
								</PanelBody>
							) : null}

							<PanelBody title={<PanelTitle name={__('Bundle', 'digicommerce')} sum={bundleSum} />} {...panel('bundle')}>
								<Bundle bundle={bundle} edit={edit} postId={postId} />
							</PanelBody>
						</>
					)}
					{null !== removingPrice && variations[removingPrice] ? (
						<ConfirmModal
							/* translators: %s: price name */
							title={sprintf(__('Remove %s?', 'digicommerce'), variations[removingPrice].name || __('this price', 'digicommerce'))}
							text={vars.s3_enabled
								? __('Its files are also deleted from your Amazon S3 bucket, so no one can download them again.', 'digicommerce')
								: __('Its files are also deleted from your server, so no one can download them again.', 'digicommerce')}
							confirmLabel={__('Remove and delete', 'digicommerce')}
							onCancel={() => setRemovingPrice(null)}
							onConfirm={() => removeVariation(removingPrice)}
						/>
					) : null}
				</PluginSidebar>
			</>
		);
	};

	registerPlugin('digi-product-sidebar', {
		render: ProductSidebar,
		icon: (
			// The cart is cut out of the disc, so it shows the colour of the button behind it, pressed or not.
			<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="24" height="24" className="digi__icon">
				<mask id="digi-product-sidebar-cart">
					<rect width="512" height="512" fill="#fff" />
					<path d="M361.4858,348.7728c4.6805,0,8.9099,1.8997,11.9904,4.96,3.1729,3.177,4.952,7.4854,4.9451,11.9755,0,4.672-1.8912,8.9099-4.9451,11.9701-3.1801,3.1788-7.494,4.9621-11.9904,4.9568-4.4924.0071-8.8023-1.7768-11.9755-4.9568-3.1781-3.1723-4.9618-7.4797-4.9568-11.9701,0-4.6805,1.8965-8.9099,4.9568-11.9755,3.1739-3.1794,7.483-4.9641,11.9755-4.96h0ZM199.2159,348.7728c4.6795,0,8.9152,1.8997,11.9755,4.96,3.1815,3.1724,4.9663,7.4826,4.9589,11.9755,0,4.672-1.8933,8.9099-4.9589,11.9701-3.1722,3.1815-7.4827,4.9657-11.9755,4.9568-4.491.0081-8.7996-1.7761-11.9701-4.9568-3.1808-3.1707-4.9656-7.479-4.9589-11.9701,0-4.6805,1.8933-8.9099,4.9589-11.9755,3.1712-3.1801,7.4791-4.9652,11.9701-4.96h0ZM145.0057,129.3637l8.0203,33.6693h-43.2928c-3.9738,0-7.1952,3.2214-7.1952,7.1952s3.2214,7.1952,7.1952,7.1952h100.7712c3.9729,0,7.1936,3.2207,7.1936,7.1936s-3.2207,7.1936-7.1936,7.1936h-50.6219l2.4341,10.2304h-9.0208c-3.9738,0-7.1952,3.2214-7.1952,7.1952s3.2214,7.1952,7.1952,7.1952h64.6784c3.9738.0484,7.1559,3.3091,7.1075,7.2829-.0476,3.9055-3.202,7.0599-7.1075,7.1075h-48.8075l2.528,10.6197h-57.4848c-3.9712,0-7.1904,3.2203-7.1904,7.1936s3.2203,7.1936,7.1904,7.1936h113.7248c3.9738.0481,7.1562,3.3084,7.1082,7.2822-.0472,3.906-3.2022,7.0609-7.1082,7.1082h-49.3802l2.6699,11.2192c-6.3669.7413-12.0949,3.6533-16.4149,7.9669-5.0325,5.0379-8.1557,11.9872-8.1557,19.6373s3.1243,14.6027,8.1557,19.6352c5.0379,5.0411,11.9872,8.1621,19.6437,8.1621h2.5835c-3.7221,1.5774-7.1056,3.8568-9.9659,6.7136-5.8861,5.8685-9.1892,13.8418-9.1776,22.1536,0,8.6475,3.5051,16.4757,9.1776,22.1451,5.6693,5.6693,13.5029,9.1744,22.1451,9.1744,8.6475,0,16.4843-3.5051,22.1536-9.1744,5.6693-5.6693,9.1744-13.4976,9.1744-22.1451.0113-8.3111-3.2904-16.2839-9.1744-22.1536-2.8615-2.8568-6.2461-5.1361-9.9691-6.7136h137.8997c-3.7203,1.5773-7.1018,3.8567-9.9595,6.7136-5.6693,5.6693-9.1776,13.5029-9.1776,22.1536s3.5083,16.4757,9.1776,22.1451c5.6693,5.6693,13.4965,9.1744,22.1451,9.1744s16.4693-3.5051,22.1419-9.1744c5.6725-5.6693,9.1915-13.4976,9.1915-22.1451s-3.52-16.4843-9.1915-22.1536c-2.8512-2.8593-6.2294-5.1392-9.9477-6.7136h10.2677c3.9563,0,7.1851-3.2203,7.1851-7.1968s-3.2288-7.1968-7.1851-7.1968h-199.4944c-3.68,0-7.0304-1.5093-9.4688-3.9381-2.4288-2.4352-3.9445-5.7803-3.9445-9.4656,0-3.68,1.5157-7.0251,3.9445-9.4592,2.4373-2.4288,5.7888-3.9445,9.4688-3.9445h175.072c5.8261,0,11.2224-1.9488,15.5211-5.3291,4.2763-3.3653,7.4464-8.1472,8.8427-13.8368l25.3365-103.9563c.2353-.739.353-1.5104.3488-2.2859,0-3.9733-3.2-7.1968-7.1851-7.1968h-234.5749l-10.0736-42.2912c-.6792-3.3563-3.6295-5.7691-7.0539-5.7685h-30.1205c-3.9735-.0012-7.1956,3.219-7.1968,7.1925v.0043c0,3.9729,3.2207,7.1936,7.1936,7.1936h24.4427v-.0011Z" fill="#000" />
				</mask>
				<circle cx="256" cy="256" r="256" fill="currentColor" mask="url(#digi-product-sidebar-cart)" />
			</svg>
		),
	});
})();
