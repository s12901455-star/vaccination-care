<?php
ini_set('display_errors', '0');
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');
require_once __DIR__ . '/../includes/invoice.php';
$page_title = 'Billing Overview';

try {
    $detail_id = billing_id($_GET['invoice'] ?? '');
    $detail = $detail_id ? billing_detail('1=1', $detail_id) : null;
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
        $invoices = billing_invoices('1=1');
        $summary = mysqli_fetch_assoc(billing_query("SELECT COUNT(*) AS invoice_count,
            COALESCE(SUM(x.total), 0) AS total,
            COALESCE(SUM(x.paid), 0) AS paid,
            COALESCE(SUM(x.total - x.paid), 0) AS balance,
            COALESCE(SUM(CASE WHEN x.paid = 0 THEN 1 ELSE 0 END), 0) AS unpaid_count,
            COALESCE(SUM(CASE WHEN x.paid > 0 AND x.paid < x.total THEN 1 ELSE 0 END), 0) AS partial_count,
            COALESCE(SUM(CASE WHEN x.paid >= x.total THEN 1 ELSE 0 END), 0) AS paid_count
            FROM (SELECT i.id, i.charge - i.discount AS total, COALESCE(p.paid, 0) AS paid FROM billing_invoices i LEFT JOIN (SELECT invoice_id, SUM(amount) AS paid FROM billing_payments GROUP BY invoice_id) p ON p.invoice_id=i.id) x"));
    }
} catch (Throwable $error) {
    http_response_code(503);
    exit('Billing is unavailable. Please try again later.');
}
include __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h4 class="page-title">Billing Overview</h4><p class="text-muted small mb-0">All invoices and hospital-recorded payments · PKR</p></div>
<?php if ($detail): ?>
<div class="card"><div class="card-body"><div class="d-flex gap-2 mb-3"><a class="btn btn-sm btn-light" href="billing.php">Back to list</a><a class="btn btn-sm btn-outline-primary" href="?invoice=<?php echo $detail_id; ?>&amp;print=1" target="_blank" rel="noopener">Print invoice</a></div><?php billing_render_invoice($detail, $payments); ?></div></div>
<?php else: ?>
<div class="row g-3 mb-4">
<div class="col-md-3"><div class="stat-card"><div class="stat-label">Invoiced (PKR)</div><div class="stat-value"><?php echo e(billing_money($summary['total'])); ?></div></div></div>
<div class="col-md-3"><div class="stat-card"><div class="stat-label">Recorded payments (PKR)</div><div class="stat-value"><?php echo e(billing_money($summary['paid'])); ?></div></div></div>
<div class="col-md-3"><div class="stat-card"><div class="stat-label">Outstanding (PKR)</div><div class="stat-value"><?php echo e(billing_money($summary['balance'])); ?></div></div></div>
<div class="col-md-3"><div class="stat-card"><div class="stat-label">Invoices</div><div class="stat-value"><?php echo (int)$summary['invoice_count']; ?></div><div class="small text-muted"><?php echo (int)$summary['unpaid_count']; ?> unpaid · <?php echo (int)$summary['partial_count']; ?> partial · <?php echo (int)$summary['paid_count']; ?> paid</div></div></div>
</div>
<?php billing_render_list($invoices); endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
