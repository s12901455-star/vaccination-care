<?php
if (!defined('APP_NAME')) {
    require_once __DIR__ . '/../config/db.php';
}
$current_page = basename($_SERVER['PHP_SELF'], '.php');
$page_title = $page_title ?? APP_NAME;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
        try { var theme = localStorage.getItem('vaxcare-theme'); if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme; } catch (error) {}
    </script>
    <title><?php echo e($page_title); ?> | <?php echo e(APP_NAME); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>/assets/css/style.css?v=20261129-mobi" rel="stylesheet">
    <?php if (isset($extra_css)) echo $extra_css; ?>
</head>
<body class="bg-light<?php echo is_logged_in() && current_role() === 'admin' && $current_page === 'dashboard' ? ' admin-dashboard' : ''; ?>">
<?php if (is_logged_in()): ?>
<div class="wrapper d-flex">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="main-content flex-grow-1">
        <?php include __DIR__ . '/navbar.php'; ?>
        <main class="content-area p-3 p-md-4">
<?php else: ?>
<main>
<?php endif; ?>
