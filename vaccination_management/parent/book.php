<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');
$user_id = (int)current_user_id();
$parent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM parents WHERE user_id=$user_id"));
if (!$parent) {
    http_response_code(403);
    exit('Parent profile not found.');
}
$parent_id = (int)$parent['id'];
$reschedule_id = (int)($_GET['reschedule'] ?? 0);
$existing = null;
$now_sql = db_escape(date('Y-m-d H:i:s'));
if ($reschedule_id) {
    $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT a.*, c.full_name AS child_name, v.name AS vaccine_name, h.hospital_name FROM appointments a JOIN children c ON c.id=a.child_id JOIN vaccines v ON v.id=a.vaccine_id JOIN hospitals h ON h.id=a.hospital_id WHERE a.id=$reschedule_id AND a.parent_id=$parent_id AND c.parent_id=$parent_id AND c.status='active' AND a.status IN ('pending','approved') AND TIMESTAMP(a.appointment_date,a.appointment_time) > '$now_sql'"));
    if (!$existing) {
        http_response_code(404);
        exit('Appointment not found or no longer eligible for rescheduling.');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $invoice_check = mysqli_query($conn, "SELECT id FROM billing_invoices WHERE appointment_id=$reschedule_id LIMIT 1");
        if (!$invoice_check) {
            http_response_code(503);
            exit('Unable to check appointment billing. Please try again later.');
        }
        if (mysqli_fetch_assoc($invoice_check)) {
            http_response_code(409);
            exit('An invoiced appointment cannot be rescheduled. Contact the hospital.');
        }
    }
}
$page_title = $existing ? 'Reschedule Appointment' : 'Book Hospital Appointment';
$err = '';
$child_id = $existing ? (int)$existing['child_id'] : (int)($_POST['child_id'] ?? $_GET['child_id'] ?? 0);
$vaccine_id = $existing ? (int)$existing['vaccine_id'] : (int)($_POST['vaccine_id'] ?? 0);
$hospital_id = $existing ? (int)$existing['hospital_id'] : (int)($_POST['hospital_id'] ?? 0);
$dose_input = $existing ? (string)$existing['dose_number'] : (string)($_POST['dose_number'] ?? '');
$date = (string)($_POST['appointment_date'] ?? ($existing['appointment_date'] ?? ''));
$time = (string)($_POST['appointment_time'] ?? ($existing ? substr($existing['appointment_time'], 0, 5) : ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $when = DateTime::createFromFormat('!Y-m-d H:i', $date . ' ' . $time);
    if (!$child_id || !$vaccine_id || !$hospital_id || !preg_match('/\A[1-9][0-9]*\z/', $dose_input) || strlen($dose_input) > 9) {
        $err = 'Select a child, vaccine, valid dose and hospital.';
    } elseif (!$when || $when->format('Y-m-d H:i') !== $date . ' ' . $time || $when->getTimestamp() <= time()) {
        $err = 'Choose a valid future date and time.';
    } else {
        $dose = (int)$dose_input;
        $date_sql = db_escape($date);
        $time_sql = db_escape($time . ':00');
        $now_sql = db_escape(date('Y-m-d H:i:s'));
        $booking_id = '';
        $previous_status = '';
        $hospital_user_id = 0;
        $saved = false;
        try {
            if (!mysqli_begin_transaction($conn)) {
                throw new RuntimeException('transaction');
            }
            $child = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM children WHERE id=$child_id AND parent_id=$parent_id AND status='active' FOR UPDATE"));
            $vaccine = mysqli_fetch_assoc(mysqli_query($conn, "SELECT total_doses FROM vaccines WHERE id=$vaccine_id AND is_available=1 FOR UPDATE"));
            $hospital = mysqli_fetch_assoc(mysqli_query($conn, "SELECT h.id, h.user_id FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.id=$hospital_id AND h.is_approved=1 AND u.status='active' FOR UPDATE"));
            $locked = $reschedule_id ? mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM appointments WHERE id=$reschedule_id AND parent_id=$parent_id FOR UPDATE")) : null;
            $locked_invoice = null;
            if ($locked) {
                $invoice_result = mysqli_query($conn, "SELECT id FROM billing_invoices WHERE appointment_id=$reschedule_id FOR UPDATE");
                if (!$invoice_result) {
                    throw new RuntimeException('billing');
                }
                $locked_invoice = mysqli_fetch_assoc($invoice_result);
            }
            if (!$child || !$vaccine || !$hospital || $dose > (int)($vaccine['total_doses'] ?? 0)) {
                $err = 'The child, vaccine, dose or hospital is no longer available.';
            } elseif (!hospital_accepts_booking($hospital_id, $date, $time . ':00')) {
                $err = 'The selected hospital is not accepting appointments at that day/time (working hours).';
            } elseif ($reschedule_id && (!$locked || !in_array($locked['status'], ['pending', 'approved'], true) || (int)$locked['child_id'] !== $child_id || (int)$locked['vaccine_id'] !== $vaccine_id || (int)$locked['hospital_id'] !== $hospital_id || (int)$locked['dose_number'] !== $dose || strtotime($locked['appointment_date'] . ' ' . $locked['appointment_time']) <= time())) {
                $err = 'This appointment is no longer eligible for rescheduling.';
            } elseif ($locked_invoice) {
                $err = 'An invoiced appointment cannot be rescheduled. Contact the hospital.';
            } else {
                $conflict = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM appointments WHERE child_id=$child_id AND id<>$reschedule_id AND status IN ('pending','approved') AND ((vaccine_id=$vaccine_id AND dose_number=$dose) OR (appointment_date='$date_sql' AND appointment_time='$time_sql')) LIMIT 1"));
                $record = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM vaccination_records WHERE child_id=$child_id AND vaccine_id=$vaccine_id AND dose_number=$dose LIMIT 1"));
                $slot = mysqli_fetch_assoc(mysqli_query($conn, "SELECT max_bookings, is_available FROM appointment_slots WHERE hospital_id=$hospital_id AND slot_date='$date_sql' AND slot_time='$time_sql' FOR UPDATE"));
                $occupied = $slot ? (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM appointments WHERE hospital_id=$hospital_id AND appointment_date='$date_sql' AND appointment_time='$time_sql' AND status IN ('pending','approved') AND id<>$reschedule_id"))['c'] : 0;
                if ($conflict) {
                    $err = 'This child already has an open request for that dose or another appointment at that time.';
                } elseif ($record) {
                    $err = 'A vaccination record already exists for this dose. Contact your healthcare provider if it needs review.';
                } elseif ($slot && (!(int)$slot['is_available'] || $occupied >= (int)$slot['max_bookings'])) {
                    $err = 'The selected hospital slot is unavailable or full.';
                } elseif ($reschedule_id) {
                    $booking_id = $locked['booking_id'];
                    $previous_status = $locked['status'];
                    $hospital_user_id = (int)$hospital['user_id'];
                    $ok = mysqli_query($conn, "UPDATE appointments SET appointment_date='$date_sql', appointment_time='$time_sql', status='pending', admin_notes=NULL, rejection_reason=NULL, assigned_doctor_id=NULL, doctor_assigned_at=NULL, updated_at=NOW() WHERE id=$reschedule_id AND parent_id=$parent_id AND status IN ('pending','approved')");
                    if (!$ok || mysqli_affected_rows($conn) !== 1) $err = 'Unable to reschedule. Please try again.';
                } else {
                    $booking_id = 'VMS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
                    $booking_sql = db_escape($booking_id);
                    $ok = mysqli_query($conn, "INSERT INTO appointments (booking_id,parent_id,child_id,hospital_id,vaccine_id,dose_number,appointment_date,appointment_time,status) VALUES ('$booking_sql',$parent_id,$child_id,$hospital_id,$vaccine_id,$dose,'$date_sql','$time_sql','pending')");
                    if ($ok) $reschedule_id = (int)mysqli_insert_id($conn); else $err = 'Unable to submit the request. Please try again.';
                }
            }
            if ($err) {
                mysqli_rollback($conn);
            } else {
                $saved = mysqli_commit($conn);
                if (!$saved) $err = 'Unable to process the request. Please try again.';
            }
        } catch (Throwable $ex) {
            mysqli_rollback($conn);
            $err = 'Unable to process the request. Please try again.';
        }
        if ($saved) {
            try {
                $admin = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM users WHERE role='admin' AND status='active' LIMIT 1"));
                if ($admin) create_notification($admin['id'], 'Appointment Request', "Booking $booking_id needs review.", 'info', $reschedule_id, 'appointment');
                if ($previous_status === 'approved' && $hospital_user_id) create_notification($hospital_user_id, 'Appointment Reschedule Requested', "Booking $booking_id has returned to pending review.", 'info', $reschedule_id, 'appointment');
            } catch (Throwable $ex) {
                error_log('Unable to send appointment notification.');
            }
            header('Location: appointments.php?' . ($existing ? 'rescheduled=1' : 'requested=1'));
            exit;
        }
    }
}
$children = mysqli_query($conn, "SELECT id, full_name, date_of_birth FROM children WHERE parent_id=$parent_id AND status='active' ORDER BY full_name");
$vaccines = mysqli_query($conn, "SELECT id, name, total_doses FROM vaccines WHERE is_available=1 AND total_doses>0 ORDER BY name");
$hospitals = mysqli_query($conn, "SELECT h.id, h.hospital_name, h.city FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.is_approved=1 AND u.status='active' ORDER BY h.hospital_name");
include __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center"><div class="col-lg-8"><div class="card">
    <div class="card-header"><i class="fas fa-hospital me-2"></i><?php echo e($page_title); ?></div><div class="card-body">
    <?php if ($err): ?><div class="alert alert-danger"><?php echo e($err); ?></div><?php endif; ?>
    <?php if (!$existing && mysqli_num_rows($children) === 0): ?><div class="alert alert-warning">Please <a href="add_child.php">add a child</a> first.</div><?php else: ?>
    <form method="POST">
        <?php if ($existing): ?>
            <p><strong><?php echo e($existing['child_name']); ?></strong> · <?php echo e($existing['vaccine_name']); ?>, dose <?php echo (int)$existing['dose_number']; ?> · <?php echo e($existing['hospital_name']); ?></p>
        <?php else: ?>
            <div class="mb-3"><label class="form-label">Select Child *</label><select name="child_id" class="form-select" required><option value="">Choose child</option><?php while ($c = mysqli_fetch_assoc($children)): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo $child_id === (int)$c['id'] ? 'selected' : ''; ?>><?php echo e($c['full_name']); ?> (<?php echo date('d M Y', strtotime($c['date_of_birth'])); ?>)</option><?php endwhile; ?></select></div>
            <div class="row"><div class="col-md-8 mb-3"><label class="form-label">Vaccine *</label><select name="vaccine_id" class="form-select" required id="vaccineSelect"><option value="">Select vaccine</option><?php while ($v = mysqli_fetch_assoc($vaccines)): ?><option value="<?php echo (int)$v['id']; ?>" data-doses="<?php echo (int)$v['total_doses']; ?>" <?php echo $vaccine_id === (int)$v['id'] ? 'selected' : ''; ?>><?php echo e($v['name']); ?> (<?php echo (int)$v['total_doses']; ?> doses)</option><?php endwhile; ?></select></div><div class="col-md-4 mb-3"><label class="form-label">Dose Number *</label><input name="dose_number" id="doseSelect" type="number" min="1" step="1" class="form-control" required value="<?php echo e($dose_input ?: '1'); ?>"></div></div>
            <div class="mb-3"><label class="form-label">Hospital *</label><select name="hospital_id" class="form-select" required><option value="">Select hospital</option><?php while ($h = mysqli_fetch_assoc($hospitals)): ?><option value="<?php echo (int)$h['id']; ?>" <?php echo $hospital_id === (int)$h['id'] ? 'selected' : ''; ?>><?php echo e($h['hospital_name']); ?> — <?php echo e($h['city']); ?></option><?php endwhile; ?></select></div>
        <?php endif; ?>
        <div class="row"><div class="col-md-6 mb-3"><label class="form-label">Preferred Date *</label><input type="date" name="appointment_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>" value="<?php echo e($date); ?>"></div><div class="col-md-6 mb-3"><label class="form-label">Preferred Time *</label><input type="time" name="appointment_time" class="form-control" required value="<?php echo e($time); ?>"></div></div>
        <div class="alert alert-info small">The administrator must review this request. <?php if ($existing): ?>Rescheduling returns the appointment to pending review.<?php endif; ?></div>
        <button type="submit" class="btn btn-primary">Submit Request</button> <a href="appointments.php" class="btn btn-light">Cancel</a>
    </form>
    <?php endif; ?>
    </div></div></div></div>
<script>
const vaccineSelect = document.getElementById('vaccineSelect');
const doseSelect = document.getElementById('doseSelect');
function updateDoseLimit() {
    if (!vaccineSelect || !doseSelect) return;
    const count = vaccineSelect.selectedOptions[0].dataset.doses;
    if (count) doseSelect.max = count; else doseSelect.removeAttribute('max');
}
if (vaccineSelect) vaccineSelect.addEventListener('change', updateDoseLimit);
updateDoseLimit();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
