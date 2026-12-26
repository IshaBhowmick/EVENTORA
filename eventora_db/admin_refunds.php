<?php
include_once(__DIR__ . '/functions.php');
include_once(__DIR__ . '/../razor_pay/config.php');
include_once(__DIR__ . '/../email/send_refund_email.php');
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['refund_id'])) {
    if (!csrf_check()) {
        set_flash('danger', 'Security token mismatch.');
        redirect_to('admin_refunds.php');
    }

    $refund_id = (int)$_POST['refund_id'];
    $action = $_POST['action'];
    $admin_note = trim((string)($_POST['admin_note'] ?? ''));

    $stmt = mysqli_prepare($conn, "
        SELECT r.*, p.razorpay_payment_id, p.amount AS payment_amount
        FROM refunds r
        INNER JOIN payments p ON p.id = r.payment_id
        WHERE r.id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "i", $refund_id);
    mysqli_stmt_execute($stmt);
    $refund = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$refund) {
        set_flash('warning', 'Refund request not found.');
        redirect_to('admin_refunds.php');
    }

    if ($action === 'reject') {
        $upd = mysqli_prepare($conn, "UPDATE refunds SET refund_status = 'rejected', admin_note = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, "si", $admin_note, $refund_id);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);

        send_refund_status_email($conn, $refund_id);
        set_flash('info', 'Refund request rejected and customer notified (if SMTP configured).');
        redirect_to('admin_refunds.php');
    } elseif ($action === 'approve_refund') {
        if (!razorpay_is_configured()) {
            set_flash('warning', 'Razorpay API keys are not configured. Add them in razor_pay/config.local.php to process live/test refunds.');
            redirect_to('admin_refunds.php');
        }
        if (empty($refund['razorpay_payment_id'])) {
            set_flash('danger', 'No Razorpay payment ID linked to this refund request.');
            redirect_to('admin_refunds.php');
        }

        try {
            $api = get_razorpay_api();
            $amount_paise = (int)round(((float)$refund['refund_amount']) * 100);
            $rzp_refund = $api->payment->fetch($refund['razorpay_payment_id'])->refund([
                'amount' => $amount_paise,
                'notes' => [
                    'refund_request_id' => (string)$refund_id,
                    'booking_id' => (string)$refund['booking_id']
                ]
            ]);

            $rzp_refund_id = (string)$rzp_refund['id'];
            $is_full = ((float)$refund['refund_amount'] >= (float)$refund['payment_amount']);
            $new_pmt_status = $is_full ? 'refunded' : 'partially_refunded';

            mysqli_begin_transaction($conn);
            $u1 = mysqli_prepare($conn, "UPDATE refunds SET razorpay_refund_id = ?, refund_status = 'completed', admin_note = ? WHERE id = ?");
            mysqli_stmt_bind_param($u1, "ssi", $rzp_refund_id, $admin_note, $refund_id);
            mysqli_stmt_execute($u1);
            mysqli_stmt_close($u1);

            $pid = (int)$refund['payment_id'];
            $u2 = mysqli_prepare($conn, "UPDATE payments SET payment_status = ? WHERE id = ?");
            mysqli_stmt_bind_param($u2, "si", $new_pmt_status, $pid);
            mysqli_stmt_execute($u2);
            mysqli_stmt_close($u2);

            $bid = (int)$refund['booking_id'];
            $b_status = $is_full ? 'cancelled' : 'confirmed';
            $u3 = mysqli_prepare($conn, "UPDATE bookings SET booking_status = ?, payment_status = ? WHERE id = ?");
            mysqli_stmt_bind_param($u3, "ssi", $b_status, $new_pmt_status, $bid);
            mysqli_stmt_execute($u3);
            mysqli_stmt_close($u3);
            mysqli_commit($conn);

            send_refund_status_email($conn, $refund_id);
            set_flash('success', 'Refund processed through Razorpay (Ref: ' . $rzp_refund_id . ').');
        } catch (Exception $ex) {
            mysqli_rollback($conn);
            $err_note = trim($admin_note . ' [Razorpay error: ' . $ex->getMessage() . ']');
            $uf = mysqli_prepare($conn, "UPDATE refunds SET refund_status = 'failed', admin_note = ? WHERE id = ?");
            mysqli_stmt_bind_param($uf, "si", $err_note, $refund_id);
            mysqli_stmt_execute($uf);
            mysqli_stmt_close($uf);
            set_flash('danger', 'Razorpay refund failed: ' . $ex->getMessage());
        }
        redirect_to('admin_refunds.php');
    }
}

$res = mysqli_query($conn, "
    SELECT r.*, b.booking_code, u.name AS user_name, u.email AS user_email, e.title AS event_title, p.razorpay_payment_id
    FROM refunds r
    INNER JOIN bookings b ON b.id = r.booking_id
    INNER JOIN users u ON u.id = r.user_id
    INNER JOIN events e ON e.id = b.event_id
    INNER JOIN payments p ON p.id = r.payment_id
    ORDER BY r.created_at DESC
");
$refunds = [];
while ($row = mysqli_fetch_assoc($res)) {
    $refunds[] = $row;
}

$admin_page_title = 'Refund Requests';
include('admin_header.php');
?>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Refund Management</h1>
    <p class="text-muted-ev small mb-0">Review customer cancellation requests and process eligible refunds via Razorpay.</p>
</div>

<?php if (!razorpay_is_configured()): ?>
    <div class="ev-alert ev-alert-warning mb-4">
        <i class="fa-solid fa-triangle-exclamation mt-1"></i>
        <div>Razorpay API keys are not yet configured in <code>razor_pay/config.local.php</code>. Approving refunds requires valid Razorpay credentials.</div>
    </div>
<?php endif; ?>

<div class="ev-card-static p-3">
    <?php if (!empty($refunds)): ?>
        <div class="table-responsive">
            <table class="ev-table">
                <thead>
                    <tr>
                        <th>Booking</th>
                        <th>Customer / Event</th>
                        <th>Amount</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($refunds as $r): ?>
                        <tr>
                            <td class="small">
                                <div class="text-accent fw-medium"><?php echo e($r['booking_code']); ?></div>
                                <div class="text-muted-ev" style="font-size:0.72rem;"><?php echo e($r['razorpay_payment_id'] ?: 'No Payment ID'); ?></div>
                            </td>
                            <td class="small">
                                <div class="text-light"><?php echo e($r['user_name']); ?></div>
                                <div class="text-muted-ev"><?php echo e($r['event_title']); ?></div>
                            </td>
                            <td class="fw-semibold"><?php echo e(money($r['refund_amount'])); ?></td>
                            <td class="small text-muted-ev" style="max-width:240px;">
                                <?php echo e($r['reason']); ?>
                                <?php if (!empty($r['razorpay_refund_id'])): ?>
                                    <div class="text-accent mt-1">Ref: <?php echo e($r['razorpay_refund_id']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($r['admin_note'])): ?>
                                    <div class="text-light mt-1">Note: <?php echo e($r['admin_note']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo status_badge($r['refund_status']); ?></td>
                            <td style="min-width:220px;">
                                <?php if (in_array($r['refund_status'], ['requested', 'failed'], true)): ?>
                                    <form method="POST" class="d-flex flex-column gap-2">
                                        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                        <input type="hidden" name="refund_id" value="<?php echo (int)$r['id']; ?>">
                                        <input type="text" name="admin_note" class="form-control ev-input py-1 px-2 small" placeholder="Admin note (optional)">
                                        <div class="d-flex gap-1">
                                            <button type="submit" name="action" value="approve_refund" class="btn-ev-primary py-1 px-2 small flex-grow-1" data-confirm="Process this refund via Razorpay?">
                                                Approve
                                            </button>
                                            <button type="submit" name="action" value="reject" class="btn-ev-danger py-1 px-2 small" data-confirm="Reject this refund request?">
                                                Reject
                                            </button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <span class="small text-muted-ev">Closed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="text-muted-ev small mb-0 p-3">No refund requests submitted yet.</p>
    <?php endif; ?>
</div>

<?php include('admin_footer.php'); ?>
