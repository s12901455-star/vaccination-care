<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');
$page_title = 'Manage Vaccines';

$msg = '';
$err = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $name = db_escape($_POST['name'] ?? '');
        $description = db_escape($_POST['description'] ?? '');
        $age = (int)($_POST['recommended_age_months'] ?? 0);
        $doses = max(1, (int)($_POST['total_doses'] ?? 1));
        $interval = (int)($_POST['dose_interval_days'] ?? 30);
        $instructions = db_escape($_POST['instructions'] ?? '');
        $available = isset($_POST['is_available']) ? 1 : 0;

        if (empty($name)) {
            $err = 'Vaccine name is required.';
        } else {
            if ($action === 'add') {
                $sql = "INSERT INTO vaccines (name, description, recommended_age_months, total_doses, dose_interval_days, instructions, is_available)
                        VALUES ('$name', '$description', $age, $doses, $interval, '$instructions', $available)";
                if (mysqli_query($conn, $sql)) {
                    $msg = 'Vaccine added successfully.';
                } else {
                    $err = 'Failed to add vaccine. Name may already exist.';
                }
            } else {
                $id = (int)$_POST['id'];
                $sql = "UPDATE vaccines SET name='$name', description='$description', recommended_age_months=$age,
                        total_doses=$doses, dose_interval_days=$interval, instructions='$instructions', is_available=$available
                        WHERE id=$id";
                if (mysqli_query($conn, $sql)) {
                    $msg = 'Vaccine updated successfully.';
                } else {
                    $err = 'Failed to update vaccine.';
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        // Soft approach: mark unavailable instead of hard delete if used in records
        $check = mysqli_query($conn, "SELECT COUNT(*) AS c FROM vaccination_records WHERE vaccine_id=$id");
        $cnt = mysqli_fetch_assoc($check)['c'];
        if ($cnt > 0) {
            mysqli_query($conn, "UPDATE vaccines SET is_available=0 WHERE id=$id");
            $msg = 'Vaccine has history. Marked as unavailable instead of deleting.';
        } else {
            mysqli_query($conn, "DELETE FROM vaccines WHERE id=$id");
            $msg = 'Vaccine deleted.';
        }
    }
}

$vaccines = mysqli_query($conn, "SELECT * FROM vaccines ORDER BY recommended_age_months, name");
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="page-title">Manage Vaccines</h4>
        <p class="text-muted small mb-0">Add, edit and manage available vaccines</p>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#vaccineModal" onclick="resetForm()">
        <i class="fas fa-plus me-1"></i> Add Vaccine
    </button>
</div>

<?php if ($msg): ?><div class="alert alert-success alert-dismissible fade show"><?php echo e($msg); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger alert-dismissible fade show"><?php echo e($err); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>Recommended Age</th>
                        <th>Doses</th>
                        <th>Interval</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i=1; while ($v = mysqli_fetch_assoc($vaccines)): ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td>
                            <div class="fw-semibold"><?php echo e($v['name']); ?></div>
                            <small class="text-muted text-truncate d-inline-block" style="max-width:220px;"><?php echo e($v['description']); ?></small>
                        </td>
                        <td><?php echo $v['recommended_age_months']; ?> months</td>
                        <td><?php echo $v['total_doses']; ?></td>
                        <td><?php echo $v['dose_interval_days']; ?> days</td>
                        <td>
                            <?php if ($v['is_available']): ?>
                                <span class="status-badge status-completed">Available</span>
                            <?php else: ?>
                                <span class="status-badge status-cancelled">Unavailable</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <button class="btn btn-sm btn-outline-primary me-1" data-vaccine="<?php echo e(json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE)); ?>" onclick="editVaccine(JSON.parse(this.dataset.vaccine))">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this vaccine?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo $v['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="vaccineModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="id" id="vaccineId">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Add Vaccine</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Vaccine Name *</label>
                    <input type="text" name="name" id="vName" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" id="vDesc" class="form-control" rows="2"></textarea>
                </div>
                <div class="row">
                    <div class="col-4 mb-3">
                        <label class="form-label">Age (months)</label>
                        <input type="number" name="recommended_age_months" id="vAge" class="form-control" min="0" value="0">
                    </div>
                    <div class="col-4 mb-3">
                        <label class="form-label">Total Doses</label>
                        <input type="number" name="total_doses" id="vDoses" class="form-control" min="1" value="1">
                    </div>
                    <div class="col-4 mb-3">
                        <label class="form-label">Interval (days)</label>
                        <input type="number" name="dose_interval_days" id="vInterval" class="form-control" min="0" value="30">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Instructions</label>
                    <textarea name="instructions" id="vInstr" class="form-control" rows="2"></textarea>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="is_available" id="vAvail" checked>
                    <label class="form-check-label" for="vAvail">Available</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Vaccine</button>
            </div>
        </form>
    </div>
</div>

<script>
function resetForm() {
    document.getElementById('formAction').value = 'add';
    document.getElementById('modalTitle').textContent = 'Add Vaccine';
    document.getElementById('vaccineId').value = '';
    document.getElementById('vName').value = '';
    document.getElementById('vDesc').value = '';
    document.getElementById('vAge').value = 0;
    document.getElementById('vDoses').value = 1;
    document.getElementById('vInterval').value = 30;
    document.getElementById('vInstr').value = '';
    document.getElementById('vAvail').checked = true;
}
function editVaccine(v) {
    document.getElementById('formAction').value = 'edit';
    document.getElementById('modalTitle').textContent = 'Edit Vaccine';
    document.getElementById('vaccineId').value = v.id;
    document.getElementById('vName').value = v.name;
    document.getElementById('vDesc').value = v.description || '';
    document.getElementById('vAge').value = v.recommended_age_months;
    document.getElementById('vDoses').value = v.total_doses;
    document.getElementById('vInterval').value = v.dose_interval_days;
    document.getElementById('vInstr').value = v.instructions || '';
    document.getElementById('vAvail').checked = v.is_available == 1;
    new bootstrap.Modal(document.getElementById('vaccineModal')).show();
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>