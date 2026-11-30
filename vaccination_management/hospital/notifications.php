<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
$page_title = 'Notifications';

$user_id = (int)current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_all') {
        mysqli_query($conn, "UPDATE notifications SET is_read=1 WHERE user_id=$user_id");
    } elseif ($action === 'read') {
        $nid = int_id($_POST['id'] ?? 0);
        if ($nid > 0) {
            mysqli_query($conn, "UPDATE notifications SET is_read=1 WHERE id=$nid AND user_id=$user_id");
        }
    }
    header('Location: notifications.php');
    exit;
}

$notifs = mysqli_query($conn, "SELECT * FROM notifications WHERE user_id=$user_id ORDER BY created_at DESC LIMIT 50");

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="page-title">Notifications</h4>
    <form method="POST" class="d-inline">
        <input type="hidden" name="action" value="mark_all">
        <button type="submit" class="btn btn-sm btn-outline-primary">Mark all as read</button>
    </form>
</div>

<div class="card">
    <div class="list-group list-group-flush">
        <?php if (!$notifs || mysqli_num_rows($notifs) === 0): ?>
            <div class="empty-state py-5"><i class="fas fa-bell-slash"></i><p>No notifications</p></div>
        <?php else:
            while ($n = mysqli_fetch_assoc($notifs)):
        ?>
        <form method="POST" class="list-group-item list-group-item-action <?php echo $n['is_read']?'':'bg-light'; ?> m-0 p-0">
            <input type="hidden" name="action" value="read">
            <input type="hidden" name="id" value="<?php echo (int)$n['id']; ?>">
            <button type="submit" class="w-100 text-start border-0 bg-transparent p-3">
                <div class="d-flex gap-3">
                    <div class="notif-icon bg-<?php echo $n['type']==='success'?'success':($n['type']==='danger'?'danger':($n['type']==='warning'?'warning':'primary')); ?>">
                        <i class="fas fa-<?php echo $n['type']==='success'?'check':($n['type']==='danger'?'times':($n['type']==='warning'?'exclamation':'info')); ?>"></i>
                    </div>
                    <div class="flex-grow-1">
                        <div class="d-flex justify-content-between">
                            <strong><?php echo e($n['title']); ?></strong>
                            <small class="text-muted"><?php echo date('d M Y H:i', strtotime($n['created_at'])); ?></small>
                        </div>
                        <div class="text-muted small"><?php echo e($n['message']); ?></div>
                    </div>
                </div>
            </button>
        </form>
        <?php endwhile; endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
