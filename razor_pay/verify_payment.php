<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/config.php');
include_once(__DIR__ . '/../email/send_booking_email.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!customer_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Please log in to verify payment.']);
    exit;
}

if (!csrf_check()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Security token mismatch. Please refresh and try again.']);
    exit;
}

if (!razorpay_is_configured()) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'message' => 'Razorpay is not configured yet.']);
    exit;
}

$user_id = current_customer_id();
$booking_id = (int)($_POST['booking_id'] ?? 0);
$razorpay_order_id = trim((string)($_POST['razorpay_order_id'] ?? ''));
$razorpay_payment_id = trim((string)($_POST['razorpay_payment_id'] ?? ''));
$razorpay_signature = trim((string)($_POST['razorpay_signature'] ?? ''));

if ($booking_id <= 0 || $razorpay_order_id === '' || $razorpay_payment_id === '' || $razorpay_signature === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Incomplete payment verification data.']);
    exit;
}

$api = get_razorpay_api();
if (!$api) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Payment gateway SDK unavailable.']);
    exit;
}

try {
    $api->utility->verifyPaymentSignature([
        'razorpay_order_id' => $razorpay_order_id,
        'razorpay_payment_id' => $razorpay_payment_id,
        'razorpay_signature' => $razorpay_signature
    ]);
} catch (Exception $ex) {
    mysqli_begin_transaction($conn);
    $fail_stmt = mysqli_prepare($conn, "UPDATE payments SET payment_status = 'failed', payment_response = ? WHERE booking_id = ? AND user_id = ? AND razorpay_order_id = ? AND payment_status = 'created'");
    $err_msg = 'Signature verification failed: ' . $ex->getMessage();
    mysqli_stmt_bind_param($fail_stmt, "siis", $err_msg, $booking_id, $user_id, $razorpay_order_id);
    mysqli_stmt_execute($fail_stmt);
    mysqli_stmt_close($fail_stmt);

    $bfail = mysqli_prepare($conn, "UPDATE bookings SET booking_status = 'failed', payment_status = 'failed' WHERE id = ? AND user_id = ? AND booking_status = 'pending'");
    mysqli_stmt_bind_param($bfail, "ii", $booking_id, $user_id);
    mysqli_stmt_execute($bfail);
    mysqli_stmt_close($bfail);
    mysqli_commit($conn);

    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Payment signature verification failed.', 'redirect' => 'payment_failed.php?booking_id=' . $booking_id]);
    exit;
}

$rzp_payment_method = '';
$rzp_response_json = '';
$verified_amount_paise = 0;
$verified_currency = '';

try {
    $rzp_payment = $api->payment->fetch($razorpay_payment_id);
    $rzp_order_check = $rzp_payment['order_id'] ?? '';
    $verified_amount_paise = (int)($rzp_payment['amount'] ?? 0);
    $verified_currency = strtoupper((string)($rzp_payment['currency'] ?? ''));
    $rzp_status = strtolower((string)($rzp_payment['status'] ?? ''));
    $rzp_payment_method = (string)($rzp_payment['method'] ?? '');
    $rzp_response_json = json_encode($rzp_payment->toArray());

    if ($rzp_order_check !== $razorpay_order_id || !in_array($rzp_status, ['captured', 'authorized'], true)) {
        throw new Exception('Payment status or order mismatch on Razorpay.');
    }
} catch (Exception $ex) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Unable to validate payment with Razorpay: ' . $ex->getMessage(), 'redirect' => 'payment_failed.php?booking_id=' . $booking_id]);
    exit;
}

mysqli_begin_transaction($conn);

try {
    $b_stmt = mysqli_prepare($conn, "SELECT id, user_id, total_amount, booking_status, payment_status, qr_token FROM bookings WHERE id = ? AND user_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($b_stmt, "ii", $booking_id, $user_id);
    mysqli_stmt_execute($b_stmt);
    $booking = mysqli_fetch_assoc(mysqli_stmt_get_result($b_stmt));
    mysqli_stmt_close($b_stmt);

    if (!$booking) {
        throw new Exception('Booking not found for this account.');
    }

    $p_stmt = mysqli_prepare($conn, "SELECT id, razorpay_order_id, amount, currency, payment_status FROM payments WHERE booking_id = ? AND user_id = ? AND razorpay_order_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($p_stmt, "iis", $booking_id, $user_id, $razorpay_order_id);
    mysqli_stmt_execute($p_stmt);
    $payment_row = mysqli_fetch_assoc(mysqli_stmt_get_result($p_stmt));
    mysqli_stmt_close($p_stmt);

    if (!$payment_row) {
        throw new Exception('Matching payment order record not found.');
    }

    if ($booking['booking_status'] === 'confirmed' && $payment_row['payment_status'] === 'paid') {
        mysqli_commit($conn);
        echo json_encode(['ok' => true, 'message' => 'Booking already confirmed.', 'redirect' => 'payment_successful.php?booking_id=' . $booking_id]);
        exit;
    }

    $expected_paise = (int)round(((float)$booking['total_amount']) * 100);
    if ($verified_amount_paise !== $expected_paise || $verified_currency !== strtoupper(RAZORPAY_CURRENCY)) {
        throw new Exception('Payment amount or currency mismatch.');
    }

    $t_stmt = mysqli_prepare($conn, "SELECT ticket_id, quantity FROM booking_tickets WHERE booking_id = ?");
    mysqli_stmt_bind_param($t_stmt, "i", $booking_id);
    mysqli_stmt_execute($t_stmt);
    $t_res = mysqli_stmt_get_result($t_stmt);
    $tickets = [];
    while ($row = mysqli_fetch_assoc($t_res)) {
        $tickets[] = $row;
    }
    mysqli_stmt_close($t_stmt);

    foreach ($tickets as $item) {
        $tid = (int)$item['ticket_id'];
        $qty = (int)$item['quantity'];

        $lock_t = mysqli_prepare($conn, "SELECT available_quantity FROM event_tickets WHERE id = ? FOR UPDATE");
        mysqli_stmt_bind_param($lock_t, "i", $tid);
        mysqli_stmt_execute($lock_t);
        $ticket_row = mysqli_fetch_assoc(mysqli_stmt_get_result($lock_t));
        mysqli_stmt_close($lock_t);

        if (!$ticket_row || (int)$ticket_row['available_quantity'] < $qty) {
            throw new Exception('Selected tickets are no longer available in the requested quantity.');
        }

        $upd_t = mysqli_prepare($conn, "UPDATE event_tickets SET available_quantity = available_quantity - ? WHERE id = ? AND available_quantity >= ?");
        mysqli_stmt_bind_param($upd_t, "iii", $qty, $tid, $qty);
        mysqli_stmt_execute($upd_t);
        $affected = mysqli_stmt_affected_rows($upd_t);
        mysqli_stmt_close($upd_t);

        if ($affected !== 1) {
            throw new Exception('Could not reserve ticket inventory.');
        }
    }

    $qr_token = !empty($booking['qr_token']) ? $booking['qr_token'] : generate_qr_token();

    $upd_p = mysqli_prepare($conn, "
        UPDATE payments
        SET razorpay_payment_id = ?, razorpay_signature = ?, payment_method = ?, payment_status = 'paid', payment_response = ?
        WHERE id = ?
    ");
    $pid = (int)$payment_row['id'];
    mysqli_stmt_bind_param($upd_p, "ssssi", $razorpay_payment_id, $razorpay_signature, $rzp_payment_method, $rzp_response_json, $pid);
    mysqli_stmt_execute($upd_p);
    mysqli_stmt_close($upd_p);

    $upd_b = mysqli_prepare($conn, "UPDATE bookings SET booking_status = 'confirmed', payment_status = 'paid', qr_token = ? WHERE id = ?");
    mysqli_stmt_bind_param($upd_b, "si", $qr_token, $booking_id);
    mysqli_stmt_execute($upd_b);
    mysqli_stmt_close($upd_b);

    mysqli_commit($conn);
} catch (Exception $ex) {
    mysqli_rollback($conn);
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => $ex->getMessage(), 'redirect' => 'payment_failed.php?booking_id=' . $booking_id]);
    exit;
}

send_booking_confirmation_email($conn, $booking_id);

echo json_encode([
    'ok' => true,
    'message' => 'Payment verified and booking confirmed.',
    'redirect' => 'payment_successful.php?booking_id=' . $booking_id
]);
?>
