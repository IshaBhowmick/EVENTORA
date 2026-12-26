<?php
include_once(__DIR__ . '/email_config.php');

function send_refund_status_email($conn, $refund_id)
{
    $stmt = mysqli_prepare($conn, "
        SELECT r.*, b.booking_code, u.name AS user_name, u.email AS user_email, e.title AS event_title
        FROM refunds r
        INNER JOIN bookings b ON b.id = r.booking_id
        INNER JOIN users u ON u.id = r.user_id
        INNER JOIN events e ON e.id = b.event_id
        WHERE r.id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "i", $refund_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $refund = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$refund) {
        return ['ok' => false, 'error' => 'Refund record not found.'];
    }

    $status_label = ucfirst(str_replace('_', ' ', $refund['refund_status']));
    $note_block = '';
    if (!empty($refund['admin_note'])) {
        $note_block = '<div style="font-size:13px;color:#A1A1AA;margin-top:8px;">Note: <span style="color:#F5F3FF;">' . e($refund['admin_note']) . '</span></div>';
    }
    $rzp_block = '';
    if (!empty($refund['razorpay_refund_id'])) {
        $rzp_block = '<div style="font-size:13px;color:#A1A1AA;margin-top:4px;">Refund Reference: <span style="color:#C4B5FD;">' . e($refund['razorpay_refund_id']) . '</span></div>';
    }

    $body = '<p style="margin:0 0 14px;color:#F5F3FF;">Hi ' . e($refund['user_name']) . ',</p>'
        . '<p style="margin:0 0 16px;color:#A1A1AA;">Your refund request status for <strong style="color:#F5F3FF;">' . e($refund['event_title']) . '</strong> has been updated.</p>'
        . '<div style="background:#11111B;border:1px solid #292538;border-radius:12px;padding:18px 20px;margin:18px 0;">'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:4px;">Booking Code: <span style="color:#F5F3FF;">' . e($refund['booking_code']) . '</span></div>'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:4px;">Refund Amount: <span style="color:#F5F3FF;">' . e(money($refund['refund_amount'])) . '</span></div>'
        . '<div style="font-size:13px;color:#A1A1AA;margin-bottom:4px;">Status: <span style="color:#C4B5FD;font-weight:600;">' . e($status_label) . '</span></div>'
        . $rzp_block
        . $note_block
        . '</div>';

    $html = build_eventora_email('Refund Status: ' . $status_label, $body, 'View My Bookings', site_base_url() . '/INDEX/my_bookings.php');
    return send_eventora_mail($refund['user_email'], $refund['user_name'], 'Refund ' . $status_label . ' - ' . $refund['booking_code'], $html);
}

?>
