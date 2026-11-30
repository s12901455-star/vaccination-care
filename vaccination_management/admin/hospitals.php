<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');
$page_title = 'Manage Hospitals';

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'approve' && $id) {
        mysqli_query($conn, "UPDATE hospitals SET is_approved=1 WHERE id=$id");
        $u = mysqli_query($conn, "SELECT user_id, hospital_name FROM hospitals WHERE id=$id");
        if ($r = mysqli_fetch_assoc($u)) {
            mysqli_query($conn, "UPDATE users SET status='active' WHERE id=" . (int)$r['user_id']);
            create_notification($r['user_id'], 'Hospital Approved', 'Your hospital account has been approved. You can now login and manage appointments.', 'success');
        }
        $msg = 'Hospital approved.';
    } elseif ($action === 'reject' && $id) {
        mysqli_query($conn, "UPDATE hospitals SET is_approved=0 WHERE id=$id");
        $u = mysqli_query($conn, "SELECT user_id FROM hospitals WHERE id=$id");
        if ($r = mysqli_fetch_assoc($u)) {
            mysqli_query($conn, "UPDATE users SET status='rejected' WHERE id=" . (int)$r['user_id']);
            create_notification($r['user_id'], 'Hospital Rejected', 'Your hospital registration was not approved.', 'danger');
        }
        $msg = 'Hospital rejected.';
    } elseif ($action === 'toggle' && $id) {
        $cur = mysqli_fetch_assoc(mysqli_query($conn, "SELECT is_approved FROM hospitals WHERE id=$id"));
        $new = $cur['is_approved'] ? 0 : 1;
        mysqli_query($conn, "UPDATE hospitals SET is_approved=$new WHERE id=$id");
        $msg = 'Hospital status updated.';
    }
}

$hospitals = mysqli_query($conn, "
    SELECT h.*, u.email, u.status AS user_status, u.created_at AS reg_date
    FROM hospitals h
    JOIN users u ON h.user_id = u.id
    ORDER BY h.is_approved ASC, h.created_at DESC
");

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="page-title">Manage Hospitals</h4>
        <p class="text-muted small mb-0">Approve registrations and manage hospital accounts</p>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Hospital</th>
                        <th>Contact</th>
                        <th>Location</th>
                        <th>Registered</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($h = mysqli_fetch_assoc($hospitals)): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?php echo e($h['hospital_name']); ?></div>
                            <small class="text-muted"><?php echo e($h['email']); ?></small>
                        </td>
                        <td><?php echo e($h['phone']); ?></td>
                        <td>
                            <?php echo e($h['city']); ?><br>
                            <small class="text-muted"><?php echo e($h['address']); ?></small>
                        </td>
                        <td><?php echo date('d M Y', strtotime($h['reg_date'])); ?></td>
                        <td>
                            <?php if ($h['is_approved']): ?>
                                <span class="status-badge status-completed">Approved</span>
                            <?php else: ?>
                                <span class="status-badge status-pending">Pending</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!$h['is_approved']): ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="id" value="<?php echo $h['id']; ?>">
                                    <button class="btn btn-sm btn-success"><i class="fas fa-check"></i> Approve</button>
                                </form>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="id" value="<?php echo $h['id']; ?>">
                                    <button class="btn btn-sm btn-outline-danger"><i class="fas fa-times"></i></button>
                                </form>
                            <?php else: ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?php echo $h['id']; ?>">
                                    <button class="btn btn-sm btn-outline-warning">Deactivate</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>