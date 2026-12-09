// A free product given for an email: the server sends the download link by email. Works on product pages and anywhere its block shows.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.digicommerce-free-email').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            const message = form.querySelector('.digicommerce-free-email__message');
            const data = new FormData(form);
            data.append('action', 'digicommerce_free_for_email');
            data.append('product_id', form.dataset.product);
            button.disabled = true;
            try {
                const result = await (await fetch(form.dataset.ajax, { method: 'POST', body: data, credentials: 'same-origin' })).json();
                message.textContent = result.data?.message || form.dataset.error;
                if (result.success) form.querySelector('input[type="email"]').value = '';
            } catch (error) {
                message.textContent = form.dataset.error;
            }
            button.disabled = false;
        });
    });
});
