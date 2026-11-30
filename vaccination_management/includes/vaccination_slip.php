<?php
require_once __DIR__ . '/auth_check.php';
require_role(['parent', 'hospital']);

header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

$id = $_GET['id'] ?? '';
if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,9}$/D', $id) || (int)$id > 4294967295) {
    http_response_code(404);
    exit('Vaccination record not found.');
}
$id = (int)$id;
$user_id = (int)current_user_id();
$owner = current_role() === 'parent' ? "p.user_id = $user_id" : "h.user_id = $user_id";

$result = mysqli_query($conn, "
    SELECT vr.vaccination_date, vr.dose_number, vr.batch_number, vr.administered_by,
           c.full_name AS child_name, c.date_of_birth, c.gender,
           v.name AS vaccine_name, h.hospital_name, h.address AS hospital_address,
           h.city AS hospital_city, h.phone AS hospital_phone
    FROM vaccination_records vr
    JOIN children c ON c.id = vr.child_id
    JOIN parents p ON p.id = c.parent_id
    JOIN vaccines v ON v.id = vr.vaccine_id
    LEFT JOIN hospitals h ON h.id = vr.hospital_id
    WHERE vr.id = $id AND $owner
    LIMIT 1
");
if (!$result) {
    http_response_code(500);
    exit('Unable to load vaccination record.');
}
$record = mysqli_fetch_assoc($result);
if (!$record) {
    http_response_code(404);
    exit('Vaccination record not found.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vaccination Slip | <?php echo e(APP_NAME); ?></title>
    <style>
        body{font:16px/1.5 Arial,sans-serif;color:#222;max-width:800px;margin:2rem auto;padding:0 1rem}
        h1{margin-bottom:.25rem}h2{font-size:1.1rem;margin-top:1.5rem}.muted{color:#555}
        table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;text-align:left;padding:.55rem;vertical-align:top;overflow-wrap:anywhere}th{width:35%}
        button{padding:.6rem 1rem;cursor:pointer}@media print{.no-print{display:none}body{margin:0;max-width:none;padding:0}}
    </style>
</head>
<body>
    <button class="no-print" type="button" onclick="window.print()">Print or save as PDF</button>
    <h1>Vaccination Slip</h1>
    <p class="muted">Vaccination record</p>
    <h2>Child</h2>
    <table>
        <tr><th scope="row">Name</th><td><?php echo e($record['child_name']); ?></td></tr>
        <tr><th scope="row">Date of birth</th><td><?php echo e($record['date_of_birth']); ?></td></tr>
        <tr><th scope="row">Gender</th><td><?php echo e($record['gender']); ?></td></tr>
    </table>
    <h2>Vaccination</h2>
    <table>
        <tr><th scope="row">Date</th><td><?php echo e($record['vaccination_date']); ?></td></tr>
        <tr><th scope="row">Vaccine</th><td><?php echo e($record['vaccine_name']); ?></td></tr>
        <tr><th scope="row">Dose</th><td><?php echo e($record['dose_number']); ?></td></tr>
        <tr><th scope="row">Batch</th><td><?php echo e($record['batch_number'] !== null && $record['batch_number'] !== '' ? $record['batch_number'] : 'Not recorded'); ?></td></tr>
        <tr><th scope="row">Administered by</th><td><?php echo e($record['administered_by'] !== null && $record['administered_by'] !== '' ? $record['administered_by'] : 'Not recorded'); ?></td></tr>
    </table>
    <h2>Hospital</h2>
    <table>
        <tr><th scope="row">Name</th><td><?php echo e($record['hospital_name'] ?? 'Not recorded'); ?></td></tr>
        <?php if ($record['hospital_name'] !== null): ?>
        <tr><th scope="row">Address</th><td><?php echo e($record['hospital_address']); ?></td></tr>
        <tr><th scope="row">City</th><td><?php echo e($record['hospital_city']); ?></td></tr>
        <tr><th scope="row">Phone</th><td><?php echo e($record['hospital_phone']); ?></td></tr>
        <?php endif; ?>
    </table>
</body>
</html>
