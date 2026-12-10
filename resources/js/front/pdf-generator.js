/**
 * Invoice PDF: the parts of the page marked for the invoice, drawn on a white sheet out of sight, then saved as an A4
 * PDF of one page or more. Pages without marked parts give their receipt block, as before.
 */
document.addEventListener('DOMContentLoaded', function () {
	const buttons = document.querySelectorAll('.download-pdf');
	if (!buttons.length) return;

	const i18n = (window.digicommercePDF && window.digicommercePDF.i18n) || {};

	// The sheet of the invoice, placed out of sight at the width of an A4 page.
	const buildSheet = () => {
		let parts = Array.from(document.querySelectorAll('[data-dc-invoice]'))
			.sort((a, b) => (parseInt(a.dataset.dcInvoice, 10) || 0) - (parseInt(b.dataset.dcInvoice, 10) || 0));
		const sheet = document.createElement('div');
		sheet.className = 'dc dc-invoice-sheet';

		if (!parts.length) {
			const receipt = document.getElementById('digicommerce-receipt');
			if (!receipt) return null;
			parts = [receipt];
			sheet.className = 'dc-invoice-sheet';
		}

		parts.forEach((part) => {
			const clone = part.cloneNode(true);
			clone.removeAttribute('id');
			clone.style.gridArea = 'auto';
			clone.querySelectorAll('.no-invoice, .no-print, .download-pdf').forEach((el) => el.remove());
			clone.querySelectorAll('[data-dc-invoice-show]').forEach((el) => { el.hidden = false; });
			sheet.appendChild(clone);
		});

		if (i18n.allRightsReserved) {
			const footer = document.createElement('div');
			footer.className = 'dc-invoice-foot';
			footer.innerHTML = i18n.allRightsReserved;
			sheet.appendChild(footer);
		}

		const holder = document.createElement('div');
		holder.setAttribute('aria-hidden', 'true');
		holder.style.cssText = 'position:fixed;top:0;left:-10000px;width:794px;';
		holder.appendChild(sheet);
		document.body.appendChild(holder);
		return holder;
	};

	// The number of the invoice for the file name.
	const fileName = (button) => {
		let number = button.dataset.file || '';
		if (!number) {
			const title = document.querySelector('.pdf-id');
			number = title ? title.textContent.trim().split(/[\s:]+/).pop().replace('#', '') : '';
		}
		return `${i18n.invoice || 'invoice'}${number ? '-' + number : ''}.pdf`;
	};

	const generatePDF = async (button) => {
		const holder = buildSheet();
		if (!holder) throw new Error(i18n.errorMessage || 'PDF');

		try {
			if (document.fonts && document.fonts.ready) await document.fonts.ready;
			const sheet = holder.firstElementChild;
			const canvas = await html2canvas(sheet, {
				scale: 2,
				useCORS: true,
				backgroundColor: '#ffffff',
				logging: false,
				windowWidth: 794
			});

			const pdf = new jspdf.jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
			const pageWidth = pdf.internal.pageSize.getWidth();
			const pageHeight = pdf.internal.pageSize.getHeight();
			const margin = 10;
			const width = pageWidth - margin * 2;
			const height = canvas.height * width / canvas.width;
			const room = pageHeight - margin * 2;
			// JPEG keeps the file small; the sheet is white, so nothing is lost to the missing transparency.
			const image = canvas.toDataURL('image/jpeg', 0.92);

			// A long invoice runs on as many pages as it needs, at the same size.
			let shown = 0;
			while (shown < height) {
				if (shown > 0) pdf.addPage();
				pdf.addImage(image, 'JPEG', margin, margin - shown, width, height);
				// Covers what overflows above and below the page margins.
				pdf.setFillColor(255, 255, 255);
				pdf.rect(0, 0, pageWidth, margin, 'F');
				pdf.rect(0, pageHeight - margin, pageWidth, margin, 'F');
				shown += room;
			}

			pdf.save(fileName(button));
		} finally {
			holder.remove();
		}
	};

	buttons.forEach((button) => {
		button.addEventListener('click', async (e) => {
			e.preventDefault();
			if (button.disabled) return;
			const text = button.querySelector('.text') || button;
			const original = text.innerHTML;
			text.textContent = i18n.generating || original;
			button.disabled = true;

			try {
				await generatePDF(button);
			} catch (error) {
				window.alert(i18n.errorMessage || error.message);
			} finally {
				text.innerHTML = original;
				button.disabled = false;
			}
		});
	});
});
