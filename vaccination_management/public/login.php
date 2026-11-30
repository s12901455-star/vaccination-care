<?php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

// Redirect if already logged in
if (is_logged_in()) {
    $role = current_role();
    header('Location: ' . BASE_URL . '/' . $role . '/dashboard.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email_raw = trim($_POST['email'] ?? '');
    $email = db_escape($email_raw);
    $password = $_POST['password'] ?? '';
    $ip = client_ip();

    if (empty($email_raw) || empty($password)) {
        $error = 'Please enter both email and password.';
    } elseif (!rate_limit_check('login:' . $ip, 15, 900) || !rate_limit_check('login:email:' . strtolower($email_raw), 10, 900)) {
        $error = 'Too many login attempts. Please wait and try again.';
    } else {
        $sql = "SELECT id, email, password, role, status FROM users WHERE email = '$email' LIMIT 1";
        $result = mysqli_query($conn, $sql);

        if ($result && mysqli_num_rows($result) === 1) {
            $user = mysqli_fetch_assoc($result);

            if ($user['status'] === 'pending') {
                $error = 'Your account is pending approval. Please wait for admin approval.';
            } elseif ($user['status'] === 'rejected' || $user['status'] === 'inactive') {
                $error = 'Your account has been deactivated or rejected. Contact support.';
            } elseif (password_verify($password, $user['password'])) {
                $approved = true;
                if ($user['role'] === 'hospital') {
                    $hospital = mysqli_query($conn, "SELECT id FROM hospitals WHERE user_id=" . (int)$user['id'] . " AND is_approved=1 LIMIT 1");
                    $approved = $hospital && mysqli_num_rows($hospital) === 1;
                }
                if (!$approved) {
                    $error = 'This hospital account is not currently approved.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['email'] = $user['email'];
                    mysqli_query($conn, "UPDATE users SET last_login = NOW() WHERE id = " . (int)$user['id']);
                    audit_log('LOGIN', 'user', (int)$user['id']);
                    header('Location: ' . BASE_URL . '/' . $user['role'] . '/dashboard.php');
                    exit;
                }
            } else {
                $error = 'Invalid email or password.';
            }
        } else {
            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
        try { var theme = localStorage.getItem('vaxcare-theme'); if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme; } catch (error) {}
    </script>
    <title>Login | <?php echo e(APP_NAME); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>/assets/css/style.css?v=20261129-mobi" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-utility">
        <a href="index.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to home</a>
        <button class="theme-toggle" type="button" aria-label="Toggle theme" aria-pressed="false">
            <i class="fa-regular fa-moon" aria-hidden="true"></i>
        </button>
    </div>
    <div class="auth-card">
        <div class="auth-header">
            <div class="auth-icon">
                <i class="fas fa-syringe"></i>
            </div>
            <h4 class="mb-1 fw-bold">Welcome Back</h4>
            <p class="mb-0 small opacity-75"><?php echo e(APP_TAGLINE); ?></p>
        </div>
        <div class="auth-body">
            <form method="POST" action="" autocomplete="off" id="loginForm">
                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="fas fa-envelope text-muted"></i></span>
                        <input type="email" name="email" class="form-control border-start-0" placeholder="you@example.com" required
                               value="<?php echo e($_POST['email'] ?? ''); ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="fas fa-lock text-muted"></i></span>
                        <input type="password" name="password" id="loginPassword" class="form-control border-start-0 border-end-0" placeholder="••••••••" required>
                        <button type="button" class="input-group-text bg-light border-start-0" id="toggleLoginPassword" aria-label="Show password" style="cursor:pointer">
                            <i class="fas fa-eye text-muted" id="toggleLoginPasswordIcon"></i>
                        </button>
                    </div>
                </div>
                <div class="d-flex justify-content-end mb-4">
                    <a href="forgot_password.php" class="small text-primary text-decoration-none">Forgot password?</a>
                </div>
                <button type="submit" class="btn btn-primary w-100 py-2 mb-3">
                    <i class="fas fa-sign-in-alt me-2"></i>Sign In
                </button>
            </form>

            <div class="text-center">
                <p class="small text-muted mb-2">Don't have an account?</p>
                <div class="d-flex gap-2 justify-content-center">
                    <a href="register.php?role=parent" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-user me-1"></i> Parent
                    </a>
                    <a href="register.php?role=hospital" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-hospital me-1"></i> Hospital
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?php echo BASE_URL; ?>/assets/js/app.js?v=20261129-mobi"></script>
<script src="<?php echo BASE_URL; ?>/assets/js/animations.js?v=20261129-mobi"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    <?php if ($error): ?>
    Swal.fire({
        icon: 'error',
        title: 'Login Failed',
        text: <?php echo json_encode($error); ?>,
        confirmButtonColor: '#176B55',
        confirmButtonText: 'Try Again'
    });
    <?php endif; ?>

    <?php if (isset($_GET['registered'])): ?>
    Swal.fire({
        icon: 'success',
        title: 'Registration Successful',
        text: 'Your account has been created. Please sign in.',
        confirmButtonColor: '#176B55'
    });
    <?php endif; ?>

    <?php if (isset($_GET['logout'])): ?>
    Swal.fire({
        icon: 'info',
        title: 'Logged Out',
        text: 'You have been logged out successfully.',
        timer: 2200,
        showConfirmButton: false
    });
    <?php endif; ?>
});
</script>

<script>
(function(){
  var btn = document.getElementById('toggleLoginPassword');
  var input = document.getElementById('loginPassword');
  var icon = document.getElementById('toggleLoginPasswordIcon');
  if (btn && input && icon) {
    btn.addEventListener('click', function(){
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      icon.classList.toggle('fa-eye', !show);
      icon.classList.toggle('fa-eye-slash', show);
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  }
})();
</script>
</body>
</html>
