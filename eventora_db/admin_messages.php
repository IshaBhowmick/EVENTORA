<?php
include_once(__DIR__ . '/functions.php');
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['message_id'])) {
    if (!csrf_check()) {
        set_flash('danger', 'Security token mismatch.');
        redirect_to('admin_messages.php');
    }
    $mid = (int)$_POST['message_id'];
    $action = $_POST['action'];

    if ($mid > 0 && in_array($action, ['read', 'replied'], true)) {
        $stmt = mysqli_prepare($conn, "UPDATE contact_messages SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $action, $mid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        set_flash('success', 'Message marked as ' . $action . '.');
    } elseif ($mid > 0 && $action === 'delete') {
        $del = mysqli_prepare($conn, "DELETE FROM contact_messages WHERE id = ?");
        mysqli_stmt_bind_param($del, "i", $mid);
        mysqli_stmt_execute($del);
        mysqli_stmt_close($del);
        set_flash('success', 'Message deleted.');
    }
    redirect_to('admin_messages.php');
}

$res = mysqli_query($conn, "SELECT * FROM contact_messages ORDER BY created_at DESC");
$messages = [];
while ($row = mysqli_fetch_assoc($res)) {
    $messages[] = $row;
}

$admin_page_title = 'Contact Messages';
include('admin_header.php');
?>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Contact Messages</h1>
    <p class="text-muted-ev small mb-0">Read, triage, and manage inquiries submitted via the Contact page.</p>
</div>

<div class="ev-card-static p-3">
    <?php if (!empty($messages)): ?>
        <div class="row g-3">
            <?php foreach ($messages as $m): ?>
                <div class="col-12">
                    <div class="p-3 rounded-3" style="background:var(--bg-secondary);border:1px solid var(--border);">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="fw-semibold text-light"><?php echo e($m['subject']); ?></div>
                                <div class="small text-muted-ev">
                                    <i class="fa-solid fa-user text-accent me-1"></i><?php echo e($m['name']); ?>
                                    &bull; <a href="mailto:<?php echo e($m['email']); ?>"><?php echo e($m['email']); ?></a>
                                    &bull; <?php echo e(date('d M Y, g:i A', strtotime($m['created_at']))); ?>
                                </div>
                            </div>
                            <?php echo status_badge($m['status']); ?>
                        </div>
                        <p class="small text-light mb-3" style="white-space:pre-line;"><?php echo e($m['message']); ?></p>
                        <form method="POST" class="d-flex flex-wrap gap-2">
                            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                            <input type="hidden" name="message_id" value="<?php echo (int)$m['id']; ?>">
                            <button type="submit" name="action" value="read" class="btn-ev-outline py-1 px-3 small">
                                <i class="fa-solid fa-envelope-open"></i> Mark Read
                            </button>
                            <button type="submit" name="action" value="replied" class="btn-ev-primary py-1 px-3 small">
                                <i class="fa-solid fa-check"></i> Mark Replied
                            </button>
                            <button type="submit" name="action" value="delete" class="btn-ev-danger py-1 px-3 small ms-auto" data-confirm="Delete this message?">
                                <i class="fa-solid fa-trash"></i> Delete
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="text-muted-ev small mb-0 p-3">No contact messages received yet.</p>
    <?php endif; ?>
</div>

<?php include('admin_footer.php'); ?>
