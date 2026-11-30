<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
$page_title = 'Reports';

$user_id = current_user_id();
$hospital = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, hospital_name FROM hospitals WHERE user_id=$user_id"));
$hospital_id = (int)$hospital['id'];

$completed = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE hospital_id=$hospital_id AND status='completed'"))['c'];
$pending = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE hospital_id=$hospital_id AND status='approved'"))['c'];
$missed = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE hospital_id=$hospital_id AND status='missed'"))['c'];

include __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
    <h4 class="page-title">Hospital Reports</h4>
    <p class="text-muted small"><?php echo e($hospital['hospital_name']); ?></p>
</div>

<div class="row g-3">
    <div class="col-md-4"><div class="stat-card"><div class="stat-label">Completed</div><div class="stat-value text-success"><?php echo $completed; ?></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-label">Upcoming Approved</div><div class="stat-value text-primary"><?php echo $pending; ?></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-label">Missed</div><div class="stat-value text-warning"><?php echo $missed; ?></div></div></div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>