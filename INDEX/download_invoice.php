<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
require_customer();

$booking_id = (int)($_GET['id'] ?? 0);
$user_id = current_customer_id();

$stmt = mysqli_prepare($conn, "
    SELECT b.*, u.name AS user_name, u.email AS user_email,
           e.title AS event_title, e.event_date, e.venue, e.city,
           p.razorpay_order_id, p.razorpay_payment_id, p.payment_method, p.currency
    FROM bookings b
    INNER JOIN users u ON u.id = b.user_id
    INNER JOIN events e ON e.id = b.event_id
    LEFT JOIN payments p ON p.booking_id = b.id
    WHERE b.id = ? AND b.user_id = ? AND b.booking_status = 'confirmed' AND b.payment_status = 'paid'
    ORDER BY p.id DESC
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $booking_id, $user_id);
mysqli_stmt_execute($stmt);
$booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$booking) {
    set_flash('danger', 'Paid invoice not found.');
    redirect_to('my_bookings.php');
}

$tstmt = mysqli_prepare($conn, "SELECT ticket_name, quantity, unit_price, subtotal FROM booking_tickets WHERE booking_id = ?");
mysqli_stmt_bind_param($tstmt, "i", $booking_id);
mysqli_stmt_execute($tstmt);
$tres = mysqli_stmt_get_result($tstmt);
$rows = '';
while ($t = mysqli_fetch_assoc($tres)) {
    $rows .= '<tr>'
        . '<td style="padding:10px;border-bottom:1px solid #E5E7EB;">' . e($t['ticket_name']) . '</td>'
        . '<td style="padding:10px;border-bottom:1px solid #E5E7EB;text-align:center;">' . (int)$t['quantity'] . '</td>'
        . '<td style="padding:10px;border-bottom:1px solid #E5E7EB;text-align:right;">INR ' . number_format((float)$t['unit_price'], 2) . '</td>'
        . '<td style="padding:10px;border-bottom:1px solid #E5E7EB;text-align:right;">INR ' . number_format((float)$t['subtotal'], 2) . '</td>'
        . '</tr>';
}
mysqli_stmt_close($tstmt);

$invoice_no = 'INV-' . $booking['booking_code'];

$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
body { font-family: DejaVu Sans, sans-serif; color:#18181B; font-size:12px; margin:28px; }
.head { border-bottom:2px solid #8B5CF6; padding-bottom:16px; margin-bottom:20px; }
.brand { font-size:24px; font-weight:bold; letter-spacing:2px; color:#5B21B6; }
table { width:100%; border-collapse:collapse; }
th { background:#F5F3FF; color:#4C1D95; padding:10px; text-align:left; border-bottom:1px solid #DDD6FE; font-size:11px; }
.meta-label { color:#71717A; font-size:10px; text-transform:uppercase; }
</style></head><body>
<div class="head">
    <table><tr>
        <td><div class="brand">EVENTORA</div><div style="color:#71717A;font-size:11px;">Book Experiences, Create Memories.</div></td>
        <td style="text-align:right;">
            <div style="font-size:18px;font-weight:bold;color:#18181B;">INVOICE</div>
            <div style="color:#5B21B6;font-weight:bold;">' . e($invoice_no) . '</div>
            <div style="color:#71717A;font-size:11px;">Date: ' . e(date('d M Y', strtotime($booking['created_at']))) . '</div>
        </td>
    </tr></table>
</div>
<table style="margin-bottom:22px;"><tr>
    <td style="width:50%;vertical-align:top;">
        <div class="meta-label">Billed To</div>
        <div style="font-weight:bold;font-size:13px;margin-top:3px;">' . e($booking['user_name']) . '</div>
        <div>' . e($booking['user_email']) . '</div>
    </td>
    <td style="width:50%;vertical-align:top;text-align:right;">
        <div class="meta-label">Payment Reference</div>
        <div style="margin-top:3px;">Booking: <strong>' . e($booking['booking_code']) . '</strong></div>
        <div>Order ID: ' . e($booking['razorpay_order_id'] ?: '—') . '</div>
        <div>Payment ID: ' . e($booking['razorpay_payment_id'] ?: '—') . '</div>
        <div>Status: <strong style="color:#059669;">PAID</strong></div>
    </td>
</tr></table>
<div style="background:#F9FAFB;border:1px solid #E5E7EB;border-radius:8px;padding:12px 14px;margin-bottom:18px;">
    <div class="meta-label">Event</div>
    <div style="font-weight:bold;font-size:14px;">' . e($booking['event_title']) . '</div>
    <div style="color:#52525B;">' . e(format_event_date($booking['event_date'])) . ' | ' . e($booking['venue']) . ', ' . e($booking['city']) . '</div>
</div>
<table>
    <tr><th>Description</th><th style="text-align:center;">Qty</th><th style="text-align:right;">Unit Price</th><th style="text-align:right;">Amount</th></tr>
    ' . $rows . '
    <tr><td colspan="3" style="padding:12px 10px;text-align:right;font-weight:bold;">Subtotal</td><td style="padding:12px 10px;text-align:right;">INR ' . number_format((float)$booking['subtotal'], 2) . '</td></tr>
    <tr><td colspan="3" style="padding:10px;text-align:right;font-weight:bold;font-size:14px;background:#F5F3FF;color:#4C1D95;">Total Paid</td><td style="padding:10px;text-align:right;font-weight:bold;font-size:14px;background:#F5F3FF;color:#4C1D95;">INR ' . number_format((float)$booking['total_amount'], 2) . '</td></tr>
</table>
<div style="margin-top:34px;padding-top:12px;border-top:1px solid #E5E7EB;color:#71717A;font-size:10px;text-align:center;">
    This is a computer-generated invoice from EVENTORA (support@eventora.in). No signature required.
</div>
</body></html>';

if (!class_exists('Dompdf\Dompdf')) {
    header('Content-Type: text/html; charset=UTF-8');
    echo $html;
    exit;
}

$dompdf = new Dompdf\Dompdf();
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$dompdf->stream('EVENTORA-Invoice-' . $booking['booking_code'] . '.pdf', ['Attachment' => true]);
exit;
?>
