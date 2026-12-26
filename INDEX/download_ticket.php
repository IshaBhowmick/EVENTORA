<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
require_customer();

$booking_id = (int)($_GET['id'] ?? 0);
$user_id = current_customer_id();

$stmt = mysqli_prepare($conn, "
    SELECT b.*, u.name AS user_name, u.email AS user_email,
           e.title AS event_title, e.event_date, e.start_time, e.end_time, e.venue, e.address, e.city, e.organizer
    FROM bookings b
    INNER JOIN users u ON u.id = b.user_id
    INNER JOIN events e ON e.id = b.event_id
    WHERE b.id = ? AND b.user_id = ? AND b.booking_status = 'confirmed' AND b.payment_status = 'paid'
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $booking_id, $user_id);
mysqli_stmt_execute($stmt);
$booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$booking) {
    set_flash('danger', 'Confirmed ticket not found.');
    redirect_to('my_bookings.php');
}

$tstmt = mysqli_prepare($conn, "SELECT ticket_name, quantity, unit_price, subtotal FROM booking_tickets WHERE booking_id = ?");
mysqli_stmt_bind_param($tstmt, "i", $booking_id);
mysqli_stmt_execute($tstmt);
$tres = mysqli_stmt_get_result($tstmt);
$ticket_rows = '';
while ($t = mysqli_fetch_assoc($tres)) {
    $ticket_rows .= '<tr>'
        . '<td style="padding:8px;border-bottom:1px solid #292538;color:#F5F3FF;">' . e($t['ticket_name']) . '</td>'
        . '<td style="padding:8px;border-bottom:1px solid #292538;color:#C4B5FD;text-align:center;">' . (int)$t['quantity'] . '</td>'
        . '<td style="padding:8px;border-bottom:1px solid #292538;color:#F5F3FF;text-align:right;">INR ' . number_format((float)$t['subtotal'], 2) . '</td>'
        . '</tr>';
}
mysqli_stmt_close($tstmt);

$verify_url = site_base_url() . '/INDEX/booking_details.php?verify=' . $booking['qr_token'];
$qr_data = generate_qr_data_uri($verify_url);

$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
body { font-family: DejaVu Sans, sans-serif; background:#09090F; color:#F5F3FF; margin:0; padding:24px; }
.card { background:#151520; border:1px solid #8B5CF6; border-radius:12px; padding:26px; }
.header { border-bottom:1px solid #292538; padding-bottom:16px; margin-bottom:18px; }
.brand { font-size:24px; font-weight:bold; letter-spacing:3px; color:#F5F3FF; }
.tag { font-size:11px; color:#C4B5FD; margin-top:2px; }
.label { font-size:10px; color:#A1A1AA; text-transform:uppercase; letter-spacing:1px; }
.val { font-size:14px; color:#F5F3FF; font-weight:bold; margin-bottom:10px; }
table { width:100%; border-collapse:collapse; margin-top:12px; }
th { text-align:left; font-size:11px; color:#C4B5FD; padding:8px; border-bottom:1px solid #292538; background:#11111B; }
</style></head><body>
<div class="card">
    <div class="header">
        <table style="margin:0;"><tr>
            <td style="border:0;"><div class="brand">EVENTORA</div><div class="tag">DIGITAL ADMISSION PASS</div></td>
            <td style="border:0;text-align:right;"><div class="label">Booking Code</div><div style="font-size:16px;font-weight:bold;color:#C4B5FD;">' . e($booking['booking_code']) . '</div></td>
        </tr></table>
    </div>
    <table style="margin:0;"><tr>
        <td style="width:65%;vertical-align:top;padding-right:16px;">
            <div class="label">Event</div>
            <div style="font-size:19px;font-weight:bold;color:#F5F3FF;margin-bottom:14px;">' . e($booking['event_title']) . '</div>
            <div class="label">Date &amp; Time</div>
            <div class="val">' . e(format_event_date($booking['event_date'])) . ' | ' . e(format_event_time($booking['start_time'])) . '</div>
            <div class="label">Venue</div>
            <div class="val">' . e($booking['venue']) . ', ' . e($booking['city']) . '</div>
            <div class="label">Attendee</div>
            <div class="val">' . e($booking['user_name']) . '</div>
            <div class="label">Total Tickets</div>
            <div class="val">' . (int)$booking['total_tickets'] . '</div>
        </td>
        <td style="width:35%;text-align:center;vertical-align:middle;">
            <div style="background:#FFFFFF;padding:10px;border-radius:10px;display:inline-block;">
                ' . ($qr_data !== '' ? '<img src="' . $qr_data . '" width="145" height="145" alt="QR">' : '') . '
            </div>
            <div style="font-size:10px;color:#A1A1AA;margin-top:8px;">Scan at entrance to verify</div>
        </td>
    </tr></table>
    <table>
        <tr><th>Ticket Type</th><th style="text-align:center;">Qty</th><th style="text-align:right;">Subtotal</th></tr>
        ' . $ticket_rows . '
        <tr><td colspan="2" style="padding:12px 8px 0;font-weight:bold;color:#F5F3FF;">Total Paid</td><td style="padding:12px 8px 0;font-weight:bold;color:#C4B5FD;text-align:right;font-size:15px;">INR ' . number_format((float)$booking['total_amount'], 2) . '</td></tr>
    </table>
    <div style="margin-top:20px;padding-top:12px;border-top:1px solid #292538;font-size:10px;color:#A1A1AA;text-align:center;">
        Keep this digital pass safe. Valid for single entry verification via QR token. Generated by EVENTORA.
    </div>
</div></body></html>';

if (!class_exists('Dompdf\Dompdf')) {
    header('Content-Type: text/html; charset=UTF-8');
    echo $html;
    exit;
}

$options = new Dompdf\Options();
$options->set('isRemoteEnabled', true);
$dompdf = new Dompdf\Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$dompdf->stream('EVENTORA-Ticket-' . $booking['booking_code'] . '.pdf', ['Attachment' => true]);
exit;
?>
