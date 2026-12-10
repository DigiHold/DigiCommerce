// Terms of the checkout in a dialog: opened by links with the "modal" class, closed by its buttons, the dimmed page and Escape.
document.addEventListener('DOMContentLoaded', function () {
	const modal = document.getElementById('terms-modal');
	if (!modal) return;

	const overlay = modal.querySelector('.modal-overlay');
	const dialog = modal.querySelector('.modal-container');
	let opener = null;

	const isOpen = () => !modal.hidden && !modal.classList.contains('hidden');

	// What Tab reaches inside the dialog, in the order of the page.
	const focusables = () => Array.from(dialog?.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])') || [])
		.filter(element => element.getClientRects().length);

	const showModal = (link) => {
		opener = link;
		modal.hidden = false;
		// Older DigiCommerce Pro prints its terms window hidden by a class.
		modal.classList.remove('hidden');
		document.documentElement.classList.add('dc-locked');
		dialog?.focus();
	};

	const hideModal = () => {
		modal.hidden = true;
		modal.classList.add('hidden');
		document.documentElement.classList.remove('dc-locked');
		opener?.focus();
	};

	document.querySelectorAll('a.modal').forEach(link => {
		link.addEventListener('click', function (e) {
			e.preventDefault();
			showModal(link);
		});
	});

	modal.querySelectorAll('.close-modal').forEach(button => {
		button.addEventListener('click', hideModal);
	});

	overlay?.addEventListener('click', hideModal);

	document.addEventListener('keydown', function (e) {
		if (!isOpen()) return;
		if (e.key === 'Escape') {
			hideModal();
			return;
		}
		// Tab and Shift+Tab go round inside the dialog, never to the page behind it.
		if (e.key !== 'Tab' || !dialog) return;
		const items = focusables();
		if (!items.length) {
			e.preventDefault();
			dialog.focus();
			return;
		}
		const first = items[0];
		const last = items[items.length - 1];
		const inside = dialog.contains(document.activeElement);
		if (e.shiftKey && (!inside || document.activeElement === first || document.activeElement === dialog)) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && (!inside || document.activeElement === last)) {
			e.preventDefault();
			first.focus();
		}
	});

	// Focus that reaches the page behind the open dialog, by a click or a screen reader, comes back to the dialog.
	document.addEventListener('focusin', function (e) {
		if (isOpen() && dialog && !modal.contains(e.target)) {
			dialog.focus();
		}
	});
});
