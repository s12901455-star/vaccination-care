<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');
$page_title = 'Vaccination Schedule';
$user_id = (int)current_user_id();
$parent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM parents WHERE user_id=$user_id"));
if (!$parent) {
    http_response_code(403);
    exit('Parent profile not found.');
}
$parent_id = (int)$parent['id'];
$child_id = (int)($_GET['child_id'] ?? 0);
$children = mysqli_query($conn, "SELECT * FROM children WHERE parent_id=$parent_id AND status='active' ORDER BY full_name");
$selected = $child_id ? mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM children WHERE id=$child_id AND parent_id=$parent_id AND status='active'")) : null;
if ($child_id && !$selected) {
    http_response_code(404);
    exit('Child not found.');
}
include __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h4 class="page-title">Vaccination Schedule</h4><p class="text-muted small">Schedule entries configured in this system and matching vaccination records</p></div>
<form method="GET" class="mb-4"><div class="row g-2 align-items-end"><div class="col-md-4"><label class="form-label">Select Child</label><select name="child_id" class="form-select" onchange="this.form.submit()"><option value="">Choose child</option><?php while ($c = mysqli_fetch_assoc($children)): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo $child_id === (int)$c['id'] ? 'selected' : ''; ?>><?php echo e($c['full_name']); ?></option><?php endwhile; ?></select></div><div class="col-auto"><button class="btn btn-outline-primary" type="submit">View</button></div></div></form>
<?php if ($selected):
    $schedules = mysqli_query($conn, "SELECT vs.*, v.name AS vaccine_name FROM vaccine_schedules vs JOIN vaccines v ON vs.vaccine_id=v.id WHERE v.is_available=1 ORDER BY vs.recommended_age_months,vs.dose_number,v.name");
    $done = [];
    $dres = mysqli_query($conn, "SELECT vaccine_id,dose_number FROM vaccination_records WHERE child_id=$child_id");
    while ($d = mysqli_fetch_assoc($dres)) $done[$d['vaccine_id'].'-'.$d['dose_number']] = true;
?>
<div class="card mb-3"><div class="card-body"><h5 class="mb-1"><?php echo e($selected['full_name']); ?></h5><p class="text-muted small mb-0">Age: <?php echo age_in_months($selected['date_of_birth']); ?> months · DOB: <?php echo date('d M Y', strtotime($selected['date_of_birth'])); ?></p></div></div>
<div class="alert alert-info small">These are system-configured entries, not individualized medical advice. Ages are stored as whole months and may be rounded. A missing record does not establish that a dose is due. Check timing and eligibility with a healthcare professional.</div>
<div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Vaccine</th><th>Dose</th><th>Configured age (months)</th><th>Record</th></tr></thead><tbody>
<?php if (mysqli_num_rows($schedules) === 0): ?><tr><td colspan="4" class="text-center text-muted py-4">No schedule entries configured.</td></tr><?php else: while ($s = mysqli_fetch_assoc($schedules)): ?>
<tr><td><?php echo e($s['vaccine_name']); ?></td><td>Dose <?php echo (int)$s['dose_number']; ?></td><td><?php echo e($s['recommended_age_months']); ?></td><td><?php echo isset($done[$s['vaccine_id'].'-'.$s['dose_number']]) ? 'Recorded' : 'Not recorded'; ?></td></tr>
<?php endwhile; endif; ?></tbody></table></div></div></div>
<?php else: ?><div class="card"><div class="card-body empty-state"><p>Select a child to view the schedule.</p></div></div><?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
