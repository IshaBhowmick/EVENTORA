<?php
include_once(__DIR__ . '/functions.php');
require_admin();

$search = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$date = trim((string)($_GET['date'] ?? ''));

$where = ['1=1'];
$types = '';
$params = [];

if ($search !== '') {
    $where[] = "(b.booking_code LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR e.title LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($status, ['pending', 'confirmed', 'cancelled', 'failed'], true)) {
    $where[] = "b.booking_status = ?";
    $types .= 's';
    $params[] = $status;
}
if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $where[] = "DATE(b.created_at) = ?";
    $types .= 's';
    $params[] = $date;
}

$sql = "
    SELECT b.*, u.name AS user_name, u.email AS user_email,
           e.title AS event_title, e.event_date,
           p.razorpay_order_id, p.razorpay_payment_id, p.payment_method,
           (SELECT GROUP_CONCAT(CONCAT(bt.ticket_name, ' x', bt.quantity) SEPARATOR ', ')
            FROM booking_tickets bt WHERE bt.booking_id = b.id) AS ticket_summary
    FROM bookings b
    INNER JOIN users u ON u.id = b.user_id
    INNER JOIN events e ON e.id = b.event_id
    LEFT JOIN payments p ON p.id = (SELECT p2.id FROM payments p2 WHERE p2.booking_id = b.id ORDER BY p2.id DESC LIMIT 1)
    WHERE " . implode(' AND ', $where) . "
    ORDER BY b.created_at DESC
";
$stmt = mysqli_prepare($conn, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$bookings = [];
while ($row = mysqli_fetch_assoc($res)) {
    $bookings[] = $row;
}
mysqli_stmt_close($stmt);

$admin_page_title = 'Manage Bookings';
include('admin_header.php');
?>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Bookings</h1>
    <p class="text-muted-ev small mb-0">Search booking codes, inspect ticket breakdowns, and check payment references.</p>
</div>

<form method="GET" class="ev-card-static p-3 mb-4">
    <div class="row g-2 align-items-center">
        <div class="col-md-5">
            <input type="text" name="q" class="form-control ev-input" placeholder="Search booking code, customer, or event..." value="<?php echo e($search); ?>">
        </div>
        <div class="col-md-2">
            <select name="status" class="form-select ev-input">
                <option value="">All Statuses</option>
                <?php foreach (['pending', 'confirmed', 'cancelled', 'failed'] as $st): ?>
                    <option value="<?php echo $st; ?>" <?php echo $status === $st ? 'selected' : ''; ?>><?php echo ucfirst($st); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <input type="date" name="date" class="form-control ev-input" value="<?php echo e($date); ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn-ev-primary flex-grow-1"><i class="fa-solid fa-filter"></i></button>
            <a href="admin_bookings.php" class="btn-ev-outline"><i class="fa-solid fa-xmark"></i></a>
        </div>
    </div>
</form>

<div class="ev-card-static p-3">
    <?php if (!empty($bookings)): ?>
        <div class="table-responsive">
            <table class="ev-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Customer</th>
                        <th>Event</th>
                        <th>Tickets</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Payment</th>
                        <th>Booked On</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $b): ?>
                        <tr>
                            <td class="text-accent fw-medium small">
                                <?php echo e($b['booking_code']); ?>
                                <?php if (!empty($b['razorpay_payment_id'])): ?>
                                    <div class="text-muted-ev" style="font-size:0.72rem;"><?php echo e($b['razorpay_payment_id']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <div class="text-light fw-medium"><?php echo e($b['user_name']); ?></div>
                                <div class="text-muted-ev"><?php echo e($b['user_email']); ?></div>
                            </td>
                            <td class="small">
                                <div class="text-light"><?php echo e($b['event_title']); ?></div>
                                <div class="text-muted-ev"><?php echo e(format_event_date($b['event_date'])); ?></div>
                            </td>
                            <td class="small text-muted-ev"><?php echo e($b['ticket_summary'] ?: ($b['total_tickets'] . ' ticket(s)')); ?></td>
                            <td class="fw-semibold"><?php echo e(money($b['total_amount'])); ?></td>
                            <td><?php echo status_badge($b['booking_status']); ?></td>
                            <td><?php echo status_badge($b['payment_status']); ?></td>
                            <td class="small text-muted-ev"><?php echo e(date('d M Y', strtotime($b['created_at']))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="text-muted-ev small mb-0 p-3">No matching bookings found.</p>
    <?php endif; ?>
</div>

<?php include('admin_footer.php'); ?>
