<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');
$page_title = 'Vaccination History';

$user_id = current_user_id();
$parent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM parents WHERE user_id=$user_id"));
$parent_id = (int)$parent['id'];

$child_filter = isset($_GET['child_id']) ? (int)$_GET['child_id'] : 0;
$where = "c.parent_id = $parent_id";
if ($child_filter) {
    $where .= " AND vr.child_id = $child_filter";
}

$records = mysqli_query($conn, "
    SELECT vr.*, c.full_name AS child_name, v.name AS vaccine_name, h.hospital_name
    FROM vaccination_records vr
    JOIN children c ON vr.child_id = c.id
    JOIN vaccines v ON vr.vaccine_id = v.id
    LEFT JOIN hospitals h ON vr.hospital_id = h.id
    WHERE $where
    ORDER BY vr.vaccination_date DESC
");

$children = mysqli_query($conn, "SELECT id, full_name FROM children WHERE parent_id=$parent_id");

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="page-title">Vaccination History</h4>
        <p class="text-muted small mb-0">Complete record of administered vaccines</p>
    </div>
    <form method="GET" class="d-flex gap-2">
        <select name="child_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Children</option>
            <?php while ($c = mysqli_fetch_assoc($children)): ?>
            <option value="<?php echo $c['id']; ?>" <?php echo $child_filter==$c['id']?'selected':''; ?>><?php echo e($c['full_name']); ?></option>
            <?php endwhile; ?>
        </select>
    </form>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Child</th>
                        <th>Vaccine</th>
                        <th>Dose</th>
                        <th>Hospital</th>
                        <th>Next Due</th>
                        <th>Notes</th>
                        <th>Slip</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($records) === 0): ?>
                        <tr><td colspan="8" class="text-center text-muted py-5">No vaccination records yet</td></tr>
                    <?php else:
                        while ($r = mysqli_fetch_assoc($records)):
                    ?>
                    <tr>
                        <td><?php echo date('d M Y', strtotime($r['vaccination_date'])); ?></td>
                        <td><?php echo e($r['child_name']); ?></td>
                        <td><?php echo e($r['vaccine_name']); ?></td>
                        <td><span class="badge bg-primary">Dose <?php echo $r['dose_number']; ?></span></td>
                        <td><?php echo e($r['hospital_name'] ?? '—'); ?></td>
                        <td><?php echo $r['next_due_date'] ? date('d M Y', strtotime($r['next_due_date'])) : '—'; ?></td>
                        <td><small><?php echo e($r['notes'] ?? ''); ?></small></td>
                        <td><a class="btn btn-sm btn-outline-primary" href="../includes/vaccination_slip.php?id=<?php echo (int)$r['id']; ?>">View slip</a></td>
                    </tr>
                    <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>