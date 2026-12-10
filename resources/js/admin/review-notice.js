/**
 * Review notice: "Maybe later" hides it for 30 days, "Already done" for good, then it leaves the screen.
 */
document.addEventListener('click', (event) => {
	const button = event.target.closest('.digicommerce-dismiss-review-notice');
	if (!button || !window.digicommerceReviewVars) {
		return;
	}

	const notice = button.closest('.digicommerce-review-notice');
	const data = new FormData();
	data.append('action', 'digicommerce_dismiss_review_notice');
	data.append('permanent', 'true' === button.dataset.permanent ? 'true' : 'false');
	data.append('nonce', window.digicommerceReviewVars.nonce);

	button.disabled = true;
	fetch(window.digicommerceReviewVars.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' })
		.then((response) => response.json())
		.then((result) => {
			if (result && result.success && notice) {
				notice.remove();
			} else {
				button.disabled = false;
			}
		})
		.catch(() => {
			button.disabled = false;
		});
});
