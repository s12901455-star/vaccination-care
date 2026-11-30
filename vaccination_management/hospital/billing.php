<?php
ini_set('display_errors', '0');
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
require_once __DIR__ . '/../includes/invoice.php';
$page_title = 'Billing';
$user_id = (int)current_user_id();

try {
    $hospital = mysqli_fetch_assoc(billing_query("SELECT id FROM hospitals WHERE user_id=$user_id"));
    if (!$hospital) {
        http_response_code(403);
        exit('Hospital profile not found.');
    }
    $hospital_id = (int)$hospital['id'];
    $where = "i.hospital_id=$hospital_id";

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        $invoice_id = billing_id($_POST['invoice_id'] ?? '');
        $redirect_id = $action === 'payment' ? $invoice_id : 0;
        try {
            if (!mysqli_begin_transaction($conn)) {
                throw new RuntimeException('Transaction failed');
            }
            if ($action === 'create') {
                $appointment_id = billing_id($_POST['appointment_id'] ?? '');
                $description = is_string($_POST['description'] ?? null) ? trim($_POST['description']) : '';
                $charge = billing_cents($_POST['charge'] ?? null);
                $discount = billing_cents($_POST['discount'] ?? null);
                if (!$appointment_id || $description === '' || strlen($description) > 150 || $charge === null || $discount === null || $charge <= 0 || $discount >= $charge) {
                    throw new InvalidArgumentException('Enter a description, a positive charge and a discount smaller than the charge. Amounts must have at most two decimal places.');
                }
                $billing_hospital = mysqli_fetch_assoc(billing_query("SELECT id FROM hospitals WHERE id=$hospital_id FOR UPDATE"));
                if (!$billing_hospital) {
                    throw new InvalidArgumentException('Hospital profile not found.');
                }
                $appointment = mysqli_fetch_assoc(billing_query("SELECT id, parent_id FROM appointments WHERE id=$appointment_id AND hospital_id=$hospital_id AND status='completed' FOR UPDATE"));
                if (!$appointment) {
                    throw new InvalidArgumentException('Only completed appointments at your hospital are available for billing.');
                }
                $existing = mysqli_fetch_assoc(billing_query("SELECT id FROM billing_invoices WHERE appointment_id=$appointment_id FOR UPDATE"));
                if ($existing) {
                    throw new InvalidArgumentException('An invoice already exists for this appointment.');
                }
                $number = 'INV-' . strtoupper(bin2hex(random_bytes(12)));
                $description_sql = db_escape($description);
                $charge_sql = billing_decimal($charge);
                $discount_sql = billing_decimal($discount);
                $parent_id = (int)$appointment['parent_id'];
                billing_query("INSERT INTO billing_invoices (invoice_number, appointment_id, hospital_id, parent_id, description, charge, discount) VALUES ('$number', $appointment_id, $hospital_id, $parent_id, '$description_sql', $charge_sql, $discount_sql)");
                $redirect_id = (int)mysqli_insert_id($conn);
                $message = 'Invoice created.';
            } elseif ($action === 'payment') {
                $amount = billing_cents($_POST['amount'] ?? null);
                $method = is_string($_POST['method'] ?? null) ? $_POST['method'] : '';
                $reference = is_string($_POST['reference'] ?? null) ? trim($_POST['reference']) : '';
                $key = is_string($_POST['request_key'] ?? null) ? $_POST['request_key'] : '';
                if (!$invoice_id || $amount === null || $amount <= 0 || !in_array($method, ['Cash', 'Bank transfer', 'Other'], true) || strlen($reference) > 150 || !preg_match('/^[a-f0-9]{32}$/D', $key)) {
                    throw new InvalidArgumentException('Enter a valid positive payment, method and reference. Amounts must have at most two decimal places.');
                }
                $locked = mysqli_fetch_assoc(billing_query("SELECT id, charge, discount FROM billing_invoices WHERE id=$invoice_id AND hospital_id=$hospital_id FOR UPDATE"));
                if (!$locked) {
                    throw new InvalidArgumentException('Invoice not found.');
                }
                $duplicate = mysqli_fetch_assoc(billing_query("SELECT id FROM billing_payments WHERE request_key='$key'"));
                if ($duplicate) {
                    throw new InvalidArgumentException('This payment form was already submitted. Check the payment history.');
                }
                $sum = mysqli_fetch_assoc(billing_query("SELECT COALESCE(SUM(amount), 0) AS paid FROM billing_payments WHERE invoice_id=$invoice_id"));
                $balance = billing_db_cents($locked['charge']) - billing_db_cents($locked['discount']) - billing_db_cents($sum['paid']);
                if ($amount > $balance) {
                    throw new InvalidArgumentException('Payment exceeds the remaining balance.');
                }
                $amount_sql = billing_decimal($amount);
                $method_sql = db_escape($method);
                $reference_sql = db_escape($reference);
                billing_query("INSERT INTO billing_payments (invoice_id, request_key, amount, method, reference, recorded_by_user_id) VALUES ($invoice_id, '$key', $amount_sql, '$method_sql', '$reference_sql', " . (int)current_user_id() . ")");
                audit_log('PAYMENT_RECORDED', 'billing_payment', null, null, ['invoice_id' => $invoice_id, 'amount' => $amount]);
                $message = 'Payment recorded. No payment was processed online.';
            } else {
                throw new InvalidArgumentException('Invalid billing action.');
            }
            if (!mysqli_commit($conn)) {
                throw new RuntimeException('Commit failed');
            }
            $_SESSION['billing_notice'] = ['success', $message];
        } catch (Throwable $error) {
            mysqli_rollback($conn);
            $_SESSION['billing_notice'] = ['danger', $error instanceof InvalidArgumentException ? $error->getMessage() : 'Unable to save billing information. Please try again.'];
        }
        header('Location: billing.php' . ($redirect_id ? '?invoice=' . $redirect_id : ''));
        exit;
    }

    $detail_id = billing_id($_GET['invoice'] ?? '');
    $detail = $detail_id ? billing_detail($where, $detail_id) : null;
    if (isset($_GET['invoice']) && !$detail) {
        http_response_code(404);
        exit('Invoice not found.');
    }
    if ($detail) {
        $payments = billing_payments($detail_id);
        if (isset($_GET['print'])) {
            billing_render_invoice($detail, $payments, true);
            exit;
        }
    }
    $invoices = billing_invoices($where);
    $appointments = billing_query("SELECT a.id, a.booking_id, a.appointment_date, c.full_name AS child_name, p.full_name AS parent_name, v.name AS vaccine_name FROM appointments a JOIN children c ON c.id=a.child_id JOIN parents p ON p.id=a.parent_id JOIN vaccines v ON v.id=a.vaccine_id LEFT JOIN billing_invoices i ON i.appointment_id=a.id WHERE a.hospital_id=$hospital_id AND a.status='completed' AND i.id IS NULL ORDER BY a.appointment_date DESC, a.id DESC");
    $notice = $_SESSION['billing_notice'] ?? null;
    unset($_SESSION['billing_notice']);
    $request_key = $detail ? bin2hex(random_bytes(16)) : '';
} catch (Throwable $error) {
    http_response_code(503);
    exit('Billing is unavailable. Please try again later.');
}
include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4"><div><h4 class="page-title">Billing</h4><p class="text-muted small mb-0">Invoices and payments recorded by your hospital · PKR</p></div></div>
<?php if ($notice): ?><div class="alert alert-<?php echo e($notice[0]); ?>"><?php echo e($notice[1]); ?></div><?php endif; ?>
<?php if ($detail): ?>
<div class="card mb-4"><div class="card-body">
<div class="d-flex gap-2 mb-3"><a class="btn btn-sm btn-light" href="billing.php">Back to list</a><a class="btn btn-sm btn-outline-primary" href="?invoice=<?php echo $detail_id; ?>&amp;print=1" target="_blank" rel="noopener">Print invoice</a></div>
<?php billing_render_invoice($detail, $payments); ?>
<?php if (billing_db_cents($detail['paid']) < billing_db_cents($detail['total'])): ?>
<h5>Record a payment</h5><p class="text-muted small">Record money already received. This does not process a payment.</p>
<form method="post" class="row g-3"><input type="hidden" name="action" value="payment"><input type="hidden" name="invoice_id" value="<?php echo $detail_id; ?>"><input type="hidden" name="request_key" value="<?php echo e($request_key); ?>">
<div class="col-md-3"><label class="form-label" for="amount">Amount (PKR)</label><input class="form-control" id="amount" name="amount" type="number" min="0.01" max="9999999.99" step="0.01" required></div>
<div class="col-md-3"><label class="form-label" for="method">Method</label><select class="form-select" id="method" name="method" required><option value="">Select</option><option>Cash</option><option>Bank transfer</option><option>Other</option></select></div>
<div class="col-md-4"><label class="form-label" for="reference">Reference (optional)</label><input class="form-control" id="reference" name="reference" maxlength="150"></div>
<div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary" type="submit">Record</button></div></form>
<?php endif; ?></div></div>
<?php else: ?>
<div class="card mb-4"><div class="card-header">Create invoice</div><div class="card-body"><p class="text-muted small">One invoice per completed appointment. The total is charge minus discount and must be positive.</p>
<form method="post" class="row g-3"><input type="hidden" name="action" value="create">
<div class="col-md-6"><label class="form-label" for="appointment">Appointment</label><select class="form-select" id="appointment" name="appointment_id" required><option value="">Select an appointment</option><?php while ($appointment = mysqli_fetch_assoc($appointments)): ?><option value="<?php echo (int)$appointment['id']; ?>"><?php echo e($appointment['booking_id'] . ' · ' . $appointment['appointment_date'] . ' · ' . $appointment['child_name'] . ' / ' . $appointment['parent_name'] . ' · ' . $appointment['vaccine_name']); ?></option><?php endwhile; ?></select></div>
<div class="col-md-6"><label class="form-label" for="description">Charge description</label><input class="form-control" id="description" name="description" maxlength="150" required></div>
<div class="col-md-3"><label class="form-label" for="charge">Charge (PKR)</label><input class="form-control" id="charge" name="charge" type="number" min="0.01" max="9999999.99" step="0.01" required></div>
<div class="col-md-3"><label class="form-label" for="discount">Discount (PKR)</label><input class="form-control" id="discount" name="discount" type="number" min="0" max="9999999.99" step="0.01" value="0.00" required></div>
<div class="col-12"><button class="btn btn-primary" type="submit">Create invoice</button></div></form></div></div>
<?php billing_render_list($invoices); endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
