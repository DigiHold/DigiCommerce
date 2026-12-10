// Thank you page: Copy puts a license key on the clipboard and says so for a moment.
document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('[data-dc-copy]').forEach((button) => {
		const label = button.textContent;
		button.addEventListener('click', async () => {
			const key = document.getElementById(button.dataset.dcCopy)?.textContent.trim() || '';
			try {
				await navigator.clipboard.writeText(key);
			} catch (error) {
				// Without the clipboard, the key gets selected for the buyer to copy.
				const range = document.createRange();
				range.selectNodeContents(document.getElementById(button.dataset.dcCopy));
				const selection = window.getSelection();
				selection.removeAllRanges();
				selection.addRange(range);
			}
			button.textContent = button.dataset.copied || label;
			setTimeout(() => { button.textContent = label; }, 1600);
		});
	});
});
