<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
$page_title = 'Manage Appointments';

$user_id = (int)current_user_id();
$hospital = mysqli_fetch_assoc(mysqli_query($conn, "SELECT h.id FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.user_id=$user_id AND h.is_approved=1 AND u.role='hospital' AND u.status='active'"));
if (!$hospital) {
    http_response_code(403);
    exit('Hospital account is not active and approved.');
}
$hospital_id = (int)$hospital['id'];

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $batch_input = $_POST['batch_number'] ?? '';
    $admin_input = $_POST['administered_by'] ?? '';
    $notes_input = $_POST['hospital_notes'] ?? '';

    if (!in_array($action, ['complete', 'missed', 'cancel'], true) || $id <= 0) {
        $err = 'Invalid appointment action.';
    } elseif ($action === 'complete' && (
        (!is_string($admin_input) || preg_match_all('/./us', $admin_input) === false || preg_match_all('/./us', $admin_input) > 120)
        || (!is_string($notes_input) || strlen($notes_input) > 65535)
        || (int_id($_POST['batch_id'] ?? 0) < 1 && (!is_string($batch_input) || trim($batch_input) === ''))
    )) {
        $err = 'Select a valid batch and check staff name / notes.';
    } else {
        $started = false;
        $appt = null;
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
            $candidate = mysqli_fetch_assoc($query("SELECT child_id FROM appointments WHERE id=$id AND hospital_id=$hospital_id AND status='approved'"));
            if (!$candidate) {
                throw new DomainException('Invalid appointment or already processed.');
            }
            $child_id = (int)$candidate['child_id'];
            if (!mysqli_fetch_assoc($query("SELECT id FROM children WHERE id=$child_id FOR UPDATE"))) {
                throw new DomainException('Invalid appointment or already processed.');
            }
            $active_hospital = $query("SELECT h.id FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.id=$hospital_id AND h.user_id=$user_id AND h.is_approved=1 AND u.role='hospital' AND u.status='active' FOR UPDATE");
            if (!mysqli_fetch_assoc($active_hospital)) {
                throw new DomainException('Hospital account is not active and approved.');
            }
            $appt = mysqli_fetch_assoc($query("SELECT a.*, p.user_id AS parent_user_id, c.date_of_birth AS child_dob FROM appointments a JOIN parents p ON p.id=a.parent_id JOIN children c ON c.id=a.child_id WHERE a.id=$id AND a.hospital_id=$hospital_id AND a.status='approved' AND a.child_id=$child_id FOR UPDATE"));
            if (!$appt) {
                throw new DomainException('Invalid appointment or already processed.');
            }
            // Future appointments cannot be completed or marked missed
            if (in_array($action, ['complete', 'missed'], true)
                && !appointment_can_complete_or_miss($appt['appointment_date'], $appt['appointment_time'])) {
                throw new DomainException('This appointment is still in the future. You cannot mark it completed or missed yet.');
            }

            if ($action === 'complete') {
                if ($appt['assigned_doctor_id'] !== null || $appt['doctor_assigned_at'] !== null) {
                    if ($appt['assigned_doctor_id'] === null || $appt['doctor_assigned_at'] === null) {
                        throw new DomainException('Doctor assignment needs confirmation before completion.');
                    }
                    $doctor_id = (int)$appt['assigned_doctor_id'];
                    $assigned_at = db_escape($appt['doctor_assigned_at']);
                    $review = mysqli_fetch_assoc($query("SELECT dd.decision FROM doctor_decisions dd JOIN doctors d ON d.id=dd.doctor_id AND d.hospital_id=$hospital_id
                        WHERE dd.appointment_id=$id AND dd.hospital_id=$hospital_id AND dd.doctor_id=$doctor_id AND dd.created_at>'$assigned_at'
                        ORDER BY dd.id DESC LIMIT 1 FOR UPDATE"));
                    if (!$review || $review['decision'] !== 'approved') {
                        throw new DomainException($review && $review['decision'] === 'rejected'
                            ? 'The assigned doctor rejected this review. A new approval is required before completion.'
                            : 'The assigned doctor must approve this appointment before completion.');
                    }
                }
                $vaccine_id = (int)$appt['vaccine_id'];
                $dose = (int)$appt['dose_number'];
                $duplicate = $query("SELECT id FROM vaccination_records WHERE appointment_id=$id OR (child_id=$child_id AND vaccine_id=$vaccine_id AND dose_number=$dose) LIMIT 1 FOR UPDATE");
                if (mysqli_fetch_assoc($duplicate)) {
                    throw new DomainException('A vaccination record already exists for this appointment or dose.');
                }

                // Batch selection: prefer batch_id from form; fall back to batch_number lookup
                $batch_id = int_id($_POST['batch_id'] ?? 0);
                $today = date('Y-m-d');
                $batch_row = null;
                if ($batch_id > 0) {
                    $batch_row = mysqli_fetch_assoc($query(
                        "SELECT id, batch_number, quantity, expiry_date FROM vaccine_batches
                         WHERE id=$batch_id AND hospital_id=$hospital_id AND vaccine_id=$vaccine_id FOR UPDATE"));
                } elseif (is_string($batch_input) && trim($batch_input) !== '') {
                    $bn = db_escape(trim($batch_input));
                    $batch_row = mysqli_fetch_assoc($query(
                        "SELECT id, batch_number, quantity, expiry_date FROM vaccine_batches
                         WHERE hospital_id=$hospital_id AND vaccine_id=$vaccine_id AND batch_number='$bn' FOR UPDATE"));
                }
                if (!$batch_row) {
                    throw new DomainException('Select a valid vaccine batch that belongs to this hospital and vaccine.');
                }
                if ($batch_row['expiry_date'] < $today) {
                    throw new DomainException('This batch has expired and cannot be used.');
                }
                if ((int)$batch_row['quantity'] < 1) {
                    throw new DomainException('This batch has no remaining stock.');
                }

                $notes = db_escape($notes_input);
                $batch_num = db_escape($batch_row['batch_number']);
                $admin_by = db_escape($admin_input);
                $vaccination_date = date('Y-m-d');
                $bid = (int)$batch_row['id'];
                $next_due = calculate_next_due_date($vaccine_id, $dose, $vaccination_date, $appt['child_dob'] ?? null);
                $next_sql = $next_due ? "'" . db_escape($next_due) . "'" : 'NULL';

                $query("UPDATE appointments SET status='completed', hospital_notes='$notes', updated_at=NOW() WHERE id=$id AND hospital_id=$hospital_id AND status='approved'");
                if (mysqli_affected_rows($conn) !== 1) {
                    throw new DomainException('Invalid appointment or already processed.');
                }

                // Atomic stock deduction — prevent negative
                $query("UPDATE vaccine_batches SET quantity = quantity - 1 WHERE id=$bid AND hospital_id=$hospital_id AND quantity >= 1");
                if (mysqli_affected_rows($conn) !== 1) {
                    throw new DomainException('Could not deduct stock (concurrent use or insufficient quantity).');
                }
                refresh_batch_status($bid);

                $query("INSERT INTO vaccination_records (child_id, vaccine_id, hospital_id, batch_id, appointment_id, dose_number, vaccination_date, batch_number, administered_by, notes, next_due_date)
                    VALUES ($child_id, $vaccine_id, $hospital_id, $bid, $id, $dose, '$vaccination_date', '$batch_num', '$admin_by', '$notes', $next_sql)");

                sync_inventory_from_batches($hospital_id, $vaccine_id);
                audit_log('VACCINATION_RECORDED', 'appointment', $id, null, ['batch_id' => $bid, 'vaccine_id' => $vaccine_id, 'dose' => $dose]);
                audit_log('STOCK_DEDUCTED', 'vaccine_batch', $bid, ['qty_before' => (int)$batch_row['quantity']], ['qty_after' => (int)$batch_row['quantity'] - 1]);

                $msg = 'Vaccination marked as completed, stock deducted, and record created.';
            } else {
                $status = $action === 'missed' ? 'missed' : 'cancelled';
                $query("UPDATE appointments SET status='$status', updated_at=NOW() WHERE id=$id AND hospital_id=$hospital_id AND status='approved'");
                if (mysqli_affected_rows($conn) !== 1) {
                    throw new DomainException('Invalid appointment or already processed.');
                }
                audit_log($action === 'missed' ? 'APPOINTMENT_MISSED' : 'APPOINTMENT_CANCELLED', 'appointment', $id);
                $msg = $action === 'missed' ? 'Appointment marked as missed.' : 'Appointment cancelled.';
            }
            if (!mysqli_commit($conn)) {
                throw new RuntimeException('commit');
            }
            $started = false;
        } catch (Throwable $ex) {
            if ($started) {
                mysqli_rollback($conn);
            }
            $msg = '';
            $err = $ex instanceof DomainException ? $ex->getMessage() : 'Could not confirm the update. Check the appointment before retrying.';
        }
        if ($msg && $action !== 'cancel') {
            try {
                $sent = $action === 'complete'
                    ? create_notification($appt['parent_user_id'], 'Vaccination Completed', "Vaccination for booking {$appt['booking_id']} has been completed successfully.", 'success', $id, 'appointment')
                    : create_notification($appt['parent_user_id'], 'Appointment Missed', "Appointment {$appt['booking_id']} was marked as missed.", 'warning', $id, 'appointment');
                if (!$sent) {
                    $err = 'The update was saved, but the parent notification could not be sent.';
                }
            } catch (Throwable $ex) {
                $err = 'The update was saved, but the parent notification could not be sent.';
            }
        }
    }
}

$filter = $_GET['filter'] ?? 'upcoming';
$today = date('Y-m-d');
$where = "a.hospital_id = $hospital_id";
if ($filter === 'today') {
    $where .= " AND a.appointment_date = '$today' AND a.status='approved'";
} elseif ($filter === 'upcoming') {
    $where .= " AND a.status='approved' AND a.appointment_date >= '$today'";
} elseif ($filter === 'completed') {
    $where .= " AND a.status='completed'";
} elseif ($filter === 'missed') {
    $where .= " AND a.status='missed'";
}

$appts = mysqli_query($conn, "
    SELECT a.*, c.full_name AS child_name, c.date_of_birth, v.name AS vaccine_name,
           p.full_name AS parent_name, p.phone AS parent_phone,
           (SELECT dd.decision FROM doctor_decisions dd JOIN doctors d ON d.id=dd.doctor_id AND d.hospital_id=a.hospital_id
            WHERE dd.appointment_id=a.id AND dd.hospital_id=a.hospital_id AND dd.doctor_id=a.assigned_doctor_id AND dd.created_at>a.doctor_assigned_at ORDER BY dd.id DESC LIMIT 1) AS doctor_review
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN parents p ON a.parent_id = p.id
    WHERE $where
    ORDER BY a.appointment_date, a.appointment_time
");

$detail_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$detail = null;
if ($detail_id) {
    $dres = mysqli_query($conn, "
        SELECT a.*, c.full_name AS child_name, c.date_of_birth, c.gender, c.blood_group, c.medical_notes,
               v.name AS vaccine_name, p.full_name AS parent_name, p.phone AS parent_phone,
               (SELECT dd.decision FROM doctor_decisions dd JOIN doctors d ON d.id=dd.doctor_id AND d.hospital_id=a.hospital_id
                WHERE dd.appointment_id=a.id AND dd.hospital_id=a.hospital_id AND dd.doctor_id=a.assigned_doctor_id AND dd.created_at>a.doctor_assigned_at ORDER BY dd.id DESC LIMIT 1) AS doctor_review
        FROM appointments a
        JOIN children c ON a.child_id = c.id
        JOIN vaccines v ON a.vaccine_id = v.id
        JOIN parents p ON a.parent_id = p.id
        WHERE a.id=$detail_id AND a.hospital_id=$hospital_id
    ");
    $detail = mysqli_fetch_assoc($dres);
}

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="page-title">Manage Appointments</h4>
        <p class="text-muted small mb-0">Update vaccination status and complete records</p>
    </div>
    <div class="btn-group">
        <a href="?filter=upcoming" class="btn btn-sm <?php echo $filter==='upcoming'?'btn-primary':'btn-outline-primary'; ?>">Upcoming</a>
        <a href="?filter=today" class="btn btn-sm <?php echo $filter==='today'?'btn-primary':'btn-outline-primary'; ?>">Today</a>
        <a href="?filter=completed" class="btn btn-sm <?php echo $filter==='completed'?'btn-success':'btn-outline-success'; ?>">Completed</a>
        <a href="?filter=missed" class="btn btn-sm <?php echo $filter==='missed'?'btn-warning':'btn-outline-warning'; ?>">Missed</a>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo e($err); ?></div><?php endif; ?>

<?php if ($detail && $detail['status'] === 'approved'):
    $review_required = $detail['assigned_doctor_id'] !== null || $detail['doctor_assigned_at'] !== null;
    $completion_allowed = !$review_required || $detail['doctor_review'] === 'approved';
?>
<div class="card mb-4 border-primary">
    <div class="card-header bg-primary text-white">
        Appointment Details — <?php echo e($detail['booking_id']); ?>
    </div>
    <div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="text-muted small">Child</div>
                <div class="fw-bold"><?php echo e($detail['child_name']); ?></div>
                <small><?php echo e($detail['gender']); ?> · <?php echo age_in_months($detail['date_of_birth']); ?> months · DOB <?php echo date('d M Y', strtotime($detail['date_of_birth'])); ?></small>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Parent</div>
                <div class="fw-bold"><?php echo e($detail['parent_name']); ?></div>
                <small><?php echo e($detail['parent_phone']); ?></small>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Vaccine</div>
                <div class="fw-bold"><?php echo e($detail['vaccine_name']); ?> · Dose <?php echo $detail['dose_number']; ?></div>
                <small><?php echo date('d M Y h:i A', strtotime($detail['appointment_date'].' '.$detail['appointment_time'])); ?></small>
            </div>
        </div>
        <?php if ($detail['medical_notes']): ?>
            <div class="alert alert-warning small py-2">Medical notes: <?php echo e($detail['medical_notes']); ?></div>
        <?php endif; ?>
        <div class="alert <?php echo $completion_allowed ? 'alert-info' : 'alert-warning'; ?> small py-2">
            Doctor review: <?php echo e(!$review_required ? 'Not required (unassigned)' : ucfirst($detail['doctor_review'] ?? 'pending or assignment unavailable')); ?>.
            <?php if (!$completion_allowed): ?>Completion requires an approval for the current assignment. <a href="doctors.php">Manage doctors and review history</a>.<?php endif; ?>
        </div>

        <?php
        $vid = (int)$detail['vaccine_id'];
        $today_b = date('Y-m-d');
        $batch_opts = mysqli_query($conn, "SELECT id, batch_number, quantity, expiry_date, status FROM vaccine_batches
            WHERE hospital_id=$hospital_id AND vaccine_id=$vid AND quantity > 0 AND expiry_date >= '$today_b'
            ORDER BY expiry_date ASC, id ASC");
        $can_time = appointment_can_complete_or_miss($detail['appointment_date'], $detail['appointment_time']);
        ?>
        <?php if (!$can_time): ?>
            <div class="alert alert-warning small">This appointment is scheduled in the future. Completion and Missed actions are disabled until the appointment date/time.</div>
        <?php endif; ?>
        <form method="POST" class="row g-3">
            <input type="hidden" name="id" value="<?php echo $detail['id']; ?>">
            <div class="col-md-4">
                <label class="form-label">Vaccine Batch <span class="text-danger">*</span></label>
                <select name="batch_id" class="form-select" required <?php echo !$completion_allowed || !$can_time ? 'disabled' : ''; ?>>
                    <option value="">Select available batch</option>
                    <?php if ($batch_opts): while ($bo = mysqli_fetch_assoc($batch_opts)): ?>
                        <option value="<?php echo (int)$bo['id']; ?>">
                            <?php echo e($bo['batch_number']); ?> — qty <?php echo (int)$bo['quantity']; ?> — exp <?php echo e($bo['expiry_date']); ?>
                        </option>
                    <?php endwhile; endif; ?>
                </select>
                <input type="hidden" name="batch_number" value="">
                <small class="text-muted">Only non-expired batches with stock for this vaccine are listed.</small>
            </div>
            <div class="col-md-4">
                <label class="form-label">Administered By</label>
                <input type="text" name="administered_by" class="form-control" placeholder="Staff name" <?php echo !$can_time ? 'disabled' : ''; ?>>
            </div>
            <div class="col-md-4">
                <label class="form-label">Notes</label>
                <input type="text" name="hospital_notes" class="form-control">
            </div>
            <div class="col-12 d-flex gap-2 flex-wrap">
                <button type="submit" name="action" value="complete" class="btn btn-success" <?php echo ($completion_allowed && $can_time) ? '' : 'disabled'; ?>><i class="fas fa-check me-1"></i> Mark Completed</button>
                <button type="submit" name="action" value="missed" class="btn btn-warning" <?php echo $can_time ? '' : 'disabled'; ?> onclick="return confirm('Mark as missed?');">Missed</button>
                <button type="submit" name="action" value="cancel" class="btn btn-outline-secondary" onclick="return confirm('Cancel appointment?');">Cancel</button>
                <a href="manage_appointments.php" class="btn btn-light">Close</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Booking</th>
                        <th>Child / Parent</th>
                        <th>Vaccine</th>
                        <th>Date & Time</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($appts) === 0): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No appointments found</td></tr>
                    <?php else:
                        while ($a = mysqli_fetch_assoc($appts)):
                    ?>
                    <tr>
                        <td><code class="small"><?php echo e($a['booking_id']); ?></code></td>
                        <td>
                            <div class="fw-semibold"><?php echo e($a['child_name']); ?></div>
                            <small class="text-muted"><?php echo e($a['parent_name']); ?></small>
                        </td>
                        <td><?php echo e($a['vaccine_name']); ?> D<?php echo $a['dose_number']; ?></td>
                        <td><?php echo date('d M Y', strtotime($a['appointment_date'])); ?> · <?php echo date('h:i A', strtotime($a['appointment_time'])); ?></td>
                        <td><span class="status-badge status-<?php echo $a['status']; ?>"><?php echo ucfirst($a['status']); ?></span><br><small>Doctor review: <?php echo e($a['assigned_doctor_id'] === null && $a['doctor_assigned_at'] === null ? 'not required' : ($a['doctor_review'] ?? 'pending or assignment unavailable')); ?></small></td>
                        <td>
                            <?php if ($a['status'] === 'approved'): ?>
                                <a href="?id=<?php echo $a['id']; ?>&filter=<?php echo e($filter); ?>" class="btn btn-sm btn-primary">Open</a>
                            <?php else: ?>
                                —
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