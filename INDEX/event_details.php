<?php
include_once(__DIR__ . '/../eventora_db/functions.php');

$event_id = (int)($_GET['id'] ?? 0);
if ($event_id <= 0) {
    set_flash('warning', 'Please choose a valid event.');
    redirect_to('events.php');
}

$stmt = mysqli_prepare($conn, "
    SELECT e.*, c.name AS category_name
    FROM events e
    LEFT JOIN categories c ON c.id = e.category_id
    WHERE e.id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $event_id);
mysqli_stmt_execute($stmt);
$event = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$event) {
    set_flash('warning', 'Event not found.');
    redirect_to('events.php');
}

$tstmt = mysqli_prepare($conn, "SELECT * FROM event_tickets WHERE event_id = ? AND status = 'active' ORDER BY price ASC");
mysqli_stmt_bind_param($tstmt, "i", $event_id);
mysqli_stmt_execute($tstmt);
$tres = mysqli_stmt_get_result($tstmt);
$tickets = [];
$total_available = 0;
while ($row = mysqli_fetch_assoc($tres)) {
    $tickets[] = $row;
    $total_available += max(0, (int)$row['available_quantity']);
}
mysqli_stmt_close($tstmt);

$is_past = strtotime($event['event_date']) < strtotime(date('Y-m-d'));
$booking_open = ($event['status'] === 'published') && !$is_past && ($total_available > 0);

$page_title = $event['title'];
include('header.php');
?>

<section class="ev-section pt-4">
    <div class="container">
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb small">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="events.php">Events</a></li>
                <li class="breadcrumb-item active text-muted-ev" aria-current="page"><?php echo e($event['title']); ?></li>
            </ol>
        </nav>

        <div class="position-relative mb-4">
            <img src="<?php echo e(image_url($event['banner'], 'events/default.jpg')); ?>" alt="<?php echo e($event['title']); ?>" class="ev-event-detail-banner">
            <div class="position-absolute top-0 start-0 p-3 d-flex gap-2">
                <?php if (!empty($event['category_name'])): ?>
                    <span class="ev-badge badge-purple"><i class="fa-solid <?php echo e(category_icon($event['category_name'])); ?> me-1"></i><?php echo e($event['category_name']); ?></span>
                <?php endif; ?>
                <?php echo status_badge($event['status']); ?>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-7">
                <h1 class="display-6 fw-bold mb-3"><?php echo e($event['title']); ?></h1>

                <div class="ev-card-static p-4 mb-4">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <div class="d-flex align-items-start gap-3">
                                <div class="ev-feature-icon mb-0" style="width:42px;height:42px;font-size:1rem;">
                                    <i class="fa-solid fa-calendar-days"></i>
                                </div>
                                <div>
                                    <div class="small text-muted-ev">Date &amp; Time</div>
                                    <div class="fw-medium text-light"><?php echo e(format_event_date($event['event_date'])); ?></div>
                                    <div class="small text-accent">
                                        <?php echo e(format_event_time($event['start_time'])); ?>
                                        <?php if (!empty($event['end_time'])): ?>
                                            - <?php echo e(format_event_time($event['end_time'])); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="d-flex align-items-start gap-3">
                                <div class="ev-feature-icon mb-0" style="width:42px;height:42px;font-size:1rem;">
                                    <i class="fa-solid fa-location-dot"></i>
                                </div>
                                <div>
                                    <div class="small text-muted-ev">Venue</div>
                                    <div class="fw-medium text-light"><?php echo e($event['venue']); ?></div>
                                    <div class="small text-muted-ev"><?php echo e($event['city']); ?><?php echo !empty($event['state']) ? ', ' . e($event['state']) : ''; ?></div>
                                </div>
                            </div>
                        </div>
                        <?php if (!empty($event['address'])): ?>
                            <div class="col-sm-6">
                                <div class="d-flex align-items-start gap-3">
                                    <div class="ev-feature-icon mb-0" style="width:42px;height:42px;font-size:1rem;">
                                        <i class="fa-solid fa-map"></i>
                                    </div>
                                    <div>
                                        <div class="small text-muted-ev">Full Address</div>
                                        <div class="small text-light"><?php echo e($event['address']); ?></div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($event['organizer'])): ?>
                            <div class="col-sm-6">
                                <div class="d-flex align-items-start gap-3">
                                    <div class="ev-feature-icon mb-0" style="width:42px;height:42px;font-size:1rem;">
                                        <i class="fa-solid fa-user-tie"></i>
                                    </div>
                                    <div>
                                        <div class="small text-muted-ev">Organizer</div>
                                        <div class="fw-medium text-light"><?php echo e($event['organizer']); ?></div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="ev-card-static p-4">
                    <h2 class="h5 mb-3"><i class="fa-solid fa-align-left text-accent me-2"></i>About This Event</h2>
                    <?php if (!empty($event['short_description'])): ?>
                        <p class="text-accent mb-3"><?php echo e($event['short_description']); ?></p>
                    <?php endif; ?>
                    <div class="text-muted-ev" style="white-space: pre-line;">
                        <?php echo e($event['description']); ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="ev-card-static p-4 position-sticky" style="top: 90px;">
                    <h2 class="h5 mb-3"><i class="fa-solid fa-ticket text-accent me-2"></i>Select Tickets</h2>

                    <?php if (!$booking_open): ?>
                        <div class="ev-alert ev-alert-warning mb-3">
                            <i class="fa-solid fa-triangle-exclamation mt-1"></i>
                            <div>
                                <?php if ($event['status'] === 'cancelled'): ?>
                                    This event has been cancelled. Ticket booking is closed.
                                <?php elseif ($event['status'] === 'completed' || $is_past): ?>
                                    This event has already ended. Ticket booking is unavailable.
                                <?php elseif ($event['status'] !== 'published'): ?>
                                    This event is not currently open for booking.
                                <?php else: ?>
                                    All tickets for this event are currently sold out.
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($tickets)): ?>
                        <form id="ticketBookingForm" action="checkout.php" method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                            <input type="hidden" name="event_id" value="<?php echo (int)$event['id']; ?>">

                            <?php foreach ($tickets as $t):
                                $avail = max(0, (int)$t['available_quantity']);
                                $max_buy = min($avail, 10);
                                $sold_out = ($avail === 0 || !$booking_open);
                            ?>
                                <div class="ev-ticket-row">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <div class="fw-semibold text-light"><?php echo e($t['ticket_name']); ?></div>
                                            <?php if (!empty($t['description'])): ?>
                                                <div class="small text-muted-ev"><?php echo e($t['description']); ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-end">
                                            <div class="fw-bold text-accent"><?php echo e(money($t['price'])); ?></div>
                                            <div class="small <?php echo $avail > 0 ? 'text-muted-ev' : 'text-danger'; ?>">
                                                <?php echo $avail > 0 ? $avail . ' left' : 'Sold out'; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center pt-2 border-top" style="border-color: var(--border) !important;">
                                        <span class="small text-muted-ev">Quantity</span>
                                        <div class="ev-qty-box">
                                            <button type="button" class="qty-minus" <?php echo $sold_out ? 'disabled' : ''; ?> aria-label="Decrease quantity">
                                                <i class="fa-solid fa-minus"></i>
                                            </button>
                                            <input type="number"
                                                   name="qty[<?php echo (int)$t['id']; ?>]"
                                                   class="ticket-qty-input"
                                                   value="0"
                                                   min="0"
                                                   max="<?php echo $sold_out ? 0 : $max_buy; ?>"
                                                   data-price="<?php echo e($t['price']); ?>"
                                                   data-name="<?php echo e($t['ticket_name']); ?>"
                                                   <?php echo $sold_out ? 'disabled' : ''; ?>>
                                            <button type="button" class="qty-plus" <?php echo $sold_out ? 'disabled' : ''; ?> aria-label="Increase quantity">
                                                <i class="fa-solid fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                            <div class="p-3 rounded-3 mt-3 mb-3" style="background-color: var(--bg-secondary); border: 1px solid var(--border);">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="small text-muted-ev fw-medium">Order Summary</span>
                                    <span id="bookingCountDisplay" class="small text-accent">0 tickets</span>
                                </div>
                                <div id="bookingSummaryList">
                                    <p class="text-muted-ev small mb-0">Select ticket quantity to see your summary.</p>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-2 mt-2 border-top" style="border-color: var(--border) !important;">
                                    <span class="fw-semibold">Total</span>
                                    <span id="bookingTotalDisplay" class="h5 mb-0 text-accent fw-bold">₹0</span>
                                </div>
                            </div>

                            <?php if ($booking_open): ?>
                                <button type="submit" id="bookNowBtn" class="btn-ev-primary w-100 py-3" disabled>
                                    <i class="fa-solid fa-lock"></i>
                                    <?php echo customer_logged_in() ? 'Book Now &amp; Checkout' : 'Login to Book Tickets'; ?>
                                </button>
                                <p class="text-muted-ev small text-center mt-2 mb-0">
                                    <i class="fa-solid fa-shield-halved text-accent me-1"></i>
                                    Prices are re-verified on the server before payment.
                                </p>
                            <?php else: ?>
                                <button type="button" class="btn-ev-outline w-100 py-3" disabled>
                                    <i class="fa-solid fa-ban"></i> Booking Unavailable
                                </button>
                            <?php endif; ?>
                        </form>
                    <?php else: ?>
                        <div class="ev-empty-state py-4">
                            <i class="fa-solid fa-ticket"></i>
                            <p class="text-muted-ev small mb-0">Ticket tiers have not been added for this event yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include('footer.php'); ?>
