<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
$page_title = 'Vaccine Batches';

$user_id = (int)current_user_id();
$hospital_result = mysqli_query($conn, "SELECT h.id FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.user_id=$user_id AND h.is_approved=1 AND u.role='hospital' AND u.status='active'");
if (!$hospital_result) {
    http_response_code(500);
    exit('Unable to load hospital information.');
}
$hospital = mysqli_fetch_assoc($hospital_result);
if (!$hospital) {
    http_response_code(403);
    exit('Hospital account is not active and approved.');
}
$hospital_id = (int)$hospital['id'];
$msg = $_SESSION['batch_message'] ?? '';
unset($_SESSION['batch_message']);
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $batch_id = filter_var($_POST['batch_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    $vaccine_id = filter_var($_POST['vaccine_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    $batch_number = is_string($_POST['batch_number'] ?? null) ? trim($_POST['batch_number']) : '';
    $expiry_date = is_string($_POST['expiry_date'] ?? null) ? $_POST['expiry_date'] : '';
    $valid_date = preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $expiry_date, $date_parts)
        && (int)$date_parts[1] >= 1000 && checkdate((int)$date_parts[2], (int)$date_parts[3], (int)$date_parts[1]);

    if (!in_array($action, ['create', 'update'], true) || ($action === 'create' && $vaccine_id === false)
        || ($action === 'update' && $batch_id === false) || $quantity === false
        || !preg_match('/\A[^\p{C}]{1,50}\z/u', $batch_number) || !$valid_date) {
        $err = 'Enter a vaccine, a batch number of 1–50 characters, a valid expiry date, and a whole non-negative quantity.';
    } else {
        $started = false;
        try {
            if (!mysqli_begin_transaction($conn)) {
                throw new RuntimeException('transaction');
            }
            $started = true;
            $active_hospital = mysqli_query($conn, "SELECT h.id FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.id=$hospital_id AND h.user_id=$user_id AND h.is_approved=1 AND u.role='hospital' AND u.status='active' FOR UPDATE");
            if (!$active_hospital) {
                throw new RuntimeException('query');
            }
            if (!mysqli_fetch_assoc($active_hospital)) {
                throw new DomainException('Hospital account is not active and approved.');
            }
            if ($action === 'create') {
                $vaccine = mysqli_query($conn, "SELECT id FROM vaccines WHERE id=$vaccine_id AND is_available=1 FOR UPDATE");
                if (!$vaccine) {
                    throw new RuntimeException('query');
                }
                if (!mysqli_fetch_assoc($vaccine)) {
                    throw new DomainException('The selected vaccine is not available.');
                }
            } else {
                $batch = mysqli_query($conn, "SELECT id FROM vaccine_batches WHERE id=$batch_id AND hospital_id=$hospital_id FOR UPDATE");
                if (!$batch) {
                    throw new RuntimeException('query');
                }
                if (!mysqli_fetch_assoc($batch)) {
                    throw new DomainException('Batch not found.');
                }
            }
            $number_sql = db_escape($batch_number);
            $date_sql = db_escape($expiry_date);
            $mfr = db_escape(trim($_POST['manufacturer'] ?? ''));
            $recv = trim($_POST['received_date'] ?? '');
            $recv_sql = 'NULL';
            if ($recv !== '' && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $recv, $rp) && checkdate((int)$rp[2], (int)$rp[3], (int)$rp[1])) {
                $recv_sql = "'" . db_escape($recv) . "'";
            }
            if ($action === 'create') {
                $saved = mysqli_query($conn, "INSERT INTO vaccine_batches (hospital_id, vaccine_id, batch_number, manufacturer, expiry_date, received_date, quantity) VALUES ($hospital_id, $vaccine_id, '$number_sql', " . ($mfr !== '' ? "'$mfr'" : 'NULL') . ", '$date_sql', $recv_sql, $quantity)");
                $new_id = (int)mysqli_insert_id($conn);
            } else {
                $saved = mysqli_query($conn, "UPDATE vaccine_batches SET batch_number='$number_sql', manufacturer=" . ($mfr !== '' ? "'$mfr'" : 'NULL') . ", expiry_date='$date_sql', received_date=$recv_sql, quantity=$quantity WHERE id=$batch_id AND hospital_id=$hospital_id");
                $new_id = $batch_id;
            }
            if (!$saved) {
                if (mysqli_errno($conn) === 1062) {
                    throw new DomainException('That batch number already exists for this vaccine at your hospital.');
                }
                throw new RuntimeException('query');
            }
            refresh_batch_status($new_id);
            $v_for_sync = $action === 'create' ? $vaccine_id : (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT vaccine_id FROM vaccine_batches WHERE id=$new_id"))['vaccine_id'] ?? 0);
            if ($v_for_sync > 0) {
                sync_inventory_from_batches($hospital_id, $v_for_sync);
            }
            if (!mysqli_commit($conn)) {
                throw new RuntimeException('commit');
            }
            $started = false;
            audit_log($action === 'create' ? 'BATCH_CREATED' : 'BATCH_UPDATED', 'vaccine_batch', $new_id);
            $_SESSION['batch_message'] = 'Batch saved and inventory updated.';
            header('Location: ' . BASE_URL . '/hospital/batches.php');
            exit;
        } catch (Throwable $ex) {
            if ($started) {
                mysqli_rollback($conn);
            }
            $err = $ex instanceof DomainException ? $ex->getMessage() : 'Could not save the batch. Please try again.';
        }
    }
}

$vaccines = [];
$batches = [];
$vaccine_result = mysqli_query($conn, 'SELECT id, name FROM vaccines WHERE is_available=1 ORDER BY name');
$batch_result = mysqli_query($conn, "SELECT b.id, b.batch_number, b.expiry_date, b.quantity, v.name, v.is_available FROM vaccine_batches b JOIN vaccines v ON v.id=b.vaccine_id WHERE b.hospital_id=$hospital_id ORDER BY b.expiry_date, v.name, b.batch_number");
if (!$vaccine_result || !$batch_result) {
    $err = $err ?: 'Could not load vaccine batches. Check that the batch table has been installed.';
} else {
    while ($row = mysqli_fetch_assoc($vaccine_result)) {
        $vaccines[] = $row;
    }
    while ($row = mysqli_fetch_assoc($batch_result)) {
        $batches[] = $row;
    }
}
$today = date('Y-m-d');
$soon = date('Y-m-d', strtotime('+30 days'));
include __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
    <h4 class="page-title">Vaccine Batches</h4>
    <p class="text-muted mb-1">Independent batch records for your hospital. These quantities do not update aggregate Vaccine Inventory, and appointment completion does not deduct them.</p>
    <p class="text-muted small mb-0">Alerts: expired before today, expiring within 30 days (including today), or batch quantity of 10 or less.</p>
</div>

<?php if ($msg): ?><div class="alert alert-success" role="status"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger" role="alert"><?php echo e($err); ?></div><?php endif; ?>

<div class="card mb-4">
    <div class="card-header">Add batch</div>
    <div class="card-body">
        <?php if (!$vaccine_result || !$batch_result): ?>
            <p class="text-muted mb-0">Batch management is unavailable.</p>
        <?php elseif (!$vaccines): ?>
            <p class="text-muted mb-0">No available vaccines to add.</p>
        <?php else: ?>
            <form method="POST" class="row g-3 align-items-end">
                <input type="hidden" name="action" value="create">
                <div class="col-md-3">
                    <label class="form-label" for="new-vaccine">Vaccine</label>
                    <select class="form-select" name="vaccine_id" id="new-vaccine" required>
                        <option value="">Select vaccine</option>
                        <?php foreach ($vaccines as $vaccine): ?><option value="<?php echo (int)$vaccine['id']; ?>"><?php echo e($vaccine['name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="new-number">Batch number</label>
                    <input class="form-control" id="new-number" name="batch_number" type="text" maxlength="50" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="new-expiry">Expiry date</label>
                    <input class="form-control" id="new-expiry" name="expiry_date" type="date" min="1000-01-01" max="9999-12-31" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="new-quantity">Quantity</label>
                    <input class="form-control" id="new-quantity" name="quantity" type="number" min="0" max="2147483647" step="1" required>
                </div>
                <div class="col-md-2"><button class="btn btn-primary" type="submit">Add batch</button></div>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header">Your batches</div>
    <div class="card-body">
        <?php if ($vaccine_result && $batch_result && !$batches): ?><p class="text-muted mb-0">No batches to display.</p><?php endif; ?>
        <?php foreach ($batches as $batch): ?>
            <?php $id = (int)$batch['id']; ?>
            <form method="POST" class="border rounded p-3 mb-3">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="batch_id" value="<?php echo $id; ?>">
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                    <strong><?php echo e($batch['name']); ?></strong>
                    <?php if (!$batch['is_available']): ?><span class="badge bg-secondary">Vaccine unavailable</span><?php endif; ?>
                    <?php if ($batch['expiry_date'] < $today): ?><span class="badge bg-danger">Expired</span>
                    <?php elseif ($batch['expiry_date'] <= $soon): ?><span class="badge bg-warning text-dark">Expires within 30 days</span><?php endif; ?>
                    <?php if ((int)$batch['quantity'] <= 10): ?><span class="badge bg-warning text-dark">Low batch stock</span><?php endif; ?>
                </div>
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="number-<?php echo $id; ?>">Batch number</label>
                        <input class="form-control" id="number-<?php echo $id; ?>" name="batch_number" type="text" maxlength="50" value="<?php echo e($batch['batch_number']); ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="expiry-<?php echo $id; ?>">Expiry date</label>
                        <input class="form-control" id="expiry-<?php echo $id; ?>" name="expiry_date" type="date" min="1000-01-01" max="9999-12-31" value="<?php echo e($batch['expiry_date']); ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="quantity-<?php echo $id; ?>">Quantity</label>
                        <input class="form-control" id="quantity-<?php echo $id; ?>" name="quantity" type="number" min="0" max="2147483647" step="1" value="<?php echo (int)$batch['quantity']; ?>" required>
                    </div>
                    <div class="col-md-2"><button class="btn btn-primary" type="submit">Save</button></div>
                </div>
            </form>
        <?php endforeach; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
