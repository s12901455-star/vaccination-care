<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
$page_title = 'Vaccination History';

$user_id = current_user_id();
$hospital = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM hospitals WHERE user_id=$user_id"));
$hospital_id = (int)$hospital['id'];

$records = mysqli_query($conn, "
    SELECT vr.*, c.full_name AS child_name, v.name AS vaccine_name, p.full_name AS parent_name
    FROM vaccination_records vr
    JOIN children c ON vr.child_id = c.id
    JOIN vaccines v ON vr.vaccine_id = v.id
    JOIN parents p ON c.parent_id = p.id
    WHERE vr.hospital_id = $hospital_id
    ORDER BY vr.vaccination_date DESC
    LIMIT 100
");

include __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
    <h4 class="page-title">Vaccination History</h4>
    <p class="text-muted small mb-0">Records of vaccinations administered at your hospital</p>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Child</th>
                    <th>Parent</th>
                    <th>Vaccine</th>
                    <th>Dose</th>
                    <th>Batch</th>
                    <th>Slip</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($records)==0): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No records yet</td></tr>
                <?php else: while ($r = mysqli_fetch_assoc($records)): ?>
                <tr>
                    <td><?php echo date('d M Y', strtotime($r['vaccination_date'])); ?></td>
                    <td><?php echo e($r['child_name']); ?></td>
                    <td><?php echo e($r['parent_name']); ?></td>
                    <td><?php echo e($r['vaccine_name']); ?></td>
                    <td>Dose <?php echo $r['dose_number']; ?></td>
                    <td><?php echo e($r['batch_number'] ?? '—'); ?></td>
                    <td><a class="btn btn-sm btn-outline-primary" href="../includes/vaccination_slip.php?id=<?php echo (int)$r['id']; ?>">View slip</a></td>
                </tr>
                <?php endwhile; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>