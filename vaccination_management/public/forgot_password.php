<?php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

if (is_logged_in()) {
    header('Location: ' . BASE_URL . '/' . current_role() . '/dashboard.php');
    exit;
}

$info = '';
$error = '';
$smtp_configured = (bool)(getenv('VAXCARE_SMTP_HOST') ?: '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = client_ip();
    if (!rate_limit_check('forgot:' . $ip, 5, 3600)) {
        $error = 'Too many requests. Please try again later.';
    } else {
        $email_raw = trim($_POST['email'] ?? '');
        // Always same response to avoid account enumeration
        $info = 'If an account exists for that email, further instructions have been prepared. Contact your administrator if you do not receive help within a reasonable time.';
        if (filter_var($email_raw, FILTER_VALIDATE_EMAIL) && strlen($email_raw) <= 150) {
            $email = db_escape($email_raw);
            $user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, email, status FROM users WHERE email='$email' LIMIT 1"));
            if ($user && $user['status'] === 'active') {
                $token = bin2hex(random_bytes(32));
                $hash = hash('sha256', $token);
                $expires = date('Y-m-d H:i:s', time() + 3600);
                $uid = (int)$user['id'];
                mysqli_query($conn, "UPDATE password_resets SET used_at=NOW() WHERE user_id=$uid AND used_at IS NULL");
                mysqli_query($conn, "INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES ($uid, '$hash', '$expires')");
                if ($smtp_configured) {
                    // Placeholder: integrate mail() / SMTP with VAXCARE_SMTP_* env vars
                    $reset_url = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                        . BASE_URL . '/public/reset_password.php?token=' . urlencode($token);
                    error_log('Password reset link for user ' . $uid . ': ' . $reset_url);
                    // In production with SMTP, send $reset_url to $email_raw
                } else {
                    audit_log('PASSWORD_RESET_REQUESTED', 'user', $uid);
                    // Admin-assisted: log so admin can assist; never email plaintext password
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | <?php echo e(APP_NAME); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>/assets/css/style.css?v=20261129-mobi" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-utility"><a href="login.php"><i class="fas fa-arrow-left"></i> Back to login</a></div>
    <div class="auth-card">
        <div class="auth-header">
            <div class="auth-icon"><i class="fas fa-key"></i></div>
            <h4 class="mb-1 fw-bold">Forgot Password</h4>
            <p class="mb-0 small opacity-75">Secure recovery</p>
        </div>
        <div class="auth-body">
            <?php if ($error): ?><div class="alert alert-danger small"><?php echo e($error); ?></div><?php endif; ?>
            <?php if ($info): ?><div class="alert alert-success small"><?php echo e($info); ?></div><?php endif; ?>
            <?php if (!$smtp_configured): ?>
                <div class="alert alert-info small">
                    Automated email recovery is not configured on this server. Submit your account email so an administrator can assist with a secure reset. Passwords are never sent in plain text.
                </div>
            <?php endif; ?>
            <form method="POST" autocomplete="off">
                <div class="mb-3">
                    <label class="form-label">Account email</label>
                    <input type="email" name="email" class="form-control" required maxlength="150" placeholder="you@example.com">
                </div>
                <button type="submit" class="btn btn-primary w-100">Request reset help</button>
            </form>
            <div class="text-center mt-3">
                <a href="login.php" class="small">Back to Login</a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
