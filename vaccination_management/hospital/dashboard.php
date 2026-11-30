<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
$page_title = 'Hospital Dashboard';

$user_id = (int)current_user_id();
$hospital = mysqli_fetch_assoc(mysqli_query($conn, "SELECT h.* FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.user_id=$user_id AND h.is_approved=1 AND u.role='hospital' AND u.status='active'"));
if (!$hospital) {
    http_response_code(403);
    exit('Hospital account is not active and approved.');
}
$hospital_id = (int)$hospital['id'];

$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$week = date('Y-m-d', strtotime('+7 days'));

$total = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE hospital_id=$hospital_id"))['c'];
$today_count = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE hospital_id=$hospital_id AND appointment_date='$today' AND status='approved'"))['c'];
$completed = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE hospital_id=$hospital_id AND status='completed'"))['c'];
$pending = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE hospital_id=$hospital_id AND status='approved' AND appointment_date >= '$today'"))['c'];
$vaccines_count = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM vaccine_inventory vi JOIN vaccines v ON v.id=vi.vaccine_id WHERE vi.hospital_id=$hospital_id AND vi.is_available=1 AND vi.quantity>0 AND v.is_available=1"))['c'];

// Today's appointments
$today_appts = mysqli_query($conn, "
    SELECT a.*, c.full_name AS child_name, c.date_of_birth, v.name AS vaccine_name, p.full_name AS parent_name, p.phone AS parent_phone
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN parents p ON a.parent_id = p.id
    WHERE a.hospital_id = $hospital_id AND a.status = 'approved' AND a.appointment_date = '$today'
    ORDER BY a.appointment_time
");

// Upcoming countdown list
$upcoming = mysqli_query($conn, "
    SELECT a.*, c.full_name AS child_name, c.date_of_birth, v.name AS vaccine_name, p.full_name AS parent_name, p.phone
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN parents p ON a.parent_id = p.id
    WHERE a.hospital_id = $hospital_id AND a.status = 'approved' AND a.appointment_date BETWEEN '$today' AND '$week'
    ORDER BY a.appointment_date, a.appointment_time
    LIMIT 10
");


// Analytics data for charts (scoped to this hospital)
$status_counts = ['pending'=>0,'approved'=>0,'completed'=>0,'rejected'=>0,'missed'=>0,'cancelled'=>0];
$sr = mysqli_query($conn, "SELECT status, COUNT(*) AS total FROM appointments WHERE hospital_id=$hospital_id GROUP BY status");
if ($sr) {
    while ($row = mysqli_fetch_assoc($sr)) {
        $st = $row['status'] ?: 'pending';
        if (isset($status_counts[$st])) $status_counts[$st] = (int)$row['total'];
        else $status_counts[$st] = (int)$row['total'];
    }
}

// Last 7 days appointment counts
$week_labels = [];
$week_counts = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $week_labels[] = date('D d', strtotime($d));
    $r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE hospital_id=$hospital_id AND appointment_date='$d'");
    $week_counts[] = (int)mysqli_fetch_assoc($r)['c'];
}

// Daily completed vaccinations last 7 days
$vax_week = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM vaccination_records WHERE hospital_id=$hospital_id AND vaccination_date='$d'");
    $vax_week[] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;
}

// Inventory top vaccines by quantity
$inv_labels = [];
$inv_qty = [];
$ir = mysqli_query($conn, "SELECT v.name, SUM(vi.quantity) AS qty FROM vaccine_inventory vi JOIN vaccines v ON v.id=vi.vaccine_id WHERE vi.hospital_id=$hospital_id AND vi.is_available=1 GROUP BY v.id, v.name HAVING qty > 0 ORDER BY qty DESC LIMIT 6");
if ($ir) {
    while ($row = mysqli_fetch_assoc($ir)) {
        $inv_labels[] = $row['name'];
        $inv_qty[] = (int)$row['qty'];
    }
}

// Low stock / expiring
$low_stock = mysqli_query($conn, "SELECT v.name, vi.quantity, NULL AS batch_number FROM vaccine_inventory vi JOIN vaccines v ON v.id=vi.vaccine_id WHERE vi.hospital_id=$hospital_id AND vi.is_available=1 AND vi.quantity > 0 AND vi.quantity <= 10 ORDER BY vi.quantity ASC LIMIT 5");
$expiring = null;
// try batches table if exists
$tbl = mysqli_query($conn, "SHOW TABLES LIKE 'vaccine_batches'");
if ($tbl && mysqli_num_rows($tbl) > 0) {
    $exp_date = date('Y-m-d', strtotime('+30 days'));
    $expiring = mysqli_query($conn, "SELECT vb.batch_number, v.name, vb.expiry_date, vb.quantity FROM vaccine_batches vb JOIN vaccines v ON v.id=vb.vaccine_id WHERE vb.hospital_id=$hospital_id AND vb.expiry_date BETWEEN '$today' AND '$exp_date' AND vb.quantity > 0 ORDER BY vb.expiry_date ASC LIMIT 5");
}


include __DIR__ . '/../includes/header.php';
?>

<div class="welcome-banner mb-4">
    <div class="position-relative" style="z-index:1">
        <h2 class="mb-1"><?php echo e($hospital['hospital_name']); ?></h2>
        <p class="mb-0">Hospital vaccination operations — today's schedule and inventory at a glance.</p>
        <p class="small mt-2 mb-0 opacity-75"><?php echo date('l, d F Y'); ?></p>
    </div>
    <img src="<?php echo BASE_URL; ?>/assets/images/vaxcare-healthcare-3.jpg" alt="" class="banner-img d-none d-lg-block" style="max-width:260px;">
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md">
        <div class="stat-card featured">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Total Appointments</div>
                    <div class="stat-value"><?php echo $total; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-calendar-alt"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Today</div>
                    <div class="stat-value text-primary"><?php echo $today_count; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-calendar-day"></i></div>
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
                    <div class="stat-label">Upcoming</div>
                    <div class="stat-value text-warning"><?php echo $pending; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">In Stock</div>
                    <div class="stat-value"><?php echo $vaccines_count; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-syringe"></i></div>
            </div>
        </div>
    </div>
</div>

<!-- Next Vaccination Countdown for Hospital -->
<div class="mb-4">
    <h5 class="fw-semibold mb-3"><i class="fas fa-hourglass-half me-2 text-primary"></i>Upcoming Vaccination Countdown</h5>
    <?php if (mysqli_num_rows($upcoming) === 0): ?>
        <div class="card"><div class="card-body empty-state py-4"><p class="mb-0">No upcoming appointments in the next 7 days</p></div></div>
    <?php else: ?>
        <div class="row g-3">
            <?php while ($a = mysqli_fetch_assoc($upcoming)):
                $cd = get_countdown_status($a['appointment_date'], false, $a['appointment_time']);
                $age = age_in_months($a['date_of_birth']);
            ?>
            <div class="col-md-6 col-xl-4">
                <div class="countdown-card h-100">
                    <div class="countdown-header d-flex justify-content-between">
                        <span class="small fw-semibold"><?php echo e($a['booking_id']); ?></span>
                        <span class="status-badge status-<?php echo $cd['status']; ?>"><?php echo $cd['label']; ?></span>
                    </div>
                    <div class="countdown-body">
                        <div class="fw-bold mb-1"><?php echo e($a['child_name']); ?> <small class="text-muted fw-normal">(<?php echo $age; ?> mo)</small></div>
                        <div class="small text-muted mb-2">Parent: <?php echo e($a['parent_name']); ?> · <?php echo e($a['phone']); ?></div>
                        <div class="mb-2">
                            <span class="fw-semibold"><?php echo e($a['vaccine_name']); ?></span>
                            <span class="badge bg-light text-dark">Dose <?php echo $a['dose_number']; ?></span>
                        </div>
                        <div class="small mb-2">
                            <i class="fas fa-calendar me-1"></i> <?php echo date('d M Y', strtotime($a['appointment_date'])); ?>
                            · <?php echo date('h:i A', strtotime($a['appointment_time'])); ?>
                        </div>
                        <div class="js-countdown" data-target-epoch="<?php echo (int)strtotime($a['appointment_date'] . ' ' . $a['appointment_time']); ?>">
                            <div class="countdown-timer">
                                <div class="countdown-unit"><span class="num" data-days><?php echo $cd['days']; ?></span><span class="label">Days</span></div>
                                <div class="countdown-unit"><span class="num" data-hours><?php echo $cd['hours']; ?></span><span class="label">Hrs</span></div>
                                <div class="countdown-unit"><span class="num" data-mins><?php echo $cd['minutes']; ?></span><span class="label">Min</span></div>
                            </div>
                        </div>
                        <a href="manage_appointments.php?id=<?php echo $a['id']; ?>" class="btn btn-sm btn-primary w-100 mt-2">Open Appointment</a>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Today's list -->

<!-- Analytics Charts -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><span class="card-title-text"><i class="fas fa-chart-line me-2 text-primary"></i>Weekly Appointments</span></div>
            <div class="card-body">
                <div class="chart-wrap"><canvas id="hosp-week-chart"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><span class="card-title-text"><i class="fas fa-syringe me-2 text-primary"></i>Daily Vaccinations (7 days)</span></div>
            <div class="card-body">
                <div class="chart-wrap"><canvas id="hosp-vax-chart"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><span class="card-title-text"><i class="fas fa-chart-pie me-2 text-primary"></i>Appointment Status</span></div>
            <div class="card-body">
                <div class="chart-wrap"><canvas id="hosp-status-chart"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><span class="card-title-text"><i class="fas fa-boxes me-2 text-primary"></i>Vaccine Inventory</span></div>
            <div class="card-body">
                <div class="chart-wrap"><canvas id="hosp-inv-chart"></canvas></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header"><span class="card-title-text text-warning"><i class="fas fa-exclamation-triangle me-2"></i>Low Stock Alerts</span></div>
            <div class="card-body p-0">
                <?php if (!$low_stock || mysqli_num_rows($low_stock) === 0): ?>
                    <div class="empty-state py-4"><p class="mb-0">No low-stock items</p></div>
                <?php else: ?>
                    <div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Vaccine</th><th>Batch</th><th>Qty</th></tr></thead><tbody>
                    <?php while ($ls = mysqli_fetch_assoc($low_stock)): ?>
                        <tr>
                            <td><?php echo e($ls['name']); ?></td>
                            <td><?php echo e($ls['batch_number'] ?? '—'); ?></td>
                            <td><span class="status-badge status-approaching"><?php echo (int)$ls['quantity']; ?></span></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody></table></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header"><span class="card-title-text text-danger"><i class="fas fa-hourglass-end me-2"></i>Expiring Batches (30 days)</span></div>
            <div class="card-body p-0">
                <?php if ($expiring === null): ?>
                    <div class="empty-state py-4"><p class="mb-0">Batch tracking not available</p></div>
                <?php elseif (mysqli_num_rows($expiring) === 0): ?>
                    <div class="empty-state py-4"><p class="mb-0">No batches expiring soon</p></div>
                <?php else: ?>
                    <div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Vaccine</th><th>Batch</th><th>Expiry</th><th>Qty</th></tr></thead><tbody>
                    <?php while ($ex = mysqli_fetch_assoc($expiring)): ?>
                        <tr>
                            <td><?php echo e($ex['name']); ?></td>
                            <td><?php echo e($ex['batch_number']); ?></td>
                            <td><?php echo e($ex['expiry_date']); ?></td>
                            <td><?php echo (int)$ex['quantity']; ?></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody></table></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between">
        <span><i class="fas fa-calendar-day me-2"></i>Today's Appointments</span>
        <a href="manage_appointments.php" class="btn btn-sm btn-outline-primary">Manage All</a>
    </div>
    <div class="card-body p-0">
        <?php if (mysqli_num_rows($today_appts) === 0): ?>
            <div class="empty-state py-4"><p class="mb-0">No appointments scheduled for today</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Child</th>
                            <th>Parent</th>
                            <th>Vaccine</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($a = mysqli_fetch_assoc($today_appts)): ?>
                        <tr>
                            <td><?php echo date('h:i A', strtotime($a['appointment_time'])); ?></td>
                            <td class="fw-semibold"><?php echo e($a['child_name']); ?></td>
                            <td><?php echo e($a['parent_name']); ?><br><small><?php echo e($a['parent_phone']); ?></small></td>
                            <td><?php echo e($a['vaccine_name']); ?> D<?php echo $a['dose_number']; ?></td>
                            <td>
                                <a href="manage_appointments.php?id=<?php echo $a['id']; ?>" class="btn btn-sm btn-primary">Manage</a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>


<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Chart !== 'function') return;
    const green = '#176B55';
    const mint = '#70B7A0';
    const colors = ['#176B55','#70B7A0','#F39A54','#3B82F6','#E8A23A','#D9534F'];

    new Chart(document.getElementById('hosp-week-chart'), {
        type: 'line',
        data: {
            labels: <?php echo json_encode($week_labels); ?>,
            datasets: [{
                label: 'Appointments',
                data: <?php echo json_encode($week_counts); ?>,
                borderColor: green,
                backgroundColor: 'rgba(23,107,85,0.12)',
                fill: true,
                tension: 0.35,
                pointRadius: 4,
                pointBackgroundColor: green
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });

    new Chart(document.getElementById('hosp-vax-chart'), {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($week_labels); ?>,
            datasets: [{
                label: 'Completed vaccinations',
                data: <?php echo json_encode($vax_week); ?>,
                backgroundColor: mint,
                borderRadius: 8,
                borderSkipped: false
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });

    new Chart(document.getElementById('hosp-status-chart'), {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode(array_map('ucfirst', array_keys($status_counts))); ?>,
            datasets: [{
                data: <?php echo json_encode(array_values($status_counts)); ?>,
                backgroundColor: colors,
                borderWidth: 0
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    const invLabels = <?php echo json_encode($inv_labels); ?>;
    const invQty = <?php echo json_encode($inv_qty); ?>;
    if (invLabels.length) {
        new Chart(document.getElementById('hosp-inv-chart'), {
            type: 'bar',
            data: {
                labels: invLabels,
                datasets: [{
                    label: 'Quantity',
                    data: invQty,
                    backgroundColor: green,
                    borderRadius: 8,
                    borderSkipped: false
                }]
            },
            options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }
});
</script>

<?php
// Hospital location map (address-based; lat/lng columns not present in schema)
$has_address = !empty($hospital['address']) || !empty($hospital['city']);
if ($has_address):
    $map_q = trim(($hospital['hospital_name'] ?? '') . ' ' . ($hospital['address'] ?? '') . ' ' . ($hospital['city'] ?? '') . ' ' . ($hospital['location'] ?? ''));
    $map_q = rawurlencode($map_q);
?>
<div class="card glass-card mt-4 reveal">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-map-marker-alt text-primary me-2"></i>Hospital Location</span>
        <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener"
           href="https://www.google.com/maps/search/?api=1&query=<?php echo $map_q; ?>">
            Open in Google Maps
        </a>
    </div>
    <div class="card-body p-0">
        <div class="hospital-map-display">
            <iframe
                title="Hospital location map"
                width="100%"
                height="240"
                style="border:0; display:block;"
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                src="https://maps.google.com/maps?q=<?php echo $map_q; ?>&z=15&output=embed">
            </iframe>
        </div>
        <div class="p-3 small text-muted">
            <strong><?php echo e($hospital['hospital_name']); ?></strong><br>
            <?php echo e($hospital['address'] ?? ''); ?>
            <?php if (!empty($hospital['location'])): ?> · <?php echo e($hospital['location']); ?><?php endif; ?>
            <?php if (!empty($hospital['city'])): ?> · <?php echo e($hospital['city']); ?><?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>