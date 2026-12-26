<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/../email/send_booking_email.php');

$errors = [];
$name = '';
$email = '';
$subject = '';
$message = '';

if (customer_logged_in()) {
    $u = get_user_by_id($conn, current_customer_id());
    if ($u) {
        $name = $u['name'];
        $email = $u['email'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $message = trim((string)($_POST['message'] ?? ''));

        if ($name === '' || strlen($name) < 2) {
            $errors[] = 'Please enter your full name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($subject === '' || strlen($subject) < 3) {
            $errors[] = 'Please enter a subject.';
        }
        if ($message === '' || strlen($message) < 10) {
            $errors[] = 'Please enter a message (at least 10 characters).';
        }

        if (empty($errors)) {
            $stmt = mysqli_prepare($conn, "INSERT INTO contact_messages (name, email, subject, message, status) VALUES (?, ?, ?, ?, 'unread')");
            mysqli_stmt_bind_param($stmt, "ssss", $name, $email, $subject, $message);
            $saved = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($saved) {
                $mail_res = send_contact_admin_email($name, $email, $subject, $message);
                if ($mail_res['ok']) {
                    set_flash('success', 'Thank you! Your message has been sent and our team has been notified.');
                } else {
                    set_flash('success', 'Thank you! Your message has been saved. Our support team will review it soon.');
                }
                redirect_to('contact.php');
            } else {
                $errors[] = 'Could not save your message right now. Please try again.';
            }
        }
    }
}

$page_title = 'Contact Us';
include('header.php');
?>

<section class="ev-page-banner">
    <div class="container">
        <div class="ev-eyebrow"><i class="fa-solid fa-envelope"></i> Get In Touch</div>
        <h1 class="display-6 fw-bold mb-2">Contact EVENTORA</h1>
        <p class="text-muted-ev mb-0">Questions about bookings, refunds, or hosting an event? We are here to help.</p>
    </div>
</section>

<section class="ev-section">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="ev-card-static p-4 h-100">
                    <h2 class="h4 mb-3">Reach Out To Us</h2>
                    <p class="text-muted-ev small mb-4">
                        Our support desk responds to customer inquiries, organizer partnerships, and payment assistance requests during business hours.
                    </p>

                    <div class="d-flex gap-3 mb-4">
                        <div class="ev-feature-icon mb-0 flex-shrink-0" style="width:44px;height:44px;font-size:1rem;">
                            <i class="fa-solid fa-envelope"></i>
                        </div>
                        <div>
                            <div class="small text-muted-ev">Email Address</div>
                            <div class="fw-medium text-light">support@eventora.in</div>
                        </div>
                    </div>

                    <div class="d-flex gap-3 mb-4">
                        <div class="ev-feature-icon mb-0 flex-shrink-0" style="width:44px;height:44px;font-size:1rem;">
                            <i class="fa-solid fa-phone"></i>
                        </div>
                        <div>
                            <div class="small text-muted-ev">Phone Number</div>
                            <div class="fw-medium text-light">+91 98765 43210</div>
                        </div>
                    </div>

                    <div class="d-flex gap-3 mb-4">
                        <div class="ev-feature-icon mb-0 flex-shrink-0" style="width:44px;height:44px;font-size:1rem;">
                            <i class="fa-solid fa-location-dot"></i>
                        </div>
                        <div>
                            <div class="small text-muted-ev">Office Address</div>
                            <div class="fw-medium text-light">42 Indiranagar 100 Feet Road, Bengaluru, Karnataka 560038</div>
                        </div>
                    </div>

                    <div class="d-flex gap-3">
                        <div class="ev-feature-icon mb-0 flex-shrink-0" style="width:44px;height:44px;font-size:1rem;">
                            <i class="fa-solid fa-clock"></i>
                        </div>
                        <div>
                            <div class="small text-muted-ev">Support Hours</div>
                            <div class="fw-medium text-light">Monday – Saturday, 9:30 AM to 7:00 PM IST</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="ev-card-static p-4 p-md-5">
                    <h2 class="h4 mb-3">Send Us a Message</h2>

                    <?php if (!empty($errors)): ?>
                        <div class="ev-alert ev-alert-danger">
                            <i class="fa-solid fa-circle-exclamation mt-1"></i>
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $err): ?>
                                    <li><?php echo e($err); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="contact.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="ev-label" for="name">Full Name</label>
                                <input type="text" id="name" name="name" class="form-control ev-input" value="<?php echo e($name); ?>" placeholder="Enter your name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="ev-label" for="email">Email Address</label>
                                <input type="email" id="email" name="email" class="form-control ev-input" value="<?php echo e($email); ?>" placeholder="you@example.com" required>
                            </div>
                            <div class="col-12">
                                <label class="ev-label" for="subject">Subject</label>
                                <input type="text" id="subject" name="subject" class="form-control ev-input" value="<?php echo e($subject); ?>" placeholder="How can we help?" required>
                            </div>
                            <div class="col-12">
                                <label class="ev-label" for="message">Message</label>
                                <textarea id="message" name="message" rows="5" class="form-control ev-input" placeholder="Write your message here..." required><?php echo e($message); ?></textarea>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn-ev-primary px-4 py-3">
                                    <i class="fa-solid fa-paper-plane"></i> Send Message
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include('footer.php'); ?>
