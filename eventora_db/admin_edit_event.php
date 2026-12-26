<?php
include_once(__DIR__ . '/functions.php');
require_admin();

$event_id = (int)($_GET['id'] ?? $_POST['event_id'] ?? 0);
if ($event_id <= 0) {
    redirect_to('admin_events.php');
}

$stmt = mysqli_prepare($conn, "SELECT * FROM events WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $event_id);
mysqli_stmt_execute($stmt);
$event = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$event) {
    set_flash('warning', 'Event not found.');
    redirect_to('admin_events.php');
}

$cat_res = mysqli_query($conn, "SELECT id, name FROM categories ORDER BY name ASC");
$categories = [];
while ($row = mysqli_fetch_assoc($cat_res)) {
    $categories[] = $row;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Security token mismatch.';
    } else {
        $form_action = $_POST['form_action'] ?? 'update_event';

        if ($form_action === 'update_event') {
            $title = trim((string)($_POST['title'] ?? ''));
            $category_id = $_POST['category_id'] !== '' ? (int)$_POST['category_id'] : null;
            $short_desc = trim((string)($_POST['short_description'] ?? ''));
            $desc = trim((string)($_POST['description'] ?? ''));
            $event_date = trim((string)($_POST['event_date'] ?? ''));
            $start_time = trim((string)($_POST['start_time'] ?? ''));
            $end_time = trim((string)($_POST['end_time'] ?? ''));
            $end_time = $end_time !== '' ? $end_time : null;
            $venue = trim((string)($_POST['venue'] ?? ''));
            $address = trim((string)($_POST['address'] ?? ''));
            $city = trim((string)($_POST['city'] ?? ''));
            $state = trim((string)($_POST['state'] ?? ''));
            $organizer = trim((string)($_POST['organizer'] ?? ''));
            $status = $_POST['status'] ?? 'draft';
            $featured = isset($_POST['featured']) ? 1 : 0;

            if ($title === '' || $desc === '' || $event_date === '' || $start_time === '' || $venue === '' || $city === '') {
                $errors[] = 'Please fill in all required event fields.';
            }
            if (!in_array($status, ['draft', 'published', 'cancelled', 'completed'], true)) {
                $status = 'draft';
            }

            $banner_path = $event['banner'];
            if (isset($_FILES['banner']) && $_FILES['banner']['error'] !== UPLOAD_ERR_NO_FILE) {
                $up = upload_image($_FILES['banner'], 'events', 'event');
                if (!$up['ok']) {
                    $errors[] = $up['error'];
                } else {
                    $banner_path = $up['path'];
                }
            }

            if (empty($errors)) {
                $slug = unique_event_slug($conn, $title, $event_id);
                $upd = mysqli_prepare($conn, "
                    UPDATE events
                    SET category_id = ?, title = ?, slug = ?, description = ?, short_description = ?,
                        event_date = ?, start_time = ?, end_time = ?, venue = ?, address = ?,
                        city = ?, state = ?, banner = ?, organizer = ?, status = ?, featured = ?
                    WHERE id = ?
                ");
                mysqli_stmt_bind_param(
                    $upd,
                    "issssssssssssssii",
                    $category_id, $title, $slug, $desc, $short_desc,
                    $event_date, $start_time, $end_time, $venue, $address,
                    $city, $state, $banner_path, $organizer, $status, $featured, $event_id
                );
                mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);
                set_flash('success', 'Event details updated successfully.');
                redirect_to('admin_edit_event.php?id=' . $event_id);
            }
        } elseif ($form_action === 'add_ticket') {
            $tn = trim((string)($_POST['ticket_name'] ?? ''));
            $td = trim((string)($_POST['ticket_description'] ?? ''));
            $tp = (float)($_POST['ticket_price'] ?? 0);
            $tq = (int)($_POST['ticket_total_quantity'] ?? 0);
            if ($tn === '' || $tp < 0 || $tq <= 0) {
                $errors[] = 'Provide valid ticket name, price, and quantity.';
            } else {
                $ins = mysqli_prepare($conn, "
                    INSERT INTO event_tickets (event_id, ticket_name, description, price, total_quantity, available_quantity, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'active')
                ");
                mysqli_stmt_bind_param($ins, "issdii", $event_id, $tn, $td, $tp, $tq, $tq);
                mysqli_stmt_execute($ins);
                mysqli_stmt_close($ins);
                set_flash('success', 'Ticket tier added.');
                redirect_to('admin_edit_event.php?id=' . $event_id);
            }
        } elseif ($form_action === 'update_ticket') {
            $tid = (int)($_POST['ticket_id'] ?? 0);
            $tn = trim((string)($_POST['ticket_name'] ?? ''));
            $tp = (float)($_POST['ticket_price'] ?? 0);
            $tq = (int)($_POST['ticket_total_quantity'] ?? 0);
            $ta = (int)($_POST['ticket_available_quantity'] ?? 0);
            $ts = ($_POST['ticket_status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            if ($tid > 0 && $tn !== '' && $tp >= 0 && $tq >= 0 && $ta >= 0) {
                $upd_t = mysqli_prepare($conn, "
                    UPDATE event_tickets
                    SET ticket_name = ?, price = ?, total_quantity = ?, available_quantity = ?, status = ?
                    WHERE id = ? AND event_id = ?
                ");
                mysqli_stmt_bind_param($upd_t, "sdiisii", $tn, $tp, $tq, $ta, $ts, $tid, $event_id);
                mysqli_stmt_execute($upd_t);
                mysqli_stmt_close($upd_t);
                set_flash('success', 'Ticket tier updated.');
                redirect_to('admin_edit_event.php?id=' . $event_id);
            }
        }
    }
}

$tstmt = mysqli_prepare($conn, "SELECT * FROM event_tickets WHERE event_id = ? ORDER BY price ASC, id ASC");
mysqli_stmt_bind_param($tstmt, "i", $event_id);
mysqli_stmt_execute($tstmt);
$tres = mysqli_stmt_get_result($tstmt);
$tickets = [];
while ($row = mysqli_fetch_assoc($tres)) {
    $tickets[] = $row;
}
mysqli_stmt_close($tstmt);

$admin_page_title = 'Edit Event';
include('admin_header.php');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Edit Event</h1>
        <p class="text-muted-ev small mb-0"><?php echo e($event['title']); ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="../INDEX/event_details.php?id=<?php echo (int)$event['id']; ?>" target="_blank" class="btn-ev-outline py-2 px-3 small">
            <i class="fa-solid fa-eye"></i> Preview
        </a>
        <a href="admin_events.php" class="btn-ev-outline py-2 px-3 small">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="ev-alert ev-alert-danger">
        <i class="fa-solid fa-circle-exclamation mt-1"></i>
        <div><?php echo e(implode(' ', $errors)); ?></div>
    </div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" class="ev-card-static p-4 mb-4">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="event_id" value="<?php echo (int)$event['id']; ?>">
    <input type="hidden" name="form_action" value="update_event">
    <h2 class="h5 mb-3">Event Details</h2>

    <div class="row g-3">
        <div class="col-md-8">
            <label class="ev-label">Event Title *</label>
            <input type="text" name="title" class="form-control ev-input" value="<?php echo e($event['title']); ?>" required>
        </div>
        <div class="col-md-4">
            <label class="ev-label">Category</label>
            <select name="category_id" class="form-select ev-input">
                <option value="">Uncategorized</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo (int)$cat['id']; ?>" <?php echo (int)$event['category_id'] === (int)$cat['id'] ? 'selected' : ''; ?>>
                        <?php echo e($cat['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <label class="ev-label">Short Description</label>
            <input type="text" name="short_description" class="form-control ev-input" value="<?php echo e($event['short_description']); ?>">
        </div>
        <div class="col-12">
            <label class="ev-label">Full Description *</label>
            <textarea name="description" rows="5" class="form-control ev-input" required><?php echo e($event['description']); ?></textarea>
        </div>
        <div class="col-md-4">
            <label class="ev-label">Event Date *</label>
            <input type="date" name="event_date" class="form-control ev-input" value="<?php echo e($event['event_date']); ?>" required>
        </div>
        <div class="col-md-4">
            <label class="ev-label">Start Time *</label>
            <input type="time" name="start_time" class="form-control ev-input" value="<?php echo e(substr($event['start_time'], 0, 5)); ?>" required>
        </div>
        <div class="col-md-4">
            <label class="ev-label">End Time</label>
            <input type="time" name="end_time" class="form-control ev-input" value="<?php echo $event['end_time'] ? e(substr($event['end_time'], 0, 5)) : ''; ?>">
        </div>
        <div class="col-md-4">
            <label class="ev-label">Venue *</label>
            <input type="text" name="venue" class="form-control ev-input" value="<?php echo e($event['venue']); ?>" required>
        </div>
        <div class="col-md-4">
            <label class="ev-label">City *</label>
            <input type="text" name="city" class="form-control ev-input" value="<?php echo e($event['city']); ?>" required>
        </div>
        <div class="col-md-4">
            <label class="ev-label">State</label>
            <input type="text" name="state" class="form-control ev-input" value="<?php echo e($event['state']); ?>">
        </div>
        <div class="col-md-8">
            <label class="ev-label">Full Address</label>
            <input type="text" name="address" class="form-control ev-input" value="<?php echo e($event['address']); ?>">
        </div>
        <div class="col-md-4">
            <label class="ev-label">Organizer</label>
            <input type="text" name="organizer" class="form-control ev-input" value="<?php echo e($event['organizer']); ?>">
        </div>
        <div class="col-md-5">
            <label class="ev-label">Replace Banner Image</label>
            <input type="file" name="banner" class="form-control ev-input" accept=".jpg,.jpeg,.png,.webp">
            <img src="<?php echo e(image_url($event['banner'], 'events/default.jpg')); ?>" alt="" class="mt-2 rounded-2" style="height:70px;width:120px;object-fit:cover;border:1px solid var(--border);">
        </div>
        <div class="col-md-4">
            <label class="ev-label">Status</label>
            <select name="status" class="form-select ev-input">
                <?php foreach (['draft', 'published', 'cancelled', 'completed'] as $st): ?>
                    <option value="<?php echo $st; ?>" <?php echo $event['status'] === $st ? 'selected' : ''; ?>><?php echo ucfirst($st); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex align-items-center">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="featured" id="featured" value="1" <?php echo (int)$event['featured'] === 1 ? 'checked' : ''; ?>>
                <label class="form-check-label text-light" for="featured">Featured Event</label>
            </div>
        </div>
    </div>
    <button type="submit" class="btn-ev-primary mt-4 px-4"><i class="fa-solid fa-save"></i> Save Changes</button>
</form>

<div class="ev-card-static p-4 mb-4">
    <h2 class="h5 mb-3"><i class="fa-solid fa-ticket text-accent me-2"></i>Manage Ticket Types</h2>

    <?php if (!empty($tickets)): ?>
        <div class="table-responsive mb-4">
            <table class="ev-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Price (INR)</th>
                        <th>Total Qty</th>
                        <th>Available Qty</th>
                        <th>Status</th>
                        <th class="text-end">Save</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tickets as $t): ?>
                        <tr>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                <input type="hidden" name="event_id" value="<?php echo (int)$event['id']; ?>">
                                <input type="hidden" name="form_action" value="update_ticket">
                                <input type="hidden" name="ticket_id" value="<?php echo (int)$t['id']; ?>">
                                <td><input type="text" name="ticket_name" class="form-control ev-input py-1 px-2" value="<?php echo e($t['ticket_name']); ?>" required></td>
                                <td><input type="number" step="0.01" min="0" name="ticket_price" class="form-control ev-input py-1 px-2" value="<?php echo e($t['price']); ?>" style="width:110px;" required></td>
                                <td><input type="number" min="0" name="ticket_total_quantity" class="form-control ev-input py-1 px-2" value="<?php echo (int)$t['total_quantity']; ?>" style="width:90px;" required></td>
                                <td><input type="number" min="0" name="ticket_available_quantity" class="form-control ev-input py-1 px-2" value="<?php echo (int)$t['available_quantity']; ?>" style="width:90px;" required></td>
                                <td>
                                    <select name="ticket_status" class="form-select ev-input py-1 px-2" style="width:115px;">
                                        <option value="active" <?php echo $t['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?php echo $t['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                </td>
                                <td class="text-end">
                                    <button type="submit" class="btn-ev-primary py-1 px-3 small"><i class="fa-solid fa-check"></i></button>
                                </td>
                            </form>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="small text-muted-ev mb-4">No ticket tiers yet. Add your first tier below.</p>
    <?php endif; ?>

    <form method="POST" class="p-3 rounded-3" style="background:var(--bg-secondary);border:1px solid var(--border);">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="event_id" value="<?php echo (int)$event['id']; ?>">
        <input type="hidden" name="form_action" value="add_ticket">
        <div class="fw-semibold small mb-3 text-accent"><i class="fa-solid fa-plus me-1"></i> Add New Ticket Tier</div>
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="ev-label small">Ticket Name</label>
                <input type="text" name="ticket_name" class="form-control ev-input" placeholder="e.g. Silver" required>
            </div>
            <div class="col-md-2">
                <label class="ev-label small">Price (INR)</label>
                <input type="number" step="0.01" min="0" name="ticket_price" class="form-control ev-input" required>
            </div>
            <div class="col-md-2">
                <label class="ev-label small">Total Qty</label>
                <input type="number" min="1" name="ticket_total_quantity" class="form-control ev-input" required>
            </div>
            <div class="col-md-3">
                <label class="ev-label small">Description</label>
                <input type="text" name="ticket_description" class="form-control ev-input" placeholder="Optional perks">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn-ev-primary w-100" style="padding:11px 12px;"><i class="fa-solid fa-plus"></i> Add</button>
            </div>
        </div>
    </form>
</div>

<?php include('admin_footer.php'); ?>
