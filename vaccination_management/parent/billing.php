<?php
ini_set('display_errors', '0');
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');
require_once __DIR__ . '/../includes/invoice.php';
$page_title = 'My Billing';
$user_id = (int)current_user_id();

try {
    $parent = mysqli_fetch_assoc(billing_query("SELECT id FROM parents WHERE user_id=$user_id"));
    if (!$parent) {
        http_response_code(403);
        exit('Parent profile not found.');
    }
    $parent_id = (int)$parent['id'];
    $where = "i.parent_id=$parent_id";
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
    } else {
        $invoices = billing_invoices($where);
    }
} catch (Throwable $error) {
    http_response_code(503);
    exit('Billing is unavailable. Please try again later.');
}
include __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h4 class="page-title">My Billing</h4><p class="text-muted small mb-0">Your invoices and hospital-recorded payments · PKR</p></div>
<?php if ($detail): ?>
<div class="card"><div class="card-body"><div class="d-flex gap-2 mb-3"><a class="btn btn-sm btn-light" href="billing.php">Back to list</a><a class="btn btn-sm btn-outline-primary" href="?invoice=<?php echo $detail_id; ?>&amp;print=1" target="_blank" rel="noopener">Print invoice</a></div><?php billing_render_invoice($detail, $payments); ?></div></div>
<?php else: billing_render_list($invoices); endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
