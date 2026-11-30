<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all') {
    mysqli_query($conn, "UPDATE notifications SET is_read=1 WHERE user_id=" . current_user_id());
}
echo 'ok';
?>