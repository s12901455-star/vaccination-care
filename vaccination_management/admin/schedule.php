<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');
$page_title = 'Vaccination Schedule';

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = int_id($_POST['id'] ?? 0);
    $vaccine_id = int_id($_POST['vaccine_id'] ?? 0);
    $dose_number = int_id($_POST['dose_number'] ?? 0, 1);
    $rec_age = filter_var($_POST['recommended_age_months'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 240]]);
    $min_age = filter_var($_POST['min_age_days'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]);
    $max_age = ($_POST['max_age_days'] ?? '') === '' ? null : filter_var($_POST['max_age_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]);
    $notes = db_escape(trim($_POST['notes'] ?? ''));
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (in_array($action, ['create', 'update'], true)) {
        if ($vaccine_id < 1 || $dose_number < 1 || $rec_age === false || $min_age === false) {
            $err = 'Vaccine, dose number (≥1), recommended age and minimum age are required.';
        } elseif ($max_age !== null && $max_age !== false && $max_age < $min_age) {
            $err = 'Maximum age days cannot be less than minimum age days.';
        } else {
            $v = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, total_doses FROM vaccines WHERE id=$vaccine_id LIMIT 1"));
            if (!$v) {
                $err = 'Selected vaccine not found.';
            } elseif ($dose_number > (int)$v['total_doses'] + 2) {
                $err = 'Dose number is unusually high for this vaccine total doses.';
            } else {
                $max_sql = ($max_age === null || $max_age === false) ? 'NULL' : (int)$max_age;
                if ($action === 'create') {
                    $dup = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM vaccine_schedules WHERE vaccine_id=$vaccine_id AND dose_number=$dose_number LIMIT 1"));
                    if ($dup) {
                        $err = 'A schedule entry for this vaccine dose already exists. Edit it instead.';
                    } else {
                        $ok = mysqli_query($conn, "INSERT INTO vaccine_schedules (vaccine_id, dose_number, recommended_age_months, min_age_days, max_age_days, notes, is_active)
                            VALUES ($vaccine_id, $dose_number, $rec_age, $min_age, $max_sql, '$notes', 1)");
                        if ($ok) {
                            audit_log('SCHEDULE_CREATED', 'vaccine_schedule', mysqli_insert_id($conn));
                            $msg = 'Schedule entry created.';
                        } else {
                            $err = 'Could not create schedule entry.';
                            error_log(mysqli_error($conn));
                        }
                    }
                } else {
                    if ($id < 1) {
                        $err = 'Invalid schedule ID.';
                    } else {
                        $ok = mysqli_query($conn, "UPDATE vaccine_schedules SET vaccine_id=$vaccine_id, dose_number=$dose_number,
                            recommended_age_months=$rec_age, min_age_days=$min_age, max_age_days=$max_sql, notes='$notes', is_active=$is_active
                            WHERE id=$id");
                        if ($ok) {
                            audit_log('SCHEDULE_UPDATED', 'vaccine_schedule', $id);
                            $msg = 'Schedule entry updated.';
                        } else {
                            if (mysqli_errno($conn) === 1062) {
                                $err = 'Another entry already uses this vaccine + dose number.';
                            } else {
                                $err = 'Could not update schedule entry.';
                                error_log(mysqli_error($conn));
                            }
                        }
                    }
                }
            }
        }
    } elseif ($action === 'toggle' && $id > 0) {
        $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT is_active FROM vaccine_schedules WHERE id=$id LIMIT 1"));
        if ($row) {
            $new = (int)$row['is_active'] === 1 ? 0 : 1;
            mysqli_query($conn, "UPDATE vaccine_schedules SET is_active=$new WHERE id=$id");
            audit_log('SCHEDULE_UPDATED', 'vaccine_schedule', $id, ['is_active' => $row['is_active']], ['is_active' => $new]);
            $msg = $new ? 'Schedule activated.' : 'Schedule deactivated (archived).';
        }
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $eid = int_id($_GET['edit']);
    if ($eid > 0) {
        $edit = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM vaccine_schedules WHERE id=$eid LIMIT 1"));
    }
}

$vaccines = mysqli_query($conn, "SELECT id, name, total_doses FROM vaccines ORDER BY name");
$schedules = mysqli_query($conn, "
    SELECT vs.*, v.name AS vaccine_name
    FROM vaccine_schedules vs
    JOIN vaccines v ON vs.vaccine_id = v.id
    ORDER BY v.name, vs.dose_number
");

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="page-title">Vaccination Schedule</h4>
        <p class="text-muted small mb-0">Configure dose schedules. Clinical data must be verified by qualified professionals before real-world use.</p>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo e($err); ?></div><?php endif; ?>

<div class="card mb-4">
    <div class="card-header"><?php echo $edit ? 'Edit schedule entry' : 'Add schedule entry'; ?></div>
    <div class="card-body">
        <form method="POST" class="row g-3">
            <input type="hidden" name="action" value="<?php echo $edit ? 'update' : 'create'; ?>">
            <?php if ($edit): ?><input type="hidden" name="id" value="<?php echo (int)$edit['id']; ?>"><?php endif; ?>
            <div class="col-md-4">
                <label class="form-label">Vaccine</label>
                <select name="vaccine_id" class="form-select" required>
                    <option value="">Select</option>
                    <?php if ($vaccines) { mysqli_data_seek($vaccines, 0); while ($v = mysqli_fetch_assoc($vaccines)): ?>
                        <option value="<?php echo (int)$v['id']; ?>" <?php echo ($edit && (int)$edit['vaccine_id'] === (int)$v['id']) ? 'selected' : ''; ?>>
                            <?php echo e($v['name']); ?> (<?php echo (int)$v['total_doses']; ?> doses)
                        </option>
                    <?php endwhile; } ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Dose #</label>
                <input type="number" name="dose_number" class="form-control" min="1" required value="<?php echo e($edit['dose_number'] ?? '1'); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label">Rec. age (months)</label>
                <input type="number" name="recommended_age_months" class="form-control" min="0" required value="<?php echo e($edit['recommended_age_months'] ?? '0'); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label">Min age (days)</label>
                <input type="number" name="min_age_days" class="form-control" min="0" value="<?php echo e($edit['min_age_days'] ?? '0'); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label">Max age (days)</label>
                <input type="number" name="max_age_days" class="form-control" min="0" value="<?php echo e($edit['max_age_days'] ?? ''); ?>" placeholder="optional">
            </div>
            <div class="col-md-8">
                <label class="form-label">Notes</label>
                <input type="text" name="notes" class="form-control" value="<?php echo e($edit['notes'] ?? ''); ?>">
            </div>
            <?php if ($edit): ?>
            <div class="col-md-2 d-flex align-items-end">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="is_active" id="is_active" <?php echo ((int)($edit['is_active'] ?? 1) === 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="is_active">Active</label>
                </div>
            </div>
            <?php endif; ?>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100"><?php echo $edit ? 'Update' : 'Add'; ?></button>
            </div>
            <?php if ($edit): ?>
            <div class="col-12"><a href="schedule.php" class="btn btn-sm btn-outline-secondary">Cancel edit</a></div>
            <?php endif; ?>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Vaccine</th>
                    <th>Dose</th>
                    <th>Rec. age (mo)</th>
                    <th>Min/Max days</th>
                    <th>Status</th>
                    <th>Notes</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$schedules || mysqli_num_rows($schedules) === 0): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No schedule entries yet. Add clinically verified data only.</td></tr>
                <?php else: while ($s = mysqli_fetch_assoc($schedules)): ?>
                <tr class="<?php echo ((int)($s['is_active'] ?? 1) === 0) ? 'table-secondary' : ''; ?>">
                    <td><?php echo e($s['vaccine_name']); ?></td>
                    <td>Dose <?php echo (int)$s['dose_number']; ?></td>
                    <td><?php echo (int)$s['recommended_age_months']; ?></td>
                    <td><?php echo (int)$s['min_age_days']; ?><?php echo $s['max_age_days'] !== null ? ' – ' . (int)$s['max_age_days'] : ''; ?></td>
                    <td>
                        <?php if ((int)($s['is_active'] ?? 1) === 1): ?>
                            <span class="badge bg-success">Active</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="small"><?php echo e($s['notes'] ?? ''); ?></td>
                    <td class="text-nowrap">
                        <a href="?edit=<?php echo (int)$s['id']; ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>">
                            <button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo ((int)($s['is_active'] ?? 1) === 1) ? 'Deactivate' : 'Activate'; ?></button>
                        </form>
                    </td>
                </tr>
                <?php endwhile; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
