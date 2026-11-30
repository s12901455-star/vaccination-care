<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
$page_title = 'Vaccine Inventory';

$user_id = (int)current_user_id();
$hospital = mysqli_fetch_assoc(mysqli_query($conn, "SELECT h.id FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.user_id=$user_id AND h.is_approved=1 AND u.role='hospital' AND u.status='active'"));
if (!$hospital) {
    http_response_code(403);
    exit('Hospital account is not active and approved.');
}
$hospital_id = (int)$hospital['id'];

$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $vid = filter_var($_POST['vaccine_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    $qty = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    $threshold = filter_var($_POST['low_stock_threshold'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    $avail = isset($_POST['is_available']) ? 1 : 0;
    if ($action !== 'update' || $vid === false || $qty === false || $threshold === false) {
        $err = 'Select a vaccine and enter whole, non-negative stock values.';
    } else {
        $started = false;
        try {
            if (!mysqli_begin_transaction($conn)) {
                throw new RuntimeException('transaction');
            }
            $started = true;
            $vaccine = mysqli_query($conn, "SELECT id FROM vaccines WHERE id=$vid AND is_available=1 FOR UPDATE");
            if ($vaccine === false) {
                throw new RuntimeException('query');
            }
            if (!mysqli_fetch_assoc($vaccine)) {
                throw new DomainException('The selected vaccine is not available.');
            }
            $active_hospital = mysqli_query($conn, "SELECT h.id FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.id=$hospital_id AND h.user_id=$user_id AND h.is_approved=1 AND u.role='hospital' AND u.status='active' FOR UPDATE");
            if ($active_hospital === false) {
                throw new RuntimeException('query');
            }
            if (!mysqli_fetch_assoc($active_hospital)) {
                throw new DomainException('Hospital account is not active and approved.');
            }
            if (!mysqli_query($conn, "INSERT INTO vaccine_inventory (hospital_id, vaccine_id, quantity, low_stock_threshold, is_available)
                VALUES ($hospital_id, $vid, $qty, $threshold, $avail)
                ON DUPLICATE KEY UPDATE quantity=VALUES(quantity), low_stock_threshold=VALUES(low_stock_threshold), is_available=VALUES(is_available)")) {
                throw new RuntimeException('query');
            }
            if (!mysqli_commit($conn)) {
                throw new RuntimeException('commit');
            }
            $started = false;
            $msg = 'Inventory updated.';
        } catch (Throwable $ex) {
            if ($started) {
                mysqli_rollback($conn);
            }
            $err = $ex instanceof DomainException ? $ex->getMessage() : 'Could not update inventory.';
        }
        if ($msg && $qty <= $threshold && $avail) {
            try {
                if (!create_notification($user_id, 'Low Stock Alert', "Vaccine inventory is low (qty: $qty).", 'warning')) {
                    $err = 'Inventory was saved, but the low-stock notification could not be sent.';
                }
            } catch (Throwable $ex) {
                $err = 'Inventory was saved, but the low-stock notification could not be sent.';
            }
        }
    }
}

$vaccines = mysqli_query($conn, "
    SELECT v.id, v.name, vi.quantity, vi.low_stock_threshold, vi.is_available, vi.id AS inv_id
    FROM vaccines v
    LEFT JOIN vaccine_inventory vi ON v.id = vi.vaccine_id AND vi.hospital_id = $hospital_id
    WHERE v.is_available = 1
    ORDER BY v.name
");

include __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
    <h4 class="page-title">Vaccine Inventory</h4>
    <p class="text-muted small mb-0">Manage stock levels for your hospital</p>
</div>

<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo e($err); ?></div><?php endif; ?>

<div class="card">
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Vaccine</th>
                    <th>Quantity</th>
                    <th>Low Stock Threshold</th>
                    <th>Available</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($v = mysqli_fetch_assoc($vaccines)): ?>
                <tr class="<?php echo (isset($v['quantity']) && $v['quantity'] <= ($v['low_stock_threshold']??10)) ? 'table-warning' : ''; ?>">
                    <td class="fw-semibold">
                        <?php echo e($v['name']); ?>
                        <form method="POST" id="inventoryForm<?php echo (int)$v['id']; ?>">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="vaccine_id" value="<?php echo (int)$v['id']; ?>">
                        </form>
                    </td>
                    <td style="width:120px;"><input form="inventoryForm<?php echo (int)$v['id']; ?>" type="number" name="quantity" class="form-control form-control-sm" value="<?php echo (int)($v['quantity']??0); ?>" min="0" max="2147483647" required></td>
                    <td style="width:120px;"><input form="inventoryForm<?php echo (int)$v['id']; ?>" type="number" name="low_stock_threshold" class="form-control form-control-sm" value="<?php echo (int)($v['low_stock_threshold']??10); ?>" min="0" max="2147483647" required></td>
                    <td><input form="inventoryForm<?php echo (int)$v['id']; ?>" type="checkbox" name="is_available" <?php echo (!isset($v['is_available']) || $v['is_available']) ? 'checked' : ''; ?>></td>
                    <td><button form="inventoryForm<?php echo (int)$v['id']; ?>" type="submit" class="btn btn-sm btn-primary">Save</button></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>