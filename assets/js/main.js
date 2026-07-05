document.addEventListener('DOMContentLoaded', function () {
    const deleteForms = document.querySelectorAll('.delete-confirm');
    deleteForms.forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!confirm('Are you sure you want to delete this item? This action cannot be undone.')) {
                e.preventDefault();
            }
        });
    });

    const cancelForms = document.querySelectorAll('.cancel-confirm');
    cancelForms.forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!confirm('Are you sure you want to cancel this booking?')) {
                e.preventDefault();
            }
        });
    });

    const searchInput = document.getElementById('eventSearch');
    if (searchInput) {
        searchInput.addEventListener('keyup', function () {
            const filter = searchInput.value.toLowerCase();
            const cards = document.querySelectorAll('.event-card');
            let visibleCount = 0;
            cards.forEach(function (card) {
                const title = card.getAttribute('data-title') || '';
                const venue = card.getAttribute('data-venue') || '';
                if (title.includes(filter) || venue.includes(filter)) {
                    card.closest('.col') ? card.closest('.col').style.display = '' : card.style.display = '';
                    visibleCount++;
                } else {
                    card.closest('.col') ? card.closest('.col').style.display = 'none' : card.style.display = 'none';
                }
            });

            const noResults = document.getElementById('noResults');
            if (noResults) {
                noResults.style.display = visibleCount === 0 ? 'block' : 'none';
            }
        });
    }

    const quantityInput = document.getElementById('quantity');
    if (quantityInput) {
        const maxSlots = parseInt(quantityInput.getAttribute('max'));
        const feedback = document.getElementById('quantityFeedback');
        quantityInput.addEventListener('input', function () {
            const val = parseInt(quantityInput.value);
            if (isNaN(val) || val < 1) {
                quantityInput.value = 1;
            }
            if (val > maxSlots) {
                quantityInput.value = maxSlots;
                if (feedback) {
                    feedback.textContent = 'Maximum available slots: ' + maxSlots;
                    feedback.style.display = 'block';
                }
            } else {
                if (feedback) {
                    feedback.style.display = 'none';
                }
            }
        });
    }

    const priceEl = document.getElementById('eventPrice');
    const totalPriceEl = document.getElementById('totalPrice');
    if (quantityInput && priceEl && totalPriceEl) {
        function updateTotal() {
            const qty = parseInt(quantityInput.value) || 0;
            const price = parseFloat(priceEl.getAttribute('data-price')) || 0;
            totalPriceEl.textContent = 'RM ' + (qty * price).toFixed(2);
        }
        quantityInput.addEventListener('input', updateTotal);
        updateTotal();
    }
});