<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');
$page_title = 'My Children';
$user_id = (int)current_user_id();
$parent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM parents WHERE user_id=$user_id"));
if (!$parent) {
    http_response_code(403);
    exit('Parent profile not found.');
}
$parent_id = (int)$parent['id'];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove') {
    $id = (int)($_POST['id'] ?? 0);
    mysqli_begin_transaction($conn);
    $child = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM children WHERE id=$id AND parent_id=$parent_id AND status='active' FOR UPDATE"));
    $open = $child ? mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE child_id=$id AND status IN ('pending','approved')")) : null;
    if (!$child) {
        $err = 'Child not found or already removed.';
    } elseif ((int)$open['c'] > 0) {
        $err = 'Cancel or resolve this child’s pending and approved appointments before removing the child.';
    } elseif (mysqli_query($conn, "UPDATE children SET status='inactive' WHERE id=$id AND parent_id=$parent_id AND status='active'") && mysqli_affected_rows($conn) === 1 && mysqli_commit($conn)) {
        header('Location: children.php?removed=1');
        exit;
    } else {
        $err = 'Unable to remove the child. Please try again.';
    }
    mysqli_rollback($conn);
}
$children = mysqli_query($conn, "SELECT * FROM children WHERE parent_id=$parent_id AND status='active' ORDER BY full_name");
include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div><h4 class="page-title">My Children</h4><p class="text-muted small mb-0">Manage your registered children</p></div>
    <a href="add_child.php" class="btn btn-primary"><i class="fas fa-plus me-1"></i> Add Child</a>
</div>
<?php if ($err): ?><div class="alert alert-danger"><?php echo e($err); ?></div><?php endif; ?>
<?php if (isset($_GET['added'])): ?><div class="alert alert-success">Child added successfully.</div><?php elseif (isset($_GET['updated'])): ?><div class="alert alert-success">Child updated successfully.</div><?php elseif (isset($_GET['removed'])): ?><div class="alert alert-success">Child removed from the active list; history has been retained.</div><?php endif; ?>
<div class="row g-3">
<?php if (mysqli_num_rows($children) === 0): ?>
    <div class="col-12"><div class="card"><div class="card-body empty-state"><p>No active children registered.</p><a href="add_child.php" class="btn btn-primary">Add Child</a></div></div></div>
<?php else: while ($ch = mysqli_fetch_assoc($children)):
    $id = (int)$ch['id'];
    $records = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM vaccination_records WHERE child_id=$id"))['c'];
    $now_sql = db_escape(date('Y-m-d H:i:s'));
    $next = mysqli_fetch_assoc(mysqli_query($conn, "SELECT a.*, v.name AS vaccine_name, h.hospital_name FROM appointments a JOIN vaccines v ON v.id=a.vaccine_id LEFT JOIN hospitals h ON h.id=a.hospital_id WHERE a.child_id=$id AND a.parent_id=$parent_id AND a.status IN ('pending','approved') AND TIMESTAMP(a.appointment_date,a.appointment_time) > '$now_sql' ORDER BY a.appointment_date,a.appointment_time,a.id LIMIT 1"));
    if ($next) {
        $target = strtotime($next['appointment_date'] . ' ' . $next['appointment_time']);
        $start = strtotime($next['created_at']);
        $remaining = max(0, $target - time());
        $progress = $target > $start ? max(0, min(100, (int)floor((time() - $start) * 100 / ($target - $start)))) : 0;
    }
?>
    <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body">
        <div class="d-flex align-items-center gap-3 mb-3">
            <?php if ($ch['profile_image']): ?><img src="child_image.php?id=<?php echo $id; ?>" alt="" class="rounded-circle" style="width:56px;height:56px;object-fit:cover"><?php else: ?><div class="avatar-md bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold fs-5"><?php echo e(strtoupper(substr($ch['full_name'], 0, 1))); ?></div><?php endif; ?>
            <div><h5 class="mb-0 fw-bold"><?php echo e($ch['full_name']); ?></h5><small class="text-muted"><?php echo e($ch['gender']); ?> · <?php echo age_in_months($ch['date_of_birth']); ?> months</small></div>
        </div>
        <div class="row g-2 small mb-3"><div class="col-6"><div class="text-muted">Date of Birth</div><div><?php echo date('d M Y', strtotime($ch['date_of_birth'])); ?></div></div><div class="col-6"><div class="text-muted">Blood Group</div><div><?php echo e($ch['blood_group'] ?: '—'); ?></div></div><div class="col-12"><div class="text-muted">Vaccination records</div><div><?php echo $records; ?></div></div></div>
        <?php if ($next): ?>
            <div class="border rounded p-2 mb-3 small">
                <div class="fw-semibold">Next appointment · <?php echo e(ucfirst($next['status'])); ?></div>
                <div><?php echo e($next['vaccine_name']); ?> · Dose <?php echo (int)$next['dose_number']; ?></div>
                <div><?php echo date('d M Y, h:i A', $target); ?> · <?php echo e($next['hospital_name'] ?? 'Hospital unavailable'); ?></div>
                <div class="mt-1 child-countdown" data-target="<?php echo (int)$target; ?>">In <?php echo floor($remaining / 86400); ?> days <?php echo floor(($remaining % 86400) / 3600); ?> hours</div>
                <div class="progress mt-2" role="progressbar" aria-label="Time elapsed since booking request" aria-valuenow="<?php echo $progress; ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:<?php echo $progress; ?>%"></div></div>
                <div class="text-muted">Time elapsed from original request to appointment: <?php echo $progress; ?>% (not vaccination progress)</div>
                <?php if ($next['status'] === 'pending'): ?><div class="text-muted">Awaiting admin review; date may change.</div><?php endif; ?>
            </div>
        <?php else: ?><p class="small text-muted">No upcoming pending or approved appointment.</p><?php endif; ?>
        <?php if ($ch['medical_notes']): ?><div class="alert alert-light small py-2 mb-3"><?php echo e($ch['medical_notes']); ?></div><?php endif; ?>
        <div class="d-flex flex-wrap gap-2"><a href="schedule.php?child_id=<?php echo $id; ?>" class="btn btn-sm btn-outline-primary">Schedule</a><a href="history.php?child_id=<?php echo $id; ?>" class="btn btn-sm btn-outline-secondary">History</a><a href="add_child.php?id=<?php echo $id; ?>" class="btn btn-sm btn-outline-secondary">Edit</a><form method="POST" onsubmit="return confirm('Remove this child from the active list? History will be kept.');"><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?php echo $id; ?>"><button class="btn btn-sm btn-outline-danger" type="submit">Remove</button></form></div>
    </div></div></div>
<?php endwhile; endif; ?>
</div>
<script>
function updateChildCountdowns() {
    document.querySelectorAll('.child-countdown').forEach(function (el) {
        const seconds = Math.floor(Number(el.dataset.target) - Date.now() / 1000);
        el.textContent = seconds <= 0 ? 'Appointment time has passed; check its status.' : 'In ' + Math.floor(seconds / 86400) + ' days ' + Math.floor(seconds % 86400 / 3600) + ' hours ' + Math.floor(seconds % 3600 / 60) + ' minutes';
    });
}
updateChildCountdowns();
setInterval(updateChildCountdowns, 60000);
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
