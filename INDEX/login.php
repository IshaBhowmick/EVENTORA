<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/google_oauth_config.php');

$requested_type = ($_GET['type'] ?? $_POST['login_type'] ?? 'user') === 'admin' ? 'admin' : 'user';

if ($requested_type === 'user' && customer_logged_in() && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}
if ($requested_type === 'admin' && admin_logged_in() && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('../eventora_db/dashboard.php');
}

$count_res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM admins");
$admin_count = (int)(mysqli_fetch_assoc($count_res)['total'] ?? 0);

$errors = [];
$login_type = $requested_type;
$email = '';

if (!empty($_COOKIE['eventora_remember_email'])) {
    $email = (string)$_COOKIE['eventora_remember_email'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Security token mismatch. Please refresh and try again.';
    } else {
        $login_type = ($_POST['login_type'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $remember = isset($_POST['remember']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($password === '') {
            $errors[] = 'Please enter your password.';
        }

        if (empty($errors)) {
            if ($login_type === 'admin') {
                $stmt = mysqli_prepare($conn, "SELECT id, name, email, password FROM admins WHERE email = ? LIMIT 1");
                mysqli_stmt_bind_param($stmt, "s", $email);
                mysqli_stmt_execute($stmt);
                $admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);

                if (!$admin || !password_verify($password, $admin['password'])) {
                    $errors[] = 'Invalid administrator email or password.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['admin_id'] = (int)$admin['id'];
                    $_SESSION['admin_name'] = $admin['name'];
                    $_SESSION['admin_email'] = $admin['email'];

                    if ($remember) {
                        setcookie('eventora_remember_email', $admin['email'], [
                            'expires' => time() + (30 * 24 * 60 * 60),
                            'path' => '/',
                            'httponly' => true,
                            'samesite' => 'Lax'
                        ]);
                    } else {
                        setcookie('eventora_remember_email', '', time() - 3600, '/');
                    }

                    set_flash('success', 'Welcome back, ' . $admin['name'] . '.');
                    redirect_to('../eventora_db/dashboard.php');
                }
            } else {
                $stmt = mysqli_prepare($conn, "SELECT id, name, email, password, google_id FROM users WHERE email = ? LIMIT 1");
                mysqli_stmt_bind_param($stmt, "s", $email);
                mysqli_stmt_execute($stmt);
                $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);

                if (!$user) {
                    $errors[] = 'Invalid email or password.';
                } elseif (empty($user['password']) && !empty($user['google_id'])) {
                    $errors[] = 'This account uses Google Sign-In. Please click "Continue with Google".';
                } elseif (!password_verify($password, $user['password'])) {
                    $errors[] = 'Invalid email or password.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['user_email'] = $user['email'];

                    if ($remember) {
                        setcookie('eventora_remember_email', $user['email'], [
                            'expires' => time() + (30 * 24 * 60 * 60),
                            'path' => '/',
                            'httponly' => true,
                            'samesite' => 'Lax'
                        ]);
                    } else {
                        setcookie('eventora_remember_email', '', time() - 3600, '/');
                    }

                    $target = $_SESSION['redirect_after_login'] ?? 'index.php';
                    unset($_SESSION['redirect_after_login']);
                    if (stripos($target, 'http://') === 0 || stripos($target, 'https://') === 0 || strpos($target, '//') === 0) {
                        $target = 'index.php';
                    }

                    set_flash('success', 'Welcome back, ' . explode(' ', $user['name'])[0] . '!');
                    redirect_to($target);
                }
            }
        }
    }
}

$is_admin_mode = ($login_type === 'admin');
$page_title = $is_admin_mode ? 'Admin Login' : 'Login';
include('header.php');
?>

<div class="ev-auth-wrap">
    <div class="ev-auth-card">
        <div class="text-center mb-4">
            <div class="ev-feature-icon mx-auto mb-3" id="loginIconWrap">
                <i class="fa-solid <?php echo $is_admin_mode ? 'fa-shield-halved' : 'fa-user'; ?>" id="loginRoleIcon"></i>
            </div>
            <h1 class="h3 fw-bold mb-1" id="loginHeading"><?php echo $is_admin_mode ? 'Admin Login' : 'Welcome Back'; ?></h1>
            <p class="text-muted-ev small mb-0" id="loginSubtitle">
                <?php echo $is_admin_mode ? 'Sign in to manage events, bookings, payments, and refunds.' : 'Log in to access your tickets and bookings.'; ?>
            </p>
        </div>

        <div id="adminSetupNotice" class="ev-alert ev-alert-warning <?php echo ($is_admin_mode && $admin_count === 0) ? '' : 'd-none'; ?>">
            <i class="fa-solid fa-triangle-exclamation mt-1"></i>
            <div>No admin account exists yet. <a href="../eventora_db/admin_setup.php" class="fw-semibold">Run first-time admin setup</a>.</div>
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

        <form method="POST" action="login.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

            <div class="mb-3">
                <label class="ev-label" for="login_type">Select Login Type</label>
                <div class="input-group">
                    <span class="input-group-text" style="background-color: var(--bg-secondary); border: 1px solid var(--border); color: var(--accent); border-radius: 10px 0 0 10px;">
                        <i class="fa-solid <?php echo $is_admin_mode ? 'fa-shield-halved' : 'fa-user'; ?>" id="selectRoleIcon"></i>
                    </span>
                    <select id="login_type" name="login_type" class="form-select ev-input" style="border-radius: 0 10px 10px 0;">
                        <option value="user" <?php echo !$is_admin_mode ? 'selected' : ''; ?>>User Login</option>
                        <option value="admin" <?php echo $is_admin_mode ? 'selected' : ''; ?>>Admin Login</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="ev-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-control ev-input" value="<?php echo e($email); ?>" placeholder="<?php echo $is_admin_mode ? 'admin@eventora.in' : 'you@example.com'; ?>" required>
            </div>

            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label class="ev-label mb-0" for="password">Password</label>
                    <a href="forgot_password.php" class="small <?php echo $is_admin_mode ? 'd-none' : ''; ?>" id="forgotPasswordLink">Forgot password?</a>
                </div>
                <div class="input-group">
                    <input type="password" id="password" name="password" class="form-control ev-input" placeholder="Enter your password" required>
                    <button type="button" class="btn-ev-outline toggle-password px-3" data-target="password" aria-label="Toggle password">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
            </div>

            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox" value="1" id="remember" name="remember" <?php echo !empty($_COOKIE['eventora_remember_email']) ? 'checked' : ''; ?>>
                <label class="form-check-label small text-muted-ev" for="remember">Remember me</label>
            </div>

            <button type="submit" class="btn-ev-primary w-100 py-3" id="loginSubmitBtn">
                <i class="fa-solid <?php echo $is_admin_mode ? 'fa-shield-halved' : 'fa-right-to-bracket'; ?>" id="loginBtnIcon"></i>
                <span id="loginBtnText"><?php echo $is_admin_mode ? 'Login as Admin' : 'Login as User'; ?></span>
            </button>
        </form>

        <div id="userOnlyOptions" class="<?php echo $is_admin_mode ? 'd-none' : ''; ?>">
            <div class="ev-divider">OR</div>

            <a href="google_oauth.php?action=login" class="ev-google-btn">
                <i class="fa-brands fa-google text-accent"></i> Continue with Google
            </a>

            <p class="text-center text-muted-ev small mt-4 mb-0">
                New to EVENTORA? <a href="register.php" class="fw-medium">Register Now</a>
            </p>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roleSelect = document.getElementById('login_type');
    const roleIcon = document.getElementById('loginRoleIcon');
    const selectRoleIcon = document.getElementById('selectRoleIcon');
    const heading = document.getElementById('loginHeading');
    const subtitle = document.getElementById('loginSubtitle');
    const emailInput = document.getElementById('email');
    const forgotLink = document.getElementById('forgotPasswordLink');
    const userOptions = document.getElementById('userOnlyOptions');
    const btnIcon = document.getElementById('loginBtnIcon');
    const btnText = document.getElementById('loginBtnText');
    const adminNotice = document.getElementById('adminSetupNotice');
    const adminCount = <?php echo (int)$admin_count; ?>;

    function updateLoginRole() {
        const isAdmin = roleSelect.value === 'admin';
        roleIcon.className = 'fa-solid ' + (isAdmin ? 'fa-shield-halved' : 'fa-user');
        selectRoleIcon.className = 'fa-solid ' + (isAdmin ? 'fa-shield-halved' : 'fa-user');
        heading.textContent = isAdmin ? 'Admin Login' : 'Welcome Back';
        subtitle.textContent = isAdmin
            ? 'Sign in to manage events, bookings, payments, and refunds.'
            : 'Log in to access your tickets and bookings.';
        emailInput.placeholder = isAdmin ? 'admin@eventora.in' : 'you@example.com';
        btnIcon.className = 'fa-solid ' + (isAdmin ? 'fa-shield-halved' : 'fa-right-to-bracket');
        btnText.textContent = isAdmin ? 'Login as Admin' : 'Login as User';
        forgotLink.classList.toggle('d-none', isAdmin);
        userOptions.classList.toggle('d-none', isAdmin);
        if (adminNotice) {
            adminNotice.classList.toggle('d-none', !(isAdmin && adminCount === 0));
        }
    }

    roleSelect.addEventListener('change', updateLoginRole);
    updateLoginRole();
});
</script>

<?php include('footer.php'); ?>
