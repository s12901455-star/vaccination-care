<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');
$page_title = 'My Appointments';
$user_id = (int)current_user_id();
$parent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM parents WHERE user_id=$user_id"));
if (!$parent) {
    http_response_code(403);
    exit('Parent profile not found.');
}
$parent_id = (int)$parent['id'];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    $id = (int)($_POST['id'] ?? 0);
    $now = db_escape(date('Y-m-d H:i:s'));
    $appointment = mysqli_fetch_assoc(mysqli_query($conn, "SELECT a.*, h.user_id AS hospital_user_id FROM appointments a LEFT JOIN hospitals h ON h.id=a.hospital_id WHERE a.id=$id AND a.parent_id=$parent_id"));
    if (!$appointment || !in_array($appointment['status'], ['pending', 'approved'], true) || ($appointment['status'] === 'approved' && strtotime($appointment['appointment_date'] . ' ' . $appointment['appointment_time']) <= time())) {
        $err = 'This appointment cannot be cancelled. Contact the hospital about past approved appointments.';
    } else {
        $status = db_escape($appointment['status']);
        $updated = mysqli_query($conn, "UPDATE appointments SET status='cancelled', updated_at=NOW() WHERE id=$id AND parent_id=$parent_id AND status='$status' AND (status='pending' OR TIMESTAMP(appointment_date,appointment_time) > '$now')");
        if ($updated && mysqli_affected_rows($conn) === 1) {
            try {
                $admin = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM users WHERE role='admin' AND status='active' LIMIT 1"));
                if ($admin) create_notification($admin['id'], 'Appointment Cancelled', "Booking {$appointment['booking_id']} was cancelled by the parent.", 'info', $id, 'appointment');
                if ($appointment['status'] === 'approved' && $appointment['hospital_user_id']) create_notification($appointment['hospital_user_id'], 'Appointment Cancelled', "Booking {$appointment['booking_id']} was cancelled by the parent.", 'info', $id, 'appointment');
            } catch (Throwable $ex) {
                error_log('Unable to send appointment cancellation notification.');
            }
            header('Location: appointments.php?cancelled=1');
            exit;
        }
        $err = 'The appointment changed or could not be cancelled. Please refresh and try again.';
    }
}
$appts = mysqli_query($conn, "SELECT a.*, c.full_name AS child_name, c.status AS child_status, v.name AS vaccine_name, h.hospital_name,
    (SELECT dd.decision FROM doctor_decisions dd JOIN doctors d ON d.id=dd.doctor_id AND d.hospital_id=a.hospital_id
     WHERE dd.appointment_id=a.id AND dd.hospital_id=a.hospital_id AND dd.doctor_id=a.assigned_doctor_id AND dd.created_at>a.doctor_assigned_at ORDER BY dd.id DESC LIMIT 1) AS doctor_review
    FROM appointments a JOIN children c ON a.child_id=c.id JOIN vaccines v ON a.vaccine_id=v.id LEFT JOIN hospitals h ON a.hospital_id=h.id WHERE a.parent_id=$parent_id ORDER BY a.appointment_date DESC,a.appointment_time DESC,a.created_at DESC");
include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h4 class="page-title">My Appointments</h4><p class="text-muted small mb-0">Track all your vaccination booking requests</p></div><a href="book.php" class="btn btn-primary"><i class="fas fa-plus me-1"></i> New Booking</a></div>
<?php if ($err): ?><div class="alert alert-danger"><?php echo e($err); ?></div><?php endif; ?>
<?php if (isset($_GET['requested'])): ?><div class="alert alert-success">Appointment requested and awaiting admin review.</div><?php elseif (isset($_GET['rescheduled'])): ?><div class="alert alert-success">Reschedule requested; the appointment is awaiting admin review.</div><?php elseif (isset($_GET['cancelled'])): ?><div class="alert alert-success">Appointment cancelled.</div><?php endif; ?>
<div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0">
<thead><tr><th>Booking ID</th><th>Child</th><th>Vaccine</th><th>Hospital</th><th>Date &amp; Time</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php if (mysqli_num_rows($appts) === 0): ?><tr><td colspan="7" class="text-center text-muted py-5">No appointments yet. <a href="book.php">Book one now</a></td></tr><?php else: while ($a = mysqli_fetch_assoc($appts)):
    $future = strtotime($a['appointment_date'] . ' ' . $a['appointment_time']) > time();
    $can_cancel = $a['status'] === 'pending' || ($a['status'] === 'approved' && $future);
    $can_reschedule = in_array($a['status'], ['pending', 'approved'], true) && $future && $a['child_status'] === 'active';
?>
<tr><td><code class="small"><?php echo e($a['booking_id']); ?></code></td><td><?php echo e($a['child_name']); ?><?php if ($a['child_status'] !== 'active'): ?> <small class="text-muted">(inactive)</small><?php endif; ?></td><td><?php echo e($a['vaccine_name']); ?> <span class="badge bg-light text-dark">D<?php echo (int)$a['dose_number']; ?></span></td><td><?php echo e($a['hospital_name'] ?? '—'); ?></td><td><?php echo date('d M Y', strtotime($a['appointment_date'])); ?><br><small><?php echo date('h:i A', strtotime($a['appointment_time'])); ?></small><?php if ($a['status'] === 'approved' && !$future): ?><br><small class="text-muted">Time passed; status not yet updated</small><?php endif; ?></td><td><span class="status-badge status-<?php echo e($a['status']); ?>"><?php echo e(ucfirst($a['status'])); ?></span><?php if ($a['status'] === 'rejected' && $a['rejection_reason']): ?><br><small class="text-danger"><?php echo e($a['rejection_reason']); ?></small><?php endif; ?><br><small class="text-muted">Doctor review: <?php echo e($a['assigned_doctor_id'] === null && $a['doctor_assigned_at'] === null ? 'not required' : ($a['doctor_review'] ?? 'pending or assignment unavailable')); ?></small></td><td><div class="d-flex flex-wrap gap-1"><?php if ($can_reschedule): ?><a class="btn btn-sm btn-outline-primary" href="book.php?reschedule=<?php echo (int)$a['id']; ?>">Reschedule</a><?php endif; ?><?php if ($can_cancel): ?><form method="POST" onsubmit="return confirm('Cancel this appointment?');"><input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>"><input type="hidden" name="action" value="cancel"><button class="btn btn-sm btn-outline-danger" type="submit">Cancel</button></form><?php endif; ?><?php if (!$can_cancel && !$can_reschedule): ?>—<?php endif; ?></div></td></tr>
<?php endwhile; endif; ?>
</tbody></table></div></div></div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
