<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');
$page_title = 'Manage Parents';

$parents = mysqli_query($conn, "
    SELECT p.*, u.email, u.status AS user_status, u.created_at AS reg_date,
           (SELECT COUNT(*) FROM children c WHERE c.parent_id=p.id) AS child_count
    FROM parents p
    JOIN users u ON p.user_id = u.id
    ORDER BY p.created_at DESC
");

include __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
    <h4 class="page-title">Manage Parents</h4>
    <p class="text-muted small mb-0">Registered parent accounts</p>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email / Phone</th>
                        <th>City</th>
                        <th>Children</th>
                        <th>Registered</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($p = mysqli_fetch_assoc($parents)): ?>
                    <tr>
                        <td class="fw-semibold"><?php echo e($p['full_name']); ?></td>
                        <td><?php echo e($p['email']); ?><br><small><?php echo e($p['phone']); ?></small></td>
                        <td><?php echo e($p['city'] ?? '—'); ?></td>
                        <td><span class="badge bg-primary"><?php echo $p['child_count']; ?></span></td>
                        <td><?php echo date('d M Y', strtotime($p['reg_date'])); ?></td>
                        <td><span class="status-badge status-<?php echo $p['user_status']==='active'?'completed':'pending'; ?>"><?php echo ucfirst($p['user_status']); ?></span></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>