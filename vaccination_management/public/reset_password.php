<?php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

$error = '';
$success = '';
$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : (is_string($_POST['token'] ?? null) ? $_POST['token'] : '');
$valid = false;
$user_id = 0;

if ($token !== '' && preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $hash = hash('sha256', $token);
    $hash_sql = db_escape($hash);
    $row = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT id, user_id FROM password_resets WHERE token_hash='$hash_sql' AND used_at IS NULL AND expires_at > NOW() LIMIT 1"));
    if ($row) {
        $valid = true;
        $user_id = (int)$row['user_id'];
        $reset_id = (int)$row['id'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid) {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (!password_policy_ok($password)) {
        $error = password_policy_message();
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $h = db_escape($hashed);
        if (mysqli_query($conn, "UPDATE users SET password='$h' WHERE id=$user_id AND status='active'")
            && mysqli_affected_rows($conn) === 1) {
            mysqli_query($conn, "UPDATE password_resets SET used_at=NOW() WHERE id=$reset_id");
            mysqli_query($conn, "UPDATE password_resets SET used_at=NOW() WHERE user_id=$user_id AND used_at IS NULL");
            audit_log('PASSWORD_RESET_COMPLETED', 'user', $user_id);
            $success = 'Password updated. You can log in with your new password.';
            $valid = false;
        } else {
            $error = 'Unable to update password. Contact support.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | <?php echo e(APP_NAME); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>/assets/css/style.css?v=20261129-mobi" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-header"><h4 class="mb-0 fw-bold">Reset Password</h4></div>
        <div class="auth-body">
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo e($success); ?></div>
                <a href="login.php" class="btn btn-primary w-100">Go to Login</a>
            <?php elseif (!$valid): ?>
                <div class="alert alert-warning">This reset link is invalid or has expired.</div>
                <a href="forgot_password.php" class="btn btn-outline-primary w-100">Request a new link</a>
            <?php else: ?>
                <?php if ($error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endif; ?>
                <form method="POST">
                    <input type="hidden" name="token" value="<?php echo e($token); ?>">
                    <div class="mb-3">
                        <label class="form-label">New password</label>
                        <input type="password" name="password" class="form-control" required minlength="8" maxlength="72">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm password</label>
                        <input type="password" name="confirm_password" class="form-control" required minlength="8" maxlength="72">
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Update password</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
