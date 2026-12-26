<?php
include_once(__DIR__ . '/../eventora_db/functions.php');

$verify_token = trim((string)($_GET['verify'] ?? ''));
if ($verify_token !== '') {
    $vstmt = mysqli_prepare($conn, "
        SELECT b.booking_code, b.total_tickets, b.booking_status, b.payment_status,
               e.title AS event_title, e.event_date, e.start_time, e.venue, e.city
        FROM bookings b
        INNER JOIN events e ON e.id = b.event_id
        WHERE b.qr_token = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($vstmt, "s", $verify_token);
    mysqli_stmt_execute($vstmt);
    $verified = mysqli_fetch_assoc(mysqli_stmt_get_result($vstmt));
    mysqli_stmt_close($vstmt);

    $page_title = 'Ticket Verification';
    include('header.php');
    ?>
    <section class="ev-section">
        <div class="container">
            <div class="ev-card-static p-4 p-md-5 text-center mx-auto" style="max-width:560px;">
                <?php if ($verified && $verified['booking_status'] === 'confirmed'): ?>
                    <div class="ev-feature-icon mx-auto mb-3" style="background:rgba(52,211,153,0.14);border-color:rgba(52,211,153,0.4);color:#34D399;">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <h1 class="h3 fw-bold mb-2">Valid Ticket</h1>
                    <p class="text-muted-ev mb-4">This EVENTORA digital pass is confirmed and active.</p>
                    <div class="p-3 rounded-3 text-start small" style="background:var(--bg-secondary);border:1px solid var(--border);">
                        <div class="d-flex justify-content-between mb-2"><span class="text-muted-ev">Booking Code</span><strong class="text-accent"><?php echo e($verified['booking_code']); ?></strong></div>
                        <div class="d-flex justify-content-between mb-2"><span class="text-muted-ev">Event</span><span class="text-light"><?php echo e($verified['event_title']); ?></span></div>
                        <div class="d-flex justify-content-between mb-2"><span class="text-muted-ev">Date</span><span class="text-light"><?php echo e(format_event_date($verified['event_date'])); ?></span></div>
                        <div class="d-flex justify-content-between mb-2"><span class="text-muted-ev">Venue</span><span class="text-light"><?php echo e($verified['venue']); ?>, <?php echo e($verified['city']); ?></span></div>
                        <div class="d-flex justify-content-between"><span class="text-muted-ev">Tickets</span><span class="text-light"><?php echo (int)$verified['total_tickets']; ?></span></div>
                    </div>
                <?php else: ?>
                    <div class="ev-feature-icon mx-auto mb-3" style="background:rgba(248,113,113,0.14);border-color:rgba(248,113,113,0.4);color:#F87171;">
                        <i class="fa-solid fa-circle-xmark"></i>
                    </div>
                    <h1 class="h3 fw-bold mb-2">Invalid or Inactive Ticket</h1>
                    <p class="text-muted-ev mb-0">This QR code does not match an active confirmed booking.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    include('footer.php');
    exit;
}

require_customer();

$booking_id = (int)($_GET['id'] ?? 0);
$user_id = current_customer_id();

$stmt = mysqli_prepare($conn, "
    SELECT b.*, e.title AS event_title, e.banner, e.event_date, e.start_time, e.end_time, e.venue, e.address, e.city, e.organizer,
           p.id AS payment_row_id, p.razorpay_order_id, p.razorpay_payment_id, p.payment_method, p.payment_status AS pmt_status
    FROM bookings b
    INNER JOIN events e ON e.id = b.event_id
    LEFT JOIN payments p ON p.booking_id = b.id
    WHERE b.id = ? AND b.user_id = ?
    ORDER BY p.id DESC
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $booking_id, $user_id);
mysqli_stmt_execute($stmt);
$booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$booking) {
    set_flash('danger', 'Booking not found or access denied.');
    redirect_to('my_bookings.php');
}

$tstmt = mysqli_prepare($conn, "SELECT ticket_name, quantity, unit_price, subtotal FROM booking_tickets WHERE booking_id = ?");
mysqli_stmt_bind_param($tstmt, "i", $booking_id);
mysqli_stmt_execute($tstmt);
$tres = mysqli_stmt_get_result($tstmt);
$ticket_lines = [];
while ($row = mysqli_fetch_assoc($tres)) {
    $ticket_lines[] = $row;
}
mysqli_stmt_close($tstmt);

$rstmt = mysqli_prepare($conn, "SELECT * FROM refunds WHERE booking_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1");
mysqli_stmt_bind_param($rstmt, "ii", $booking_id, $user_id);
mysqli_stmt_execute($rstmt);
$refund = mysqli_fetch_assoc(mysqli_stmt_get_result($rstmt));
mysqli_stmt_close($rstmt);

$is_confirmed = ($booking['booking_status'] === 'confirmed' && $booking['payment_status'] === 'paid');
$can_request_refund = $is_confirmed && !$refund && !empty($booking['payment_row_id']);

$qr_data_uri = '';
if ($is_confirmed && !empty($booking['qr_token'])) {
    $verify_url = site_base_url() . '/INDEX/booking_details.php?verify=' . $booking['qr_token'];
    $qr_data_uri = generate_qr_data_uri($verify_url);
}

$page_title = 'Booking ' . $booking['booking_code'];
include('header.php');
?>

<section class="ev-page-banner">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <div class="ev-eyebrow"><i class="fa-solid fa-receipt"></i> Booking Details</div>
                <h1 class="h2 fw-bold mb-1"><?php echo e($booking['booking_code']); ?></h1>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <?php echo status_badge($booking['booking_status']); ?>
                    <?php echo status_badge($booking['payment_status']); ?>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="my_bookings.php" class="btn-ev-outline py-2 px-3"><i class="fa-solid fa-arrow-left"></i> Back</a>
                <?php if ($is_confirmed): ?>
                    <a href="download_ticket.php?id=<?php echo (int)$booking['id']; ?>" class="btn-ev-primary py-2 px-3">
                        <i class="fa-solid fa-download"></i> Download Ticket
                    </a>
                    <a href="download_invoice.php?id=<?php echo (int)$booking['id']; ?>" class="btn-ev-outline py-2 px-3">
                        <i class="fa-solid fa-file-invoice"></i> Download Invoice
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<section class="ev-section">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="ev-card-static p-4 mb-4">
                    <h2 class="h5 mb-3"><i class="fa-solid fa-calendar-days text-accent me-2"></i>Event Information</h2>
                    <div class="d-flex flex-column flex-sm-row gap-3">
                        <img src="<?php echo e(image_url($booking['banner'], 'events/default.jpg')); ?>" alt="<?php echo e($booking['event_title']); ?>" style="width:170px;height:115px;object-fit:cover;border-radius:10px;border:1px solid var(--border);">
                        <div>
                            <h3 class="h5 mb-2"><?php echo e($booking['event_title']); ?></h3>
                            <div class="small text-muted-ev mb-1"><i class="fa-solid fa-calendar-day text-accent me-2"></i><?php echo e(format_event_date($booking['event_date'])); ?> &bull; <?php echo e(format_event_time($booking['start_time'])); ?></div>
                            <div class="small text-muted-ev mb-1"><i class="fa-solid fa-location-dot text-accent me-2"></i><?php echo e($booking['venue']); ?>, <?php echo e($booking['city']); ?></div>
                            <?php if (!empty($booking['organizer'])): ?>
                                <div class="small text-muted-ev"><i class="fa-solid fa-user-tie text-accent me-2"></i>Organized by <?php echo e($booking['organizer']); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="ev-card-static p-4 mb-4">
                    <h2 class="h5 mb-3"><i class="fa-solid fa-ticket text-accent me-2"></i>Ticket Breakdown</h2>
                    <div class="table-responsive">
                        <table class="ev-table">
                            <thead>
                                <tr>
                                    <th>Ticket Type</th>
                                    <th class="text-center">Quantity</th>
                                    <th class="text-end">Unit Price</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($ticket_lines as $tl): ?>
                                    <tr>
                                        <td><?php echo e($tl['ticket_name']); ?></td>
                                        <td class="text-center"><?php echo (int)$tl['quantity']; ?></td>
                                        <td class="text-end"><?php echo e(money($tl['unit_price'])); ?></td>
                                        <td class="text-end fw-semibold"><?php echo e(money($tl['subtotal'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-3 mt-2">
                        <span class="fw-semibold">Total Amount</span>
                        <span class="h4 mb-0 text-accent fw-bold"><?php echo e(money($booking['total_amount'])); ?></span>
                    </div>
                </div>

                <div class="ev-card-static p-4 mb-4">
                    <h2 class="h5 mb-3"><i class="fa-solid fa-credit-card text-accent me-2"></i>Payment Information</h2>
                    <div class="row g-3 small">
                        <div class="col-sm-6">
                            <div class="text-muted-ev">Razorpay Order ID</div>
                            <div class="text-light"><?php echo e($booking['razorpay_order_id'] ?: '—'); ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-muted-ev">Razorpay Payment ID</div>
                            <div class="text-light"><?php echo e($booking['razorpay_payment_id'] ?: '—'); ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-muted-ev">Payment Method</div>
                            <div class="text-light text-uppercase"><?php echo e($booking['payment_method'] ?: '—'); ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-muted-ev">Booking Date</div>
                            <div class="text-light"><?php echo e(date('d M Y, g:i A', strtotime($booking['created_at']))); ?></div>
                        </div>
                    </div>
                </div>

                <?php if ($refund): ?>
                    <div class="ev-card-static p-4">
                        <h2 class="h5 mb-3"><i class="fa-solid fa-rotate-left text-accent me-2"></i>Cancellation / Refund Request</h2>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="small text-muted-ev">Status:</span>
                            <?php echo status_badge($refund['refund_status']); ?>
                            <span class="small text-muted-ev ms-auto">Amount: <strong class="text-light"><?php echo e(money($refund['refund_amount'])); ?></strong></span>
                        </div>
                        <div class="small text-muted-ev mb-1">Reason: <span class="text-light"><?php echo e($refund['reason']); ?></span></div>
                        <?php if (!empty($refund['razorpay_refund_id'])): ?>
                            <div class="small text-muted-ev mb-1">Refund Reference: <span class="text-accent"><?php echo e($refund['razorpay_refund_id']); ?></span></div>
                        <?php endif; ?>
                        <?php if (!empty($refund['admin_note'])): ?>
                            <div class="small text-muted-ev">Admin Note: <span class="text-light"><?php echo e($refund['admin_note']); ?></span></div>
                        <?php endif; ?>
                    </div>
                <?php elseif ($can_request_refund): ?>
                    <div class="ev-card-static p-4">
                        <h2 class="h5 mb-2"><i class="fa-solid fa-rotate-left text-accent me-2"></i>Request Cancellation / Refund</h2>
                        <p class="small text-muted-ev mb-3">
                            Requests are reviewed by the EVENTORA team according to the event cancellation policy. Submitting a request does not guarantee an automatic refund.
                        </p>
                        <form method="POST" action="cancel_booking.php">
                            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                            <input type="hidden" name="booking_id" value="<?php echo (int)$booking['id']; ?>">
                            <div class="mb-3">
                                <label class="ev-label" for="reason">Reason for Cancellation</label>
                                <textarea name="reason" id="reason" rows="3" class="form-control ev-input" placeholder="Briefly explain why you are requesting a cancellation..." required></textarea>
                            </div>
                            <button type="submit" class="btn-ev-danger" data-confirm="Submit cancellation/refund request for this booking?">
                                <i class="fa-solid fa-paper-plane"></i> Submit Refund Request
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-lg-4">
                <div class="ev-card-static p-4 text-center">
                    <h2 class="h5 mb-3"><i class="fa-solid fa-qrcode text-accent me-2"></i>Digital QR Ticket</h2>
                    <?php if ($is_confirmed && $qr_data_uri !== ''): ?>
                        <div class="ev-qr-card mb-3">
                            <img src="<?php echo e($qr_data_uri); ?>" alt="Booking QR Code" style="width:190px;height:190px;">
                        </div>
                        <div class="fw-bold text-accent mb-1"><?php echo e($booking['booking_code']); ?></div>
                        <p class="small text-muted-ev mb-3">Show this QR code at the venue entrance for quick check-in. No personal data is stored inside the QR.</p>
                        <a href="download_ticket.php?id=<?php echo (int)$booking['id']; ?>" class="btn-ev-primary w-100 py-2">
                            <i class="fa-solid fa-download"></i> Save PDF Ticket
                        </a>
                    <?php else: ?>
                        <div class="ev-empty-state py-4">
                            <i class="fa-solid fa-lock"></i>
                            <p class="small text-muted-ev mb-0">QR ticket is issued once payment is verified and booking is confirmed.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include('footer.php'); ?>
