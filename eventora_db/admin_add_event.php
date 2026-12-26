<?php
include_once(__DIR__ . '/functions.php');
require_admin();

$cat_res = mysqli_query($conn, "SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC");
$categories = [];
while ($row = mysqli_fetch_assoc($cat_res)) {
    $categories[] = $row;
}

$errors = [];
$form = [
    'title' => '',
    'category_id' => '',
    'short_description' => '',
    'description' => '',
    'event_date' => '',
    'start_time' => '',
    'end_time' => '',
    'venue' => '',
    'address' => '',
    'city' => '',
    'state' => '',
    'organizer' => '',
    'status' => 'published',
    'featured' => 0,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Security token mismatch.';
    } else {
        foreach ($form as $k => $v) {
            if ($k === 'featured') {
                $form[$k] = isset($_POST['featured']) ? 1 : 0;
            } else {
                $form[$k] = trim((string)($_POST[$k] ?? ''));
            }
        }

        if ($form['title'] === '') $errors[] = 'Event title is required.';
        if ($form['description'] === '') $errors[] = 'Event description is required.';
        if ($form['event_date'] === '') $errors[] = 'Event date is required.';
        if ($form['start_time'] === '') $errors[] = 'Start time is required.';
        if ($form['venue'] === '') $errors[] = 'Venue name is required.';
        if ($form['city'] === '') $errors[] = 'City is required.';
        if (!in_array($form['status'], ['draft', 'published', 'cancelled', 'completed'], true)) {
            $form['status'] = 'draft';
        }

        $banner_path = '';
        if (isset($_FILES['banner']) && $_FILES['banner']['error'] !== UPLOAD_ERR_NO_FILE) {
            $up = upload_image($_FILES['banner'], 'events', 'event');
            if (!$up['ok']) {
                $errors[] = $up['error'];
            } else {
                $banner_path = $up['path'];
            }
        }

        if (empty($errors)) {
            $slug = unique_event_slug($conn, $form['title']);
            $cat_id = $form['category_id'] !== '' ? (int)$form['category_id'] : null;
            $end_time = $form['end_time'] !== '' ? $form['end_time'] : null;

            $stmt = mysqli_prepare($conn, "
                INSERT INTO events (category_id, title, slug, description, short_description, event_date, start_time, end_time, venue, address, city, state, banner, organizer, status, featured)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            mysqli_stmt_bind_param(
                $stmt,
                "issssssssssssssi",
                $cat_id,
                $form['title'],
                $slug,
                $form['description'],
                $form['short_description'],
                $form['event_date'],
                $form['start_time'],
                $end_time,
                $form['venue'],
                $form['address'],
                $form['city'],
                $form['state'],
                $banner_path,
                $form['organizer'],
                $form['status'],
                $form['featured']
            );
            $ok = mysqli_stmt_execute($stmt);
            $new_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            if ($ok) {
                $ticket_names = $_POST['ticket_name'] ?? [];
                $ticket_prices = $_POST['ticket_price'] ?? [];
                $ticket_qtys = $_POST['ticket_qty'] ?? [];
                $ticket_descs = $_POST['ticket_desc'] ?? [];

                $tstmt = mysqli_prepare($conn, "
                    INSERT INTO event_tickets (event_id, ticket_name, description, price, total_quantity, available_quantity, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'active')
                ");
                for ($i = 0; $i < count($ticket_names); $i++) {
                    $tn = trim((string)$ticket_names[$i]);
                    $tp = (float)($ticket_prices[$i] ?? 0);
                    $tq = (int)($ticket_qtys[$i] ?? 0);
                    $td = trim((string)($ticket_descs[$i] ?? ''));
                    if ($tn !== '' && $tp >= 0 && $tq > 0) {
                        mysqli_stmt_bind_param($tstmt, "issdii", $new_id, $tn, $td, $tp, $tq, $tq);
                        mysqli_stmt_execute($tstmt);
                    }
                }
                mysqli_stmt_close($tstmt);

                set_flash('success', 'Event created successfully!');
                redirect_to('admin_edit_event.php?id=' . $new_id);
            } else {
                $errors[] = 'Failed to save event.';
            }
        }
    }
}

$admin_page_title = 'Add Event';
include('admin_header.php');
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Add New Event</h1>
        <p class="text-muted-ev small mb-0">Fill in event details, upload a banner, and add initial ticket tiers.</p>
    </div>
    <a href="admin_events.php" class="btn-ev-outline"><i class="fa-solid fa-arrow-left"></i> Back to Events</a>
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

<form method="POST" action="admin_add_event.php" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <div class="ev-card-static p-4 mb-4">
        <h2 class="h5 mb-3">Event Information</h2>
        <div class="row g-3">
            <div class="col-md-8">
                <label class="ev-label">Event Title *</label>
                <input type="text" name="title" class="form-control ev-input" value="<?php echo e($form['title']); ?>" required>
            </div>
            <div class="col-md-4">
                <label class="ev-label">Category</label>
                <select name="category_id" class="form-select ev-input">
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo (int)$cat['id']; ?>" <?php echo (string)$form['category_id'] === (string)$cat['id'] ? 'selected' : ''; ?>>
                            <?php echo e($cat['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <label class="ev-label">Short Description</label>
                <input type="text" name="short_description" class="form-control ev-input" value="<?php echo e($form['short_description']); ?>" placeholder="One-line highlight shown on details page">
            </div>
            <div class="col-12">
                <label class="ev-label">Full Description *</label>
                <textarea name="description" rows="5" class="form-control ev-input" required><?php echo e($form['description']); ?></textarea>
            </div>
            <div class="col-md-4">
                <label class="ev-label">Event Date *</label>
                <input type="date" name="event_date" class="form-control ev-input" value="<?php echo e($form['event_date']); ?>" required>
            </div>
            <div class="col-md-4">
                <label class="ev-label">Start Time *</label>
                <input type="time" name="start_time" class="form-control ev-input" value="<?php echo e($form['start_time']); ?>" required>
            </div>
            <div class="col-md-4">
                <label class="ev-label">End Time</label>
                <input type="time" name="end_time" class="form-control ev-input" value="<?php echo e($form['end_time']); ?>">
            </div>
            <div class="col-md-4">
                <label class="ev-label">Venue *</label>
                <input type="text" name="venue" class="form-control ev-input" value="<?php echo e($form['venue']); ?>" required>
            </div>
            <div class="col-md-4">
                <label class="ev-label">City *</label>
                <input type="text" name="city" class="form-control ev-input" value="<?php echo e($form['city']); ?>" required>
            </div>
            <div class="col-md-4">
                <label class="ev-label">State</label>
                <input type="text" name="state" class="form-control ev-input" value="<?php echo e($form['state']); ?>">
            </div>
            <div class="col-md-8">
                <label class="ev-label">Full Address</label>
                <input type="text" name="address" class="form-control ev-input" value="<?php echo e($form['address']); ?>">
            </div>
            <div class="col-md-4">
                <label class="ev-label">Organizer</label>
                <input type="text" name="organizer" class="form-control ev-input" value="<?php echo e($form['organizer']); ?>">
            </div>
            <div class="col-md-5">
                <label class="ev-label">Event Banner (JPG, PNG, WEBP &bull; max 5 MB)</label>
                <input type="file" name="banner" class="form-control ev-input" accept=".jpg,.jpeg,.png,.webp">
            </div>
            <div class="col-md-4">
                <label class="ev-label">Status</label>
                <select name="status" class="form-select ev-input">
                    <option value="published" <?php echo $form['status'] === 'published' ? 'selected' : ''; ?>>Published</option>
                    <option value="draft" <?php echo $form['status'] === 'draft' ? 'selected' : ''; ?>>Draft</option>
                    <option value="cancelled" <?php echo $form['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                    <option value="completed" <?php echo $form['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end pb-2">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="featured" id="featured" value="1" <?php echo $form['featured'] ? 'checked' : ''; ?>>
                    <label class="form-check-label text-light" for="featured">Featured Event</label>
                </div>
            </div>
        </div>
    </div>

    <div class="ev-card-static p-4 mb-4">
        <h2 class="h5 mb-3">Initial Ticket Tiers (Optional)</h2>
        <div class="row g-2 small text-muted-ev mb-1 d-none d-md-flex">
            <div class="col-md-3">Ticket Name</div>
            <div class="col-md-2">Price (INR)</div>
            <div class="col-md-2">Quantity</div>
            <div class="col-md-5">Short Description</div>
        </div>
        <?php
        $defaults = [
            ['General Admission', '499', '100', 'Standard entry pass'],
            ['Gold', '1499', '50', 'Priority seating & lounge access'],
            ['VIP', '2999', '25', 'Front-row access & hospitality'],
        ];
        foreach ($defaults as $d):
        ?>
            <div class="row g-2 mb-2">
                <div class="col-md-3"><input type="text" name="ticket_name[]" class="form-control ev-input" value="<?php echo e($d[0]); ?>" placeholder="e.g. VIP"></div>
                <div class="col-md-2"><input type="number" step="0.01" min="0" name="ticket_price[]" class="form-control ev-input" value="<?php echo e($d[1]); ?>"></div>
                <div class="col-md-2"><input type="number" min="0" name="ticket_qty[]" class="form-control ev-input" value="<?php echo e($d[2]); ?>"></div>
                <div class="col-md-5"><input type="text" name="ticket_desc[]" class="form-control ev-input" value="<?php echo e($d[3]); ?>"></div>
            </div>
        <?php endforeach; ?>
        <p class="small text-muted-ev mb-0 mt-2">You can add, edit, activate, or deactivate ticket tiers anytime on the edit page.</p>
    </div>

    <button type="submit" class="btn-ev-primary px-4 py-3"><i class="fa-solid fa-save"></i> Create Event</button>
</form>

<?php include('admin_footer.php'); ?>
