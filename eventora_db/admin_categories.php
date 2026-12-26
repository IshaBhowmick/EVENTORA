<?php
include_once(__DIR__ . '/functions.php');
require_admin();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Security token mismatch.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'add' || $action === 'edit') {
            $cid = (int)($_POST['category_id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

            if ($name === '') {
                $errors[] = 'Category name is required.';
            } else {
                $img_path = '';
                if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $up = upload_image($_FILES['image'], 'categories', 'cat');
                    if (!$up['ok']) {
                        $errors[] = $up['error'];
                    } else {
                        $img_path = $up['path'];
                    }
                }

                if (empty($errors)) {
                    if ($action === 'add') {
                        $ins = mysqli_prepare($conn, "INSERT INTO categories (name, description, image, status) VALUES (?, ?, ?, ?)");
                        mysqli_stmt_bind_param($ins, "ssss", $name, $description, $img_path, $status);
                        $ok = mysqli_stmt_execute($ins);
                        mysqli_stmt_close($ins);
                        if ($ok) {
                            set_flash('success', 'Category added successfully.');
                            redirect_to('admin_categories.php');
                        } else {
                            $errors[] = 'Category name may already exist.';
                        }
                    } else {
                        if ($img_path !== '') {
                            $upd = mysqli_prepare($conn, "UPDATE categories SET name = ?, description = ?, image = ?, status = ? WHERE id = ?");
                            mysqli_stmt_bind_param($upd, "ssssi", $name, $description, $img_path, $status, $cid);
                        } else {
                            $upd = mysqli_prepare($conn, "UPDATE categories SET name = ?, description = ?, status = ? WHERE id = ?");
                            mysqli_stmt_bind_param($upd, "sssi", $name, $description, $status, $cid);
                        }
                        mysqli_stmt_execute($upd);
                        mysqli_stmt_close($upd);
                        set_flash('success', 'Category updated successfully.');
                        redirect_to('admin_categories.php');
                    }
                }
            }
        } elseif ($action === 'delete') {
            $cid = (int)($_POST['category_id'] ?? 0);
            $echk = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM events WHERE category_id = ?");
            mysqli_stmt_bind_param($echk, "i", $cid);
            mysqli_stmt_execute($echk);
            $ecount = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($echk))['c'] ?? 0);
            mysqli_stmt_close($echk);

            if ($ecount > 0) {
                set_flash('warning', 'Cannot delete a category that has events assigned. Deactivate it instead.');
            } else {
                $del = mysqli_prepare($conn, "DELETE FROM categories WHERE id = ?");
                mysqli_stmt_bind_param($del, "i", $cid);
                mysqli_stmt_execute($del);
                mysqli_stmt_close($del);
                set_flash('success', 'Unused category deleted.');
            }
            redirect_to('admin_categories.php');
        }
    }
}

$cat_res = mysqli_query($conn, "
    SELECT c.*, (SELECT COUNT(*) FROM events e WHERE e.category_id = c.id) AS event_count
    FROM categories c
    ORDER BY c.name ASC
");
$categories = [];
while ($row = mysqli_fetch_assoc($cat_res)) {
    $categories[] = $row;
}

$admin_page_title = 'Manage Categories';
include('admin_header.php');
?>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Event Categories</h1>
    <p class="text-muted-ev small mb-0">Add, edit, activate, or safely remove unused categories.</p>
</div>

<?php if (!empty($errors)): ?>
    <div class="ev-alert ev-alert-danger">
        <i class="fa-solid fa-circle-exclamation mt-1"></i>
        <div><?php echo e(implode(' ', $errors)); ?></div>
    </div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" class="ev-card-static p-4 mb-4">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="add">
    <h2 class="h6 fw-semibold text-accent mb-3"><i class="fa-solid fa-plus me-1"></i> Add New Category</h2>
    <div class="row g-3 align-items-end">
        <div class="col-md-3">
            <label class="ev-label small">Category Name *</label>
            <input type="text" name="name" class="form-control ev-input" placeholder="e.g. Comedy Shows" required>
        </div>
        <div class="col-md-3">
            <label class="ev-label small">Description</label>
            <input type="text" name="description" class="form-control ev-input" placeholder="Short description">
        </div>
        <div class="col-md-3">
            <label class="ev-label small">Image</label>
            <input type="file" name="image" class="form-control ev-input" accept=".jpg,.jpeg,.png,.webp">
        </div>
        <div class="col-md-1">
            <label class="ev-label small">Status</label>
            <select name="status" class="form-select ev-input px-2">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn-ev-primary w-100" style="padding:11px;"><i class="fa-solid fa-plus"></i> Add</button>
        </div>
    </div>
</form>

<div class="ev-card-static p-3">
    <div class="table-responsive">
        <table class="ev-table">
            <thead>
                <tr>
                    <th>Image</th>
                    <th>Name</th>
                    <th>Description</th>
                    <th>Events</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $cat): ?>
                    <tr>
                        <td>
                            <img src="<?php echo e(image_url($cat['image'], 'events/default.jpg')); ?>" alt="" style="width:54px;height:38px;object-fit:cover;border-radius:6px;border:1px solid var(--border);">
                        </td>
                        <td class="fw-medium text-light">
                            <i class="fa-solid <?php echo e(category_icon($cat['name'])); ?> text-accent me-2"></i><?php echo e($cat['name']); ?>
                        </td>
                        <td class="small text-muted-ev"><?php echo e($cat['description'] ?: '—'); ?></td>
                        <td><?php echo (int)$cat['event_count']; ?></td>
                        <td><?php echo status_badge($cat['status']); ?></td>
                        <td class="text-end">
                            <button type="button" class="btn-ev-outline py-1 px-2 small" data-bs-toggle="modal" data-bs-target="#editCat<?php echo (int)$cat['id']; ?>">
                                <i class="fa-solid fa-pen"></i>
                            </button>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="category_id" value="<?php echo (int)$cat['id']; ?>">
                                <button type="submit" class="btn-ev-outline py-1 px-2 small text-danger" data-confirm="Delete this category?">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php foreach ($categories as $cat): ?>
    <div class="modal fade" id="editCat<?php echo (int)$cat['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" enctype="multipart/form-data" class="modal-content" style="background:var(--bg-card);border:1px solid var(--border);color:var(--text-main);">
                <div class="modal-header" style="border-color:var(--border);">
                    <h5 class="modal-title">Edit Category</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="category_id" value="<?php echo (int)$cat['id']; ?>">
                    <div class="mb-3">
                        <label class="ev-label">Name</label>
                        <input type="text" name="name" class="form-control ev-input" value="<?php echo e($cat['name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="ev-label">Description</label>
                        <textarea name="description" class="form-control ev-input" rows="2"><?php echo e($cat['description']); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="ev-label">Replace Image</label>
                        <input type="file" name="image" class="form-control ev-input" accept=".jpg,.jpeg,.png,.webp">
                    </div>
                    <div>
                        <label class="ev-label">Status</label>
                        <select name="status" class="form-select ev-input">
                            <option value="active" <?php echo $cat['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $cat['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer" style="border-color:var(--border);">
                    <button type="button" class="btn-ev-outline py-2 px-3" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn-ev-primary py-2 px-3">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<?php include('admin_footer.php'); ?>
