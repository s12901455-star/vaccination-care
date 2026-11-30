<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');
$page_title = 'Manage Children';

$search = db_escape($_GET['q'] ?? '');
$where = $search ? "AND (c.full_name LIKE '%$search%' OR p.full_name LIKE '%$search%')" : '';

$children = mysqli_query($conn, "
    SELECT c.*, p.full_name AS parent_name, p.phone AS parent_phone,
           (SELECT COUNT(*) FROM vaccination_records vr WHERE vr.child_id=c.id) AS vaccine_count
    FROM children c
    JOIN parents p ON c.parent_id = p.id
    WHERE 1=1 $where
    ORDER BY c.created_at DESC
");

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="page-title">Manage Children</h4>
        <p class="text-muted small mb-0">View all registered children and vaccination progress</p>
    </div>
    <form method="GET" class="d-flex gap-2">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search child or parent..." value="<?php echo e($_GET['q'] ?? ''); ?>">
        <button class="btn btn-sm btn-primary">Search</button>
    </form>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Child</th>
                        <th>DOB / Age</th>
                        <th>Gender</th>
                        <th>Parent</th>
                        <th>Vaccines Done</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($c = mysqli_fetch_assoc($children)): ?>
                    <tr>
                        <td class="fw-semibold"><?php echo e($c['full_name']); ?></td>
                        <td><?php echo date('d M Y', strtotime($c['date_of_birth'])); ?><br><small><?php echo age_in_months($c['date_of_birth']); ?> months</small></td>
                        <td><?php echo e($c['gender']); ?></td>
                        <td><?php echo e($c['parent_name']); ?><br><small><?php echo e($c['parent_phone']); ?></small></td>
                        <td><span class="badge bg-success"><?php echo $c['vaccine_count']; ?></span></td>
                        <td><span class="status-badge status-<?php echo $c['status']==='active'?'completed':'cancelled'; ?>"><?php echo ucfirst($c['status']); ?></span></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>