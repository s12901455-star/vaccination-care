<?php
mysqli_report(MYSQLI_REPORT_OFF);

function billing_query($sql) {
    global $conn;
    $result = mysqli_query($conn, $sql);
    if ($result === false) {
        throw new RuntimeException('Billing query failed');
    }
    return $result;
}

function billing_id($value) {
    if (!is_scalar($value) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value)) {
        return 0;
    }
    $id = (int)$value;
    return $id <= 4294967295 ? $id : 0;
}

function billing_cents($value) {
    if (!is_string($value) || !preg_match('/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D', $value)) {
        return null;
    }
    $parts = explode('.', $value, 2);
    return (int)$parts[0] * 100 + (int)str_pad($parts[1] ?? '', 2, '0');
}

function billing_db_cents($value) {
    $parts = explode('.', (string)$value, 2);
    return (int)$parts[0] * 100 + (int)str_pad(substr($parts[1] ?? '', 0, 2), 2, '0');
}

function billing_decimal($cents) {
    return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

function billing_money($value) {
    $cents = billing_db_cents($value);
    return number_format(intdiv($cents, 100)) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

function billing_status($invoice) {
    $paid = billing_db_cents($invoice['paid']);
    $total = billing_db_cents($invoice['total']);
    if ($paid >= $total) {
        return 'Paid';
    }
    return $paid > 0 ? 'Partial' : 'Unpaid';
}

function billing_invoices($where) {
    return billing_query("SELECT i.*, i.charge - i.discount AS total, COALESCE(pay.paid, 0) AS paid,
            a.booking_id, a.appointment_date, c.full_name AS child_name, v.name AS vaccine_name,
            p.full_name AS parent_name, h.hospital_name
        FROM billing_invoices i
        JOIN appointments a ON a.id=i.appointment_id
        JOIN children c ON c.id=a.child_id
        JOIN vaccines v ON v.id=a.vaccine_id
        JOIN parents p ON p.id=i.parent_id
        JOIN hospitals h ON h.id=i.hospital_id
        LEFT JOIN (SELECT invoice_id, SUM(amount) AS paid FROM billing_payments GROUP BY invoice_id) pay ON pay.invoice_id=i.id
        WHERE $where ORDER BY i.created_at DESC, i.id DESC");
}

function billing_detail($where, $id) {
    $result = billing_invoices("($where) AND i.id=$id");
    return mysqli_fetch_assoc($result) ?: null;
}

function billing_payments($id) {
    return billing_query("SELECT amount, method, reference, recorded_at FROM billing_payments WHERE invoice_id=$id ORDER BY recorded_at, id");
}

function billing_render_invoice($invoice, $payments, $print = false) {
    $total = billing_db_cents($invoice['total']);
    $paid = billing_db_cents($invoice['paid']);
    if ($print):
        ?>
        <!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Invoice <?php echo e($invoice['invoice_number']); ?></title>
        <style>body{font:16px/1.5 Arial,sans-serif;color:#222;max-width:800px;margin:2rem auto;padding:0 1rem}h1{margin-bottom:0}.muted{color:#555}table{width:100%;border-collapse:collapse;margin:1rem 0}th,td{border-bottom:1px solid #ddd;text-align:left;padding:.55rem}.amount{text-align:right}button{padding:.6rem 1rem}@media print{.no-print{display:none}body{margin:0;max-width:none}}</style></head><body>
        <button class="no-print" type="button" onclick="window.print()">Print or save using browser</button>
        <?php
    endif;
    ?>
    <section class="billing-invoice">
        <h2>Invoice <?php echo e($invoice['invoice_number']); ?></h2>
        <p class="muted text-muted">Issued <?php echo e($invoice['created_at']); ?> · <?php echo e(billing_status($invoice)); ?></p>
        <p><strong>Hospital:</strong> <?php echo e($invoice['hospital_name']); ?><br>
        <strong>Parent:</strong> <?php echo e($invoice['parent_name']); ?><br>
        <strong>Child:</strong> <?php echo e($invoice['child_name']); ?><br>
        <strong>Appointment:</strong> <?php echo e($invoice['booking_id']); ?> · <?php echo e($invoice['appointment_date']); ?><br>
        <strong>Vaccine:</strong> <?php echo e($invoice['vaccine_name']); ?></p>
        <div class="table-responsive"><table class="table"><thead><tr><th>Charge</th><th class="amount text-end">PKR</th></tr></thead><tbody>
        <tr><td><?php echo e($invoice['description']); ?></td><td class="amount text-end"><?php echo e(billing_money($invoice['charge'])); ?></td></tr>
        <tr><td>Discount</td><td class="amount text-end">−<?php echo e(billing_money($invoice['discount'])); ?></td></tr>
        <tr><td><strong>Total</strong></td><td class="amount text-end"><strong><?php echo e(billing_money($invoice['total'])); ?></strong></td></tr>
        <tr><td>Recorded payments</td><td class="amount text-end"><?php echo e(billing_money($invoice['paid'])); ?></td></tr>
        <tr><td><strong>Balance</strong></td><td class="amount text-end"><strong><?php echo e(billing_money(billing_decimal(max(0, $total - $paid)))); ?></strong></td></tr>
        </tbody></table></div>
        <h3>Recorded payments</h3>
        <div class="table-responsive"><table class="table"><thead><tr><th>Recorded</th><th>Method</th><th>Reference</th><th class="amount text-end">PKR</th></tr></thead><tbody>
        <?php if (mysqli_num_rows($payments) === 0): ?>
            <tr><td colspan="4">No payments recorded.</td></tr>
        <?php else: while ($payment = mysqli_fetch_assoc($payments)): ?>
            <tr><td><?php echo e($payment['recorded_at']); ?></td><td><?php echo e($payment['method']); ?></td><td><?php echo e($payment['reference'] ?: '—'); ?></td><td class="amount text-end"><?php echo e(billing_money($payment['amount'])); ?></td></tr>
        <?php endwhile; endif; ?>
        </tbody></table></div>
        <p class="muted text-muted">Payments shown are records entered by the hospital, not online payment processing.</p>
    </section>
    <?php
    if ($print) {
        echo '</body></html>';
    }
}

function billing_render_list($invoices) {
    ?>
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0">
    <thead><tr><th>Invoice</th><th>Appointment</th><th>Hospital</th><th>Parent / Child</th><th>Total (PKR)</th><th>Paid (PKR)</th><th>Balance (PKR)</th><th>Status</th><th></th></tr></thead><tbody>
    <?php if (mysqli_num_rows($invoices) === 0): ?>
        <tr><td colspan="9" class="text-center text-muted py-4">No invoices found.</td></tr>
    <?php else: while ($invoice = mysqli_fetch_assoc($invoices)):
        $balance = max(0, billing_db_cents($invoice['total']) - billing_db_cents($invoice['paid'])); ?>
        <tr><td><?php echo e($invoice['invoice_number']); ?></td><td><?php echo e($invoice['booking_id']); ?></td><td><?php echo e($invoice['hospital_name']); ?></td><td><?php echo e($invoice['parent_name']); ?> / <?php echo e($invoice['child_name']); ?></td><td><?php echo e(billing_money($invoice['total'])); ?></td><td><?php echo e(billing_money($invoice['paid'])); ?></td><td><?php echo e(billing_money(billing_decimal($balance))); ?></td><td><?php echo e(billing_status($invoice)); ?></td><td><a class="btn btn-sm btn-outline-primary" href="?invoice=<?php echo (int)$invoice['id']; ?>">View</a></td></tr>
    <?php endwhile; endif; ?>
    </tbody></table></div></div></div>
    <?php
}
