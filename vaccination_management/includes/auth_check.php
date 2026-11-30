<?php
/**
 * Authentication & Role-based Access Control
 */
if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/db.php';

/**
 * Check if user is logged in
 */
function is_logged_in() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

/**
 * Require login, redirect to login if not
 */
function require_login() {
    global $conn;
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . '/public/login.php');
        exit;
    }
    $id = (int)$_SESSION['user_id'];
    $result = mysqli_query($conn, "SELECT role, status FROM users WHERE id=$id LIMIT 1");
    $user = $result ? mysqli_fetch_assoc($result) : null;
    $valid = $user && $user['status'] === 'active' && $user['role'] === $_SESSION['role'];
    if ($valid && $user['role'] === 'hospital') {
        $hospital = mysqli_query($conn, "SELECT id FROM hospitals WHERE user_id=$id AND is_approved=1 LIMIT 1");
        $valid = $hospital && mysqli_num_rows($hospital) === 1;
    }
    if (!$valid) {
        logout_user();
        header('Location: ' . BASE_URL . '/public/login.php');
        exit;
    }
}

/**
 * Require specific role
 */
function require_role($roles) {
    require_login();
    if (!is_array($roles)) {
        $roles = [$roles];
    }
    if (!in_array($_SESSION['role'], $roles)) {
        // Redirect to appropriate dashboard
        switch ($_SESSION['role']) {
            case 'admin':
                header('Location: ' . BASE_URL . '/admin/dashboard.php');
                break;
            case 'parent':
                header('Location: ' . BASE_URL . '/parent/dashboard.php');
                break;
            case 'hospital':
                header('Location: ' . BASE_URL . '/hospital/dashboard.php');
                break;
            case 'doctor':
                header('Location: ' . BASE_URL . '/doctor/dashboard.php');
                break;
            default:
                header('Location: ' . BASE_URL . '/public/login.php');
        }
        exit;
    }
}

/**
 * Get current user ID
 */
function current_user_id() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current role
 */
function current_role() {
    return $_SESSION['role'] ?? null;
}

/**
 * Logout helper
 */
function logout_user() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Create notification
 */
function create_notification($user_id, $title, $message, $type = 'info', $related_id = null, $related_type = null) {
    global $conn;
    $user_id = (int)$user_id;
    $title = db_escape($title);
    $message = db_escape($message);
    $type = db_escape($type);
    $related_id = $related_id ? (int)$related_id : 'NULL';
    $related_type = $related_type ? "'" . db_escape($related_type) . "'" : 'NULL';

    $sql = "INSERT INTO notifications (user_id, title, message, type, related_id, related_type) 
            VALUES ($user_id, '$title', '$message', '$type', $related_id, $related_type)";
    return mysqli_query($conn, $sql);
}

/**
 * Get unread notification count
 */
function get_unread_count($user_id) {
    global $conn;
    $user_id = (int)$user_id;
    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM notifications WHERE user_id = $user_id AND is_read = 0");
    $row = mysqli_fetch_assoc($result);
    return (int)($row['cnt'] ?? 0);
}

/**
 * Calculate age in months from DOB
 */
function age_in_months($dob) {
    $birth = new DateTime($dob);
    $now = new DateTime('now', new DateTimeZone(APP_TIMEZONE));
    $diff = $now->diff($birth);
    return ($diff->y * 12) + $diff->m;
}

/**
 * Format remaining time for countdown
 */
function get_countdown_status($target_date, $is_completed = false, $target_time = '23:59:59') {
    if ($is_completed) {
        return ['status' => 'completed', 'label' => 'Completed', 'days' => 0, 'hours' => 0, 'minutes' => 0];
    }

    $now = new DateTime('now', new DateTimeZone(APP_TIMEZONE));
    $target = new DateTime($target_date . ' ' . $target_time, new DateTimeZone(APP_TIMEZONE));

    if ($target < $now) {
        $diff = $now->diff($target);
        return [
            'status' => 'overdue',
            'label' => 'Overdue',
            'days' => $diff->days,
            'hours' => $diff->h,
            'minutes' => $diff->i
        ];
    }

    $diff = $now->diff($target);
    $days = $diff->days;
    $hours = $diff->h;
    $minutes = $diff->i;

    if ($days == 0) {
        $status = 'today';
        $label = 'Today';
    } elseif ($days == 1) {
        $status = 'tomorrow';
        $label = 'Tomorrow';
    } elseif ($days <= 7) {
        $status = 'approaching';
        $label = 'Approaching';
    } else {
        $status = 'upcoming';
        $label = 'Upcoming';
    }

    return [
        'status' => $status,
        'label' => $label,
        'days' => $days,
        'hours' => $hours,
        'minutes' => $minutes
    ];
}


/**
 * Audit log — returns true on success. Does not suppress failures for critical callers.
 */
function audit_log($action, $target_type = null, $target_id = null, $old_value = null, $new_value = null) {
    global $conn;
    $user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 'NULL';
    $role = isset($_SESSION['role']) ? "'" . db_escape($_SESSION['role']) . "'" : 'NULL';
    $action_sql = db_escape($action);
    $target_type_sql = $target_type ? "'" . db_escape($target_type) . "'" : 'NULL';
    $target_id_sql = $target_id !== null ? (int)$target_id : 'NULL';
    $old_sql = $old_value !== null ? "'" . db_escape(is_string($old_value) ? $old_value : json_encode($old_value)) . "'" : 'NULL';
    $new_sql = $new_value !== null ? "'" . db_escape(is_string($new_value) ? $new_value : json_encode($new_value)) . "'" : 'NULL';
    $ip = "'" . db_escape(client_ip()) . "'";
    $ua = "'" . db_escape(substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250)) . "'";
    $sql = "INSERT INTO audit_logs (user_id, role, action, target_type, target_id, old_value, new_value, ip_address, user_agent)
            VALUES ($user_id, $role, '$action_sql', $target_type_sql, $target_id_sql, $old_sql, $new_sql, $ip, $ua)";
    $ok = mysqli_query($conn, $sql);
    if (!$ok) {
        error_log('Audit log failed: ' . mysqli_error($conn) . ' action=' . $action);
    }
    return (bool)$ok;
}

/**
 * Atomic rate limit using INSERT ... ON DUPLICATE KEY UPDATE style logic.
 * Returns true if allowed, false if exceeded.
 * Periodically cleans old windows.
 */
function rate_limit_check($key, $max = 10, $window_seconds = 900) {
    global $conn;
    $key = db_escape(substr($key, 0, 120));
    $now = date('Y-m-d H:i:s');
    $window_seconds = (int)$window_seconds;
    $max = (int)$max;

    // Occasional cleanup of stale keys (1 in 50)
    if (mt_rand(1, 50) === 1) {
        $cutoff = date('Y-m-d H:i:s', time() - max(3600, $window_seconds * 4));
        mysqli_query($conn, "DELETE FROM rate_limits WHERE window_start < '$cutoff'");
    }

    $started = false;
    try {
        if (!mysqli_begin_transaction($conn)) {
            return true; // fail open for availability if TX unavailable
        }
        $started = true;
        $res = mysqli_query($conn, "SELECT id, attempts, window_start FROM rate_limits WHERE rate_key='$key' LIMIT 1 FOR UPDATE");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        if (!$row) {
            mysqli_query($conn, "INSERT INTO rate_limits (rate_key, attempts, window_start) VALUES ('$key', 1, '$now')");
            mysqli_commit($conn);
            return true;
        }
        $elapsed = time() - strtotime($row['window_start']);
        if ($elapsed > $window_seconds) {
            mysqli_query($conn, "UPDATE rate_limits SET attempts=1, window_start='$now' WHERE id=" . (int)$row['id']);
            mysqli_commit($conn);
            return true;
        }
        if ((int)$row['attempts'] >= $max) {
            mysqli_commit($conn);
            return false;
        }
        mysqli_query($conn, "UPDATE rate_limits SET attempts=attempts+1 WHERE id=" . (int)$row['id']);
        mysqli_commit($conn);
        return true;
    } catch (Throwable $e) {
        if ($started) {
            mysqli_rollback($conn);
        }
        error_log('rate_limit_check error: ' . $e->getMessage());
        return true;
    }
}

/**
 * Unified appointment datetime: always use appointment_date + appointment_time.
 * Missing time defaults to 00:00:00 for "has started?" and 23:59:59 for "still upcoming?" only via explicit param.
 */
function appointment_datetime($date, $time = null, $default_time = '00:00:00') {
    $t = ($time !== null && $time !== '') ? $time : $default_time;
    return new DateTime($date . ' ' . $t, new DateTimeZone(APP_TIMEZONE));
}

function appointment_datetime_status($date, $time, $status = null) {
    if (in_array($status, ['completed', 'missed', 'cancelled', 'rejected'], true)) {
        return $status;
    }
    $now = new DateTime('now', new DateTimeZone(APP_TIMEZONE));
    $target = appointment_datetime($date, $time, '00:00:00');
    if ($target > $now) {
        return 'upcoming';
    }
    return 'overdue';
}

function appointment_can_complete_or_miss($date, $time) {
    $now = new DateTime('now', new DateTimeZone(APP_TIMEZONE));
    $target = appointment_datetime($date, $time, '00:00:00');
    return $target <= $now;
}

/**
 * Next due date from configured schedules + vaccine totals.
 * Prefer next schedule row; else vaccine.dose_interval_days if next dose exists.
 * Returns NULL if no next dose configured.
 */
function calculate_next_due_date($vaccine_id, $dose_number, $vaccination_date, $child_dob = null) {
    global $conn;
    $vaccine_id = (int)$vaccine_id;
    $dose_number = (int)$dose_number;
    $next_dose = $dose_number + 1;

    $sched = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT dose_number, recommended_age_months, min_age_days, max_age_days, is_active
         FROM vaccine_schedules
         WHERE vaccine_id=$vaccine_id AND dose_number=$next_dose AND (is_active=1 OR is_active IS NULL)
         LIMIT 1"));

    $vax = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT total_doses, dose_interval_days FROM vaccines WHERE id=$vaccine_id LIMIT 1"));
    if (!$vax) {
        return null;
    }
    $total = (int)$vax['total_doses'];
    if ($next_dose > $total && !$sched) {
        return null;
    }
    if (!$sched && $next_dose > $total) {
        return null;
    }

    // If schedule exists and child DOB known, prefer recommended age from birth
    if ($sched && $child_dob) {
        try {
            $birth = new DateTime($child_dob, new DateTimeZone(APP_TIMEZONE));
            $months = (int)$sched['recommended_age_months'];
            if ($months > 0) {
                $birth->modify("+{$months} months");
                return $birth->format('Y-m-d');
            }
            $min_days = (int)($sched['min_age_days'] ?? 0);
            if ($min_days > 0) {
                $birth->modify("+{$min_days} days");
                return $birth->format('Y-m-d');
            }
        } catch (Exception $e) {
            // fall through to interval
        }
    }

    // Interval from vaccine config
    $interval = (int)($vax['dose_interval_days'] ?? 0);
    if ($interval < 1) {
        // If schedule has min_age_days difference from previous dose schedule, use that
        if ($sched && isset($sched['min_age_days'])) {
            $prev = mysqli_fetch_assoc(mysqli_query($conn,
                "SELECT min_age_days FROM vaccine_schedules WHERE vaccine_id=$vaccine_id AND dose_number=$dose_number LIMIT 1"));
            $prev_min = (int)($prev['min_age_days'] ?? 0);
            $interval = max(1, (int)$sched['min_age_days'] - $prev_min);
        } else {
            return null; // no valid interval → no next due invented
        }
    }

    try {
        $dt = new DateTime($vaccination_date, new DateTimeZone(APP_TIMEZONE));
        $dt->modify("+{$interval} days");
        return $dt->format('Y-m-d');
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Sync inventory from non-expired batches with quantity > 0.
 * Uses hospital's low_stock_threshold when present.
 */
function sync_inventory_from_batches($hospital_id, $vaccine_id) {
    global $conn;
    $hospital_id = (int)$hospital_id;
    $vaccine_id = (int)$vaccine_id;
    $today = date('Y-m-d');
    $sum = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COALESCE(SUM(quantity),0) AS qty FROM vaccine_batches
         WHERE hospital_id=$hospital_id AND vaccine_id=$vaccine_id AND expiry_date >= '$today' AND quantity > 0"));
    $qty = (int)($sum['qty'] ?? 0);
    $exists = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT id, low_stock_threshold FROM vaccine_inventory WHERE hospital_id=$hospital_id AND vaccine_id=$vaccine_id LIMIT 1"));
    $available = $qty > 0 ? 1 : 0;
    if ($exists) {
        $id = (int)$exists['id'];
        $ok = mysqli_query($conn, "UPDATE vaccine_inventory SET quantity=$qty, is_available=$available, last_updated=NOW() WHERE id=$id");
        return $ok ? $qty : false;
    }
    $ok = mysqli_query($conn, "INSERT INTO vaccine_inventory (hospital_id, vaccine_id, quantity, is_available)
        VALUES ($hospital_id, $vaccine_id, $qty, $available)");
    return $ok ? $qty : false;
}

/**
 * Refresh batch status using inventory low_stock_threshold when available.
 */
function refresh_batch_status($batch_id) {
    global $conn;
    $batch_id = (int)$batch_id;
    $b = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT b.quantity, b.expiry_date, b.hospital_id, b.vaccine_id,
                COALESCE(i.low_stock_threshold, 10) AS threshold
         FROM vaccine_batches b
         LEFT JOIN vaccine_inventory i ON i.hospital_id=b.hospital_id AND i.vaccine_id=b.vaccine_id
         WHERE b.id=$batch_id LIMIT 1"));
    if (!$b) return false;
    $today = date('Y-m-d');
    $threshold = max(0, (int)$b['threshold']);
    if ($b['expiry_date'] < $today) {
        $status = 'expired';
    } elseif ((int)$b['quantity'] <= 0) {
        $status = 'out_of_stock';
    } elseif ((int)$b['quantity'] <= $threshold) {
        $status = 'low_stock';
    } else {
        $status = 'available';
    }
    return (bool)mysqli_query($conn, "UPDATE vaccine_batches SET status='$status' WHERE id=$batch_id");
}

/**
 * Check hospital working hours for a given date/time.
 * Returns true if booking is allowed (or no hours configured = allow).
 */
function hospital_accepts_booking($hospital_id, $date, $time) {
    global $conn;
    $hospital_id = (int)$hospital_id;
    $dow = (int)date('w', strtotime($date)); // 0=Sun
    $row = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT open_time, close_time, is_closed FROM hospital_working_hours
         WHERE hospital_id=$hospital_id AND day_of_week=$dow LIMIT 1"));
    if (!$row) {
        // Fallback: hospital default working hours
        $h = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT working_hours_start, working_hours_end FROM hospitals WHERE id=$hospital_id LIMIT 1"));
        if (!$h || !$h['working_hours_start'] || !$h['working_hours_end']) {
            return true; // no config → allow
        }
        return $time >= $h['working_hours_start'] && $time <= $h['working_hours_end'];
    }
    if ((int)$row['is_closed'] === 1) {
        return false;
    }
    if (!$row['open_time'] || !$row['close_time']) {
        return true;
    }
    return $time >= $row['open_time'] && $time <= $row['close_time'];
}
