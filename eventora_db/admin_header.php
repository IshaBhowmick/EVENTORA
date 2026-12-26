<?php
include_once(__DIR__ . '/functions.php');
require_admin();

$admin_page_title = isset($admin_page_title) ? $admin_page_title . ' | EVENTORA Admin' : 'Dashboard | EVENTORA Admin';
$active_file = basename($_SERVER['PHP_SELF']);
$flash = get_flash();
$admin_name = $_SESSION['admin_name'] ?? 'Admin';

$nav_items = [
    ['dashboard.php', 'fa-gauge', 'Dashboard'],
    ['admin_events.php', 'fa-calendar-days', 'Events'],
    ['admin_add_event.php', 'fa-circle-plus', 'Add Event'],
    ['admin_categories.php', 'fa-layer-group', 'Categories'],
    ['admin_bookings.php', 'fa-ticket', 'Bookings'],
    ['admin_customers.php', 'fa-users', 'Customers'],
    ['admin_payments.php', 'fa-credit-card', 'Payments'],
    ['admin_refunds.php', 'fa-rotate-left', 'Refunds'],
    ['admin_messages.php', 'fa-envelope', 'Messages'],
    ['admin_reports.php', 'fa-chart-column', 'Reports'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($admin_page_title); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="../INDEX/style.css" rel="stylesheet">
    <style>
        .adm-shell { display: flex; min-height: 100vh; }
        .adm-sidebar {
            width: 255px;
            flex-shrink: 0;
            background-color: var(--bg-secondary);
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            padding: 20px 14px;
        }
        .adm-nav-link {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 10px 14px;
            border-radius: 10px;
            color: var(--text-muted);
            font-size: 0.91rem;
            font-weight: 500;
            margin-bottom: 4px;
            transition: background-color 0.2s ease, color 0.2s ease;
        }
        .adm-nav-link i { width: 18px; text-align: center; }
        .adm-nav-link:hover, .adm-nav-link.active {
            background-color: rgba(139, 92, 246, 0.16);
            color: var(--text-main);
        }
        .adm-nav-link.active i { color: var(--accent); }
        .adm-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .adm-topbar {
            background-color: var(--bg-secondary);
            border-bottom: 1px solid var(--border);
            padding: 14px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .adm-content { padding: 26px 24px 40px; flex: 1; }
        .adm-stat-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 20px;
            height: 100%;
        }
        .adm-stat-val { font-size: 1.65rem; font-weight: 700; color: var(--text-main); }
        @media (max-width: 991.98px) {
            .adm-sidebar {
                position: fixed;
                left: -270px;
                top: 0;
                bottom: 0;
                z-index: 1050;
                transition: left 0.25s ease;
            }
            .adm-sidebar.open { left: 0; }
        }
    </style>
</head>
<body>
<div class="adm-shell">
    <aside class="adm-sidebar" id="admSidebar">
        <a href="dashboard.php" class="ev-brand px-2 mb-4">
            <img src="../image/logo.png" alt="EVENTORA" onerror="this.style.display='none'">
            <span>EVENTORA</span>
        </a>
        <div class="small text-muted-ev px-2 mb-2 text-uppercase" style="letter-spacing:0.08em;font-size:0.72rem;">Admin Menu</div>
        <nav class="flex-grow-1">
            <?php foreach ($nav_items as $ni):
                $is_active = ($active_file === $ni[0]) || ($ni[0] === 'admin_events.php' && $active_file === 'admin_edit_event.php');
            ?>
                <a href="<?php echo e($ni[0]); ?>" class="adm-nav-link <?php echo $is_active ? 'active' : ''; ?>">
                    <i class="fa-solid <?php echo e($ni[1]); ?>"></i>
                    <span><?php echo e($ni[2]); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="pt-3 mt-3 border-top" style="border-color: var(--border) !important;">
            <a href="../INDEX/index.php" class="adm-nav-link" target="_blank">
                <i class="fa-solid fa-arrow-up-right-from-square"></i><span>View Website</span>
            </a>
            <a href="admin_logout.php" class="adm-nav-link text-danger">
                <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
            </a>
        </div>
    </aside>

    <div class="adm-main">
        <header class="adm-topbar">
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="btn-ev-outline d-lg-none py-1 px-2" id="admMenuToggle" aria-label="Toggle menu">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <span class="fw-semibold text-light"><?php echo e(str_replace(' | EVENTORA Admin', '', $admin_page_title)); ?></span>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="small text-muted-ev d-none sm-inline d-sm-inline">
                    <i class="fa-solid fa-user-shield text-accent me-1"></i><?php echo e($admin_name); ?>
                </span>
                <a href="admin_logout.php" class="btn-ev-outline py-1 px-3 small">
                    <i class="fa-solid fa-right-from-bracket"></i> Logout
                </a>
            </div>
        </header>

        <div class="adm-content">
            <?php if ($flash): ?>
                <div class="ev-alert ev-alert-<?php echo e($flash['type']); ?>">
                    <i class="fa-solid fa-circle-info mt-1"></i>
                    <div><?php echo e($flash['message']); ?></div>
                </div>
            <?php endif; ?>
