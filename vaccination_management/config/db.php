<?php
/**
 * Database Configuration - Vaccination Management System
 * Uses MySQLi (no PDO)
 */

define('DB_HOST', getenv('VAXCARE_DB_HOST') ?: 'localhost');
define('DB_USER', getenv('VAXCARE_DB_USER') ?: 'root');
define('DB_PASS', getenv('VAXCARE_DB_PASS') ?: '');
define('DB_NAME', getenv('VAXCARE_DB_NAME') ?: 'vaccination_management');
define('DB_CHARSET', 'utf8mb4');

// Application settings
define('APP_NAME', 'VAXCARE');
define('APP_TAGLINE', 'Protecting Every Life, One Vaccination at a Time.');
define('APP_TIMEZONE', 'Asia/Karachi');
define('BASE_URL', getenv('VAXCARE_BASE_URL') ?: '/vaccination_management');
define('UPLOAD_PATH', __DIR__ . '/../uploads/');

// Google Maps (browser key — set VAXCARE_GOOGLE_MAPS_API_KEY env var; restrict by HTTP referrer + Maps/Places/Geocoding APIs)
// Never commit a production unrestricted key. Leave empty for graceful fallback (manual address entry).
define('GOOGLE_MAPS_API_KEY', getenv('VAXCARE_GOOGLE_MAPS_API_KEY') ?: '');

date_default_timezone_set(APP_TIMEZONE);

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)(getenv('VAXCARE_DB_PORT') ?: 3306), getenv('VAXCARE_DB_SOCKET') ?: null);

if (!$conn) {
    // Never show raw errors in production; for demo we log and show friendly message
    error_log('Database connection failed: ' . mysqli_connect_error());
    die('Unable to connect to the database. Please try again later.');
}

mysqli_set_charset($conn, DB_CHARSET);

/**
 * Helper: escape string for MySQLi
 */
function db_escape($value) {
    global $conn;
    return mysqli_real_escape_string($conn, trim($value));
}

/**
 * Helper: safe output
 */
function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Generate unique booking ID
 */
function generate_booking_id() {
    return 'VMS-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
}

/**
 * Centralized password policy (min 8 chars; encourage complexity)
 */
function password_policy_ok($password) {
    if (!is_string($password)) return false;
    $len = strlen($password);
    return $len >= 8 && $len <= 72 && strpos($password, "\0") === false;
}

function password_policy_message() {
    return 'Password must be 8–72 characters.';
}

/**
 * Safe integer ID from input
 */
function int_id($value, $min = 1) {
    $v = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => 2147483647]]);
    return $v === false ? 0 : (int)$v;
}

/**
 * Begin transaction helper
 */
function db_begin() {
    global $conn;
    return mysqli_begin_transaction($conn);
}

function db_commit() {
    global $conn;
    return mysqli_commit($conn);
}

function db_rollback() {
    global $conn;
    return mysqli_rollback($conn);
}

/**
 * Query helper that throws on failure (for transaction blocks)
 */
function db_query($sql) {
    global $conn;
    $result = mysqli_query($conn, $sql);
    if ($result === false) {
        error_log('MySQLi error: ' . mysqli_error($conn) . ' | SQL: ' . substr($sql, 0, 500));
        throw new RuntimeException('Database query failed.');
    }
    return $result;
}

/**
 * Client IP for audit / rate limit
 */
function client_ip() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}
?>