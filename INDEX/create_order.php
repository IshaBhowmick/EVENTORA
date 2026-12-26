<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/../razor_pay/config.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!customer_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Please log in to continue.']);
    exit;
}

if (!csrf_check()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Security token mismatch.']);
    exit;
}

if (!razorpay_is_configured()) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'message' => 'Razorpay credentials are not configured in razor_pay/config.local.php.']);
    exit;
}

$selection = $_SESSION['pending_booking_selection'] ?? null;
if (!$selection || empty($selection['event_id']) || empty($selection['qty'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Your ticket selection expired. Please select tickets again.']);
    exit;
}

$user_id = current_customer_id();
$user = get_user_by_id($conn, $user_id);
$event_id = (int)$selection['event_id'];
$selected_qty = $selection['qty'];

mysqli_begin_transaction($conn);

try {
    $estmt = mysqli_prepare($conn, "SELECT id, title, event_date, status FROM events WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($estmt, "i", $event_id);
    mysqli_stmt_execute($estmt);
    $event = mysqli_fetch_assoc(mysqli_stmt_get_result($estmt));
    mysqli_stmt_close($estmt);

    if (!$event || $event['status'] !== 'published' || strtotime($event['event_date']) < strtotime(date('Y-m-d'))) {
        throw new Exception('This event is not open for booking.');
    }

    $items = [];
    $total_tickets = 0;
    $subtotal = 0.0;

    $tstmt = mysqli_prepare($conn, "SELECT id, ticket_name, price, available_quantity, status FROM event_tickets WHERE id = ? AND event_id = ? FOR UPDATE");
    foreach ($selected_qty as $tid => $qty) {
        $tid = (int)$tid;
        $qty = (int)$qty;
        if ($tid <= 0 || $qty <= 0 || $qty > 10) {
            throw new Exception('Invalid ticket quantity.');
        }

        mysqli_stmt_bind_param($tstmt, "ii", $tid, $event_id);
        mysqli_stmt_execute($tstmt);
        $ticket = mysqli_fetch_assoc(mysqli_stmt_get_result($tstmt));

        if (!$ticket || $ticket['status'] !== 'active') {
            throw new Exception('A selected ticket type is inactive.');
        }
        if ($qty > (int)$ticket['available_quantity']) {
            throw new Exception('Insufficient availability for ' . $ticket['ticket_name'] . '.');
        }

        $unit_price = (float)$ticket['price'];
        $line_sub = $unit_price * $qty;
        $items[] = [
            'ticket_id' => $tid,
            'ticket_name' => $ticket['ticket_name'],
            'quantity' => $qty,
            'unit_price' => $unit_price,
            'subtotal' => $line_sub
        ];
        $total_tickets += $qty;
        $subtotal += $line_sub;
    }
    mysqli_stmt_close($tstmt);

    if ($total_tickets <= 0 || $subtotal <= 0) {
        throw new Exception('Invalid booking total.');
    }

    $total_amount = round($subtotal, 2);
    $booking_code = generate_booking_code();

    $b_ins = mysqli_prepare($conn, "
        INSERT INTO bookings (booking_code, user_id, event_id, total_tickets, subtotal, total_amount, booking_status, payment_status)
        VALUES (?, ?, ?, ?, ?, ?, 'pending', 'pending')
    ");
    mysqli_stmt_bind_param($b_ins, "siiidd", $booking_code, $user_id, $event_id, $total_tickets, $subtotal, $total_amount);
    mysqli_stmt_execute($b_ins);
    $booking_id = mysqli_insert_id($conn);
    mysqli_stmt_close($b_ins);

    $bt_ins = mysqli_prepare($conn, "
        INSERT INTO booking_tickets (booking_id, ticket_id, ticket_name, quantity, unit_price, subtotal)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    foreach ($items as $item) {
        mysqli_stmt_bind_param($bt_ins, "iisidd", $booking_id, $item['ticket_id'], $item['ticket_name'], $item['quantity'], $item['unit_price'], $item['subtotal']);
        mysqli_stmt_execute($bt_ins);
    }
    mysqli_stmt_close($bt_ins);

    $api = get_razorpay_api();
    if (!$api) {
        throw new Exception('Razorpay SDK is unavailable.');
    }

    $amount_paise = (int)round($total_amount * 100);
    $rzp_order = $api->order->create([
        'receipt' => $booking_code,
        'amount' => $amount_paise,
        'currency' => RAZORPAY_CURRENCY,
        'notes' => [
            'booking_id' => (string)$booking_id,
            'booking_code' => $booking_code,
            'event_id' => (string)$event_id
        ]
    ]);

    $rzp_order_id = (string)$rzp_order['id'];
    $currency = RAZORPAY_CURRENCY;

    $p_ins = mysqli_prepare($conn, "
        INSERT INTO payments (booking_id, user_id, razorpay_order_id, amount, currency, payment_status)
        VALUES (?, ?, ?, ?, ?, 'created')
    ");
    mysqli_stmt_bind_param($p_ins, "iisds", $booking_id, $user_id, $rzp_order_id, $total_amount, $currency);
    mysqli_stmt_execute($p_ins);
    mysqli_stmt_close($p_ins);

    mysqli_commit($conn);

    echo json_encode([
        'ok' => true,
        'key_id' => RAZORPAY_KEY_ID,
        'order_id' => $rzp_order_id,
        'amount' => $amount_paise,
        'currency' => $currency,
        'booking_id' => $booking_id,
        'booking_code' => $booking_code,
        'event_title' => $event['title'],
        'name' => $user['name'] ?? '',
        'email' => $user['email'] ?? ''
    ]);
} catch (Exception $ex) {
    mysqli_rollback($conn);
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => $ex->getMessage()]);
}
?>
