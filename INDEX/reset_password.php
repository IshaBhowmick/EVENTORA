<?php
include_once(__DIR__ . '/../eventora_db/functions.php');

$raw_token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$errors = [];
$valid_row = null;

if ($raw_token !== '') {
    $token_hash = hash('sha256', $raw_token);
    $stmt = mysqli_prepare($conn, "
        SELECT pr.id, pr.user_id, pr.expires_at, pr.used
        FROM password_resets pr
        WHERE pr.token_hash = ? AND pr.used = 0 AND pr.expires_at > NOW()
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "s", $token_hash);
    mysqli_stmt_execute($stmt);
    $valid_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_row) {
    if (!csrf_check()) {
        $errors[] = 'Security token mismatch. Please refresh and try again.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $uid = (int)$valid_row['user_id'];
            $prid = (int)$valid_row['id'];

            mysqli_begin_transaction($conn);
            $upd_u = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd_u, "si", $hash, $uid);
            mysqli_stmt_execute($upd_u);
            mysqli_stmt_close($upd_u);

            $upd_p = mysqli_prepare($conn, "UPDATE password_resets SET used = 1 WHERE id = ?");
            mysqli_stmt_bind_param($upd_p, "i", $prid);
            mysqli_stmt_execute($upd_p);
            mysqli_stmt_close($upd_p);
            mysqli_commit($conn);

            set_flash('success', 'Your password has been reset successfully. Please log in.');
            redirect_to('login.php');
        }
    }
}

$page_title = 'Reset Password';
include('header.php');
?>

<div class="ev-auth-wrap">
    <div class="ev-auth-card">
        <div class="text-center mb-4">
            <div class="ev-feature-icon mx-auto mb-3"><i class="fa-solid fa-lock"></i></div>
            <h1 class="h3 fw-bold mb-1">Reset Password</h1>
            <p class="text-muted-ev small mb-0">Choose a strong new password for your account.</p>
        </div>

        <?php if (!$valid_row): ?>
            <div class="ev-alert ev-alert-danger">
                <i class="fa-solid fa-circle-exclamation mt-1"></i>
                <div>This password reset link is invalid or has expired.</div>
            </div>
            <a href="forgot_password.php" class="btn-ev-primary w-100 py-3">
                <i class="fa-solid fa-rotate-right"></i> Request a New Link
            </a>
        <?php else: ?>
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

            <form method="POST" action="reset_password.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="token" value="<?php echo e($raw_token); ?>">
                <div class="mb-3">
                    <label class="ev-label" for="password">New Password</label>
                    <input type="password" id="password" name="password" class="form-control ev-input" placeholder="Minimum 8 characters" required>
                </div>
                <div class="mb-4">
                    <label class="ev-label" for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control ev-input" placeholder="Re-enter new password" required>
                </div>
                <button type="submit" class="btn-ev-primary w-100 py-3">
                    <i class="fa-solid fa-check"></i> Save New Password
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php include('footer.php'); ?>
