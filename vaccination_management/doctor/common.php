<?php
require_once __DIR__ . '/../includes/auth_check.php';

function doctor_post_text($key) {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
}

function doctor_post_id($key) {
    $value = doctor_post_text($key);
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
    return $id === false ? 0 : (int)$id;
}

function doctor_require_active_user($role) {
    global $conn;
    require_role($role);
    $id = (int)current_user_id();
    $role_sql = db_escape($role);
    $result = mysqli_query($conn, "SELECT id FROM users WHERE id=$id AND role='$role_sql' AND status='active'");
    if (!$result || !mysqli_fetch_assoc($result)) {
        http_response_code(403);
        exit('Your account is not authorized to use this page.');
    }
}

function doctor_flash($type, $message, $url) {
    $_SESSION['doctor_module_flash'] = ['type' => $type, 'message' => $message];
    header('Location: ' . $url);
    exit;
}

function doctor_take_flash() {
    $flash = $_SESSION['doctor_module_flash'] ?? null;
    unset($_SESSION['doctor_module_flash']);
    return $flash;
}
