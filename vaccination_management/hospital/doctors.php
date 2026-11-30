<?php
require_once __DIR__ . '/../doctor/common.php';
doctor_require_active_user('hospital');
header('Cache-Control: no-store');
$page_title = 'Doctor Assignments';
$user_id = (int)current_user_id();
$hospital_result = mysqli_query($conn, "SELECT id, hospital_name FROM hospitals WHERE user_id=$user_id AND is_approved=1");
$hospital = $hospital_result ? mysqli_fetch_assoc($hospital_result) : null;
if (!$hospital) {
    http_response_code(403);
    exit('An approved hospital account is required.');
}
$hospital_id = (int)$hospital['id'];
$flash = doctor_take_flash();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appointment_id = doctor_post_id('appointment_id');
    $doctor_id = doctor_post_id('doctor_id');
    if (doctor_post_text('action') !== 'assign' || !$appointment_id || !$doctor_id) {
        $error = 'Select a valid appointment and doctor.';
    } else {
        $started = false;
        try {
            if (!mysqli_begin_transaction($conn)) {
                throw new RuntimeException('Transaction failed');
            }
            $started = true;
            $result = mysqli_query($conn, "SELECT a.id, a.assigned_doctor_id, a.doctor_assigned_at FROM appointments a
                JOIN hospitals h ON h.id=a.hospital_id AND h.is_approved=1
                JOIN users hu ON hu.id=h.user_id AND hu.id=$user_id AND hu.role='hospital' AND hu.status='active'
                WHERE a.id=$appointment_id AND a.hospital_id=$hospital_id AND a.status IN ('pending','approved') FOR UPDATE");
            $appointment = $result ? mysqli_fetch_assoc($result) : null;
            $result = mysqli_query($conn, "SELECT d.id FROM doctors d JOIN users u ON u.id=d.user_id
                WHERE d.id=$doctor_id AND d.hospital_id=$hospital_id AND u.role='doctor' AND u.status='active' FOR UPDATE");
            if (!$appointment || !$result || !mysqli_fetch_assoc($result)) {
                throw new RuntimeException('Assignment unavailable');
            }
            if ((int)$appointment['assigned_doctor_id'] === $doctor_id && $appointment['doctor_assigned_at'] !== null) {
                throw new DomainException('This doctor is already assigned.');
            }
            $result = mysqli_query($conn, "SELECT created_at FROM doctor_decisions WHERE appointment_id=$appointment_id ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE");
            if (!$result) {
                throw new RuntimeException('History unavailable');
            }
            $latest = mysqli_fetch_assoc($result);
            $last_time = $latest ? "DATE_ADD('" . db_escape($latest['created_at']) . "', INTERVAL 1 MICROSECOND)" : 'CURRENT_TIMESTAMP(6)';
            $previous_time = $appointment['doctor_assigned_at'] !== null ? "DATE_ADD('" . db_escape($appointment['doctor_assigned_at']) . "', INTERVAL 1 MICROSECOND)" : 'CURRENT_TIMESTAMP(6)';
            if (!mysqli_query($conn, "UPDATE appointments SET assigned_doctor_id=$doctor_id, doctor_assigned_at=GREATEST(CURRENT_TIMESTAMP(6), $last_time, $previous_time) WHERE id=$appointment_id AND hospital_id=$hospital_id AND status IN ('pending','approved')") || mysqli_affected_rows($conn) !== 1) {
                throw new RuntimeException('Assignment failed');
            }
            if (!mysqli_commit($conn)) {
                throw new RuntimeException('Commit failed');
            }
            $started = false;
            doctor_flash('success', 'Doctor assigned. A new review is required.', 'doctors.php');
        } catch (Throwable $exception) {
            if ($started) mysqli_rollback($conn);
            $error = $exception instanceof DomainException ? $exception->getMessage() : 'Could not assign this doctor. Please try again.';
        }
    }
}

$doctor_result = mysqli_query($conn, "SELECT d.id, d.full_name FROM doctors d JOIN users u ON u.id=d.user_id WHERE d.hospital_id=$hospital_id AND u.role='doctor' AND u.status='active' ORDER BY d.full_name, d.id");
$doctors = [];
if ($doctor_result) {
    while ($row = mysqli_fetch_assoc($doctor_result)) {
        $doctors[] = $row;
    }
}
$appointments = mysqli_query($conn, "SELECT a.id, a.booking_id, a.appointment_date, a.appointment_time, a.status, a.assigned_doctor_id, a.doctor_assigned_at,
    (SELECT dd.decision FROM doctor_decisions dd WHERE dd.appointment_id=a.id AND dd.hospital_id=a.hospital_id AND dd.doctor_id=a.assigned_doctor_id AND dd.created_at>a.doctor_assigned_at ORDER BY dd.id DESC LIMIT 1) AS current_review,
    c.full_name AS child_name, v.name AS vaccine_name, d.full_name AS doctor_name, du.status AS doctor_status
    FROM appointments a JOIN children c ON c.id=a.child_id JOIN vaccines v ON v.id=a.vaccine_id
    LEFT JOIN doctors d ON d.id=a.assigned_doctor_id AND d.hospital_id=a.hospital_id
    LEFT JOIN users du ON du.id=d.user_id AND du.role='doctor'
    WHERE a.hospital_id=$hospital_id AND a.status IN ('pending','approved') ORDER BY a.appointment_date, a.appointment_time, a.id");
$history = mysqli_query($conn, "SELECT dd.*, a.booking_id AS current_booking FROM doctor_decisions dd JOIN appointments a ON a.id=dd.appointment_id
    WHERE dd.hospital_id=$hospital_id AND a.hospital_id=$hospital_id ORDER BY dd.id DESC");
include __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h4 class="page-title">Doctor Assignments</h4><p class="text-muted small">Assign active doctors to pending or approved appointments at <?php echo e($hospital['hospital_name']); ?>.</p></div>
<div class="alert alert-info">An assigned doctor's latest review must be approved before vaccination can be completed. Admin approval remains separate.</div>
<?php if ($flash): ?><div class="alert alert-success"><?php echo e($flash['message']); ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endif; ?>
<div class="card mb-4"><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0 align-middle">
<thead><tr><th>Appointment</th><th>Child / vaccine</th><th>Status</th><th>Assigned doctor</th><th>Assign or reassign</th></tr></thead><tbody>
<?php if ($appointments): if (mysqli_num_rows($appointments) === 0): ?><tr><td colspan="5" class="text-center text-muted py-4">No pending or approved appointments.</td></tr><?php endif; while ($appointment = mysqli_fetch_assoc($appointments)): ?>
<tr><td><strong><?php echo e($appointment['booking_id']); ?></strong><br><small><?php echo e($appointment['appointment_date'] . ' ' . substr($appointment['appointment_time'], 0, 5)); ?></small></td>
<td><?php echo e($appointment['child_name']); ?><br><small><?php echo e($appointment['vaccine_name']); ?></small></td><td><?php echo e(ucfirst($appointment['status'])); ?></td>
<td><?php echo e($appointment['doctor_name'] ?? ($appointment['assigned_doctor_id'] || $appointment['doctor_assigned_at'] ? 'Unavailable (reassign)' : 'Unassigned')); ?><?php if ($appointment['doctor_name'] && $appointment['doctor_status'] !== 'active'): ?> <small class="text-danger">(inactive)</small><?php endif; ?><?php if ($appointment['assigned_doctor_id'] || $appointment['doctor_assigned_at']): ?><br><small>Review: <?php echo e($appointment['doctor_name'] ? ucfirst($appointment['current_review'] ?? 'pending') : 'unavailable'); ?></small><?php endif; ?></td>
<td><form method="post" class="d-flex gap-2"><input type="hidden" name="action" value="assign"><input type="hidden" name="appointment_id" value="<?php echo (int)$appointment['id']; ?>"><select name="doctor_id" class="form-select form-select-sm" aria-label="Select doctor" required><option value="">Select doctor</option><?php foreach ($doctors as $doctor): ?><option value="<?php echo (int)$doctor['id']; ?>" <?php echo (int)$appointment['assigned_doctor_id'] === (int)$doctor['id'] ? 'selected' : ''; ?>><?php echo e($doctor['full_name']); ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-primary" <?php echo !$doctors ? 'disabled' : ''; ?>>Assign</button></form></td></tr>
<?php endwhile; else: ?><tr><td colspan="5">Unable to load appointments. Check the migration.</td></tr><?php endif; ?>
</tbody></table></div></div></div>
<h5>Doctor decision history</h5><p class="text-muted small">History for appointments currently at this hospital. A decision does not change appointment status.</p>
<div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Recorded</th><th>Booking</th><th>Doctor</th><th>Decision</th><th>Reason / notes</th></tr></thead><tbody>
<?php if ($history): if (mysqli_num_rows($history) === 0): ?><tr><td colspan="5" class="text-center text-muted py-4">No decisions yet.</td></tr><?php endif; while ($decision = mysqli_fetch_assoc($history)): ?>
<tr><td><?php echo e($decision['created_at']); ?></td><td><?php echo e($decision['booking_id']); ?><br><small class="text-muted">Appointment was <?php echo e($decision['appointment_status']); ?></small></td><td><?php echo e($decision['doctor_name']); ?></td><td><?php echo e(ucfirst($decision['decision'])); ?></td><td><div><?php echo nl2br(e($decision['reason'])); ?></div><div><?php echo nl2br(e($decision['notes'])); ?></div></td></tr>
<?php endwhile; else: ?><tr><td colspan="5">Unable to load decision history. Check the migration.</td></tr><?php endif; ?>
</tbody></table></div></div></div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
