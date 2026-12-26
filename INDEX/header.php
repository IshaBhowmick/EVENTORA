<?php
include_once(__DIR__ . '/../eventora_db/functions.php');

$page_title = isset($page_title) ? $page_title . ' | EVENTORA' : 'EVENTORA – Book Experiences, Create Memories.';
$current_page = basename($_SERVER['PHP_SELF']);
$header_user = null;
if (customer_logged_in()) {
    $header_user = get_user_by_id($conn, current_customer_id());
    if (!$header_user) {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email']);
    }
}
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($page_title); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg sticky-top ev-navbar">
    <div class="container">
        <a class="ev-brand" href="index.php">
            <img src="../image/logo.png" alt="EVENTORA Logo" onerror="this.style.display='none'">
            <span>EVENTORA</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#eventoraNav" aria-controls="eventoraNav" aria-expanded="false" aria-label="Toggle navigation">
            <i class="fa-solid fa-bars"></i>
        </button>
        <div class="collapse navbar-collapse" id="eventoraNav">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-1">
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'index.php' ? 'active' : ''; ?>" href="index.php">
                        <i class="fa-solid fa-house me-1"></i> Home
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'about.php' ? 'active' : ''; ?>" href="about.php">
                        <i class="fa-solid fa-circle-info me-1"></i> About
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($current_page === 'events.php' || $current_page === 'event_details.php') ? 'active' : ''; ?>" href="events.php">
                        <i class="fa-solid fa-calendar-days me-1"></i> Events
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'contact.php' ? 'active' : ''; ?>" href="contact.php">
                        <i class="fa-solid fa-envelope me-1"></i> Contact
                    </a>
                </li>
            </ul>
            <div class="d-flex flex-column flex-lg-row align-items-lg-center gap-2">
                <?php if ($header_user): ?>
                    <a href="my_bookings.php" class="btn-ev-outline py-2 px-3 <?php echo ($current_page === 'my_bookings.php' || $current_page === 'booking_details.php') ? 'border-primary' : ''; ?>">
                        <i class="fa-solid fa-ticket"></i> My Bookings
                    </a>
                    <div class="dropdown">
                        <button class="btn-ev-primary py-2 px-3 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fa-solid fa-user"></i>
                            <span><?php echo e(explode(' ', $header_user['name'])[0]); ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end ev-dropdown-menu">
                            <li class="px-3 py-2">
                                <div class="fw-semibold small text-light"><?php echo e($header_user['name']); ?></div>
                                <div class="small text-muted-ev text-truncate"><?php echo e($header_user['email']); ?></div>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item" href="my_bookings.php">
                                    <i class="fa-solid fa-calendar-check text-accent"></i> My Bookings
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="events.php">
                                    <i class="fa-solid fa-compass text-accent"></i> Browse Events
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item text-danger" href="logout.php">
                                    <i class="fa-solid fa-right-from-bracket"></i> Logout
                                </a>
                            </li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="btn-ev-outline py-2 px-3">
                        <i class="fa-solid fa-right-to-bracket"></i> Login
                    </a>
                    <a href="register.php" class="btn-ev-primary py-2 px-3">
                        <i class="fa-solid fa-user-plus"></i> Register
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<main>
<?php if ($flash): ?>
    <div class="container mt-3">
        <div class="ev-alert ev-alert-<?php echo e($flash['type']); ?> mb-0">
            <i class="fa-solid <?php
                echo $flash['type'] === 'success' ? 'fa-circle-check' :
                    ($flash['type'] === 'danger' ? 'fa-circle-exclamation' :
                    ($flash['type'] === 'warning' ? 'fa-triangle-exclamation' : 'fa-circle-info'));
            ?> mt-1"></i>
            <div><?php echo e($flash['message']); ?></div>
        </div>
    </div>
<?php endif; ?>
