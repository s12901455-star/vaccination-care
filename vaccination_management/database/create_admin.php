<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command-line access only.');
}

if (!function_exists('stream_isatty') || !stream_isatty(STDIN)) {
    fwrite(STDERR, "Run this command interactively in a terminal.\n");
    exit(1);
}

if (!extension_loaded('mysqli')) {
    fwrite(STDERR, "The PHP mysqli extension is required.\n");
    exit(1);
}

function read_input($prompt, $secret = false) {
    fwrite(STDOUT, $prompt);
    $hidden = false;
    if ($secret && DIRECTORY_SEPARATOR !== '\\' && function_exists('exec')) {
        @exec('stty -echo 2>/dev/null', $output, $status);
        $hidden = $status === 0;
    }
    if ($secret && !$hidden) {
        fwrite(STDOUT, "[input will be visible] ");
    }
    try {
        $value = fgets(STDIN);
    } finally {
        if ($hidden) {
            @exec('stty echo 2>/dev/null');
            fwrite(STDOUT, "\n");
        }
    }
    if ($value === false) {
        fwrite(STDERR, "Input ended; no account was created.\n");
        exit(1);
    }
    return rtrim($value, "\r\n");
}

$email = trim(read_input('Admin email: '));
if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Enter a valid email of at most 150 bytes.\n");
    exit(1);
}

$password = read_input('Password (12–72 bytes): ', true);
$confirmation = read_input('Confirm password: ', true);
if (strlen($password) < 12 || strlen($password) > 72 || strpos($password, "\0") !== false) {
    fwrite(STDERR, "Password must be 12–72 bytes and contain no NUL characters.\n");
    exit(1);
}
if (!hash_equals($password, $confirmation)) {
    fwrite(STDERR, "Passwords do not match.\n");
    exit(1);
}
unset($confirmation);

try {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    unset($password);
    if ($hash === false) {
        throw new RuntimeException();
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = @mysqli_connect(
        getenv('VAXCARE_DB_HOST') ?: 'localhost',
        getenv('VAXCARE_DB_USER') ?: 'root',
        getenv('VAXCARE_DB_PASS') ?: '',
        getenv('VAXCARE_DB_NAME') ?: 'vaccination_management',
        (int)(getenv('VAXCARE_DB_PORT') ?: 3306),
        getenv('VAXCARE_DB_SOCKET') ?: null
    );
    if (!$conn || !mysqli_set_charset($conn, 'utf8mb4')) {
        throw new RuntimeException();
    }
    $email_sql = mysqli_real_escape_string($conn, $email);
    $hash_sql = mysqli_real_escape_string($conn, $hash);
    if (!mysqli_query($conn, "INSERT INTO users (email, password, role, status) VALUES ('$email_sql', '$hash_sql', 'admin', 'active')")) {
        if (mysqli_errno($conn) === 1062) {
            fwrite(STDERR, "That email is already registered; no account was created.\n");
            exit(1);
        }
        throw new RuntimeException();
    }
    mysqli_close($conn);
    fwrite(STDOUT, "Admin account created.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, "Unable to create the account. Check database configuration and schema.\n");
    exit(1);
}
