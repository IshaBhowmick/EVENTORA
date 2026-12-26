<?php
$admin_page_title = 'Dashboard';
include('admin_header.php');

$stats = [
    'customers' => (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM users"))['c'] ?? 0),
    'events' => (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM events"))['c'] ?? 0),
    'bookings' => (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM bookings WHERE booking_status = 'confirmed'"))['c'] ?? 0),
    'revenue' => (float)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(amount), 0) AS s FROM payments WHERE payment_status IN ('paid','partially_refunded')"))['s'] ?? 0),
    'pending_refunds' => (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM refunds WHERE refund_status IN ('requested','processing')"))['c'] ?? 0),
    'unread_messages' => (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM contact_messages WHERE status = 'unread'"))['c'] ?? 0),
];

$recent_res = mysqli_query($conn, "
    SELECT b.id, b.booking_code, b.total_tickets, b.total_amount, b.booking_status, b.payment_status, b.created_at,
           u.name AS user_name, e.title AS event_title
    FROM bookings b
    INNER JOIN users u ON u.id = b.user_id
    INNER JOIN events e ON e.id = b.event_id
    ORDER BY b.created_at DESC
    LIMIT 8
");
$recent = [];
while ($row = mysqli_fetch_assoc($recent_res)) {
    $recent[] = $row;
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Admin Dashboard</h1>
        <p class="text-muted-ev small mb-0">Overview of EVENTORA events, ticket sales, and customer activity.</p>
    </div>
    <a href="admin_add_event.php" class="btn-ev-primary">
        <i class="fa-solid fa-plus"></i> Add New Event
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="adm-stat-card">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small text-muted-ev">Total Revenue</span>
                <i class="fa-solid fa-indian-rupee-sign text-accent"></i>
            </div>
            <div class="adm-stat-val text-accent"><?php echo e(money($stats['revenue'])); ?></div>
            <div class="small text-muted-ev mt-1">Verified paid transactions only</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="adm-stat-card">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small text-muted-ev">Confirmed Bookings</span>
                <i class="fa-solid fa-calendar-check text-accent"></i>
            </div>
            <div class="adm-stat-val"><?php echo $stats['bookings']; ?></div>
            <div class="small text-muted-ev mt-1">Paid &amp; verified orders</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="adm-stat-card">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small text-muted-ev">Total Events</span>
                <i class="fa-solid fa-calendar-days text-accent"></i>
            </div>
            <div class="adm-stat-val"><?php echo $stats['events']; ?></div>
            <div class="small text-muted-ev mt-1"><a href="admin_events.php">Manage events</a></div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="adm-stat-card">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small text-muted-ev">Registered Customers</span>
                <i class="fa-solid fa-users text-accent"></i>
            </div>
            <div class="adm-stat-val"><?php echo $stats['customers']; ?></div>
            <div class="small text-muted-ev mt-1"><a href="admin_customers.php">View customers</a></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="ev-card-static p-3 d-flex justify-content-between align-items-center">
            <div>
                <div class="small text-muted-ev">Pending Refund Requests</div>
                <div class="h4 fw-bold mb-0"><?php echo $stats['pending_refunds']; ?></div>
            </div>
            <a href="admin_refunds.php" class="btn-ev-outline py-2 px-3 small">Review Refunds</a>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="ev-card-static p-3 d-flex justify-content-between align-items-center">
            <div>
                <div class="small text-muted-ev">Unread Contact Messages</div>
                <div class="h4 fw-bold mb-0"><?php echo $stats['unread_messages']; ?></div>
            </div>
            <a href="admin_messages.php" class="btn-ev-outline py-2 px-3 small">Open Inbox</a>
        </div>
    </div>
</div>

<div class="ev-card-static p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 mb-0">Recent Bookings</h2>
        <a href="admin_bookings.php" class="small">View All</a>
    </div>
    <?php if (!empty($recent)): ?>
        <div class="table-responsive">
            <table class="ev-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Customer</th>
                        <th>Event</th>
                        <th>Tickets</th>
                        <th>Amount</th>
                        <th>Booking</th>
                        <th>Payment</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent as $r): ?>
                        <tr>
                            <td class="text-accent fw-medium"><?php echo e($r['booking_code']); ?></td>
                            <td><?php echo e($r['user_name']); ?></td>
                            <td><?php echo e($r['event_title']); ?></td>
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
        <p class="text-muted-ev small mb-0">No bookings recorded yet.</p>
    <?php endif; ?>
</div>

<?php include('admin_footer.php'); ?>
