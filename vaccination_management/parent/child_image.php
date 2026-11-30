<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');

$user_id = (int)current_user_id();
$child_id = (int)($_GET['id'] ?? 0);
$result = mysqli_query($conn, "SELECT c.profile_image FROM children c JOIN parents p ON p.id=c.parent_id WHERE c.id=$child_id AND p.user_id=$user_id AND c.status='active'");
$child = $result ? mysqli_fetch_assoc($result) : null;
$name = $child['profile_image'] ?? '';
if (!preg_match('/\A[a-f0-9]{32}\.(jpg|jpeg|png|webp)\z/', $name) || !function_exists('finfo_open')) {
    http_response_code(404);
    exit;
}
$dir = realpath(UPLOAD_PATH . 'children');
$path = realpath(UPLOAD_PATH . 'children/' . $name);
if (!$dir || !$path || dirname($path) !== $dir || !is_file($path)) {
    http_response_code(404);
    exit;
}
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = $finfo ? finfo_file($finfo, $path) : false;
if ($finfo) finfo_close($finfo);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline');
readfile($path);
