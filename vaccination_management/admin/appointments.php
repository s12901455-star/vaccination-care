<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');
$page_title = 'Appointment Requests';

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'approve' && $id > 0) {
        $date = $_POST['appointment_date'] ?? '';
        $time = $_POST['appointment_time'] ?? '';
        $hospital_id = filter_var($_POST['hospital_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        $notes_input = $_POST['admin_notes'] ?? '';
        $valid_date = is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            && (int)$parts[1] >= 1000 && checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]);
        $valid_time = is_string($time) && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $time);

        if (!$valid_date || !$valid_time || $hospital_id === false || !is_string($notes_input) || strlen($notes_input) > 65535
            || ($date . ' ' . (strlen($time) === 5 ? $time . ':00' : $time)) <= date('Y-m-d H:i:s')) {
            $err = 'Provide a valid future date and time, hospital and notes.';
        } else {
            $date = db_escape($date);
            $time = db_escape(strlen($time) === 5 ? $time . ':00' : $time);
            $notes = db_escape($notes_input);
            $started = false;
            try {
                if (!mysqli_begin_transaction($conn)) {
                    throw new RuntimeException('transaction');
                }
                $started = true;
                $query = function ($sql) use ($conn) {
                    $result = mysqli_query($conn, $sql);
                    if ($result === false) {
                        throw new RuntimeException('query');
                    }
                    return $result;
                };
                $candidate = mysqli_fetch_assoc($query("SELECT child_id FROM appointments WHERE id=$id AND status='pending'"));
                if (!$candidate) {
                    throw new DomainException('Appointment is no longer pending.');
                }
                $child_id = (int)$candidate['child_id'];
                $child = mysqli_fetch_assoc($query("SELECT id, full_name FROM children WHERE id=$child_id FOR UPDATE"));
                if (!$child) {
                    throw new DomainException('Appointment is no longer pending.');
                }
                $hospital = mysqli_fetch_assoc($query("SELECT h.user_id FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.id=$hospital_id AND h.is_approved=1 AND u.role='hospital' AND u.status='active' FOR UPDATE"));
                if (!$hospital) {
                    throw new DomainException('Select an active, approved hospital.');
                }
                $appt = mysqli_fetch_assoc($query("SELECT a.*, p.user_id AS parent_user_id FROM appointments a JOIN parents p ON p.id=a.parent_id WHERE a.id=$id AND a.child_id=$child_id AND a.status='pending' FOR UPDATE"));
                if (!$appt) {
                    throw new DomainException('Appointment is no longer pending.');
                }
                $invoice = mysqli_fetch_assoc($query("SELECT id FROM billing_invoices WHERE appointment_id=$id FOR UPDATE"));
                if ($invoice && ((int)$appt['hospital_id'] !== (int)$hospital_id || $appt['appointment_date'] !== $date || $appt['appointment_time'] !== $time)) {
                    throw new DomainException('An invoiced appointment cannot be moved to another hospital, date or time.');
                }
                $vaccine_id = (int)$appt['vaccine_id'];
                $dose = (int)$appt['dose_number'];
                $collision = $query("SELECT id FROM appointments WHERE id<>$id AND child_id=$child_id AND status='approved' AND ((vaccine_id=$vaccine_id AND dose_number=$dose) OR (appointment_date='$date' AND appointment_time='$time')) LIMIT 1 FOR UPDATE");
                $record = $query("SELECT id FROM vaccination_records WHERE child_id=$child_id AND vaccine_id=$vaccine_id AND dose_number=$dose LIMIT 1 FOR UPDATE");
                if (mysqli_fetch_assoc($collision) || mysqli_fetch_assoc($record)) {
                    throw new DomainException('The child already has an approved appointment at this time or an approved or recorded dose.');
                }
                $slot = mysqli_fetch_assoc($query("SELECT max_bookings, is_available FROM appointment_slots WHERE hospital_id=$hospital_id AND slot_date='$date' AND slot_time='$time' FOR UPDATE"));
                if ($slot) {
                    $booked = $query("SELECT id FROM appointments WHERE id<>$id AND hospital_id=$hospital_id AND appointment_date='$date' AND appointment_time='$time' AND status IN ('pending','approved') FOR UPDATE");
                    if (!$slot['is_available'] || mysqli_num_rows($booked) >= (int)$slot['max_bookings']) {
                        throw new DomainException('The selected hospital slot is unavailable or full.');
                    }
                }
                $assignment_update = '';
                if ((int)$appt['hospital_id'] !== (int)$hospital_id) {
                    $assignment_update = ', assigned_doctor_id=NULL, doctor_assigned_at=NULL';
                } elseif ($appt['assigned_doctor_id'] !== null && ($appt['appointment_date'] !== $date || $appt['appointment_time'] !== $time)) {
                    $last_review = mysqli_fetch_assoc($query("SELECT created_at FROM doctor_decisions WHERE appointment_id=$id ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE"));
                    $last_time = $last_review ? "DATE_ADD('" . db_escape($last_review['created_at']) . "', INTERVAL 1 MICROSECOND)" : 'CURRENT_TIMESTAMP(6)';
                    $previous_time = $appt['doctor_assigned_at'] !== null ? "DATE_ADD('" . db_escape($appt['doctor_assigned_at']) . "', INTERVAL 1 MICROSECOND)" : 'CURRENT_TIMESTAMP(6)';
                    $assignment_update = ", doctor_assigned_at=GREATEST(CURRENT_TIMESTAMP(6), $last_time, $previous_time)";
                }
                $query("UPDATE appointments SET status='approved', appointment_date='$date', appointment_time='$time', hospital_id=$hospital_id, admin_notes='$notes', updated_at=NOW() $assignment_update WHERE id=$id AND status='pending'");
                if (mysqli_affected_rows($conn) !== 1) {
                    throw new DomainException('Appointment is no longer pending.');
                }
                if (!mysqli_commit($conn)) {
                    throw new RuntimeException('commit');
                }
                $started = false;
                $msg = 'Appointment approved successfully.';
            } catch (Throwable $ex) {
                if ($started) {
                    mysqli_rollback($conn);
                }
                $err = $ex instanceof DomainException ? $ex->getMessage() : 'Could not approve appointment.';
            }
            if ($msg) {
                try {
                    $parent_sent = create_notification($appt['parent_user_id'], 'Appointment Approved', "Your appointment ({$appt['booking_id']}) for {$child['full_name']} has been approved.", 'success', $id, 'appointment');
                    $hospital_sent = create_notification($hospital['user_id'], 'New Appointment Assigned', 'A new vaccination appointment has been assigned to your hospital.', 'info', $id, 'appointment');
                    if (!$parent_sent || !$hospital_sent) {
                        $err = 'Approval was saved, but one or more notifications could not be sent.';
                    }
                } catch (Throwable $ex) {
                    $err = 'Approval was saved, but one or more notifications could not be sent.';
                }
            }
        }
    } elseif ($action === 'reject' && $id > 0) {
        $reason_input = $_POST['rejection_reason'] ?? 'Not specified';
        if (!is_string($reason_input) || trim($reason_input) === '' || strlen($reason_input) > 65535) {
            $err = 'Provide a rejection reason.';
        } else {
            $reason = db_escape($reason_input);
            try {
                $sql = "UPDATE appointments SET status='rejected', rejection_reason='$reason', updated_at=NOW() WHERE id=$id AND status='pending'";
                if (!mysqli_query($conn, $sql) || mysqli_affected_rows($conn) !== 1) {
                    throw new RuntimeException('update');
                }
                $msg = 'Appointment rejected.';
                $info = mysqli_query($conn, "SELECT p.user_id, a.booking_id FROM appointments a JOIN parents p ON a.parent_id=p.id WHERE a.id=$id");
                $row = $info ? mysqli_fetch_assoc($info) : null;
                if (!$row || !create_notification($row['user_id'], 'Appointment Rejected', "Your appointment ({$row['booking_id']}) was rejected. Reason: " . trim($reason_input), 'danger', $id, 'appointment')) {
                    $err = 'Rejection was saved, but the parent notification could not be sent.';
                }
            } catch (Throwable $ex) {
                $err = $msg ? 'Rejection was saved, but the parent notification could not be sent.' : 'Could not reject appointment.';
            }
        }
    } else {
        $err = 'Invalid appointment action.';
    }
}

$status_filter = $_GET['status'] ?? 'all';
$where = "1=1";
if (in_array($status_filter, ['pending','approved','rejected','completed','missed','cancelled'])) {
    $where = "a.status = '" . db_escape($status_filter) . "'";
}

$appts = mysqli_query($conn, "
    SELECT a.*, c.full_name AS child_name, c.date_of_birth, v.name AS vaccine_name,
           p.full_name AS parent_name, p.phone AS parent_phone, h.hospital_name
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN parents p ON a.parent_id = p.id
    LEFT JOIN hospitals h ON a.hospital_id = h.id
    WHERE $where
    ORDER BY FIELD(a.status,'pending','approved','completed','rejected','missed','cancelled'), a.appointment_date DESC, a.created_at DESC
");

$hospitals = mysqli_query($conn, "SELECT h.id, h.hospital_name, h.city FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.is_approved=1 AND u.role='hospital' AND u.status='active' ORDER BY h.hospital_name");

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="page-title">Appointment Requests</h4>
        <p class="text-muted small mb-0">Review, approve or reject parent booking requests</p>
    </div>
    <div class="btn-group">
        <a href="?status=all" class="btn btn-sm <?php echo $status_filter==='all'?'btn-primary':'btn-outline-primary'; ?>">All</a>
        <a href="?status=pending" class="btn btn-sm <?php echo $status_filter==='pending'?'btn-warning':'btn-outline-warning'; ?>">Pending</a>
        <a href="?status=approved" class="btn btn-sm <?php echo $status_filter==='approved'?'btn-success':'btn-outline-success'; ?>">Approved</a>
        <a href="?status=completed" class="btn btn-sm <?php echo $status_filter==='completed'?'btn-info':'btn-outline-info'; ?>">Completed</a>
        <a href="?status=rejected" class="btn btn-sm <?php echo $status_filter==='rejected'?'btn-danger':'btn-outline-danger'; ?>">Rejected</a>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo e($err); ?></div><?php endif; ?>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Child / Parent</th>
                        <th>Vaccine</th>
                        <th>Requested Date</th>
                        <th>Hospital</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($appts) === 0): ?>
                        <tr><td colspan="7" class="text-center text-muted py-5">No appointments found</td></tr>
                    <?php else:
                        while ($a = mysqli_fetch_assoc($appts)):
                    ?>
                    <tr>
                        <td><code class="small"><?php echo e($a['booking_id']); ?></code></td>
                        <td>
                            <div class="fw-semibold"><?php echo e($a['child_name']); ?></div>
                            <small class="text-muted"><?php echo e($a['parent_name']); ?> · <?php echo e($a['parent_phone']); ?></small>
                        </td>
                        <td>
                            <?php echo e($a['vaccine_name']); ?>
                            <span class="badge bg-light text-dark">Dose <?php echo $a['dose_number']; ?></span>
                        </td>
                        <td>
                            <?php echo date('d M Y', strtotime($a['appointment_date'])); ?><br>
                            <small><?php echo date('h:i A', strtotime($a['appointment_time'])); ?></small>
                        </td>
                        <td><?php echo e($a['hospital_name'] ?? '—'); ?></td>
                        <td><span class="status-badge status-<?php echo $a['status']; ?>"><?php echo ucfirst($a['status']); ?></span></td>
                        <td>
                            <?php if ($a['status'] === 'pending'): ?>
                                <button class="btn btn-sm btn-success me-1" data-bs-toggle="modal" data-bs-target="#approveModal<?php echo $a['id']; ?>">
                                    <i class="fas fa-check"></i>
                                </button>
                                <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#rejectModal<?php echo $a['id']; ?>">
                                    <i class="fas fa-times"></i>
                                </button>

                                <!-- Approve Modal -->
                                <div class="modal fade" id="approveModal<?php echo $a['id']; ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <form method="POST" class="modal-content">
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="id" value="<?php echo $a['id']; ?>">
                                            <div class="modal-header"><h5 class="modal-title">Approve Appointment</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                            <div class="modal-body">
                                                <p class="small text-muted">Booking: <strong><?php echo e($a['booking_id']); ?></strong> · Child: <strong><?php echo e($a['child_name']); ?></strong></p>
                                                <p class="small text-muted">Invoiced appointments cannot be moved to another hospital, date or time.</p>
                                                <div class="mb-3">
                                                    <label class="form-label">Assign Hospital *</label>
                                                    <select name="hospital_id" class="form-select" required>
                                                        <option value="">Select hospital</option>
                                                        <?php
                                                        mysqli_data_seek($hospitals, 0);
                                                        while ($h = mysqli_fetch_assoc($hospitals)):
                                                        ?>
                                                        <option value="<?php echo $h['id']; ?>" <?php echo ($a['hospital_id']==$h['id'])?'selected':''; ?>>
                                                            <?php echo e($h['hospital_name']); ?> (<?php echo e($h['city']); ?>)
                                                        </option>
                                                        <?php endwhile; ?>
                                                    </select>
                                                </div>
                                                <div class="row">
                                                    <div class="col-6 mb-3">
                                                        <label class="form-label">Date *</label>
                                                        <input type="date" name="appointment_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>" value="<?php echo e($a['appointment_date']); ?>">
                                                    </div>
                                                    <div class="col-6 mb-3">
                                                        <label class="form-label">Time *</label>
                                                        <input type="time" name="appointment_time" class="form-control" required value="<?php echo e(substr($a['appointment_time'],0,5)); ?>">
                                                    </div>
                                                </div>
                                                <div class="mb-0">
                                                    <label class="form-label">Admin Notes</label>
                                                    <textarea name="admin_notes" class="form-control" rows="2"></textarea>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-success">Approve</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>

                                <!-- Reject Modal -->
                                <div class="modal fade" id="rejectModal<?php echo $a['id']; ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <form method="POST" class="modal-content">
                                            <input type="hidden" name="action" value="reject">
                                            <input type="hidden" name="id" value="<?php echo $a['id']; ?>">
                                            <div class="modal-header"><h5 class="modal-title">Reject Appointment</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                            <div class="modal-body">
                                                <div class="mb-0">
                                                    <label class="form-label">Rejection Reason *</label>
                                                    <textarea name="rejection_reason" class="form-control" rows="3" required placeholder="Reason for rejection..."></textarea>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-danger">Reject</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            <?php else: ?>
                                <span class="text-muted small">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>