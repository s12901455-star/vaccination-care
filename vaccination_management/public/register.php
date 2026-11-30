<?php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

if (is_logged_in()) {
    header('Location: ' . BASE_URL . '/' . current_role() . '/dashboard.php');
    exit;
}

$role = isset($_GET['role']) && in_array($_GET['role'], ['parent', 'hospital']) ? $_GET['role'] : 'parent';
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role = in_array($_POST['role'] ?? '', ['parent', 'hospital']) ? $_POST['role'] : 'parent';
    $email_raw = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $phone_raw = trim($_POST['phone'] ?? '');
    $email = db_escape($email_raw);
    $phone = db_escape($phone_raw);

    $ip = client_ip();
    if (!rate_limit_check('register:' . $ip, 8, 3600)) {
        $error = 'Too many registration attempts. Please try again later.';
    } elseif ($email_raw === '' || $password === '' || $phone_raw === '') {
        $error = 'Please fill all required fields.';
    } elseif (!filter_var($email_raw, FILTER_VALIDATE_EMAIL) || strlen($email_raw) > 150) {
        $error = 'Please enter a valid email address.';
    } elseif (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone_raw)) {
        $error = 'Please enter a valid phone number (7–20 digits/symbols).';
    } elseif (!password_policy_ok($password)) {
        $error = password_policy_message();
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $full_name = '';
        $hospital_name = '';
        $city = db_escape(trim($_POST['city'] ?? ''));
        $address = db_escape(trim($_POST['address'] ?? ''));

        if ($role === 'parent') {
            $full_name = trim($_POST['full_name'] ?? '');
            if ($full_name === '' || mb_strlen($full_name) > 120) {
                $error = 'Full name is required (max 120 characters).';
            }
        } else {
            $hospital_name = trim($_POST['hospital_name'] ?? '');
            if ($hospital_name === '' || mb_strlen($hospital_name) > 150) {
                $error = 'Hospital name is required (max 150 characters).';
            } elseif (trim($_POST['city'] ?? '') === '' || trim($_POST['address'] ?? '') === '') {
                $error = 'Hospital city and address are required.';
            }
        }

        if ($error === '') {
            $check = mysqli_query($conn, "SELECT id FROM users WHERE email = '$email' LIMIT 1");
            if ($check && mysqli_num_rows($check) > 0) {
                $error = 'This email is already registered.';
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $status = ($role === 'hospital') ? 'pending' : 'active';
                $started = false;
                try {
                    if (!db_begin()) {
                        throw new RuntimeException('transaction');
                    }
                    $started = true;
                    db_query("INSERT INTO users (email, password, role, status) VALUES ('$email', '" . db_escape($hashed) . "', '$role', '$status')");
                    $user_id = (int)mysqli_insert_id($conn);
                    if ($user_id < 1) {
                        throw new RuntimeException('user insert');
                    }

                    if ($role === 'parent') {
                        $fn = db_escape($full_name);
                        $gender = in_array($_POST['gender'] ?? '', ['Male', 'Female', 'Other']) ? $_POST['gender'] : null;
                        $gender_sql = $gender ? "'" . db_escape($gender) . "'" : 'NULL';
                        db_query("INSERT INTO parents (user_id, full_name, phone, address, city, gender)
                                  VALUES ($user_id, '$fn', '$phone', '$address', '$city', $gender_sql)");
                    } else {
                        $hn = db_escape($hospital_name);
                        $location = db_escape(trim($_POST['location'] ?? ''));
                        $description = db_escape(trim($_POST['description'] ?? ''));
                        db_query("INSERT INTO hospitals (user_id, hospital_name, phone, address, city, location, description, is_approved)
                                  VALUES ($user_id, '$hn', '$phone', '$address', '$city', '$location', '$description', 0)");
                    }

                    if (!db_commit()) {
                        throw new RuntimeException('commit');
                    }
                    $started = false;

                    audit_log('USER_CREATED', $role, $user_id, null, ['email' => $email_raw, 'role' => $role]);

                    if ($role === 'parent') {
                        header('Location: login.php?registered=1');
                        exit;
                    }

                    $admin = mysqli_query($conn, "SELECT id FROM users WHERE role = 'admin' AND status='active' LIMIT 1");
                    if ($ar = mysqli_fetch_assoc($admin)) {
                        create_notification($ar['id'], 'New Hospital Registration',
                            "Hospital \"" . $hospital_name . "\" has registered and is awaiting approval.", 'info', $user_id, 'hospital');
                    }
                    $success = 'Registration submitted! Your hospital account is pending admin approval. You will be able to login once approved.';
                } catch (Throwable $ex) {
                    if ($started) {
                        db_rollback();
                    }
                    error_log('Registration failed: ' . $ex->getMessage());
                    $error = 'Registration failed. Please try again.';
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
    <script>
        try { var theme = localStorage.getItem('vaxcare-theme'); if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme; } catch (error) {}
    </script>
    <title>Register | <?php echo e(APP_NAME); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>/assets/css/style.css?v=20261129-mobi" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-utility"><a href="index.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to home</a><button class="theme-toggle" type="button" aria-label="Dark theme" aria-pressed="false"><i class="fa-regular fa-moon" aria-hidden="true"></i></button></div>
    <div class="auth-card" style="max-width: 520px;">
        <div class="auth-header">
            <div class="auth-icon">
                <i class="fas fa-<?php echo $role === 'hospital' ? 'hospital' : 'user-plus'; ?>"></i>
            </div>
            <h4 class="mb-1 fw-bold"><?php echo $role === 'hospital' ? 'Hospital Registration' : 'Parent Registration'; ?></h4>
            <p class="mb-0 small opacity-75"><?php echo e(APP_TAGLINE); ?></p>
        </div>
        <div class="auth-body">
            <?php if ($success): ?>
                <div class="text-center py-4">
                    <i class="fas fa-check-circle text-success fa-3x mb-3"></i>
                    <p class="mb-3"><?php echo e($success); ?></p>
                    <a href="login.php" class="btn btn-primary">Go to Login</a>
                </div>
            <?php else: ?>

            <ul class="nav nav-pills nav-fill mb-4">
                <li class="nav-item">
                    <a class="nav-link <?php echo $role === 'parent' ? 'active' : ''; ?>" href="?role=parent">Parent</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $role === 'hospital' ? 'active' : ''; ?>" href="?role=hospital">Hospital</a>
                </li>
            </ul>

            <form method="POST" action="">
                <input type="hidden" name="role" value="<?php echo e($role); ?>">

                <?php if ($role === 'parent'): ?>
                    <div class="mb-3">
                        <label class="form-label">Full Name *</label>
                        <input type="text" name="full_name" class="form-control" required value="<?php echo e($_POST['full_name'] ?? ''); ?>">
                    </div>
                <?php else: ?>
                    <div class="mb-3">
                        <label class="form-label">Hospital Name *</label>
                        <input type="text" name="hospital_name" class="form-control" required value="<?php echo e($_POST['hospital_name'] ?? ''); ?>">
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" class="form-control" required value="<?php echo e($_POST['email'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone *</label>
                        <input type="text" name="phone" class="form-control" required value="<?php echo e($_POST['phone'] ?? ''); ?>">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Password *</label>
                        <input type="password" name="password" class="form-control" required minlength="6">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Confirm Password *</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                </div>

                <?php if ($role === 'hospital'): ?>
                <!-- Interactive Google Maps location picker -->
                <div class="mb-3">
                    <label class="form-label fw-semibold"><i class="fas fa-map-marker-alt text-primary me-1"></i> Hospital Location</label>
                    <p class="text-muted small mb-2">Search or click the map to set your hospital location. Fields below update automatically.</p>
                    <div class="map-picker-container" data-vaxcare-map-picker>
                        <div class="map-fallback-notice" style="display:none;"></div>
                        <div class="map-search-bar">
                            <input type="text" class="form-control map-search-input" placeholder="Search hospital, area or address…" autocomplete="off">
                            <button type="button" class="btn btn-primary btn-current-location" title="Use my current location">
                                <i class="fas fa-location-crosshairs"></i>
                            </button>
                        </div>
                        <div class="map-canvas" style="height:280px;" role="application" aria-label="Hospital location map"></div>
                        <div class="location-preview-card location-preview" style="display:none; margin: 0.75rem;">
                            <div class="preview-label">Selected address</div>
                            <div class="preview-address"></div>
                            <button type="button" class="btn btn-teal btn-sm mt-2 btn-confirm-location">
                                <i class="fas fa-check me-1"></i> Confirm Location
                            </button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">City</label>
                        <input type="text" name="city" class="form-control" value="<?php echo e($_POST['city'] ?? ''); ?>">
                    </div>
                    <?php if ($role === 'parent'): ?>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Gender</label>
                        <select name="gender" class="form-select">
                            <option value="">Select</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <?php else: ?>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Location / Area</label>
                        <input type="text" name="location" class="form-control" value="<?php echo e($_POST['location'] ?? ''); ?>">
                    </div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label class="form-label">Address</label>
                    <textarea name="address" class="form-control" rows="2"><?php echo e($_POST['address'] ?? ''); ?></textarea>
                </div>

                <?php if ($role === 'hospital'): ?>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Brief about hospital facilities..."><?php echo e($_POST['description'] ?? ''); ?></textarea>
                </div>
                <?php endif; ?>

                <button type="submit" class="btn btn-primary w-100 py-2 mb-3">
                    <i class="fas fa-user-plus me-2"></i>Create Account
                </button>
            </form>

            <div class="text-center">
                <a href="login.php" class="small text-primary text-decoration-none">Already have an account? Sign In</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?php echo BASE_URL; ?>/assets/js/app.js?v=20261129"></script>
<script src="<?php echo BASE_URL; ?>/assets/js/animations.js?v=20261129"></script>
<?php if ($role === 'hospital'): ?>
<script src="<?php echo BASE_URL; ?>/assets/js/maps.js?v=20261129-osm"></script>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    <?php if (!empty($error)): ?>
    Swal.fire({
        icon: 'error',
        title: 'Registration Error',
        text: <?php echo json_encode($error); ?>,
        confirmButtonColor: '#2878D0'
    });
    <?php endif; ?>
    <?php if (!empty($success)): ?>
    Swal.fire({
        icon: 'success',
        title: 'Registration Submitted',
        text: <?php echo json_encode($success); ?>,
        confirmButtonColor: '#176B55'
    });
    <?php endif; ?>
});
</script>
</body>
</html>