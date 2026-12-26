<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/../email/send_booking_email.php');

require_customer();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('my_bookings.php');
}

if (!csrf_check()) {
    set_flash('danger', 'Security token mismatch. Please try again.');
    redirect_to('my_bookings.php');
}

$user_id = current_customer_id();
$booking_id = (int)($_POST['booking_id'] ?? 0);
$reason = trim((string)($_POST['reason'] ?? ''));

if ($booking_id <= 0 || strlen($reason) < 5) {
    set_flash('warning', 'Please provide a brief reason (at least 5 characters) for your cancellation request.');
    redirect_to('booking_details.php?id=' . $booking_id);
}

$stmt = mysqli_prepare($conn, "
    SELECT b.id, b.total_amount, b.booking_status, b.payment_status, p.id AS payment_id
    FROM bookings b
    INNER JOIN payments p ON p.booking_id = b.id AND p.payment_status = 'paid'
    WHERE b.id = ? AND b.user_id = ?
    ORDER BY p.id DESC
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $booking_id, $user_id);
mysqli_stmt_execute($stmt);
$booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$booking || $booking['booking_status'] !== 'confirmed') {
    set_flash('danger', 'Only confirmed and paid bookings are eligible for a cancellation request.');
    redirect_to('booking_details.php?id=' . $booking_id);
}

$chk = mysqli_prepare($conn, "SELECT id FROM refunds WHERE booking_id = ? AND user_id = ? LIMIT 1");
mysqli_stmt_bind_param($chk, "ii", $booking_id, $user_id);
mysqli_stmt_execute($chk);
$existing = mysqli_fetch_assoc(mysqli_stmt_get_result($chk));
mysqli_stmt_close($chk);

if ($existing) {
    set_flash('info', 'A refund request has already been submitted for this booking.');
    redirect_to('booking_details.php?id=' . $booking_id);
}

$payment_id = (int)$booking['payment_id'];
$refund_amount = (float)$booking['total_amount'];

$ins = mysqli_prepare($conn, "
    INSERT INTO refunds (payment_id, booking_id, user_id, refund_amount, reason, refund_status)
    VALUES (?, ?, ?, ?, ?, 'requested')
");
mysqli_stmt_bind_param($ins, "iiids", $payment_id, $booking_id, $user_id, $refund_amount, $reason);
$ok = mysqli_stmt_execute($ins);
mysqli_stmt_close($ins);

if ($ok) {
    send_cancellation_email($conn, $booking_id, $reason);
    set_flash('success', 'Your cancellation/refund request has been submitted for admin review.');
} else {
    set_flash('danger', 'Could not submit your refund request. Please try again.');
}

redirect_to('booking_details.php?id=' . $booking_id);
?>
