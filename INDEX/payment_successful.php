<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
require_customer();

$booking_id = (int)($_GET['booking_id'] ?? 0);
$user_id = current_customer_id();

$stmt = mysqli_prepare($conn, "
    SELECT b.*, e.title AS event_title, e.event_date, e.start_time, e.venue, e.city
    FROM bookings b
    INNER JOIN events e ON e.id = b.event_id
    WHERE b.id = ? AND b.user_id = ? AND b.booking_status = 'confirmed' AND b.payment_status = 'paid'
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $booking_id, $user_id);
mysqli_stmt_execute($stmt);
$booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$booking) {
    set_flash('warning', 'No confirmed booking found for this payment reference.');
    redirect_to('my_bookings.php');
}

unset($_SESSION['pending_booking_selection']);

$page_title = 'Payment Successful';
include('header.php');
?>

<section class="ev-section">
    <div class="container">
        <div class="ev-card-static p-4 p-md-5 text-center mx-auto" style="max-width: 640px;">
            <div class="ev-feature-icon mx-auto mb-3" style="width:68px;height:68px;font-size:1.8rem;background:rgba(52,211,153,0.15);border-color:rgba(52,211,153,0.4);color:#34D399;">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <h1 class="h2 fw-bold mb-2">Booking Confirmed!</h1>
            <p class="text-muted-ev mb-4">Your payment has been verified and your digital tickets are ready.</p>

            <div class="p-3 rounded-3 text-start mb-4" style="background:var(--bg-secondary);border:1px solid var(--border);">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted-ev small">Booking Code</span>
                    <span class="fw-bold text-accent"><?php echo e($booking['booking_code']); ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted-ev small">Event</span>
                    <span class="text-light fw-medium"><?php echo e($booking['event_title']); ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted-ev small">Date &amp; Time</span>
                    <span class="text-light"><?php echo e(format_event_date($booking['event_date'])); ?> &bull; <?php echo e(format_event_time($booking['start_time'])); ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted-ev small">Venue</span>
                    <span class="text-light"><?php echo e($booking['venue']); ?>, <?php echo e($booking['city']); ?></span>
                </div>
                <div class="d-flex justify-content-between pt-2 border-top" style="border-color:var(--border) !important;">
                    <span class="text-muted-ev small">Total Paid</span>
                    <span class="fw-bold text-light"><?php echo e(money($booking['total_amount'])); ?></span>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="booking_details.php?id=<?php echo (int)$booking['id']; ?>" class="btn-ev-primary px-4">
                    <i class="fa-solid fa-qrcode"></i> View QR Ticket
                </a>
                <a href="download_ticket.php?id=<?php echo (int)$booking['id']; ?>" class="btn-ev-outline px-4">
                    <i class="fa-solid fa-download"></i> Ticket PDF
                </a>
                <a href="download_invoice.php?id=<?php echo (int)$booking['id']; ?>" class="btn-ev-outline px-4">
                    <i class="fa-solid fa-file-invoice"></i> Invoice PDF
                </a>
            </div>
        </div>
    </div>
</section>

<?php include('footer.php'); ?>
