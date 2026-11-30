<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');
$page_title = 'Parent Dashboard';
$user_id = (int)current_user_id();
$parent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM parents WHERE user_id=$user_id"));
if (!$parent) {
    http_response_code(403);
    exit('Parent profile not found.');
}
$parent_id = (int)$parent['id'];
$now_sql = db_escape(date('Y-m-d H:i:s'));
$children_count = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM children WHERE parent_id=$parent_id AND status='active'"))['c'];
$upcoming = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments a JOIN children c ON c.id=a.child_id WHERE a.parent_id=$parent_id AND c.status='active' AND a.status='approved' AND TIMESTAMP(a.appointment_date,a.appointment_time) > '$now_sql'"))['c'];
$completed = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE parent_id=$parent_id AND status='completed'"))['c'];
$pending = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE parent_id=$parent_id AND status='pending'"))['c'];
$children = mysqli_query($conn, "SELECT * FROM children WHERE parent_id=$parent_id AND status='active' ORDER BY full_name");
$next_appts = mysqli_query($conn, "SELECT a.*, c.full_name AS child_name, v.name AS vaccine_name, h.hospital_name FROM appointments a JOIN children c ON a.child_id=c.id JOIN vaccines v ON a.vaccine_id=v.id LEFT JOIN hospitals h ON a.hospital_id=h.id WHERE a.parent_id=$parent_id AND c.status='active' AND a.status='approved' AND TIMESTAMP(a.appointment_date,a.appointment_time) > '$now_sql' ORDER BY a.appointment_date,a.appointment_time,a.id");
include __DIR__ . '/../includes/header.php';
?>
<div class="welcome-banner mb-4">
    <div class="position-relative" style="z-index:1">
        <h2 class="mb-1">Welcome, <?php echo e($parent['full_name']); ?></h2>
        <p class="mb-2">Track your children's vaccination schedule and appointments in one place.</p>
        <a href="add_child.php" class="btn btn-light btn-sm">Add Child</a>
    </div>
    <img src="<?php echo BASE_URL; ?>/assets/images/vaxcare-healthcare-2.jpg" alt="" class="banner-img d-none d-lg-block" style="max-width:260px;">
</div>
<div class="row g-3 mb-4">
    <div class="col-6 col-md">
        <div class="stat-card featured">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Active Children</div>
                    <div class="stat-value"><?php echo $children_count; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-child"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Upcoming</div>
                    <div class="stat-value text-primary"><?php echo $upcoming; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Completed</div>
                    <div class="stat-value text-success"><?php echo $completed; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Pending</div>
                    <div class="stat-value text-warning"><?php echo $pending; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
            </div>
        </div>
    </div>
</div>
<div class="mb-4"><h5 class="fw-semibold mb-3">Upcoming approved appointments</h5>
<?php if (mysqli_num_rows($next_appts) === 0): ?><div class="card"><div class="card-body empty-state py-4"><p>No upcoming approved appointments.</p><a href="book.php" class="btn btn-primary btn-sm">Request an Appointment</a></div></div><?php else: ?><div class="row g-3">
<?php while ($appt = mysqli_fetch_assoc($next_appts)):
    $target = strtotime($appt['appointment_date'] . ' ' . $appt['appointment_time']);
    $remaining = max(0, $target - time());
?>
<div class="col-md-6 col-xl-4"><div class="countdown-card h-100"><div class="countdown-body"><div class="fw-bold"><?php echo e($appt['child_name']); ?></div><div><?php echo e($appt['vaccine_name']); ?> · Dose <?php echo (int)$appt['dose_number']; ?></div><div class="small text-muted mt-2"><?php echo date('d M Y, h:i A', $target); ?> · <?php echo e($appt['hospital_name'] ?? 'Hospital unavailable'); ?></div><div class="mt-2 appointment-countdown" data-target="<?php echo $target; ?>">In <?php echo floor($remaining / 86400); ?> days <?php echo floor(($remaining % 86400) / 3600); ?> hours <?php echo floor(($remaining % 3600) / 60); ?> minutes</div><a href="appointments.php" class="btn btn-outline-primary btn-sm mt-2">View Details</a></div></div></div>
<?php endwhile; ?></div><?php endif; ?></div>
<div class="card"><div class="card-header d-flex justify-content-between"><span><i class="fas fa-child me-2"></i>My Children</span><a href="children.php" class="btn btn-sm btn-outline-primary">View All</a></div><div class="card-body">
<?php if (mysqli_num_rows($children) === 0): ?><div class="empty-state py-3"><p>No active children registered.</p><a href="add_child.php" class="btn btn-primary btn-sm">Add Your First Child</a></div><?php else: ?><div class="row g-3"><?php while ($ch = mysqli_fetch_assoc($children)):
    $id = (int)$ch['id'];
    $done = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM vaccination_records WHERE child_id=$id"))['c'];
    $next = mysqli_fetch_assoc(mysqli_query($conn, "SELECT a.appointment_date, v.name AS vaccine_name FROM appointments a JOIN vaccines v ON v.id=a.vaccine_id WHERE a.child_id=$id AND a.status='approved' AND a.appointment_date >= CURDATE() ORDER BY a.appointment_date ASC LIMIT 1"));
?>
<div class="col-md-6 col-xl-4">
    <div class="card h-100 border-0 shadow-sm" style="border-radius:16px">
        <div class="card-body">
            <div class="d-flex align-items-center gap-3 mb-3">
                <?php if (!empty($ch['profile_image'])): ?>
                    <img src="child_image.php?id=<?php echo $id; ?>" alt="" class="avatar-md">
                <?php else: ?>
                    <div class="avatar-md"><?php echo e(strtoupper(substr($ch['full_name'], 0, 1))); ?></div>
                <?php endif; ?>
                <div class="flex-grow-1">
                    <div class="fw-semibold"><?php echo e($ch['full_name']); ?></div>
                    <small class="text-muted"><?php echo age_in_months($ch['date_of_birth']); ?> months · <?php echo e(ucfirst($ch['gender'] ?? '')); ?></small>
                </div>
            </div>
            <div class="d-flex justify-content-between small mb-2">
                <span class="text-muted">Vaccination records</span>
                <span class="fw-semibold"><?php echo $done; ?></span>
            </div>
            <div class="progress mb-3" style="height:8px;border-radius:999px;background:var(--mint-soft)">
                <div class="progress-bar" role="progressbar" style="width:<?php echo min(100, $done * 12); ?>%;background:var(--primary);border-radius:999px"></div>
            </div>
            <?php if ($next): ?>
                <div class="small p-2 rounded-3" style="background:var(--mint-soft)">
                    <i class="fas fa-calendar-check text-primary me-1"></i>
                    Next: <strong><?php echo e($next['vaccine_name']); ?></strong>
                    <span class="text-muted">· <?php echo e($next['appointment_date']); ?></span>
                </div>
            <?php else: ?>
                <div class="small text-muted"><i class="fas fa-check-circle text-success me-1"></i>No upcoming approved dose</div>
            <?php endif; ?>
            <div class="mt-3">
                <a href="children.php" class="btn btn-sm btn-outline-primary">View profile</a>
                <a href="book.php?child_id=<?php echo $id; ?>" class="btn btn-sm btn-primary">Book</a>
            </div>
        </div>
    </div>
</div>
<?php endwhile; ?></div><?php endif; ?></div></div>
<script>
function updateAppointmentCountdowns() {
    document.querySelectorAll('.appointment-countdown').forEach(function (el) {
        const seconds = Math.floor(Number(el.dataset.target) - Date.now() / 1000);
        if (seconds <= 0) { el.textContent = 'Appointment time has passed; check its status.'; return; }
        el.textContent = 'In ' + Math.floor(seconds / 86400) + ' days ' + Math.floor(seconds % 86400 / 3600) + ' hours ' + Math.floor(seconds % 3600 / 60) + ' minutes';
    });
}
updateAppointmentCountdowns();
setInterval(updateAppointmentCountdowns, 60000);
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
