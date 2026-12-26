<?php
include_once(__DIR__ . '/functions.php');
require_admin();

$search = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));

$where = ['1=1'];
$types = '';
$params = [];

if ($search !== '') {
    $where[] = "(p.razorpay_payment_id LIKE ? OR p.razorpay_order_id LIKE ? OR b.booking_code LIKE ? OR u.email LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($status, ['created', 'paid', 'failed', 'refunded', 'partially_refunded'], true)) {
    $where[] = "p.payment_status = ?";
    $types .= 's';
    $params[] = $status;
}

$sql = "
    SELECT p.*, b.booking_code, u.name AS user_name, u.email AS user_email
    FROM payments p
    INNER JOIN bookings b ON b.id = p.booking_id
    INNER JOIN users u ON u.id = p.user_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY p.created_at DESC
";
$stmt = mysqli_prepare($conn, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$payments = [];
while ($row = mysqli_fetch_assoc($res)) {
    $payments[] = $row;
}
mysqli_stmt_close($stmt);

$admin_page_title = 'Payments';
include('admin_header.php');
?>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Payments</h1>
    <p class="text-muted-ev small mb-0">Track Razorpay orders, verified payment IDs, methods, and statuses.</p>
</div>

<form method="GET" class="ev-card-static p-3 mb-4">
    <div class="row g-2">
        <div class="col-md-6">
            <input type="text" name="q" class="form-control ev-input" placeholder="Search payment ID, order ID, booking code, or email..." value="<?php echo e($search); ?>">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select ev-input">
                <option value="">All Statuses</option>
                <?php foreach (['created', 'paid', 'failed', 'refunded', 'partially_refunded'] as $st): ?>
                    <option value="<?php echo $st; ?>" <?php echo $status === $st ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $st)); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn-ev-primary flex-grow-1"><i class="fa-solid fa-filter"></i> Filter</button>
            <a href="admin_payments.php" class="btn-ev-outline"><i class="fa-solid fa-xmark"></i></a>
        </div>
    </div>
</form>

<div class="ev-card-static p-3">
    <?php if (!empty($payments)): ?>
        <div class="table-responsive">
            <table class="ev-table">
                <thead>
                    <tr>
                        <th>Booking</th>
                        <th>Customer</th>
                        <th>Order ID</th>
                        <th>Payment ID</th>
                        <th>Method</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td class="text-accent small fw-medium"><?php echo e($p['booking_code']); ?></td>
                            <td class="small">
                                <div class="text-light"><?php echo e($p['user_name']); ?></div>
                                <div class="text-muted-ev"><?php echo e($p['user_email']); ?></div>
                            </td>
                            <td class="small text-muted-ev"><?php echo e($p['razorpay_order_id'] ?: '—'); ?></td>
                            <td class="small text-light"><?php echo e($p['razorpay_payment_id'] ?: '—'); ?></td>
                            <td class="small text-uppercase text-muted-ev"><?php echo e($p['payment_method'] ?: '—'); ?></td>
                            <td class="fw-semibold"><?php echo e(money($p['amount'])); ?></td>
                            <td><?php echo status_badge($p['payment_status']); ?></td>
                            <td class="small text-muted-ev"><?php echo e(date('d M Y, g:i A', strtotime($p['created_at']))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="text-muted-ev small mb-0 p-3">No payment records found.</p>
    <?php endif; ?>
</div>

<?php include('admin_footer.php'); ?>
