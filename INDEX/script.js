document.addEventListener('DOMContentLoaded', function () {
    const ticketForm = document.getElementById('ticketBookingForm');
    if (ticketForm) {
        const qtyInputs = ticketForm.querySelectorAll('.ticket-qty-input');
        const totalDisplay = document.getElementById('bookingTotalDisplay');
        const countDisplay = document.getElementById('bookingCountDisplay');
        const summaryList = document.getElementById('bookingSummaryList');
        const bookBtn = document.getElementById('bookNowBtn');

        function formatINR(num) {
            return '₹' + Number(num).toLocaleString('en-IN', {
                minimumFractionDigits: num % 1 === 0 ? 0 : 2,
                maximumFractionDigits: 2
            });
        }

        function updateBookingSummary() {
            let total = 0;
            let count = 0;
            let html = '';

            qtyInputs.forEach(function (input) {
                const max = parseInt(input.getAttribute('max'), 10) || 0;
                let qty = parseInt(input.value, 10) || 0;
                if (qty < 0) qty = 0;
                if (qty > max) qty = max;
                input.value = qty;

                const price = parseFloat(input.getAttribute('data-price')) || 0;
                const name = input.getAttribute('data-name') || 'Ticket';
                const row = input.closest('.ev-ticket-row');

                if (qty > 0) {
                    const sub = qty * price;
                    total += sub;
                    count += qty;
                    if (row) row.classList.add('selected');
                    html += '<div class="d-flex justify-content-between align-items-center mb-2 small">'
                        + '<span class="text-muted-ev">' + qty + ' x ' + name + '</span>'
                        + '<span class="text-light fw-medium">' + formatINR(sub) + '</span>'
                        + '</div>';
                } else {
                    if (row) row.classList.remove('selected');
                }
            });

            if (totalDisplay) totalDisplay.textContent = formatINR(total);
            if (countDisplay) countDisplay.textContent = count + (count === 1 ? ' ticket' : ' tickets');
            if (summaryList) {
                summaryList.innerHTML = html || '<p class="text-muted-ev small mb-0">Select ticket quantity to see your summary.</p>';
            }
            if (bookBtn) {
                bookBtn.disabled = count === 0;
            }
        }

        ticketForm.querySelectorAll('.qty-minus').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const input = btn.parentElement.querySelector('.ticket-qty-input');
                const val = parseInt(input.value, 10) || 0;
                if (val > 0) {
                    input.value = val - 1;
                    updateBookingSummary();
                }
            });
        });

        ticketForm.querySelectorAll('.qty-plus').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const input = btn.parentElement.querySelector('.ticket-qty-input');
                const max = parseInt(input.getAttribute('max'), 10) || 0;
                const val = parseInt(input.value, 10) || 0;
                if (val < max) {
                    input.value = val + 1;
                    updateBookingSummary();
                }
            });
        });

        qtyInputs.forEach(function (input) {
            input.addEventListener('input', updateBookingSummary);
        });

        updateBookingSummary();
    }

    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (ev) {
            const msg = el.getAttribute('data-confirm') || 'Are you sure?';
            if (!window.confirm(msg)) {
                ev.preventDefault();
            }
        });
    });

    const togglePwdButtons = document.querySelectorAll('.toggle-password');
    togglePwdButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.getElementById(btn.getAttribute('data-target'));
            if (!target) return;
            const icon = btn.querySelector('i');
            if (target.type === 'password') {
                target.type = 'text';
                if (icon) {
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                }
            } else {
                target.type = 'password';
                if (icon) {
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                }
            }
        });
    });
});
