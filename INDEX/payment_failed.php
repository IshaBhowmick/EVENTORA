<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
require_customer();

$booking_id = (int)($_GET['booking_id'] ?? 0);
$user_id = current_customer_id();
$booking = null;

if ($booking_id > 0) {
    $stmt = mysqli_prepare($conn, "
        SELECT b.*, e.title AS event_title, e.id AS event_id
        FROM bookings b
        INNER JOIN events e ON e.id = b.event_id
        WHERE b.id = ? AND b.user_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "ii", $booking_id, $user_id);
    mysqli_stmt_execute($stmt);
    $booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

$page_title = 'Payment Failed';
include('header.php');
?>

<section class="ev-section">
    <div class="container">
        <div class="ev-card-static p-4 p-md-5 text-center mx-auto" style="max-width: 600px;">
            <div class="ev-feature-icon mx-auto mb-3" style="width:68px;height:68px;font-size:1.8rem;background:rgba(248,113,113,0.14);border-color:rgba(248,113,113,0.4);color:#F87171;">
                <i class="fa-solid fa-circle-xmark"></i>
            </div>
            <h1 class="h2 fw-bold mb-2">Payment Not Completed</h1>
            <p class="text-muted-ev mb-4">
                Your payment could not be verified or was cancelled. Your booking has not been confirmed and no tickets were deducted.
            </p>
            <?php if ($booking): ?>
                <div class="p-3 rounded-3 mb-4 small" style="background:var(--bg-secondary);border:1px solid var(--border);">
                    <div class="text-muted-ev">Booking Reference: <strong class="text-light"><?php echo e($booking['booking_code']); ?></strong></div>
                    <div class="text-muted-ev mt-1">Event: <strong class="text-light"><?php echo e($booking['event_title']); ?></strong></div>
                </div>
            <?php endif; ?>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <?php if ($booking): ?>
                    <a href="event_details.php?id=<?php echo (int)$booking['event_id']; ?>" class="btn-ev-primary px-4">
                        <i class="fa-solid fa-rotate-right"></i> Try Again
                    </a>
                <?php else: ?>
                    <a href="events.php" class="btn-ev-primary px-4">
                        <i class="fa-solid fa-calendar-days"></i> Browse Events
                    </a>
                <?php endif; ?>
                <a href="my_bookings.php" class="btn-ev-outline px-4">
                    <i class="fa-solid fa-ticket"></i> My Bookings
                </a>
            </div>
        </div>
    </div>
</section>

<?php include('footer.php'); ?>
