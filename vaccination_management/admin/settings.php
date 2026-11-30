<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('admin');
$page_title = 'Settings';

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT password FROM users WHERE id=" . current_user_id()));
    if (!password_verify($current, $user['password'])) {
        $msg = '<div class="alert alert-danger">Current password is incorrect.</div>';
    } elseif (strlen($new) < 6) {
        $msg = '<div class="alert alert-danger">New password must be at least 6 characters.</div>';
    } elseif ($new !== $confirm) {
        $msg = '<div class="alert alert-danger">Passwords do not match.</div>';
    } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        mysqli_query($conn, "UPDATE users SET password='$hash' WHERE id=" . current_user_id());
        $msg = '<div class="alert alert-success">Password updated successfully.</div>';
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">Change Password</div>
            <div class="card-body">
                <?php echo $msg; ?>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Current Password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control" required minlength="6">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                    <button type="submit" name="change_password" class="btn btn-primary">Update Password</button>
                </form>
            </div>
        </div>
        <div class="card mt-3">
            <div class="card-header">System Info</div>
            <div class="card-body small">
                <p><strong>Application:</strong> <?php echo e(APP_NAME); ?></p>
                <p><strong>Timezone:</strong> <?php echo e(APP_TIMEZONE); ?></p>
                <p><strong>PHP Version:</strong> <?php echo phpversion(); ?></p>
                <p class="mb-0"><strong>Database:</strong> vaccination_management</p>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>