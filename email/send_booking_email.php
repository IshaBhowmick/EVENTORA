<?php
include_once(__DIR__ . '/email_config.php');

function send_booking_confirmation_email($conn, $booking_id)
{
    $stmt = mysqli_prepare($conn, "
        SELECT b.*, u.name AS user_name, u.email AS user_email,
               e.title AS event_title, e.event_date, e.start_time, e.venue, e.city
        FROM bookings b
        INNER JOIN users u ON u.id = b.user_id
        INNER JOIN events e ON e.id = b.event_id
        WHERE b.id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "i", $booking_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $booking = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$booking) {
        return ['ok' => false, 'error' => 'Booking not found.'];
    }

    $tstmt = mysqli_prepare($conn, "SELECT ticket_name, quantity, unit_price, subtotal FROM booking_tickets WHERE booking_id = ?");
    mysqli_stmt_bind_param($tstmt, "i", $booking_id);
    mysqli_stmt_execute($tstmt);
    $tres = mysqli_stmt_get_result($tstmt);
    $ticket_rows = '';
    while ($t = mysqli_fetch_assoc($tres)) {
        $ticket_rows .= '<tr>'
            . '<td style="padding:8px 0;color:#F5F3FF;border-bottom:1px solid #292538;">' . e($t['ticket_name']) . '</td>'
            . '<td style="padding:8px 0;color:#A1A1AA;text-align:center;border-bottom:1px solid #292538;">' . (int)$t['quantity'] . '</td>'
            . '<td style="padding:8px 0;color:#F5F3FF;text-align:right;border-bottom:1px solid #292538;">' . e(money($t['subtotal'])) . '</td>'
            . '</tr>';
    }
    mysqli_stmt_close($tstmt);

    $ticket_url = site_base_url() . '/INDEX/booking_details.php?id=' . (int)$booking['id'];
    $download_url = site_base_url() . '/INDEX/download_ticket.php?id=' . (int)$booking['id'];

    $qr_block = '';
    if (!empty($booking['qr_token'])) {
        $qr_data = generate_qr_data_uri(site_base_url() . '/INDEX/booking_details.php?verify=' . $booking['qr_token']);
        if ($qr_data !== '') {
            $qr_block = '<div style="text-align:center;margin:20px 0;">'
                . '<img src="' . e($qr_data) . '" alt="QR Ticket" style="width:150px;height:150px;border-radius:10px;background:#ffffff;padding:8px;">'
                . '<div style="font-size:12px;color:#A1A1AA;margin-top:8px;">Present this QR code at the event entrance.</div>'
                . '</div>';
        }
    }

    $body = '<p style="margin:0 0 14px;color:#F5F3FF;">Hi ' . e($booking['user_name']) . ',</p>'
        . '<p style="margin:0 0 18px;color:#A1A1AA;">Your payment is confirmed and your tickets for <strong style="color:#F5F3FF;">' . e($booking['event_title']) . '</strong> are ready.</p>'
        . '<div style="background:#11111B;border:1px solid #292538;border-radius:12px;padding:18px 20px;margin:18px 0;">'
        . '<div style="font-size:12px;color:#C4B5FD;text-transform:uppercase;letter-spacing:1px;">Booking Code</div>'
        . '<div style="font-size:20px;font-weight:700;color:#F5F3FF;margin:4px 0 14px;">' . e($booking['booking_code']) . '</div>'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:4px;">Event: <span style="color:#F5F3FF;">' . e($booking['event_title']) . '</span></div>'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:4px;">Date: <span style="color:#F5F3FF;">' . e(format_event_date($booking['event_date'])) . ' at ' . e(format_event_time($booking['start_time'])) . '</span></div>'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:4px;">Venue: <span style="color:#F5F3FF;">' . e($booking['venue']) . ', ' . e($booking['city']) . '</span></div>'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:14px;">Payment Status: <span style="color:#34D399;font-weight:600;">' . e(ucfirst($booking['payment_status'])) . '</span></div>'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;margin-top:8px;">'
        . '<tr><th align="left" style="padding:6px 0;color:#C4B5FD;border-bottom:1px solid #292538;">Ticket</th><th align="center" style="padding:6px 0;color:#C4B5FD;border-bottom:1px solid #292538;">Qty</th><th align="right" style="padding:6px 0;color:#C4B5FD;border-bottom:1px solid #292538;">Subtotal</th></tr>'
        . $ticket_rows
        . '<tr><td colspan="2" style="padding:12px 0 0;color:#F5F3FF;font-weight:600;">Total Paid</td><td align="right" style="padding:12px 0 0;color:#C4B5FD;font-weight:700;font-size:16px;">' . e(money($booking['total_amount'])) . '</td></tr>'
        . '</table>'
        . '</div>'
        . $qr_block
        . '<p style="font-size:13px;color:#A1A1AA;text-align:center;">You can also <a href="' . e($download_url) . '" style="color:#C4B5FD;">download your PDF ticket</a> from your account.</p>';

    $html = build_eventora_email('Booking Confirmed - ' . $booking['booking_code'], $body, 'View Digital Ticket', $ticket_url);
    return send_eventora_mail($booking['user_email'], $booking['user_name'], 'Booking Confirmed: ' . $booking['event_title'] . ' (' . $booking['booking_code'] . ')', $html);
}

function send_cancellation_email($conn, $booking_id, $reason = '')
{
    $stmt = mysqli_prepare($conn, "
        SELECT b.booking_code, b.total_amount, u.name AS user_name, u.email AS user_email, e.title AS event_title
        FROM bookings b
        INNER JOIN users u ON u.id = b.user_id
        INNER JOIN events e ON e.id = b.event_id
        WHERE b.id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "i", $booking_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $booking = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$booking) {
        return ['ok' => false, 'error' => 'Booking not found.'];
    }

    $body = '<p style="margin:0 0 14px;color:#F5F3FF;">Hi ' . e($booking['user_name']) . ',</p>'
        . '<p style="margin:0 0 14px;color:#A1A1AA;">We have received your cancellation/refund request for booking <strong style="color:#C4B5FD;">' . e($booking['booking_code']) . '</strong>.</p>'
        . '<div style="background:#11111B;border:1px solid #292538;border-radius:12px;padding:16px 20px;margin:18px 0;">'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:4px;">Event: <span style="color:#F5F3FF;">' . e($booking['event_title']) . '</span></div>'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:4px;">Amount: <span style="color:#F5F3FF;">' . e(money($booking['total_amount'])) . '</span></div>'
        . ($reason !== '' ? '<div style="font-size:13px;color:#A1A1AA;">Reason: <span style="color:#F5F3FF;">' . e($reason) . '</span></div>' : '')
        . '</div>'
        . '<p style="font-size:13px;color:#A1A1AA;">Our team will review your request according to the event cancellation policy and notify you once updated.</p>';

    $html = build_eventora_email('Cancellation Request Received', $body, 'View My Bookings', site_base_url() . '/INDEX/my_bookings.php');
    return send_eventora_mail($booking['user_email'], $booking['user_name'], 'Cancellation Request: ' . $booking['booking_code'], $html);
}

function send_password_reset_email($to_email, $to_name, $reset_link)
{
    $body = '<p style="margin:0 0 14px;color:#F5F3FF;">Hi ' . e($to_name) . ',</p>'
        . '<p style="margin:0 0 14px;color:#A1A1AA;">We received a request to reset your EVENTORA password. Click the button below to choose a new password.</p>'
        . '<p style="margin:0 0 14px;color:#A1A1AA;font-size:13px;">This link will expire in 1 hour. If you did not request a reset, please ignore this message.</p>';

    $html = build_eventora_email('Reset Your Password', $body, 'Reset Password', $reset_link);
    return send_eventora_mail($to_email, $to_name, 'EVENTORA Password Reset Request', $html);
}

function send_contact_admin_email($name, $email, $subject, $message)
{
    global $mail_config;
    $admin_email = $mail_config['admin_email'] ?? $mail_config['from_email'];

    $body = '<p style="margin:0 0 14px;color:#A1A1AA;">A new contact message was submitted on EVENTORA.</p>'
        . '<div style="background:#11111B;border:1px solid #292538;border-radius:12px;padding:16px 20px;margin:18px 0;">'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:6px;">From: <span style="color:#F5F3FF;">' . e($name) . ' (' . e($email) . ')</span></div>'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:10px;">Subject: <span style="color:#C4B5FD;">' . e($subject) . '</span></div>'
        . '<div style="font-size:13px;color:#F5F3FF;white-space:pre-line;">' . e($message) . '</div>'
        . '</div>';

    $html = build_eventora_email('New Contact Message', $body, 'Open Admin Messages', site_base_url() . '/eventora_db/admin_messages.php');
    return send_eventora_mail($admin_email, 'EVENTORA Admin', 'Contact Inquiry: ' . $subject, $html);
}

?>
