<?php
$admin_page_title = 'Reports';
include('admin_header.php');

$total_customers = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM users"))['c'] ?? 0);
$total_events = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM events"))['c'] ?? 0);
$total_bookings = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM bookings"))['c'] ?? 0);
$confirmed_tickets = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(total_tickets), 0) AS s FROM bookings WHERE booking_status = 'confirmed' AND payment_status IN ('paid','partially_refunded')"))['s'] ?? 0);
$successful_payments = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM payments WHERE payment_status IN ('paid','partially_refunded')"))['c'] ?? 0);
$total_revenue = (float)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(amount), 0) AS s FROM payments WHERE payment_status IN ('paid','partially_refunded')"))['s'] ?? 0);
$pending_refunds = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM refunds WHERE refund_status IN ('requested','processing')"))['c'] ?? 0);

$top_res = mysqli_query($conn, "
    SELECT e.title, e.event_date, e.city,
           COALESCE(SUM(CASE WHEN b.booking_status = 'confirmed' THEN b.total_tickets ELSE 0 END), 0) AS tickets_sold,
           COALESCE(SUM(CASE WHEN b.payment_status IN ('paid','partially_refunded') THEN b.total_amount ELSE 0 END), 0) AS event_revenue
    FROM events e
    LEFT JOIN bookings b ON b.event_id = e.id
    GROUP BY e.id
    ORDER BY event_revenue DESC, tickets_sold DESC
    LIMIT 8
");
$top_events = [];
while ($row = mysqli_fetch_assoc($top_res)) {
    $top_events[] = $row;
}

$recent_res = mysqli_query($conn, "
    SELECT b.booking_code, b.total_tickets, b.total_amount, b.booking_status, b.payment_status, b.created_at,
           u.name AS user_name, e.title AS event_title
    FROM bookings b
    INNER JOIN users u ON u.id = b.user_id
    INNER JOIN events e ON e.id = b.event_id
    ORDER BY b.created_at DESC
    LIMIT 10
");
$recent = [];
while ($row = mysqli_fetch_assoc($recent_res)) {
    $recent[] = $row;
}
?>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Reports &amp; Analytics</h1>
    <p class="text-muted-ev small mb-0">Live database totals. Only verified paid transactions are counted as revenue.</p>
</div>

<div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="adm-stat-card">
            <div class="small text-muted-ev mb-1">Total Customers</div>
            <div class="adm-stat-val"><?php echo $total_customers; ?></div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="adm-stat-card">
            <div class="small text-muted-ev mb-1">Total Events</div>
            <div class="adm-stat-val"><?php echo $total_events; ?></div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="adm-stat-card">
            <div class="small text-muted-ev mb-1">Total Bookings</div>
            <div class="adm-stat-val"><?php echo $total_bookings; ?></div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="adm-stat-card">
            <div class="small text-muted-ev mb-1">Confirmed Tickets</div>
            <div class="adm-stat-val"><?php echo $confirmed_tickets; ?></div>
        </div>
    </div>
    <div class="col-xl-4 col-md-6">
        <div class="adm-stat-card">
            <div class="small text-muted-ev mb-1">Successful Payments</div>
            <div class="adm-stat-val"><?php echo $successful_payments; ?></div>
        </div>
    </div>
    <div class="col-xl-4 col-md-6">
        <div class="adm-stat-card">
            <div class="small text-muted-ev mb-1">Total Verified Revenue</div>
            <div class="adm-stat-val text-accent"><?php echo e(money($total_revenue)); ?></div>
        </div>
    </div>
    <div class="col-xl-4 col-md-12">
        <div class="adm-stat-card">
            <div class="small text-muted-ev mb-1">Pending Refunds</div>
            <div class="adm-stat-val"><?php echo $pending_refunds; ?></div>
        </div>
    </div>
</div>

<div class="ev-card-static p-4 mb-4">
    <h2 class="h5 mb-3">Event Revenue Summary</h2>
    <div class="table-responsive">
        <table class="ev-table">
            <thead>
                <tr><th>Event</th><th>Date</th><th>City</th><th>Confirmed Tickets</th><th class="text-end">Revenue</th></tr>
            </thead>
            <tbody>
                <?php foreach ($top_events as $te): ?>
                    <tr>
                        <td class="fw-medium text-light"><?php echo e($te['title']); ?></td>
                        <td class="small text-muted-ev"><?php echo e(format_event_date($te['event_date'])); ?></td>
                        <td class="small text-muted-ev"><?php echo e($te['city']); ?></td>
                        <td><?php echo (int)$te['tickets_sold']; ?></td>
                        <td class="text-end fw-semibold text-accent"><?php echo e(money($te['event_revenue'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="ev-card-static p-4">
    <h2 class="h5 mb-3">Recent Bookings</h2>
    <?php if (!empty($recent)): ?>
        <div class="table-responsive">
            <table class="ev-table">
                <thead>
                    <tr><th>Code</th><th>Customer</th><th>Event</th><th>Tickets</th><th>Amount</th><th>Status</th><th>Payment</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recent as $r): ?>
                        <tr>
                            <td class="text-accent small fw-medium"><?php echo e($r['booking_code']); ?></td>
                            <td class="small"><?php echo e($r['user_name']); ?></td>
                            <td class="small"><?php echo e($r['event_title']); ?></td>
                            <td><?php echo (int)$r['total_tickets']; ?></td>
                            <td class="fw-medium"><?php echo e(money($r['total_amount'])); ?></td>
                            <td><?php echo status_badge($r['booking_status']); ?></td>
                            <td><?php echo status_badge($r['payment_status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="small text-muted-ev mb-0">No bookings recorded yet.</p>
    <?php endif; ?>
</div>

<?php include('admin_footer.php'); ?>
