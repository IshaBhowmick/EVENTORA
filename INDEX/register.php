<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/../email/send_registration_email.php');
include_once(__DIR__ . '/google_oauth_config.php');

if (customer_logged_in()) {
    redirect_to('index.php');
}

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Security token mismatch. Please refresh and try again.';
    } else {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $confirm_password = (string)($_POST['confirm_password'] ?? '');
        $terms = isset($_POST['terms']);

        if ($name === '' || strlen($name) < 2) {
            $errors[] = 'Full name must be at least 2 characters.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }
        if ($password !== $confirm_password) {
            $errors[] = 'Password and confirm password do not match.';
        }
        if (!$terms) {
            $errors[] = 'You must agree to the Terms and Conditions.';
        }

        if (empty($errors)) {
            $chk = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
            mysqli_stmt_bind_param($chk, "s", $email);
            mysqli_stmt_execute($chk);
            $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($chk));
            mysqli_stmt_close($chk);

            if ($exists) {
                $errors[] = 'An account with this email address already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($conn, "INSERT INTO users (name, email, password, is_verified) VALUES (?, ?, ?, 1)");
                mysqli_stmt_bind_param($stmt, "sss", $name, $email, $hash);
                $ok = mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                if ($ok) {
                    send_registration_email($email, $name);
                    set_flash('success', 'Account created successfully! Please log in with your email and password.');
                    redirect_to('login.php?type=user');
                } else {
                    $errors[] = 'Registration failed. Please try again.';
                }
            }
        }
    }
}

$page_title = 'Create Account';
include('header.php');
?>

<div class="ev-auth-wrap">
    <div class="ev-auth-card">
        <div class="text-center mb-4">
            <div class="ev-feature-icon mx-auto mb-3"><i class="fa-solid fa-user-plus"></i></div>
            <h1 class="h3 fw-bold mb-1">Create Your Account</h1>
            <p class="text-muted-ev small mb-0">Join EVENTORA to book experiences and manage tickets.</p>
        </div>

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

        <form method="POST" action="register.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

            <div class="mb-3">
                <label class="ev-label" for="name">Full Name</label>
                <input type="text" id="name" name="name" class="form-control ev-input" value="<?php echo e($name); ?>" placeholder="Enter your full name" required>
            </div>

            <div class="mb-3">
                <label class="ev-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-control ev-input" value="<?php echo e($email); ?>" placeholder="you@example.com" required>
            </div>

            <div class="mb-3">
                <label class="ev-label" for="password">Password</label>
                <div class="input-group">
                    <input type="password" id="password" name="password" class="form-control ev-input" placeholder="Minimum 8 characters" required>
                    <button type="button" class="btn-ev-outline toggle-password px-3" data-target="password" aria-label="Toggle password">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
            </div>

            <div class="mb-3">
                <label class="ev-label" for="confirm_password">Confirm Password</label>
                <div class="input-group">
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control ev-input" placeholder="Re-enter your password" required>
                    <button type="button" class="btn-ev-outline toggle-password px-3" data-target="confirm_password" aria-label="Toggle password">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
            </div>

            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox" value="1" id="terms" name="terms" required>
                <label class="form-check-label small text-muted-ev" for="terms">
                    I agree to the <a href="about.php#policies">Terms &amp; Conditions</a> and <a href="about.php#policies">Privacy Policy</a>.
                </label>
            </div>

            <button type="submit" class="btn-ev-primary w-100 py-3">
                <i class="fa-solid fa-user-check"></i> Create Account
            </button>
        </form>

        <div class="ev-divider">OR</div>

        <a href="google_oauth.php?action=login" class="ev-google-btn">
            <i class="fa-brands fa-google text-accent"></i> Continue with Google
        </a>

        <p class="text-center text-muted-ev small mt-4 mb-0">
            Already have an account? <a href="login.php?type=user" class="fw-medium">Login</a>
        </p>
    </div>
</div>

<?php include('footer.php'); ?>
