<?php
require_once __DIR__ . '/../doctor/common.php';
doctor_require_active_user('admin');
header('Cache-Control: no-store');
$page_title = 'Manage Doctors';
$flash = doctor_take_flash();
$error = '';
$name = '';
$email = '';
$hospital_id = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = doctor_post_text('action');
    if ($action === 'create') {
        $name = doctor_post_text('full_name');
        $email = doctor_post_text('email');
        $hospital_id = doctor_post_id('hospital_id');
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150 || !$hospital_id) {
            $error = 'Enter a valid name, email and approved hospital.';
        } elseif (strlen($password) < 8 || strlen($password) > 72) {
            $error = 'The password must be 8–72 bytes long.';
        } else {
            try {
                if (!mysqli_begin_transaction($conn)) {
                    throw new RuntimeException('Transaction failed');
                }
                $hospital_result = mysqli_query($conn, "SELECT h.id FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.id=$hospital_id AND h.is_approved=1 AND u.role='hospital' AND u.status='active' FOR UPDATE");
                if (!$hospital_result || !mysqli_fetch_assoc($hospital_result)) {
                    throw new RuntimeException('Hospital unavailable');
                }
                $email_sql = db_escape($email);
                $name_sql = db_escape($name);
                $hash = password_hash($password, PASSWORD_DEFAULT);
                if ($hash === false) {
                    throw new RuntimeException('Password hashing failed');
                }
                $hash_sql = db_escape($hash);
                if (!mysqli_query($conn, "INSERT INTO users (email, password, role, status) VALUES ('$email_sql', '$hash_sql', 'doctor', 'active')")) {
                    throw new RuntimeException('User creation failed');
                }
                $doctor_user_id = (int)mysqli_insert_id($conn);
                if (!mysqli_query($conn, "INSERT INTO doctors (user_id, hospital_id, full_name) VALUES ($doctor_user_id, $hospital_id, '$name_sql')")) {
                    throw new RuntimeException('Doctor creation failed');
                }
                if (!mysqli_commit($conn)) {
                    throw new RuntimeException('Commit failed');
                }
                doctor_flash('success', 'Doctor account created.', 'doctors.php');
            } catch (Throwable $exception) {
                mysqli_rollback($conn);
                $error = 'Could not create the account. Check that the email is unused and the hospital is active and approved.';
            }
        }
    } elseif ($action === 'activate' || $action === 'deactivate') {
        $doctor_id = doctor_post_id('doctor_id');
        $status = $action === 'activate' ? 'active' : 'inactive';
        $previous_status = $action === 'activate' ? 'inactive' : 'active';
        if (!$doctor_id || !mysqli_query($conn, "UPDATE users u JOIN doctors d ON d.user_id=u.id SET u.status='$status' WHERE d.id=$doctor_id AND u.role='doctor' AND u.status='$previous_status'") || mysqli_affected_rows($conn) !== 1) {
            $error = 'Could not update this doctor account.';
        } else {
            doctor_flash('success', 'Doctor account status updated.', 'doctors.php');
        }
    } else {
        $error = 'Invalid action.';
    }
}

$hospitals = mysqli_query($conn, "SELECT h.id, h.hospital_name, h.city FROM hospitals h JOIN users u ON u.id=h.user_id WHERE h.is_approved=1 AND u.role='hospital' AND u.status='active' ORDER BY h.hospital_name");
$doctors = mysqli_query($conn, "SELECT d.id, d.full_name, u.email, u.status, h.hospital_name FROM doctors d JOIN users u ON u.id=d.user_id JOIN hospitals h ON h.id=d.hospital_id WHERE u.role='doctor' ORDER BY d.full_name, d.id");
$history = mysqli_query($conn, "SELECT * FROM doctor_decisions ORDER BY id DESC");
include __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h4 class="page-title">Manage Doctors</h4><p class="text-muted small">Create accounts and link doctors to an approved hospital.</p></div>
<?php if ($flash): ?><div class="alert alert-success"><?php echo e($flash['message']); ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endif; ?>
<div class="card mb-4"><div class="card-body">
    <h5 class="mb-3">Create doctor account</h5>
    <form method="post" class="row g-3" autocomplete="off">
        <input type="hidden" name="action" value="create">
        <div class="col-md-6"><label class="form-label" for="doctor-name">Full name</label><input id="doctor-name" name="full_name" class="form-control" maxlength="120" value="<?php echo e($name); ?>" required></div>
        <div class="col-md-6"><label class="form-label" for="doctor-email">Email</label><input id="doctor-email" type="email" name="email" class="form-control" maxlength="150" value="<?php echo e($email); ?>" required></div>
        <div class="col-md-6"><label class="form-label" for="doctor-hospital">Hospital</label><select id="doctor-hospital" name="hospital_id" class="form-select" required><option value="">Select hospital</option>
            <?php if ($hospitals): while ($hospital = mysqli_fetch_assoc($hospitals)): ?><option value="<?php echo (int)$hospital['id']; ?>" <?php echo $hospital_id === (int)$hospital['id'] ? 'selected' : ''; ?>><?php echo e($hospital['hospital_name'] . ' — ' . $hospital['city']); ?></option><?php endwhile; endif; ?>
        </select></div>
        <div class="col-md-6"><label class="form-label" for="doctor-password">Initial password</label><input id="doctor-password" type="password" name="password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required><div class="form-text">8–72 bytes; share securely with the doctor.</div></div>
        <div class="col-12"><button class="btn btn-primary">Create account</button></div>
    </form>
</div></div>
<div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0 align-middle">
<thead><tr><th>Doctor</th><th>Hospital</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php if ($doctors): while ($doctor = mysqli_fetch_assoc($doctors)): ?>
<tr><td><?php echo e($doctor['full_name']); ?><br><small class="text-muted"><?php echo e($doctor['email']); ?></small></td><td><?php echo e($doctor['hospital_name']); ?></td><td><?php echo e(ucfirst($doctor['status'])); ?></td><td>
<?php if (in_array($doctor['status'], ['active', 'inactive'], true)): ?><form method="post"><input type="hidden" name="doctor_id" value="<?php echo (int)$doctor['id']; ?>"><input type="hidden" name="action" value="<?php echo $doctor['status'] === 'active' ? 'deactivate' : 'activate'; ?>"><button class="btn btn-sm btn-outline-primary"><?php echo $doctor['status'] === 'active' ? 'Deactivate' : 'Activate'; ?></button></form><?php endif; ?>
</td></tr>
<?php endwhile; else: ?><tr><td colspan="4">Unable to load doctors. Check the migration.</td></tr><?php endif; ?>
</tbody></table></div></div></div>
<h5 class="mt-4">Doctor decision audit</h5><p class="text-muted small">Reviews do not change appointment status, but the current assigned doctor's approval is required for completion. History is retained if linked records are deleted.</p>
<div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Recorded</th><th>Booking</th><th>Hospital / doctor</th><th>Decision</th><th>Reason / notes</th></tr></thead><tbody>
<?php if ($history): if (mysqli_num_rows($history) === 0): ?><tr><td colspan="5" class="text-center text-muted py-4">No decisions yet.</td></tr><?php endif; while ($entry = mysqli_fetch_assoc($history)): ?>
<tr><td><?php echo e($entry['created_at']); ?></td><td><?php echo e($entry['booking_id']); ?><br><small class="text-muted">Appointment was <?php echo e($entry['appointment_status']); ?></small></td><td><?php echo e($entry['hospital_name']); ?><br><?php echo e($entry['doctor_name']); ?></td><td><?php echo e(ucfirst($entry['decision'])); ?></td><td><div><?php echo nl2br(e($entry['reason'])); ?></div><div><?php echo nl2br(e($entry['notes'])); ?></div></td></tr>
<?php endwhile; else: ?><tr><td colspan="5">Unable to load decision history. Check the migration.</td></tr><?php endif; ?>
</tbody></table></div></div></div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
