<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
require_customer();

$user_id = current_customer_id();

$stmt = mysqli_prepare($conn, "
    SELECT b.*, e.title AS event_title, e.banner, e.event_date, e.start_time, e.venue, e.city,
           GROUP_CONCAT(CONCAT(bt.ticket_name, ' (', bt.quantity, ')') SEPARATOR ', ') AS ticket_summary
    FROM bookings b
    INNER JOIN events e ON e.id = b.event_id
    LEFT JOIN booking_tickets bt ON bt.booking_id = b.id
    WHERE b.user_id = ?
    GROUP BY b.id
    ORDER BY b.created_at DESC
");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$bookings = [];
while ($row = mysqli_fetch_assoc($res)) {
    $bookings[] = $row;
}
mysqli_stmt_close($stmt);

$page_title = 'My Bookings';
include('header.php');
?>

<section class="ev-page-banner">
    <div class="container">
        <div class="ev-eyebrow"><i class="fa-solid fa-ticket"></i> Account</div>
        <h1 class="display-6 fw-bold mb-1">My Bookings</h1>
        <p class="text-muted-ev mb-0">View your tickets, download PDF passes or invoices, and manage refund requests.</p>
    </div>
</section>

<section class="ev-section">
    <div class="container">
        <?php if (!empty($bookings)): ?>
            <div class="row g-4">
                <?php foreach ($bookings as $b): ?>
                    <div class="col-12">
                        <div class="ev-card-static p-4">
                            <div class="row g-3 align-items-center">
                                <div class="col-lg-2 col-md-3">
                                    <img src="<?php echo e(image_url($b['banner'], 'events/default.jpg')); ?>" alt="<?php echo e($b['event_title']); ?>" class="w-100 rounded-3" style="height:105px;object-fit:cover;border:1px solid var(--border);">
                                </div>
                                <div class="col-lg-6 col-md-9">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <span class="small fw-semibold text-accent"><?php echo e($b['booking_code']); ?></span>
                                        <?php echo status_badge($b['booking_status']); ?>
                                        <?php echo status_badge($b['payment_status']); ?>
                                    </div>
                                    <h2 class="h5 mb-1"><?php echo e($b['event_title']); ?></h2>
                                    <div class="small text-muted-ev mb-1">
                                        <i class="fa-solid fa-calendar-days text-accent me-1"></i> <?php echo e(format_event_date($b['event_date'])); ?> at <?php echo e(format_event_time($b['start_time'])); ?>
                                        &nbsp;&bull;&nbsp;
                                        <i class="fa-solid fa-location-dot text-accent me-1"></i> <?php echo e($b['city']); ?>
                                    </div>
                                    <div class="small text-muted-ev">
                                        <i class="fa-solid fa-ticket text-accent me-1"></i> <?php echo e($b['ticket_summary'] ?: ($b['total_tickets'] . ' ticket(s)')); ?>
                                        &nbsp;&bull;&nbsp;
                                        Booked on <?php echo e(date('d M Y', strtotime($b['created_at']))); ?>
                                    </div>
                                </div>
                                <div class="col-lg-4 text-lg-end">
                                    <div class="small text-muted-ev">Amount</div>
                                    <div class="h5 fw-bold text-light mb-3"><?php echo e(money($b['total_amount'])); ?></div>
                                    <div class="d-flex flex-wrap gap-2 justify-content-lg-end">
                                        <a href="booking_details.php?id=<?php echo (int)$b['id']; ?>" class="btn-ev-primary py-2 px-3 small">
                                            <i class="fa-solid fa-eye"></i> View Details
                                        </a>
                                        <?php if ($b['booking_status'] === 'confirmed' && $b['payment_status'] === 'paid'): ?>
                                            <a href="download_ticket.php?id=<?php echo (int)$b['id']; ?>" class="btn-ev-outline py-2 px-3 small" title="Download Ticket">
                                                <i class="fa-solid fa-qrcode"></i> Ticket
                                            </a>
                                            <a href="download_invoice.php?id=<?php echo (int)$b['id']; ?>" class="btn-ev-outline py-2 px-3 small" title="Download Invoice">
                                                <i class="fa-solid fa-file-invoice"></i> Invoice
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="ev-empty-state">
                <i class="fa-solid fa-ticket"></i>
                <h2 class="h5">You have no bookings yet</h2>
                <p class="text-muted-ev mb-3">Discover upcoming concerts, workshops, and festivals to book your first pass.</p>
                <a href="events.php" class="btn-ev-primary"><i class="fa-solid fa-compass"></i> Explore Events</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php include('footer.php'); ?>
