document.addEventListener('DOMContentLoaded', function() {
    const updateBtn = document.getElementById('update-order-btn');
    if (updateBtn) {
        updateBtn.addEventListener('click', function(e) {
            const spinner = this.parentElement.querySelector('.spinner');
            spinner.classList.add('is-active');
        });
    }

    // Get all elements with digicommerce__search class
    const searchSelects = document.querySelectorAll('.digicommerce__search');
    
    // Initialize nice-select2 for each element
    searchSelects.forEach(select => {
        const choices = new Choices(select, {
            searchEnabled: true,
            searchPlaceholderValue: select.dataset.placeholder,
            searchResultLimit: -1,
        });
    });

    // Billing details read as text; the fields open on demand and are saved with the order.
    const billingEdit = document.getElementById('digicommerce-billing-edit');
    if (billingEdit) {
        billingEdit.addEventListener('click', function() {
            document.getElementById('digicommerce-billing-fields').hidden = false;
            const view = document.getElementById('digicommerce-billing-view');
            if (view) {
                view.hidden = true;
            }
            billingEdit.hidden = true;
            billingEdit.setAttribute('aria-expanded', 'true');
            const first = document.getElementById('billing_first_name');
            if (first) {
                first.focus();
            }
        });
    }
});
