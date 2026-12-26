<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/../email/send_booking_email.php');

$errors = [];
$notice = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Security token mismatch. Please try again.';
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            $stmt = mysqli_prepare($conn, "SELECT id, name, email FROM users WHERE email = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "s", $email);
            mysqli_stmt_execute($stmt);
            $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($user) {
                $raw_token = bin2hex(random_bytes(32));
                $token_hash = hash('sha256', $raw_token);
                $expires_at = date('Y-m-d H:i:s', time() + 3600);
                $uid = (int)$user['id'];

                $inv = mysqli_prepare($conn, "UPDATE password_resets SET used = 1 WHERE user_id = ? AND used = 0");
                mysqli_stmt_bind_param($inv, "i", $uid);
                mysqli_stmt_execute($inv);
                mysqli_stmt_close($inv);

                $ins = mysqli_prepare($conn, "INSERT INTO password_resets (user_id, token_hash, expires_at, used) VALUES (?, ?, ?, 0)");
                mysqli_stmt_bind_param($ins, "iss", $uid, $token_hash, $expires_at);
                mysqli_stmt_execute($ins);
                mysqli_stmt_close($ins);

                $reset_link = site_base_url() . '/INDEX/reset_password.php?token=' . urlencode($raw_token);
                $mail_res = send_password_reset_email($user['email'], $user['name'], $reset_link);

                if (!$mail_res['ok']) {
                    $notice = 'SMTP email is not configured yet, so no reset email could be delivered. Configure email/email_config.local.php to enable password reset emails.';
                } else {
                    $notice = 'If an account matches that email, a password reset link has been sent.';
                }
            } else {
                $notice = 'If an account matches that email, a password reset link has been sent.';
            }
        }
    }
}

$page_title = 'Forgot Password';
include('header.php');
?>

<div class="ev-auth-wrap">
    <div class="ev-auth-card">
        <div class="text-center mb-4">
            <div class="ev-feature-icon mx-auto mb-3"><i class="fa-solid fa-key"></i></div>
            <h1 class="h3 fw-bold mb-1">Forgot Password?</h1>
            <p class="text-muted-ev small mb-0">Enter your email address and we will send you a password reset link.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="ev-alert ev-alert-danger">
                <i class="fa-solid fa-circle-exclamation mt-1"></i>
                <div><?php echo e(implode(' ', $errors)); ?></div>
            </div>
        <?php endif; ?>

        <?php if ($notice !== ''): ?>
            <div class="ev-alert ev-alert-info">
                <i class="fa-solid fa-circle-info mt-1"></i>
                <div><?php echo e($notice); ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" action="forgot_password.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <div class="mb-4">
                <label class="ev-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-control ev-input" value="<?php echo e($email); ?>" placeholder="you@example.com" required>
            </div>
            <button type="submit" class="btn-ev-primary w-100 py-3">
                <i class="fa-solid fa-paper-plane"></i> Send Reset Link
            </button>
        </form>

        <p class="text-center text-muted-ev small mt-4 mb-0">
            Remembered your password? <a href="login.php">Back to login</a>
        </p>
    </div>
</div>

<?php include('footer.php'); ?>
