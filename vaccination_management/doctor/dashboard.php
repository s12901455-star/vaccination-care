<?php
require_once __DIR__ . '/common.php';
doctor_require_active_user('doctor');
header('Cache-Control: no-store');
$user_id = (int)current_user_id();
$doctor_result = mysqli_query($conn, "SELECT d.id, d.full_name, d.hospital_id, h.hospital_name FROM doctors d
    JOIN hospitals h ON h.id=d.hospital_id AND h.is_approved=1
    JOIN users hu ON hu.id=h.user_id AND hu.role='hospital' AND hu.status='active'
    WHERE d.user_id=$user_id");
$doctor = $doctor_result ? mysqli_fetch_assoc($doctor_result) : null;
if (!$doctor) {
    http_response_code(403);
    exit('An active, approved hospital association is required.');
}
$doctor_id = (int)$doctor['id'];
$hospital_id = (int)$doctor['hospital_id'];
$flash = doctor_take_flash();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appointment_id = doctor_post_id('appointment_id');
    $decision = doctor_post_text('decision');
    $reason = doctor_post_text('reason');
    $notes = doctor_post_text('notes');
    $assignment_version = doctor_post_text('assignment_version');
    if (!$appointment_id || !in_array($decision, ['approved', 'rejected'], true)) {
        $error = 'Select a valid appointment and decision.';
    } elseif (!preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}\z/', $assignment_version)) {
        $error = 'The appointment details may have changed. Reload the page before reviewing.';
    } elseif ($decision === 'rejected' && $reason === '') {
        $error = 'A reason is required when rejecting a review.';
    } elseif (strlen($reason) > 5000 || strlen($notes) > 5000) {
        $error = 'Reason and notes must each be no longer than 5000 bytes.';
    } else {
        try {
            if (!mysqli_begin_transaction($conn)) {
                throw new RuntimeException('Transaction failed');
            }
            $result = mysqli_query($conn, "SELECT child_id FROM appointments WHERE id=$appointment_id AND assigned_doctor_id=$doctor_id AND hospital_id=$hospital_id");
            $candidate = $result ? mysqli_fetch_assoc($result) : null;
            if (!$candidate) {
                throw new DomainException('The appointment is no longer assigned to you.');
            }
            $child_id = (int)$candidate['child_id'];
            $result = mysqli_query($conn, "SELECT id FROM children WHERE id=$child_id FOR UPDATE");
            if (!$result || !mysqli_fetch_assoc($result)) {
                throw new DomainException('The appointment is no longer available.');
            }
            $result = mysqli_query($conn, "SELECT a.id, a.booking_id, a.status, a.doctor_assigned_at, d.full_name, h.hospital_name, h.user_id AS hospital_user_id, p.user_id AS parent_user_id
                FROM appointments a JOIN doctors d ON d.id=a.assigned_doctor_id AND d.hospital_id=a.hospital_id
                JOIN users du ON du.id=d.user_id AND du.role='doctor' AND du.status='active'
                JOIN hospitals h ON h.id=a.hospital_id AND h.is_approved=1
                JOIN users hu ON hu.id=h.user_id AND hu.role='hospital' AND hu.status='active'
                JOIN parents p ON p.id=a.parent_id
                WHERE a.id=$appointment_id AND a.child_id=$child_id AND d.id=$doctor_id AND d.user_id=$user_id AND a.hospital_id=$hospital_id
                AND a.doctor_assigned_at IS NOT NULL AND a.status IN ('pending','approved') FOR UPDATE");
            $appointment = $result ? mysqli_fetch_assoc($result) : null;
            if (!$appointment) {
                throw new DomainException('The appointment or your authorization has changed.');
            }
            if ($assignment_version !== $appointment['doctor_assigned_at']) {
                throw new DomainException('The appointment or child details changed. Reload the page and review the current details.');
            }
            $booking_sql = db_escape($appointment['booking_id']);
            $hospital_sql = db_escape($appointment['hospital_name']);
            $doctor_sql = db_escape($appointment['full_name']);
            $status_sql = db_escape($appointment['status']);
            $decision_sql = db_escape($decision);
            $reason_sql = db_escape($reason);
            $notes_sql = db_escape($notes);
            $assigned_sql = db_escape($appointment['doctor_assigned_at']);
            if (!mysqli_query($conn, "INSERT INTO doctor_decisions (appointment_id, hospital_id, doctor_id, booking_id, hospital_name, doctor_name, appointment_status, decision, reason, notes, created_at)
                VALUES ($appointment_id, $hospital_id, $doctor_id, '$booking_sql', '$hospital_sql', '$doctor_sql', '$status_sql', '$decision_sql', '$reason_sql', '$notes_sql', GREATEST(CURRENT_TIMESTAMP(6), DATE_ADD('$assigned_sql', INTERVAL 1 MICROSECOND)))")) {
                throw new RuntimeException('Decision recording failed');
            }
            $message = "A doctor review was recorded for booking {$appointment['booking_id']}. Check the appointment for its current status.";
            if (!create_notification($appointment['parent_user_id'], 'Doctor Review Updated', $message, 'info', $appointment_id, 'appointment')
                || !create_notification($appointment['hospital_user_id'], 'Doctor Review Updated', $message, 'info', $appointment_id, 'appointment')) {
                throw new RuntimeException('Notification failed');
            }
            if (!mysqli_commit($conn)) {
                throw new RuntimeException('Commit failed');
            }
            doctor_flash('success', 'Review recorded. The appointment status has not changed.', 'dashboard.php');
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            $error = $exception instanceof DomainException ? $exception->getMessage() : 'Could not record the review. The appointment or your authorization may have changed.';
        }
    }
}

$appointments = mysqli_query($conn, "SELECT a.id, a.booking_id, a.appointment_date, a.appointment_time, a.status, a.dose_number, a.doctor_assigned_at,
    (SELECT dd.decision FROM doctor_decisions dd WHERE dd.appointment_id=a.id AND dd.hospital_id=a.hospital_id AND dd.doctor_id=a.assigned_doctor_id AND dd.created_at>a.doctor_assigned_at ORDER BY dd.id DESC LIMIT 1) AS current_review,
    c.full_name AS child_name, c.date_of_birth, c.gender, c.blood_group, c.birth_weight, c.medical_notes, p.full_name AS parent_name, p.phone AS parent_phone, v.name AS vaccine_name
    FROM appointments a JOIN doctors d ON d.id=a.assigned_doctor_id AND d.hospital_id=a.hospital_id
    JOIN users du ON du.id=d.user_id AND du.role='doctor' AND du.status='active'
    JOIN hospitals h ON h.id=a.hospital_id AND h.is_approved=1
    JOIN users hu ON hu.id=h.user_id AND hu.role='hospital' AND hu.status='active'
    JOIN children c ON c.id=a.child_id JOIN parents p ON p.id=a.parent_id JOIN vaccines v ON v.id=a.vaccine_id
    WHERE d.id=$doctor_id AND d.user_id=$user_id AND a.hospital_id=$hospital_id ORDER BY a.appointment_date, a.appointment_time, a.id");
$history_result = mysqli_query($conn, "SELECT dd.* FROM doctor_decisions dd
    JOIN appointments a ON a.id=dd.appointment_id AND a.hospital_id=dd.hospital_id
    JOIN doctors d ON d.id=a.assigned_doctor_id AND d.hospital_id=a.hospital_id
    JOIN users du ON du.id=d.user_id AND du.role='doctor' AND du.status='active'
    JOIN hospitals h ON h.id=a.hospital_id AND h.is_approved=1
    JOIN users hu ON hu.id=h.user_id AND hu.role='hospital' AND hu.status='active'
    WHERE d.id=$doctor_id AND d.user_id=$user_id AND a.hospital_id=$hospital_id ORDER BY dd.id DESC");
$alerts = mysqli_query($conn, "SELECT title, message, created_at FROM notifications WHERE user_id=$user_id AND title='Doctor Review Needed' ORDER BY id DESC LIMIT 10");
$history = [];
if ($history_result) {
    while ($entry = mysqli_fetch_assoc($history_result)) {
        $history[(int)$entry['appointment_id']][] = $entry;
    }
}
?>

// Dashboard counters (authorized appointments only)
$today = date('Y-m-d');
$cnt_total = 0; $cnt_today = 0; $cnt_pending_review = 0; $cnt_approved = 0; $cnt_rejected = 0;
$appt_rows = [];
if ($appointments) {
    mysqli_data_seek($appointments, 0);
    while ($row = mysqli_fetch_assoc($appointments)) {
        $appt_rows[] = $row;
        $cnt_total++;
        if ($row['appointment_date'] === $today) $cnt_today++;
        $rev = $row['current_review'] ?? null;
        if ($rev === null && in_array($row['status'], ['pending', 'approved'], true) && $row['doctor_assigned_at'] !== null) {
            $cnt_pending_review++;
        }
        if ($rev === 'approved') $cnt_approved++;
        if ($rev === 'rejected') $cnt_rejected++;
    }
}
$page_title = 'Doctor Dashboard';
include __DIR__ . '/../includes/header.php';
?>

<div class="welcome-banner mb-4">
    <div class="position-relative" style="z-index:1">
        <h2 class="mb-1">Dr. <?php echo e($doctor['full_name']); ?></h2>
        <p class="mb-0"><?php echo e($doctor['hospital_name']); ?> — clinical appointment reviews</p>
        <p class="small mt-2 mb-0 opacity-75"><?php echo date('l, d F Y'); ?></p>
    </div>
</div>

<?php if ($flash): ?>
<div class="alert alert-<?php echo e($flash['type'] === 'success' ? 'success' : 'warning'); ?> alert-dismissible fade show">
    <?php echo e($flash['message']); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger"><?php echo e($error); ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-md">
        <div class="stat-card featured">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Assigned</div>
                    <div class="stat-value"><?php echo $cnt_total; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-clipboard-list"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Today</div>
                    <div class="stat-value"><?php echo $cnt_today; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-calendar-day"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Pending review</div>
                    <div class="stat-value text-warning"><?php echo $cnt_pending_review; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Approved</div>
                    <div class="stat-value text-success"><?php echo $cnt_approved; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="stat-top">
                <div>
                    <div class="stat-label">Rejected</div>
                    <div class="stat-value text-danger"><?php echo $cnt_rejected; ?></div>
                </div>
                <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="card-title-text"><i class="fas fa-stethoscope me-2 text-primary"></i>Assigned appointments</span>
            </div>
            <div class="card-body">
<?php if (!$appt_rows): ?>
                <div class="empty-state py-4"><p class="mb-0">No appointments assigned to you.</p></div>
<?php else: ?>
<?php foreach ($appt_rows as $appointment):
    $id = (int)$appointment['id'];
    $status = $appointment['status'];
    $rev = $appointment['current_review'] ?? null;
?>
                <section class="border rounded-3 p-3 mb-3">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                        <div>
                            <div class="fw-semibold"><?php echo e($appointment['child_name']); ?> · <?php echo e($appointment['vaccine_name']); ?> D<?php echo (int)$appointment['dose_number']; ?></div>
                            <small class="text-muted"><?php echo e($appointment['booking_id']); ?> · <?php echo e($appointment['appointment_date']); ?> <?php echo e(substr((string)$appointment['appointment_time'], 0, 5)); ?></small>
                        </div>
                        <div class="d-flex gap-2 align-items-start">
                            <span class="status-badge status-<?php echo e($status); ?>"><?php echo e(ucfirst($status)); ?></span>
                            <?php if ($rev): ?><span class="status-badge status-<?php echo e($rev); ?>">Review: <?php echo e(ucfirst($rev)); ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="row g-2 small mb-2">
                        <div class="col-md-4"><strong>Child:</strong> <?php echo e($appointment['gender']); ?> · DOB <?php echo e($appointment['date_of_birth']); ?><br>Blood: <?php echo e($appointment['blood_group'] ?? 'Unknown'); ?> · Weight: <?php echo e($appointment['birth_weight'] !== null ? $appointment['birth_weight'] . ' kg' : 'Unknown'); ?></div>
                        <div class="col-md-4"><strong>Parent:</strong> <?php echo e($appointment['parent_name']); ?> · <?php echo e($appointment['parent_phone']); ?></div>
                        <div class="col-md-4"><strong>Hospital:</strong> <?php echo e($doctor['hospital_name']); ?></div>
                    </div>
<?php if (!empty($appointment['medical_notes'])): ?>
                    <div class="alert alert-warning small py-2"><?php echo nl2br(e($appointment['medical_notes'])); ?></div>
<?php endif; ?>
<?php if ($appointment['doctor_assigned_at'] !== null && in_array($appointment['status'], ['pending', 'approved'], true)): ?>
                    <form method="post" class="row g-3">
                        <input type="hidden" name="appointment_id" value="<?php echo $id; ?>">
                        <input type="hidden" name="assignment_version" value="<?php echo e($appointment['doctor_assigned_at']); ?>">
                        <div class="col-md-3">
                            <label class="form-label" for="decision-<?php echo $id; ?>">Review decision</label>
                            <select class="form-select" id="decision-<?php echo $id; ?>" name="decision" required>
                                <option value="">Select</option>
                                <option value="approved">Approve</option>
                                <option value="rejected">Reject</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="reason-<?php echo $id; ?>">Reason (required for rejection)</label>
                            <textarea class="form-control" id="reason-<?php echo $id; ?>" name="reason" maxlength="5000" rows="2"></textarea>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="notes-<?php echo $id; ?>">Notes</label>
                            <textarea class="form-control" id="notes-<?php echo $id; ?>" name="notes" maxlength="5000" rows="2"></textarea>
                        </div>
                        <div class="col-12"><button type="submit" class="btn btn-primary btn-sm">Record review</button></div>
                    </form>
<?php endif; ?>
                    <details class="mt-2">
                        <summary class="small text-muted">Review history (<?php echo count($history[$id] ?? []); ?>)</summary>
<?php foreach ($history[$id] ?? [] as $entry): ?>
                        <div class="border-top pt-2 mt-2 small">
                            <strong><?php echo e(ucfirst($entry['decision'])); ?></strong>
                            · <?php echo e($entry['created_at']); ?>
                            · Appointment was <?php echo e($entry['appointment_status']); ?>
                            <?php if ($entry['reason'] !== ''): ?><div>Reason: <?php echo nl2br(e($entry['reason'])); ?></div><?php endif; ?>
                            <?php if ($entry['notes'] !== ''): ?><div>Notes: <?php echo nl2br(e($entry['notes'])); ?></div><?php endif; ?>
                        </div>
<?php endforeach; ?>
                    </details>
                </section>
<?php endforeach; ?>
<?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header"><span class="card-title-text"><i class="fas fa-bell me-2 text-primary"></i>Review alerts</span></div>
            <div class="card-body p-0">
<?php
$alert_count = 0;
if ($alerts) {
    while ($a = mysqli_fetch_assoc($alerts)) {
        $alert_count++;
        echo '<div class="p-3 border-bottom small"><div class="fw-semibold">'.e($a['title']).'</div><div class="text-muted">'.e($a['message']).'</div><div class="text-muted mt-1">'.e($a['created_at']).'</div></div>';
    }
}
if ($alert_count === 0) {
    echo '<div class="empty-state py-4"><p class="mb-0">No review alerts</p></div>';
}
?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
