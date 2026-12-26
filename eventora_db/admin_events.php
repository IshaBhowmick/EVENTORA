<?php
include_once(__DIR__ . '/functions.php');
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!csrf_check()) {
        set_flash('danger', 'Security token mismatch.');
        redirect_to('admin_events.php');
    }
    $eid = (int)($_POST['event_id'] ?? 0);
    $action = $_POST['action'];

    if ($eid > 0 && in_array($action, ['publish', 'draft', 'cancel', 'complete'], true)) {
        $status_map = ['publish' => 'published', 'draft' => 'draft', 'cancel' => 'cancelled', 'complete' => 'completed'];
        $new_status = $status_map[$action];
        $stmt = mysqli_prepare($conn, "UPDATE events SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $new_status, $eid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        set_flash('success', 'Event status updated to ' . ucfirst($new_status) . '.');
        redirect_to('admin_events.php');
    } elseif ($eid > 0 && $action === 'delete') {
        $bchk = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM bookings WHERE event_id = ?");
        mysqli_stmt_bind_param($bchk, "i", $eid);
        mysqli_stmt_execute($bchk);
        $bcount = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($bchk))['c'] ?? 0);
        mysqli_stmt_close($bchk);

        if ($bcount > 0) {
            set_flash('warning', 'Cannot delete an event with existing bookings. Cancel or mark it as completed instead.');
        } else {
            $del_t = mysqli_prepare($conn, "DELETE FROM event_tickets WHERE event_id = ?");
            mysqli_stmt_bind_param($del_t, "i", $eid);
            mysqli_stmt_execute($del_t);
            mysqli_stmt_close($del_t);

            $del_e = mysqli_prepare($conn, "DELETE FROM events WHERE id = ?");
            mysqli_stmt_bind_param($del_e, "i", $eid);
            mysqli_stmt_execute($del_e);
            mysqli_stmt_close($del_e);
            set_flash('success', 'Event deleted safely.');
        }
        redirect_to('admin_events.php');
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$status_filter = trim((string)($_GET['status'] ?? ''));

$where = ['1=1'];
$types = '';
$params = [];
if ($search !== '') {
    $where[] = "(e.title LIKE ? OR e.city LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if (in_array($status_filter, ['draft', 'published', 'cancelled', 'completed'], true)) {
    $where[] = "e.status = ?";
    $types .= 's';
    $params[] = $status_filter;
}

$sql = "
    SELECT e.*, c.name AS category_name,
           (SELECT COUNT(*) FROM event_tickets t WHERE t.event_id = e.id) AS ticket_types,
           (SELECT COALESCE(SUM(t.available_quantity), 0) FROM event_tickets t WHERE t.event_id = e.id AND t.status = 'active') AS total_avail
    FROM events e
    LEFT JOIN categories c ON c.id = e.category_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY e.event_date DESC, e.id DESC
";
$stmt = mysqli_prepare($conn, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$events = [];
while ($row = mysqli_fetch_assoc($res)) {
    $events[] = $row;
}
mysqli_stmt_close($stmt);

$admin_page_title = 'Manage Events';
include('admin_header.php');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Events</h1>
        <p class="text-muted-ev small mb-0">Manage published events, drafts, ticket tiers, and availability.</p>
    </div>
    <a href="admin_add_event.php" class="btn-ev-primary"><i class="fa-solid fa-plus"></i> Add Event</a>
</div>

<form method="GET" action="admin_events.php" class="ev-card-static p-3 mb-4">
    <div class="row g-2 align-items-center">
        <div class="col-md-6">
            <input type="text" name="q" class="form-control ev-input" placeholder="Search event title or city..." value="<?php echo e($search); ?>">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select ev-input">
                <option value="">All Statuses</option>
                <option value="published" <?php echo $status_filter === 'published' ? 'selected' : ''; ?>>Published</option>
                <option value="draft" <?php echo $status_filter === 'draft' ? 'selected' : ''; ?>>Draft</option>
                <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn-ev-primary flex-grow-1"><i class="fa-solid fa-filter"></i> Filter</button>
            <a href="admin_events.php" class="btn-ev-outline"><i class="fa-solid fa-xmark"></i></a>
        </div>
    </div>
</form>

<div class="ev-card-static p-3">
    <?php if (!empty($events)): ?>
        <div class="table-responsive">
            <table class="ev-table">
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Category</th>
                        <th>Date &amp; City</th>
                        <th>Tickets</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($events as $ev): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <img src="<?php echo e(image_url($ev['banner'], 'events/default.jpg')); ?>" alt="" style="width:58px;height:40px;object-fit:cover;border-radius:6px;border:1px solid var(--border);">
                                    <div>
                                        <div class="fw-medium text-light"><?php echo e($ev['title']); ?></div>
                                        <?php if ((int)$ev['featured'] === 1): ?>
                                            <span class="small text-accent"><i class="fa-solid fa-star me-1"></i>Featured</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="text-muted-ev small"><?php echo e($ev['category_name'] ?: 'Uncategorized'); ?></td>
                            <td class="small">
                                <div class="text-light"><?php echo e(format_event_date($ev['event_date'])); ?></div>
                                <div class="text-muted-ev"><?php echo e($ev['city']); ?></div>
                            </td>
                            <td class="small">
                                <div class="text-light"><?php echo (int)$ev['ticket_types']; ?> tier(s)</div>
                                <div class="text-muted-ev"><?php echo (int)$ev['total_avail']; ?> left</div>
                            </td>
                            <td><?php echo status_badge($ev['status']); ?></td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="admin_edit_event.php?id=<?php echo (int)$ev['id']; ?>" class="btn-ev-outline py-1 px-2 small" title="Edit &amp; Tickets">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                        <input type="hidden" name="event_id" value="<?php echo (int)$ev['id']; ?>">
                                        <?php if ($ev['status'] === 'published'): ?>
                                            <button type="submit" name="action" value="cancel" class="btn-ev-outline py-1 px-2 small text-warning" title="Cancel Event" data-confirm="Cancel this event?">
                                                <i class="fa-solid fa-ban"></i>
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" name="action" value="publish" class="btn-ev-outline py-1 px-2 small text-success" title="Publish Event">
                                                <i class="fa-solid fa-check"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button type="submit" name="action" value="delete" class="btn-ev-outline py-1 px-2 small text-danger" title="Delete Event" data-confirm="Delete this event permanently?">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="ev-empty-state border-0 py-5">
            <i class="fa-solid fa-calendar-xmark"></i>
            <p class="text-muted-ev mb-3">No events found.</p>
            <a href="admin_add_event.php" class="btn-ev-primary">Add First Event</a>
        </div>
    <?php endif; ?>
</div>

<?php include('admin_footer.php'); ?>
