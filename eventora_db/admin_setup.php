<?php
include_once(__DIR__ . '/functions.php');

$count_res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM admins");
$admin_count = (int)(mysqli_fetch_assoc($count_res)['total'] ?? 0);

if ($admin_count > 0) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Setup Locked | EVENTORA Admin</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
        <link href="../INDEX/style.css" rel="stylesheet">
    </head>
    <body>
    <div class="ev-auth-wrap">
        <div class="ev-auth-card text-center">
            <div class="ev-feature-icon mx-auto mb-3"><i class="fa-solid fa-lock"></i></div>
            <h1 class="h4 fw-bold mb-2">Admin Setup Disabled</h1>
            <p class="text-muted-ev small mb-4">An administrator account already exists. Public setup is permanently locked for security.</p>
            <a href="../INDEX/login.php?type=admin" class="btn-ev-primary w-100 py-2"><i class="fa-solid fa-right-to-bracket"></i> Go to Admin Login</a>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Security token mismatch. Please try again.';
    } else {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if ($name === '' || strlen($name) < 2) {
            $errors[] = 'Please enter the admin name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "INSERT INTO admins (name, email, password) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "sss", $name, $email, $hash);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($ok) {
                set_flash('success', 'First admin account created successfully! Please log in.');
                redirect_to('../INDEX/login.php?type=admin');
            } else {
                $errors[] = 'Could not create admin account.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>First-Time Admin Setup | EVENTORA</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="../INDEX/style.css" rel="stylesheet">
</head>
<body>
<div class="ev-auth-wrap">
    <div class="ev-auth-card">
        <div class="text-center mb-4">
            <div class="ev-feature-icon mx-auto mb-3"><i class="fa-solid fa-user-shield"></i></div>
            <h1 class="h3 fw-bold mb-1">Admin Setup</h1>
            <p class="text-muted-ev small mb-0">Create the first EVENTORA administrator account. This page locks automatically afterward.</p>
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

        <form method="POST" action="admin_setup.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <div class="mb-3">
                <label class="ev-label" for="name">Admin Name</label>
                <input type="text" id="name" name="name" class="form-control ev-input" value="<?php echo e($name); ?>" required>
            </div>
            <div class="mb-3">
                <label class="ev-label" for="email">Admin Email</label>
                <input type="email" id="email" name="email" class="form-control ev-input" value="<?php echo e($email); ?>" required>
            </div>
            <div class="mb-3">
                <label class="ev-label" for="password">Password</label>
                <input type="password" id="password" name="password" class="form-control ev-input" placeholder="Minimum 8 characters" required>
            </div>
            <div class="mb-4">
                <label class="ev-label" for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control ev-input" required>
            </div>
            <button type="submit" class="btn-ev-primary w-100 py-3">
                <i class="fa-solid fa-shield-halved"></i> Create Admin Account
            </button>
        </form>
    </div>
</div>
</body>
</html>
