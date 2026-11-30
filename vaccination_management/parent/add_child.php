<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');

$user_id = (int)current_user_id();
$parent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM parents WHERE user_id=$user_id"));
if (!$parent) {
    http_response_code(403);
    exit('Parent profile not found.');
}
$parent_id = (int)$parent['id'];
$child_id = (int)($_GET['id'] ?? 0);
$child = null;
if ($child_id) {
    $child = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM children WHERE id=$child_id AND parent_id=$parent_id AND status='active'"));
    if (!$child) {
        http_response_code(404);
        exit('Child not found.');
    }
}
$page_title = $child ? 'Edit Child' : 'Add Child';
$err = '';
$values = $child ?: ['full_name' => '', 'date_of_birth' => '', 'gender' => '', 'blood_group' => '', 'medical_notes' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($values) as $key) {
        if (in_array($key, ['full_name', 'date_of_birth', 'gender', 'blood_group', 'medical_notes'], true)) {
            $input = $_POST[$key] ?? '';
            if (!is_string($input)) {
                $err = 'Check the child details.';
                $input = '';
            }
            $values[$key] = trim($input);
        }
    }
    $dob = DateTime::createFromFormat('!Y-m-d', $values['date_of_birth']);
    $valid_dob = $dob && $dob->format('Y-m-d') === $values['date_of_birth'] && $values['date_of_birth'] <= date('Y-m-d');
    $groups = ['', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
    if ($values['full_name'] === '' || strlen($values['full_name']) > 120 || !$valid_dob || !in_array($values['gender'], ['Male', 'Female', 'Other'], true)) {
        $err = 'Enter a name (up to 120 bytes), valid date of birth, and gender.';
    } elseif (!in_array($values['blood_group'], $groups, true) || strlen($values['medical_notes']) > 65535) {
        $err = 'Check the blood group and medical notes.';
    }

    $new_image = null;
    $upload = $_FILES['profile_image'] ?? null;
    if (!$err && $upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
        $extensions = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/webp' => ['webp']];
        $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
        if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] < 1 || $upload['size'] > 5 * 1024 * 1024 || !is_uploaded_file($upload['tmp_name'])) {
            $err = 'Choose an image no larger than 5 MB.';
        } elseif (!function_exists('finfo_open') || !function_exists('getimagesize')) {
            $err = 'Image validation is unavailable on this server.';
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? finfo_file($finfo, $upload['tmp_name']) : false;
            if ($finfo) finfo_close($finfo);
            $image_info = @getimagesize($upload['tmp_name']);
            if (!isset($extensions[$mime]) || !in_array($extension, $extensions[$mime], true) || !$image_info || ($image_info['mime'] ?? '') !== $mime) {
                $err = 'Choose a valid JPG, JPEG, PNG, or WEBP image.';
            } else {
                try {
                    $new_image = bin2hex(random_bytes(16)) . '.' . $extension;
                    $dir = UPLOAD_PATH . 'children/';
                    if (!is_file($dir . '.htaccess') || !move_uploaded_file($upload['tmp_name'], $dir . $new_image)) {
                        $new_image = null;
                        $err = 'Unable to store the image securely.';
                    } else {
                        @chmod($dir . $new_image, 0600);
                    }
                } catch (Throwable $ex) {
                    $new_image = null;
                    $err = 'Unable to store the image securely.';
                }
            }
        }
    }

    if (!$err) {
        $name = db_escape($values['full_name']);
        $date = db_escape($values['date_of_birth']);
        $gender = db_escape($values['gender']);
        $blood = $values['blood_group'] === '' ? 'NULL' : "'" . db_escape($values['blood_group']) . "'";
        $notes = db_escape($values['medical_notes']);
        $old_image = null;
        $invalidated = [];
        $started = false;
        $saved = false;
        try {
            if (!mysqli_begin_transaction($conn)) {
                throw new RuntimeException('Transaction failed');
            }
            $started = true;
            if ($child_id) {
                $result = mysqli_query($conn, "SELECT full_name, date_of_birth, gender, blood_group, medical_notes, profile_image FROM children WHERE id=$child_id AND parent_id=$parent_id AND status='active' FOR UPDATE");
                $locked = $result ? mysqli_fetch_assoc($result) : null;
                if (!$locked) {
                    throw new RuntimeException('Child unavailable');
                }
                $clinical_changed = false;
                foreach (['full_name', 'date_of_birth', 'gender', 'blood_group', 'medical_notes'] as $field) {
                    if ((string)($locked[$field] ?? '') !== $values[$field]) {
                        $clinical_changed = true;
                        break;
                    }
                }
                $old_image = $locked['profile_image'];
                $image_sql = $new_image ? "'" . db_escape($new_image) . "'" : (!empty($_POST['remove_image']) ? 'NULL' : ($old_image ? "'" . db_escape($old_image) . "'" : 'NULL'));
                if (!mysqli_query($conn, "UPDATE children SET full_name='$name', date_of_birth='$date', gender='$gender', blood_group=$blood, medical_notes='$notes', profile_image=$image_sql WHERE id=$child_id AND parent_id=$parent_id AND status='active'")) {
                    throw new RuntimeException('Child update failed');
                }
                if ($clinical_changed) {
                    $result = mysqli_query($conn, "SELECT id, hospital_id, assigned_doctor_id, doctor_assigned_at FROM appointments WHERE child_id=$child_id AND status IN ('pending','approved') ORDER BY id FOR UPDATE");
                    if (!$result) {
                        throw new RuntimeException('Appointments unavailable');
                    }
                    while ($appointment = mysqli_fetch_assoc($result)) {
                        if ($appointment['assigned_doctor_id'] === null) {
                            continue;
                        }
                        $appointment_id = (int)$appointment['id'];
                        $history = mysqli_query($conn, "SELECT created_at FROM doctor_decisions WHERE appointment_id=$appointment_id ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE");
                        if (!$history) {
                            throw new RuntimeException('Review history unavailable');
                        }
                        $latest = mysqli_fetch_assoc($history);
                        $last_time = $latest ? "DATE_ADD('" . db_escape($latest['created_at']) . "', INTERVAL 1 MICROSECOND)" : 'CURRENT_TIMESTAMP(6)';
                        $previous_time = $appointment['doctor_assigned_at'] !== null ? "DATE_ADD('" . db_escape($appointment['doctor_assigned_at']) . "', INTERVAL 1 MICROSECOND)" : 'CURRENT_TIMESTAMP(6)';
                        if (!mysqli_query($conn, "UPDATE appointments SET doctor_assigned_at=GREATEST(CURRENT_TIMESTAMP(6), $last_time, $previous_time) WHERE id=$appointment_id AND child_id=$child_id AND status IN ('pending','approved') AND assigned_doctor_id=" . (int)$appointment['assigned_doctor_id']) || mysqli_affected_rows($conn) !== 1) {
                            throw new RuntimeException('Review invalidation failed');
                        }
                        $invalidated[] = $appointment;
                    }
                }
            } else {
                $image_sql = $new_image ? "'" . db_escape($new_image) . "'" : 'NULL';
                if (!mysqli_query($conn, "INSERT INTO children (parent_id, full_name, date_of_birth, gender, blood_group, medical_notes, profile_image) VALUES ($parent_id, '$name', '$date', '$gender', $blood, '$notes', $image_sql)")) {
                    throw new RuntimeException('Child creation failed');
                }
            }
            if (!mysqli_commit($conn)) {
                throw new RuntimeException('Commit failed');
            }
            $started = false;
            $saved = true;
        } catch (Throwable $ex) {
            if ($started) mysqli_rollback($conn);
            $err = 'Unable to save the child. Please try again.';
        }
        if ($saved) {
            if ($old_image && ($new_image || !empty($_POST['remove_image'])) && preg_match('/\A[a-f0-9]{32}\.(jpg|jpeg|png|webp)\z/', $old_image)) {
                @unlink(UPLOAD_PATH . 'children/' . $old_image);
            }
            $notification_failed = false;
            foreach ($invalidated as $appointment) {
                try {
                    $appointment_id = (int)$appointment['id'];
                    $hospital_id = (int)$appointment['hospital_id'];
                    $doctor_id = (int)$appointment['assigned_doctor_id'];
                    $result = mysqli_query($conn, "SELECT h.user_id AS hospital_user_id, d.user_id AS doctor_user_id FROM appointments a JOIN hospitals h ON h.id=a.hospital_id JOIN doctors d ON d.id=a.assigned_doctor_id AND d.hospital_id=a.hospital_id WHERE a.id=$appointment_id AND a.child_id=$child_id AND a.hospital_id=$hospital_id AND a.assigned_doctor_id=$doctor_id AND a.status IN ('pending','approved')");
                    if (!$result) {
                        throw new RuntimeException('Notification lookup failed');
                    }
                    $recipients = mysqli_fetch_assoc($result);
                    if ($recipients) {
                        $message = 'An appointment needs a new doctor review. Please check the appointment.';
                        $hospital_sent = create_notification($recipients['hospital_user_id'], 'Doctor Review Needed', $message, 'info', $appointment_id, 'appointment');
                        $doctor_sent = create_notification($recipients['doctor_user_id'], 'Doctor Review Needed', $message, 'info', $appointment_id, 'appointment');
                        if (!$hospital_sent || !$doctor_sent) $notification_failed = true;
                    }
                } catch (Throwable $ex) {
                    $notification_failed = true;
                }
            }
            if ($notification_failed) {
                header('Location: add_child.php?id=' . $child_id . '&updated=1&notification_failed=1');
            } else {
                header('Location: children.php?' . ($child_id ? 'updated=1' : 'added=1'));
            }
            exit;
        }
    }
    if ($err && $new_image) @unlink(UPLOAD_PATH . 'children/' . $new_image);
}

include __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center"><div class="col-lg-7"><div class="card">
    <div class="card-header"><i class="fas fa-child me-2"></i><?php echo e($page_title); ?></div>
    <div class="card-body">
        <?php if ($err): ?><div class="alert alert-danger"><?php echo e($err); ?></div><?php endif; ?>
        <?php if ($child && isset($_GET['updated'], $_GET['notification_failed'])): ?><div class="alert alert-warning">Child details were saved and doctor reviews invalidated, but some notifications may not have been sent. Contact the hospital.</div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data">
            <div class="mb-3"><label class="form-label">Full Name *</label><input type="text" name="full_name" class="form-control" maxlength="120" required value="<?php echo e($values['full_name']); ?>"></div>
            <div class="row">
                <div class="col-md-6 mb-3"><label class="form-label">Date of Birth *</label><input type="date" name="date_of_birth" class="form-control" required max="<?php echo date('Y-m-d'); ?>" value="<?php echo e($values['date_of_birth']); ?>"></div>
                <div class="col-md-6 mb-3"><label class="form-label">Gender *</label><select name="gender" class="form-select" required><option value="">Select</option><?php foreach (['Male', 'Female', 'Other'] as $gender): ?><option value="<?php echo e($gender); ?>" <?php echo $values['gender'] === $gender ? 'selected' : ''; ?>><?php echo e($gender); ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="mb-3"><label class="form-label">Blood Group (optional)</label><select name="blood_group" class="form-select"><option value="">Unknown</option><?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bg): ?><option value="<?php echo e($bg); ?>" <?php echo $values['blood_group'] === $bg ? 'selected' : ''; ?>><?php echo e($bg); ?></option><?php endforeach; ?></select></div>
            <div class="mb-3"><label class="form-label">Medical Notes (optional)</label><textarea name="medical_notes" class="form-control" rows="3"><?php echo e($values['medical_notes']); ?></textarea></div>
            <div class="mb-3">
                <label class="form-label" for="profile-image">Photo (optional, JPG, PNG or WEBP, up to 5 MB)</label>
                <input type="file" id="profile-image" name="profile_image" class="form-control" accept="image/jpeg,image/png,image/webp">
                <img id="image-preview" alt="Child photo preview" class="mt-2 rounded" style="max-width:160px;max-height:160px;object-fit:cover;<?php echo empty($child['profile_image']) ? 'display:none;' : ''; ?>" <?php if (!empty($child['profile_image'])): ?>src="child_image.php?id=<?php echo $child_id; ?>"<?php endif; ?>>
                <?php if (!empty($child['profile_image'])): ?><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_image" value="1" id="remove-image"><label class="form-check-label" for="remove-image">Remove current photo</label></div><?php endif; ?>
            </div>
            <div class="d-flex gap-2"><button type="submit" class="btn btn-primary">Save Child</button><a href="children.php" class="btn btn-light">Cancel</a></div>
        </form>
    </div>
</div></div></div>
<script>
const photoInput = document.getElementById('profile-image');
const photoPreview = document.getElementById('image-preview');
const removePhoto = document.getElementById('remove-image');
const originalPhoto = photoPreview.getAttribute('src');
let previewUrl = null;
function updatePhotoPreview() {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = photoInput.files[0] ? URL.createObjectURL(photoInput.files[0]) : null;
    const source = previewUrl || (removePhoto && removePhoto.checked ? null : originalPhoto);
    photoPreview.style.display = source ? '' : 'none';
    if (source) photoPreview.src = source; else photoPreview.removeAttribute('src');
}
photoInput.addEventListener('change', updatePhotoPreview);
if (removePhoto) removePhoto.addEventListener('change', updatePhotoPreview);
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
