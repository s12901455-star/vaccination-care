<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
if (is_logged_in()) {
    audit_log('LOGOUT', 'user', (int)current_user_id());
}
logout_user();
header('Location: login.php?logout=1');
exit;
?>
