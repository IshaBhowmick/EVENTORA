<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/../razor_pay/config.php');

$event_id = 0;
$selected_qty = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        set_flash('danger', 'Security token mismatch. Please try again.');
        redirect_to('events.php');
    }
    $event_id = (int)($_POST['event_id'] ?? 0);
    $raw_qty = $_POST['qty'] ?? [];
    if (is_array($raw_qty)) {
        foreach ($raw_qty as $tid => $q) {
            $tid = (int)$tid;
            $q = (int)$q;
            if ($tid > 0 && $q > 0) {
                $selected_qty[$tid] = min($q, 10);
            }
        }
    }

    $_SESSION['pending_booking_selection'] = [
        'event_id' => $event_id,
        'qty' => $selected_qty
    ];
} elseif (!empty($_SESSION['pending_booking_selection'])) {
    $event_id = (int)($_SESSION['pending_booking_selection']['event_id'] ?? 0);
    $selected_qty = $_SESSION['pending_booking_selection']['qty'] ?? [];
}

if ($event_id <= 0 || empty($selected_qty)) {
    set_flash('warning', 'Please select at least one ticket to proceed to checkout.');
    redirect_to('events.php');
}

if (!customer_logged_in()) {
    $_SESSION['redirect_after_login'] = 'checkout.php';
    set_flash('info', 'Please log in or register to complete your ticket booking.');
    redirect_to('login.php');
}

$user = get_user_by_id($conn, current_customer_id());
if (!$user) {
    redirect_to('logout.php');
}

$stmt = mysqli_prepare($conn, "SELECT e.*, c.name AS category_name FROM events e LEFT JOIN categories c ON c.id = e.category_id WHERE e.id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $event_id);
mysqli_stmt_execute($stmt);
$event = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$event || $event['status'] !== 'published' || strtotime($event['event_date']) < strtotime(date('Y-m-d'))) {
    unset($_SESSION['pending_booking_selection']);
    set_flash('danger', 'This event is no longer available for booking.');
    redirect_to('events.php');
}

$items = [];
$total_tickets = 0;
$subtotal = 0.0;
$errors = [];

$tstmt = mysqli_prepare($conn, "SELECT id, ticket_name, price, available_quantity, status FROM event_tickets WHERE id = ? AND event_id = ? LIMIT 1");
foreach ($selected_qty as $tid => $qty) {
    mysqli_stmt_bind_param($tstmt, "ii", $tid, $event_id);
    mysqli_stmt_execute($tstmt);
    $ticket = mysqli_fetch_assoc(mysqli_stmt_get_result($tstmt));

    if (!$ticket || $ticket['status'] !== 'active') {
        $errors[] = 'One of the selected ticket types is no longer available.';
        continue;
    }
    if ($qty > (int)$ticket['available_quantity']) {
        $errors[] = 'Only ' . (int)$ticket['available_quantity'] . ' ticket(s) remaining for ' . $ticket['ticket_name'] . '.';
        continue;
    }
    $line_sub = (float)$ticket['price'] * $qty;
    $items[] = [
        'ticket_id' => (int)$ticket['id'],
        'ticket_name' => $ticket['ticket_name'],
        'unit_price' => (float)$ticket['price'],
        'quantity' => $qty,
        'subtotal' => $line_sub
    ];
    $total_tickets += $qty;
    $subtotal += $line_sub;
}
mysqli_stmt_close($tstmt);

if (!empty($errors) || empty($items)) {
    set_flash('warning', !empty($errors) ? implode(' ', $errors) : 'Please select valid tickets.');
    redirect_to('event_details.php?id=' . $event_id);
}

$total_amount = $subtotal;
$rzp_ready = razorpay_is_configured();

$page_title = 'Checkout';
include('header.php');
?>

<section class="ev-page-banner">
    <div class="container">
        <div class="ev-eyebrow"><i class="fa-solid fa-credit-card"></i> Secure Checkout</div>
        <h1 class="display-6 fw-bold mb-1">Review Your Booking</h1>
        <p class="text-muted-ev mb-0">Confirm your ticket details before completing payment via Razorpay.</p>
    </div>
</section>

<section class="ev-section">
    <div class="container">
        <?php if (!$rzp_ready): ?>
            <div class="ev-alert ev-alert-warning mb-4">
                <i class="fa-solid fa-triangle-exclamation mt-1"></i>
                <div>
                    <strong>Razorpay is not configured yet.</strong>
                    To enable live test checkout, add your Razorpay Test Key ID, Key Secret, and Webhook Secret in <code>razor_pay/config.local.php</code>. No fake payments are processed.
                </div>
            </div>
        <?php endif; ?>

        <div id="checkoutAlert" class="d-none"></div>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="ev-card-static p-4 mb-4">
                    <h2 class="h5 mb-3"><i class="fa-solid fa-calendar-days text-accent me-2"></i>Event Summary</h2>
                    <div class="d-flex flex-column flex-sm-row gap-3">
                        <img src="<?php echo e(image_url($event['banner'], 'events/default.jpg')); ?>" alt="<?php echo e($event['title']); ?>" style="width:160px;height:110px;object-fit:cover;border-radius:10px;border:1px solid var(--border);">
                        <div>
                            <h3 class="h5 mb-1"><?php echo e($event['title']); ?></h3>
                            <?php if (!empty($event['category_name'])): ?>
                                <div class="mb-2"><span class="ev-badge badge-purple"><?php echo e($event['category_name']); ?></span></div>
                            <?php endif; ?>
                            <div class="small text-muted-ev mb-1"><i class="fa-solid fa-clock text-accent me-2"></i><?php echo e(format_event_date($event['event_date'])); ?> at <?php echo e(format_event_time($event['start_time'])); ?></div>
                            <div class="small text-muted-ev"><i class="fa-solid fa-location-dot text-accent me-2"></i><?php echo e($event['venue']); ?>, <?php echo e($event['city']); ?></div>
                        </div>
                    </div>
                </div>

                <div class="ev-card-static p-4">
                    <h2 class="h5 mb-3"><i class="fa-solid fa-user text-accent me-2"></i>Attendee Information</h2>
                    <div class="row g-3 small">
                        <div class="col-sm-6">
                            <div class="text-muted-ev">Full Name</div>
                            <div class="fw-medium text-light fs-6"><?php echo e($user['name']); ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-muted-ev">Email Address</div>
                            <div class="fw-medium text-light fs-6"><?php echo e($user['email']); ?></div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top small text-muted-ev" style="border-color: var(--border) !important;">
                        <i class="fa-solid fa-envelope-circle-check text-accent me-1"></i>
                        Your QR digital ticket and confirmation email will be sent to <strong class="text-light"><?php echo e($user['email']); ?></strong>.
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="ev-card-static p-4">
                    <h2 class="h5 mb-3"><i class="fa-solid fa-receipt text-accent me-2"></i>Order Summary</h2>

                    <?php foreach ($items as $item): ?>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom" style="border-color: var(--border) !important;">
                            <div>
                                <div class="fw-medium text-light"><?php echo e($item['ticket_name']); ?></div>
                                <div class="small text-muted-ev"><?php echo (int)$item['quantity']; ?> &times; <?php echo e(money($item['unit_price'])); ?></div>
                            </div>
                            <div class="fw-semibold text-light"><?php echo e(money($item['subtotal'])); ?></div>
                        </div>
                    <?php endforeach; ?>

                    <div class="d-flex justify-content-between align-items-center pt-3 mb-2 small text-muted-ev">
                        <span>Total Tickets</span>
                        <span class="text-light"><?php echo (int)$total_tickets; ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 pb-3 mb-3 border-bottom" style="border-color: var(--border) !important;">
                        <span class="fw-semibold fs-5">Total Payable</span>
                        <span class="fw-bold fs-4 text-accent"><?php echo e(money($total_amount)); ?></span>
                    </div>

                    <button type="button" id="payWithRazorpayBtn" class="btn-ev-primary w-100 py-3" <?php echo !$rzp_ready ? 'disabled' : ''; ?>>
                        <i class="fa-solid fa-shield-halved"></i> Pay <?php echo e(money($total_amount)); ?> with Razorpay
                    </button>
                    <a href="event_details.php?id=<?php echo (int)$event['id']; ?>" class="btn-ev-outline w-100 py-2 mt-2">
                        <i class="fa-solid fa-arrow-left"></i> Change Tickets
                    </a>
                    <p class="small text-muted-ev text-center mt-3 mb-0">
                        <i class="fa-solid fa-lock text-accent me-1"></i> Secured by Razorpay Standard Checkout. Server-side verified.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<?php if ($rzp_ready): ?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const payBtn = document.getElementById('payWithRazorpayBtn');
    const alertBox = document.getElementById('checkoutAlert');
    const csrfToken = <?php echo json_encode(csrf_token()); ?>;

    function showError(msg) {
        alertBox.className = 'ev-alert ev-alert-danger mb-4';
        alertBox.innerHTML = '<i class="fa-solid fa-circle-exclamation mt-1"></i><div>' + msg + '</div>';
    }

    payBtn.addEventListener('click', function () {
        payBtn.disabled = true;
        payBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Creating Order...';
        alertBox.className = 'd-none';

        const fd = new FormData();
        fd.append('csrf_token', csrfToken);

        fetch('create_order.php', {
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(data => {
            if (!data.ok) {
                showError(data.message || 'Could not create payment order.');
                payBtn.disabled = false;
                payBtn.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Pay <?php echo e(money($total_amount)); ?> with Razorpay';
                return;
            }

            const options = {
                key: data.key_id,
                amount: data.amount,
                currency: data.currency,
                name: 'EVENTORA',
                description: data.event_title + ' (' + data.booking_code + ')',
                order_id: data.order_id,
                prefill: {
                    name: data.name,
                    email: data.email
                },
                theme: {
                    color: '#8B5CF6'
                },
                handler: function (response) {
                    const vfd = new FormData();
                    vfd.append('csrf_token', csrfToken);
                    vfd.append('booking_id', data.booking_id);
                    vfd.append('razorpay_order_id', response.razorpay_order_id);
                    vfd.append('razorpay_payment_id', response.razorpay_payment_id);
                    vfd.append('razorpay_signature', response.razorpay_signature);

                    fetch('../razor_pay/verify_payment.php', {
                        method: 'POST',
                        body: vfd
                    })
                    .then(r => r.json())
                    .then(vres => {
                        if (vres.redirect) {
                            window.location.href = vres.redirect;
                        } else if (vres.ok) {
                            window.location.href = 'payment_successful.php?booking_id=' + data.booking_id;
                        } else {
                            window.location.href = 'payment_failed.php?booking_id=' + data.booking_id;
                        }
                    })
                    .catch(() => {
                        window.location.href = 'payment_failed.php?booking_id=' + data.booking_id;
                    });
                },
                modal: {
                    ondismiss: function () {
                        payBtn.disabled = false;
                        payBtn.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Pay <?php echo e(money($total_amount)); ?> with Razorpay';
                        showError('Payment popup was closed before completion.');
                    }
                }
            };

            const rzp = new Razorpay(options);
            rzp.on('payment.failed', function () {
                window.location.href = 'payment_failed.php?booking_id=' + data.booking_id;
            });
            rzp.open();
        })
        .catch(() => {
            showError('Network error while creating payment order. Please try again.');
            payBtn.disabled = false;
            payBtn.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Pay <?php echo e(money($total_amount)); ?> with Razorpay';
        });
    });
});
</script>
<?php endif; ?>

<?php include('footer.php'); ?>
