<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/config.php');
include_once(__DIR__ . '/../email/send_booking_email.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!is_value_configured(RAZORPAY_WEBHOOK_SECRET)) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'message' => 'Webhook secret is not configured.']);
    exit;
}

$raw_body = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';

if ($raw_body === '' || $signature === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Missing webhook payload or signature.']);
    exit;
}

$expected_sig = hash_hmac('sha256', $raw_body, RAZORPAY_WEBHOOK_SECRET);
if (!hash_equals($expected_sig, $signature)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Invalid webhook signature.']);
    exit;
}

$payload = json_decode($raw_body, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Invalid JSON payload.']);
    exit;
}

$event_type = (string)($payload['event'] ?? '');
$payment_entity = $payload['payload']['payment']['entity'] ?? [];
$razorpay_order_id = (string)($payment_entity['order_id'] ?? '');
$razorpay_payment_id = (string)($payment_entity['id'] ?? '');
$payment_method = (string)($payment_entity['method'] ?? '');
$amount_paise = (int)($payment_entity['amount'] ?? 0);
$currency = strtoupper((string)($payment_entity['currency'] ?? ''));

if ($razorpay_order_id === '') {
    echo json_encode(['ok' => true, 'message' => 'Ignored event without order ID.']);
    exit;
}

if ($event_type === 'payment.captured') {
    $confirm_email_booking_id = 0;

    mysqli_begin_transaction($conn);
    try {
        $p_stmt = mysqli_prepare($conn, "SELECT id, booking_id, amount, currency, payment_status FROM payments WHERE razorpay_order_id = ? FOR UPDATE");
        mysqli_stmt_bind_param($p_stmt, "s", $razorpay_order_id);
        mysqli_stmt_execute($p_stmt);
        $payment_row = mysqli_fetch_assoc(mysqli_stmt_get_result($p_stmt));
        mysqli_stmt_close($p_stmt);

        if (!$payment_row) {
            mysqli_commit($conn);
            echo json_encode(['ok' => true, 'message' => 'No matching payment record.']);
            exit;
        }

        if ($payment_row['payment_status'] === 'paid') {
            mysqli_commit($conn);
            echo json_encode(['ok' => true, 'message' => 'Already processed (idempotent).']);
            exit;
        }

        $booking_id = (int)$payment_row['booking_id'];
        $b_stmt = mysqli_prepare($conn, "SELECT id, total_amount, booking_status, qr_token FROM bookings WHERE id = ? FOR UPDATE");
        mysqli_stmt_bind_param($b_stmt, "i", $booking_id);
        mysqli_stmt_execute($b_stmt);
        $booking = mysqli_fetch_assoc(mysqli_stmt_get_result($b_stmt));
        mysqli_stmt_close($b_stmt);

        if (!$booking || $booking['booking_status'] === 'confirmed') {
            mysqli_commit($conn);
            echo json_encode(['ok' => true, 'message' => 'Booking already confirmed.']);
            exit;
        }

        $expected_paise = (int)round(((float)$booking['total_amount']) * 100);
        if ($amount_paise !== $expected_paise || $currency !== strtoupper(RAZORPAY_CURRENCY)) {
            throw new Exception('Webhook amount or currency mismatch.');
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
            $upd_t = mysqli_prepare($conn, "UPDATE event_tickets SET available_quantity = available_quantity - ? WHERE id = ? AND available_quantity >= ?");
            mysqli_stmt_bind_param($upd_t, "iii", $qty, $tid, $qty);
            mysqli_stmt_execute($upd_t);
            $affected = mysqli_stmt_affected_rows($upd_t);
            mysqli_stmt_close($upd_t);
            if ($affected !== 1) {
                throw new Exception('Insufficient ticket inventory in webhook.');
            }
        }

        $qr_token = !empty($booking['qr_token']) ? $booking['qr_token'] : generate_qr_token();
        $pid = (int)$payment_row['id'];
        $upd_p = mysqli_prepare($conn, "UPDATE payments SET razorpay_payment_id = ?, payment_method = ?, payment_status = 'paid', payment_response = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd_p, "sssi", $razorpay_payment_id, $payment_method, $raw_body, $pid);
        mysqli_stmt_execute($upd_p);
        mysqli_stmt_close($upd_p);

        $upd_b = mysqli_prepare($conn, "UPDATE bookings SET booking_status = 'confirmed', payment_status = 'paid', qr_token = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd_b, "si", $qr_token, $booking_id);
        mysqli_stmt_execute($upd_b);
        mysqli_stmt_close($upd_b);

        mysqli_commit($conn);
        $confirm_email_booking_id = $booking_id;
    } catch (Exception $ex) {
        mysqli_rollback($conn);
        error_log('EVENTORA Webhook Error: ' . $ex->getMessage());
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => $ex->getMessage()]);
        exit;
    }

    if ($confirm_email_booking_id > 0) {
        send_booking_confirmation_email($conn, $confirm_email_booking_id);
    }
} elseif ($event_type === 'payment.failed') {
    mysqli_begin_transaction($conn);
    $p_stmt = mysqli_prepare($conn, "SELECT id, booking_id, payment_status FROM payments WHERE razorpay_order_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($p_stmt, "s", $razorpay_order_id);
    mysqli_stmt_execute($p_stmt);
    $payment_row = mysqli_fetch_assoc(mysqli_stmt_get_result($p_stmt));
    mysqli_stmt_close($p_stmt);

    if ($payment_row && $payment_row['payment_status'] !== 'paid') {
        $pid = (int)$payment_row['id'];
        $bid = (int)$payment_row['booking_id'];
        $upd_p = mysqli_prepare($conn, "UPDATE payments SET razorpay_payment_id = ?, payment_status = 'failed', payment_response = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd_p, "ssi", $razorpay_payment_id, $raw_body, $pid);
        mysqli_stmt_execute($upd_p);
        mysqli_stmt_close($upd_p);

        $upd_b = mysqli_prepare($conn, "UPDATE bookings SET booking_status = 'failed', payment_status = 'failed' WHERE id = ? AND booking_status = 'pending'");
        mysqli_stmt_bind_param($upd_b, "i", $bid);
        mysqli_stmt_execute($upd_b);
        mysqli_stmt_close($upd_b);
    }
    mysqli_commit($conn);
}

echo json_encode(['ok' => true, 'event' => $event_type]);
?>
