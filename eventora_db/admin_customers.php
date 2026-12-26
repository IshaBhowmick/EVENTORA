<?php
include_once(__DIR__ . '/functions.php');
require_admin();

$search = trim((string)($_GET['q'] ?? ''));
$selected_id = (int)($_GET['view'] ?? 0);

$where = '1=1';
$params = [];
$types = '';
if ($search !== '') {
    $where = "(u.name LIKE ? OR u.email LIKE ?)";
    $like = '%' . $search . '%';
    $types = 'ss';
    array_push($params, $like, $like);
}

$sql = "
    SELECT u.id, u.name, u.email, u.google_id, u.created_at,
           (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS total_bookings,
           (SELECT COALESCE(SUM(b.total_amount), 0) FROM bookings b WHERE b.user_id = u.id AND b.payment_status IN ('paid','partially_refunded')) AS total_spent
    FROM users u
    WHERE $where
    ORDER BY u.created_at DESC
";
$stmt = mysqli_prepare($conn, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$customers = [];
while ($row = mysqli_fetch_assoc($res)) {
    $customers[] = $row;
}
mysqli_stmt_close($stmt);

$view_customer = null;
$view_bookings = [];
if ($selected_id > 0) {
    $view_customer = get_user_by_id($conn, $selected_id);
    if ($view_customer) {
        $bstmt = mysqli_prepare($conn, "
            SELECT b.booking_code, b.total_tickets, b.total_amount, b.booking_status, b.payment_status, b.created_at, e.title AS event_title
            FROM bookings b
            INNER JOIN events e ON e.id = b.event_id
            WHERE b.user_id = ?
            ORDER BY b.created_at DESC
        ");
        mysqli_stmt_bind_param($bstmt, "i", $selected_id);
        mysqli_stmt_execute($bstmt);
        $bres = mysqli_stmt_get_result($bstmt);
        while ($brow = mysqli_fetch_assoc($bres)) {
            $view_bookings[] = $brow;
        }
        mysqli_stmt_close($bstmt);
    }
}

$admin_page_title = 'Customers';
include('admin_header.php');
?>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Registered Customers</h1>
    <p class="text-muted-ev small mb-0">Inspect customer accounts and their booking history.</p>
</div>

<?php if ($view_customer): ?>
    <div class="ev-card-static p-4 mb-4">
        <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
                <h2 class="h5 mb-1"><?php echo e($view_customer['name']); ?></h2>
                <div class="small text-muted-ev"><?php echo e($view_customer['email']); ?></div>
            </div>
            <a href="admin_customers.php" class="btn-ev-outline py-1 px-3 small">Close</a>
        </div>
        <?php if (!empty($view_bookings)): ?>
            <div class="table-responsive">
                <table class="ev-table">
                    <thead>
                        <tr><th>Booking</th><th>Event</th><th>Tickets</th><th>Amount</th><th>Booking</th><th>Payment</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($view_bookings as $vb): ?>
                            <tr>
                                <td class="text-accent small"><?php echo e($vb['booking_code']); ?></td>
                                <td class="small"><?php echo e($vb['event_title']); ?></td>
                                <td><?php echo (int)$vb['total_tickets']; ?></td>
                                <td><?php echo e(money($vb['total_amount'])); ?></td>
                                <td><?php echo status_badge($vb['booking_status']); ?></td>
                                <td><?php echo status_badge($vb['payment_status']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="small text-muted-ev mb-0">This customer has not made any bookings yet.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<form method="GET" class="ev-card-static p-3 mb-4">
    <div class="row g-2">
        <div class="col-md-9">
            <input type="text" name="q" class="form-control ev-input" placeholder="Search by name or email..." value="<?php echo e($search); ?>">
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn-ev-primary flex-grow-1"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
            <a href="admin_customers.php" class="btn-ev-outline"><i class="fa-solid fa-xmark"></i></a>
        </div>
    </div>
</form>

<div class="ev-card-static p-3">
    <?php if (!empty($customers)): ?>
        <div class="table-responsive">
            <table class="ev-table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Sign-In</th>
                        <th>Bookings</th>
                        <th>Total Spent</th>
                        <th>Joined</th>
                        <th class="text-end">History</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td class="small">
                                <div class="text-light fw-medium"><?php echo e($c['name']); ?></div>
                                <div class="text-muted-ev"><?php echo e($c['email']); ?></div>
                            </td>
                            <td>
                                <?php echo !empty($c['google_id']) ? '<span class="ev-badge badge-info"><i class="fa-brands fa-google me-1"></i>Google</span>' : '<span class="ev-badge badge-muted">Email</span>'; ?>
                            </td>
                            <td><?php echo (int)$c['total_bookings']; ?></td>
                            <td class="fw-medium text-accent"><?php echo e(money($c['total_spent'])); ?></td>
                            <td class="small text-muted-ev"><?php echo e(date('d M Y', strtotime($c['created_at']))); ?></td>
                            <td class="text-end">
                                <a href="admin_customers.php?view=<?php echo (int)$c['id']; ?>" class="btn-ev-outline py-1 px-2 small">
                                    <i class="fa-solid fa-clock-rotate-left"></i> View
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="text-muted-ev small mb-0 p-3">No registered customers yet.</p>
    <?php endif; ?>
</div>

<?php include('admin_footer.php'); ?>
