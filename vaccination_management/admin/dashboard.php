<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');

$page_title = 'Admin Dashboard';

// Statistics
$stats = [];
$queries = [
    'parents' => "SELECT COUNT(*) AS c FROM parents",
    'children' => "SELECT COUNT(*) AS c FROM children WHERE status = 'active'",
    'hospitals' => "SELECT COUNT(*) AS c FROM hospitals WHERE is_approved = 1",
    'vaccines' => "SELECT COUNT(*) AS c FROM vaccines WHERE is_available = 1",
    'appointments' => "SELECT COUNT(*) AS c FROM appointments",
    'completed' => "SELECT COUNT(*) AS c FROM appointments WHERE status = 'completed'",
    'pending' => "SELECT COUNT(*) AS c FROM appointments WHERE status = 'pending'",
    'rejected' => "SELECT COUNT(*) AS c FROM appointments WHERE status = 'rejected'",
];

foreach ($queries as $key => $sql) {
    $r = mysqli_query($conn, $sql);
    $stats[$key] = (int)mysqli_fetch_assoc($r)['c'];
}

$extra_stats = [];
$extra_queries = [
    'doctors' => "SELECT COUNT(*) AS total FROM doctors",
    'records' => "SELECT COUNT(*) AS total FROM vaccination_records",
    'invoiced' => "SELECT COALESCE(SUM(charge - discount), 0.00) AS total FROM billing_invoices",
    'payments' => "SELECT COALESCE(SUM(amount), 0.00) AS total FROM billing_payments",
];
foreach ($extra_queries as $key => $sql) {
    $result = mysqli_query($conn, $sql);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    $extra_stats[$key] = $row ? $row['total'] : null;
}

$status_counts = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'completed' => 0,
    'missed' => 0,
    'cancelled' => 0,
];
$status_result = mysqli_query($conn, "SELECT status, COUNT(*) AS total FROM appointments GROUP BY status ORDER BY status");
if ($status_result) {
    while ($row = mysqli_fetch_assoc($status_result)) {
        $status = $row['status'] === null || $row['status'] === '' ? '(Not recorded)' : $row['status'];
        $status_counts[$status] = (int)$row['total'];
    }
}
$status_labels = array_map('ucfirst', array_keys($status_counts));

$month_start = new DateTimeImmutable(date('Y-m-01'));
$month_counts = [];
for ($i = 5; $i >= 0; $i--) {
    $month = $month_start->modify('-' . $i . ' months');
    $month_counts[$month->format('Y-m')] = 0;
}
$trend_start = $month_start->modify('-5 months')->format('Y-m-d');
$trend_end = date('Y-m-d');
$trend_result = mysqli_query($conn, "
    SELECT DATE_FORMAT(vaccination_date, '%Y-%m') AS month, COUNT(*) AS total
    FROM vaccination_records
    WHERE vaccination_date BETWEEN '$trend_start' AND '$trend_end'
    GROUP BY DATE_FORMAT(vaccination_date, '%Y-%m')
    ORDER BY month
");
if ($trend_result) {
    while ($row = mysqli_fetch_assoc($trend_result)) {
        if (array_key_exists($row['month'], $month_counts)) {
            $month_counts[$row['month']] = (int)$row['total'];
        }
    }
}
$month_labels = [];
foreach (array_keys($month_counts) as $month) {
    $month_labels[] = date('M Y', strtotime($month . '-01'));
}

// Upcoming / due vaccinations (from approved appointments)
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$week = date('Y-m-d', strtotime('+7 days'));

$due_today = mysqli_query($conn, "
    SELECT a.*, c.full_name AS child_name, v.name AS vaccine_name, h.hospital_name, p.full_name AS parent_name
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN hospitals h ON a.hospital_id = h.id
    JOIN parents p ON a.parent_id = p.id
    WHERE a.status = 'approved' AND a.appointment_date = '$today'
    ORDER BY a.appointment_time ASC LIMIT 10
");

$due_soon = mysqli_query($conn, "
    SELECT a.*, c.full_name AS child_name, v.name AS vaccine_name, h.hospital_name
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN hospitals h ON a.hospital_id = h.id
    WHERE a.status = 'approved' AND a.appointment_date BETWEEN '$today' AND '$week'
    ORDER BY a.appointment_date, a.appointment_time LIMIT 8
");

$overdue = mysqli_query($conn, "
    SELECT a.*, c.full_name AS child_name, v.name AS vaccine_name
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    WHERE a.status = 'approved' AND a.appointment_date < '$today'
    ORDER BY a.appointment_date DESC LIMIT 5
");

// Recent appointments
$recent = mysqli_query($conn, "
    SELECT a.*, c.full_name AS child_name, v.name AS vaccine_name, p.full_name AS parent_name
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN parents p ON a.parent_id = p.id
    ORDER BY a.created_at DESC LIMIT 6
");

include __DIR__ . '/../includes/header.php';
?>

<div class="welcome-banner mb-4">
    <div class="position-relative" style="z-index:1">
        <h2 class="mb-1">Welcome back, Administrator</h2>
        <p class="mb-0">VAXCARE command center — live vaccination insights and operations overview.</p>
        <p class="small mt-2 mb-0 opacity-75"><?php echo date('l, d F Y'); ?></p>
    </div>
    <img src="<?php echo BASE_URL; ?>/assets/images/vaxcare-healthcare-1.jpg" alt="" class="banner-img d-none d-lg-block" style="max-width:280px;">
</div>

<!-- KPI Stats -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card featured">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Parents</div>
                    <div class="stat-value"><?php echo $stats['parents']; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-users"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Children</div>
                    <div class="stat-value"><?php echo $stats['children']; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-child"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Hospitals</div>
                    <div class="stat-value"><?php echo $stats['hospitals']; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-hospital"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Vaccines</div>
                    <div class="stat-value"><?php echo $stats['vaccines']; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-syringe"></i></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Appointments</div>
                    <div class="stat-value"><?php echo $stats['appointments']; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Completed</div>
                    <div class="stat-value text-success"><?php echo $stats['completed']; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Pending</div>
                    <div class="stat-value text-warning"><?php echo $stats['pending']; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Rejected</div>
                    <div class="stat-value text-danger"><?php echo $stats['rejected']; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
            </div>
        </div>
    </div>
</div>

<!-- Secondary metrics strip -->
<div class="card mb-4">
    <div class="card-body py-3">
        <div class="row g-3 text-center text-md-start align-items-center">
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3 justify-content-center justify-content-md-start">
                    <div class="stat-icon"><i class="fas fa-user-md"></i></div>
                    <div>
                        <div class="stat-label mb-0">Doctors</div>
                        <div class="fw-bold fs-5"><?php echo $extra_stats['doctors'] === null ? '—' : e($extra_stats['doctors']); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3 justify-content-center justify-content-md-start">
                    <div class="stat-icon"><i class="fas fa-notes-medical"></i></div>
                    <div>
                        <div class="stat-label mb-0">Vaccination Records</div>
                        <div class="fw-bold fs-5"><?php echo $extra_stats['records'] === null ? '—' : e($extra_stats['records']); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3 justify-content-center justify-content-md-start">
                    <div class="stat-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                    <div>
                        <div class="stat-label mb-0">Invoiced (PKR)</div>
                        <div class="fw-bold fs-5"><?php echo $extra_stats['invoiced'] === null ? '—' : number_format((float)$extra_stats['invoiced'], 0); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3 justify-content-center justify-content-md-start">
                    <div class="stat-icon"><i class="fas fa-hand-holding-usd"></i></div>
                    <div>
                        <div class="stat-label mb-0">Payments (PKR)</div>
                        <div class="fw-bold fs-5"><?php echo $extra_stats['payments'] === null ? '—' : number_format((float)$extra_stats['payments'], 0); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Current Appointment Status</div>
            <div class="card-body">
                <?php if (!$status_result): ?>
                    <p class="text-muted mb-0">Appointment status data is unavailable.</p>
                <?php else: ?>
                    <?php if (array_sum($status_counts) === 0): ?>
                        <p class="text-muted">No appointments recorded.</p>
                    <?php else: ?>
                        <p id="status-chart-fallback" class="text-muted small">Chart unavailable; the counts are shown below.</p>
                        <div id="status-chart-wrap" style="position:relative;height:260px" hidden><canvas id="status-chart" aria-hidden="true"></canvas></div>
                    <?php endif; ?>
                    <div class="table-responsive mt-3">
                        <table class="table table-sm mb-0">
                            <caption>Current appointment counts by status</caption>
                            <thead><tr><th scope="col">Status</th><th scope="col">Appointments</th></tr></thead>
                            <tbody>
                                <?php foreach (array_values($status_counts) as $index => $count): ?>
                                    <tr><th scope="row"><?php echo e($status_labels[$index]); ?></th><td><?php echo $count; ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Vaccination Records by Month</div>
            <div class="card-body">
                <p class="text-muted small">Last six calendar months through <?php echo e(date('d M Y')); ?>, by vaccination date.</p>
                <?php if (!$trend_result): ?>
                    <p class="text-muted mb-0">Vaccination record data is unavailable.</p>
                <?php else: ?>
                    <?php if (array_sum($month_counts) === 0): ?>
                        <p class="text-muted">No vaccination records in this period.</p>
                    <?php else: ?>
                        <p id="trend-chart-fallback" class="text-muted small">Chart unavailable; the counts are shown below.</p>
                        <div id="trend-chart-wrap" style="position:relative;height:260px" hidden><canvas id="trend-chart" aria-hidden="true"></canvas></div>
                    <?php endif; ?>
                    <div class="table-responsive mt-3">
                        <table class="table table-sm mb-0">
                            <caption>Vaccination records by vaccination month</caption>
                            <thead><tr><th scope="col">Month</th><th scope="col">Records</th></tr></thead>
                            <tbody>
                                <?php foreach (array_values($month_counts) as $index => $count): ?>
                                    <tr><th scope="row"><?php echo e($month_labels[$index]); ?></th><td><?php echo $count; ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Due Today / Countdown Section -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-clock me-2 text-primary"></i>Vaccinations Due Today</span>
                <a href="appointments.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body p-0">
                <?php if (mysqli_num_rows($due_today) === 0): ?>
                    <div class="empty-state py-4">
                        <i class="fas fa-calendar-check"></i>
                        <p class="mb-0">No vaccinations scheduled for today</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Child</th>
                                    <th>Vaccine</th>
                                    <th>Hospital</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = mysqli_fetch_assoc($due_today)): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?php echo e($row['child_name']); ?></div>
                                        <small class="text-muted"><?php echo e($row['parent_name']); ?></small>
                                    </td>
                                    <td><?php echo e($row['vaccine_name']); ?> <span class="badge bg-light text-dark">Dose <?php echo $row['dose_number']; ?></span></td>
                                    <td><?php echo e($row['hospital_name']); ?></td>
                                    <td><?php echo date('h:i A', strtotime($row['appointment_time'])); ?></td>
                                    <td><span class="status-badge status-today">Today</span></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Upcoming within 7 days -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <i class="fas fa-calendar-alt me-2 text-primary"></i>Upcoming (Next 7 Days)
            </div>
            <div class="card-body">
                <?php if (mysqli_num_rows($due_soon) === 0): ?>
                    <div class="empty-state py-3">
                        <p class="mb-0 small">No upcoming appointments</p>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php while ($row = mysqli_fetch_assoc($due_soon)):
                            $cd = get_countdown_status($row['appointment_date'], false, $row['appointment_time']);
                        ?>
                        <div class="list-group-item px-0 py-2 border-0 border-bottom">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="fw-semibold small"><?php echo e($row['child_name']); ?></div>
                                    <div class="text-muted" style="font-size:0.8rem;">
                                        <?php echo e($row['vaccine_name']); ?> · <?php echo e($row['hospital_name']); ?>
                                    </div>
                                    <div class="text-muted" style="font-size:0.75rem;">
                                        <?php echo date('d M Y', strtotime($row['appointment_date'])); ?> · <?php echo date('h:i A', strtotime($row['appointment_time'])); ?>
                                    </div>
                                </div>
                                <span class="status-badge status-<?php echo $cd['status']; ?>">
                                    <?php echo $cd['days'] > 0 ? $cd['days'] . 'd' : $cd['label']; ?>
                                </span>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Overdue & Recent -->
<div class="row g-4 mt-1">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header text-danger">
                <i class="fas fa-exclamation-triangle me-2"></i>Overdue Vaccinations
            </div>
            <div class="card-body p-0">
                <?php if (mysqli_num_rows($overdue) === 0): ?>
                    <div class="empty-state py-3"><p class="mb-0 small text-success">No overdue appointments</p></div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php while ($row = mysqli_fetch_assoc($overdue)): ?>
                        <li class="list-group-item d-flex justify-content-between">
                            <div>
                                <div class="fw-semibold small"><?php echo e($row['child_name']); ?></div>
                                <small class="text-muted"><?php echo e($row['vaccine_name']); ?> · Due <?php echo date('d M', strtotime($row['appointment_date'])); ?></small>
                            </div>
                            <span class="status-badge status-overdue">Overdue</span>
                        </li>
                        <?php endwhile; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <span><i class="fas fa-history me-2"></i>Recent Appointment Requests</span>
                <a href="appointments.php" class="btn btn-sm btn-outline-primary">Manage</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Booking ID</th>
                                <th>Child</th>
                                <th>Vaccine</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent) === 0): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No appointments yet</td></tr>
                            <?php else:
                                while ($row = mysqli_fetch_assoc($recent)):
                            ?>
                            <tr>
                                <td><code class="small"><?php echo e($row['booking_id']); ?></code></td>
                                <td><?php echo e($row['child_name']); ?></td>
                                <td><?php echo e($row['vaccine_name']); ?></td>
                                <td><?php echo date('d M Y', strtotime($row['appointment_date'])); ?></td>
                                <td><span class="status-badge status-<?php echo $row['status']; ?>"><?php echo ucfirst($row['status']); ?></span></td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.Chart !== 'function') return;

    const data = <?php echo json_encode([
        'statusLabels' => $status_labels,
        'statusCounts' => array_values($status_counts),
        'monthLabels' => $month_labels,
        'monthCounts' => array_values($month_counts),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?: 'null'; ?>;
    if (!data) return;
    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const animation = reduceMotion ? false : undefined;

    function renderChart(id, config) {
        const canvas = document.getElementById(id + '-chart');
        const wrap = document.getElementById(id + '-chart-wrap');
        const fallback = document.getElementById(id + '-chart-fallback');
        if (!canvas || !wrap || !fallback) return;
        try {
            wrap.hidden = false;
            new window.Chart(canvas, config);
            fallback.hidden = true;
        } catch (error) {
            wrap.hidden = true;
        }
    }

    renderChart('status', {
        type: 'doughnut',
        data: {
            labels: data.statusLabels,
            datasets: [{
                label: 'Appointments',
                data: data.statusCounts,
                backgroundColor: ['#e8a317', '#2764bf', '#d64a4a', '#299865', '#8854b8', '#687786']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: animation,
            plugins: { legend: { position: 'bottom' } }
        }
    });
    renderChart('trend', {
        type: 'line',
        data: {
            labels: data.monthLabels,
            datasets: [{
                label: 'Vaccination records',
                data: data.monthCounts,
                borderColor: '#2764bf',
                backgroundColor: '#2764bf',
                tension: 0,
                pointRadius: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: animation,
            scales: { y: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: 'Records' } } },
            plugins: { legend: { display: false } }
        }
    });
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>