/**
 * DigiCommerce Download Handler
 */
class DigiCommerceDownload {
    constructor() {
        this.init();
    }

    init() {
        document.addEventListener('DOMContentLoaded', () => {
            this.attachDownloadHandlers();
        });
    }

    attachDownloadHandlers() {
        const downloadButtons = document.querySelectorAll('.download-item');
        downloadButtons.forEach(button => {
            button.addEventListener('click', (e) => this.handleDownload(e));
        });
    }

    async handleDownload(event) {
        const button = event.currentTarget;
        let fileId = button.dataset.file;
        const orderId = button.dataset.order;
        const token = button.dataset.token;

		// Check if we have a select box next to the button
        const select = button.parentElement.querySelector('select');
        if (select) {
            fileId = select.value; // Get file ID from select if it exists
        }
        
        // Make sure we have a file ID
        if (!fileId) {
            this.handleDownloadError(button, digicommerceVars.i18n.download_failed);
            return;
        }

        this.showStatus(button, '');
        this.updateButtonState(button, 'loading');

        try {
            // Get download URL
            const downloadUrl = await this.getDownloadUrl(fileId, orderId, token);

            this.initiateDownload(downloadUrl, button);

            // Reset button after delay, unless the shop refused the file meanwhile.
            setTimeout(() => {
                if (!button.classList.contains('error')) this.updateButtonState(button, 'default');
            }, 2000);

        } catch (error) {
            this.handleDownloadError(button, error.message || digicommerceVars.i18n.download_failed);
        }
    }

    // The file loads in a hidden frame: a file is saved and the page stays, a page the shop answers with is a refusal, shown by the button.
    initiateDownload(url, button) {
        const iframe = document.createElement('iframe');
        iframe.hidden = true;
        iframe.setAttribute('aria-hidden', 'true');
        iframe.tabIndex = -1;
        const remove = () => iframe.remove();

        iframe.addEventListener('load', () => {
            let page = null;
            try {
                page = iframe.contentDocument;
            } catch (e) {
                page = null;
            }
            // A file stored elsewhere opens on another site, which this page cannot read: nothing to say then.
            if (!page || 'about:blank' === page.location.href) return;
            const reason = (page.querySelector('.wp-die-message') || page.body)?.textContent.replace(/\s+/g, ' ').trim() || '';
            if (!reason) return;
            this.handleDownloadError(button, reason.length > 300 ? digicommerceVars.i18n.download_failed : reason);
            remove();
        });

        iframe.src = url;
        document.body.appendChild(iframe);

        // Some browsers fire no load for a saved file, so the frame goes once the download had time to start.
        setTimeout(remove, 60000);
    }

    // The reason of a failed download, under the line of the file, read out by screen readers.
    showStatus(button, text) {
        const row = button.closest('li') || button.parentElement;
        if (!row) return;
        let status = row.querySelector('.dc-download-status');
        if (!status) {
            if (!text) return;
            status = document.createElement('p');
            status.className = 'dc-note is-error dc-download-status';
            status.setAttribute('role', 'status');
            row.appendChild(status);
            // Filled once it is in the page, so screen readers announce it.
            setTimeout(() => this.showStatus(button, text), 50);
            return;
        }
        status.textContent = text;
        status.hidden = !text;
    }

    async getDownloadUrl(fileId, orderId, token) {
        const formData = new FormData();
        formData.append('action', 'digicommerce_download_token');
        formData.append('file_id', fileId);
        formData.append('order_id', orderId);
        formData.append('nonce', digicommerceVars.download_nonce);

        if (token) {
            formData.append('order_token', token);
        }

        const response = await fetch(digicommerceVars.ajaxurl, {
            method: 'POST',
            body: formData,
            credentials: 'include'
        }).catch(() => null);

        // A lost or broken answer reads as the plain error.
        const result = response?.ok ? await response.json().catch(() => null) : null;

        if (!result?.success || !result.data?.download_url) {
            throw new Error(result?.data?.message || digicommerceVars.i18n.download_failed);
        }

        return result.data.download_url;
    }

    updateButtonState(button, state, customText = null) {
        const textSpan = button.querySelector('.text') || button;
        const originalText = button.dataset.originalText || textSpan.textContent;
        
        if (!button.dataset.originalText) {
            button.dataset.originalText = originalText;
        }

        switch (state) {
            case 'loading':
                button.classList.add('loading');
                button.classList.remove('error');
                button.setAttribute('aria-busy', 'true');
                textSpan.textContent = digicommerceVars.i18n.downloading;
                break;
            case 'error':
                button.classList.remove('loading');
                button.removeAttribute('aria-busy');
                button.classList.add('error');
                textSpan.textContent = customText || digicommerceVars.i18n.download_failed;
                break;
            default:
                button.classList.remove('loading', 'error');
                button.removeAttribute('aria-busy');
                textSpan.textContent = button.dataset.originalText;
                break;
        }
    }

    // The button keeps its short label, marked as failed, and the reason shows under the line.
    handleDownloadError(button, reason) {
        this.updateButtonState(button, 'error', button.dataset.originalText);
        this.showStatus(button, reason);

        setTimeout(() => {
            this.updateButtonState(button, 'default');
        }, 5000);
    }
}

// Initialize the download handler
window.digicommerceDownload = new DigiCommerceDownload();