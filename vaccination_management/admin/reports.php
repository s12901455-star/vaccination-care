<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');
$page_title = 'Vaccination Reports';

$period = $_GET['period'] ?? 'month';
if (!in_array($period, ['day', 'week', 'month'], true)) {
    $period = 'month';
}
$today = date('Y-m-d');

if ($period === 'day') {
    $start = $today;
    $label = 'Today';
} elseif ($period === 'week') {
    $start = date('Y-m-d', strtotime('-6 days'));
    $label = 'Last 7 Days';
} else {
    $start = date('Y-m-01');
    $label = 'This Month';
}

$completed = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM vaccination_records WHERE vaccination_date BETWEEN '$start' AND '$today'"))['c'];
$pending = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE status IN ('pending','approved') AND appointment_date >= '$today'"))['c'];
$by_vaccine = mysqli_query($conn, "
    SELECT v.name, COUNT(vr.id) AS total
    FROM vaccination_records vr
    JOIN vaccines v ON vr.vaccine_id = v.id
    WHERE vr.vaccination_date BETWEEN '$start' AND '$today'
    GROUP BY v.id, v.name ORDER BY total DESC
");
$by_hospital = mysqli_query($conn, "
    SELECT COALESCE(h.hospital_name, 'Hospital not recorded') AS hospital_name, COUNT(vr.id) AS total
    FROM vaccination_records vr
    LEFT JOIN hospitals h ON vr.hospital_id = h.id
    WHERE vr.vaccination_date BETWEEN '$start' AND '$today'
    GROUP BY h.id, h.hospital_name ORDER BY total DESC
");

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="page-title">Vaccination Reports</h4>
        <p class="text-muted small mb-0">Period: <?php echo $label; ?></p>
    </div>
    <div class="btn-group no-print">
        <a href="?period=day" class="btn btn-sm <?php echo $period==='day'?'btn-primary':'btn-outline-primary'; ?>">Daily</a>
        <a href="?period=week" class="btn btn-sm <?php echo $period==='week'?'btn-primary':'btn-outline-primary'; ?>">Weekly</a>
        <a href="?period=month" class="btn btn-sm <?php echo $period==='month'?'btn-primary':'btn-outline-primary'; ?>">Monthly</a>
        <button onclick="window.print()" class="btn btn-sm btn-outline-secondary"><i class="fas fa-print"></i> Print</button>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-label">Completed Vaccinations</div>
            <div class="stat-value text-success"><?php echo $completed; ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-label">Pending / Upcoming (from today)</div>
            <div class="stat-value text-warning"><?php echo $pending; ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-label">Report Period</div>
            <div class="stat-value" style="font-size:1.1rem;"><?php echo $label; ?></div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header">Vaccine-wise Report</div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th>Vaccine</th><th>Completed</th></tr></thead>
                    <tbody>
                        <?php if (mysqli_num_rows($by_vaccine)==0): ?>
                            <tr><td colspan="2" class="text-muted text-center py-3">No data</td></tr>
                        <?php else: while ($r = mysqli_fetch_assoc($by_vaccine)): ?>
                            <tr><td><?php echo e($r['name']); ?></td><td><strong><?php echo $r['total']; ?></strong></td></tr>
                        <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header">Hospital-wise Report</div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th>Hospital</th><th>Completed</th></tr></thead>
                    <tbody>
                        <?php if (mysqli_num_rows($by_hospital)==0): ?>
                            <tr><td colspan="2" class="text-muted text-center py-3">No data</td></tr>
                        <?php else: while ($r = mysqli_fetch_assoc($by_hospital)): ?>
                            <tr><td><?php echo e($r['hospital_name']); ?></td><td><strong><?php echo $r['total']; ?></strong></td></tr>
                        <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>