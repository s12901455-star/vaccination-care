<?php
$role = current_role();
$user_id = current_user_id();
$unread = get_unread_count($user_id);

// Get display name
$display_name = 'User';
if ($role === 'admin') {
    $display_name = 'Administrator';
} elseif ($role === 'parent') {
    $res = mysqli_query($conn, "SELECT full_name FROM parents WHERE user_id = " . (int)$user_id);
    if ($row = mysqli_fetch_assoc($res)) $display_name = $row['full_name'];
} elseif ($role === 'hospital') {
    $res = mysqli_query($conn, "SELECT hospital_name FROM hospitals WHERE user_id = " . (int)$user_id);
    if ($row = mysqli_fetch_assoc($res)) $display_name = $row['hospital_name'];
}
?>
<header class="top-navbar">
    <div class="d-flex align-items-center justify-content-between w-100">
        <div class="d-flex align-items-center gap-3">
            <button class="btn btn-link sidebar-toggle d-lg-none p-0" id="sidebarToggle" type="button" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false">
                <i class="fas fa-bars fa-lg" aria-hidden="true"></i>
            </button>
            <div class="page-heading d-none d-md-block">
                <h5 class="mb-0 fw-semibold text-dark"><?php echo e($page_title ?? 'Dashboard'); ?></h5>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2 gap-md-3">
            <button class="theme-toggle dashboard-theme-toggle" type="button" aria-label="Dark theme" aria-pressed="false"><i class="fa-regular fa-moon" aria-hidden="true"></i></button>

            <?php if ($role !== 'doctor' || is_file(__DIR__ . '/../doctor/notifications.php')): ?>
            <div class="dropdown">
                <button class="btn btn-light position-relative notification-btn" type="button" data-bs-toggle="dropdown" aria-label="Notifications" aria-expanded="false">
                    <i class="fas fa-bell"></i>
                    <?php if ($unread > 0): ?>
                        <span class="notification-count">
                            <?php echo $unread > 9 ? '9+' : $unread; ?>
                        </span>
                    <?php endif; ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end notification-dropdown shadow border-0">
                    <li class="dropdown-header d-flex justify-content-between align-items-center">
                        <span>Notifications</span>
                        <?php if ($unread > 0): ?>
                            <a href="#" class="small text-primary mark-all-read" data-role="<?php echo e($role); ?>">Mark all read</a>
                        <?php endif; ?>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <div class="notification-list" style="max-height: 320px; overflow-y: auto;">
                        <?php
                        $nres = mysqli_query($conn, "SELECT * FROM notifications WHERE user_id = " . (int)$user_id . " ORDER BY created_at DESC LIMIT 8");
                        if (mysqli_num_rows($nres) === 0):
                        ?>
                            <li class="px-3 py-4 text-center text-muted small">No notifications yet</li>
                        <?php else:
                            while ($n = mysqli_fetch_assoc($nres)):
                        ?>
                            <li>
                                <a class="dropdown-item notification-item <?php echo $n['is_read'] ? '' : 'unread'; ?>" href="<?php echo BASE_URL; ?>/<?php echo $role; ?>/notifications.php">
                                    <div class="d-flex gap-2">
                                        <div class="notif-icon bg-<?php echo $n['type'] === 'success' ? 'success' : ($n['type'] === 'danger' ? 'danger' : ($n['type'] === 'warning' ? 'warning' : 'primary')); ?>">
                                            <i class="fas fa-<?php echo $n['type'] === 'success' ? 'check' : ($n['type'] === 'danger' ? 'times' : ($n['type'] === 'warning' ? 'exclamation' : 'info')); ?>"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="fw-semibold small"><?php echo e($n['title']); ?></div>
                                            <div class="text-muted small text-truncate" style="max-width: 220px;"><?php echo e($n['message']); ?></div>
                                            <div class="text-muted" style="font-size: 0.7rem;"><?php echo date('d M, H:i', strtotime($n['created_at'])); ?></div>
                                        </div>
                                    </div>
                                </a>
                            </li>
                        <?php endwhile; endif; ?>
                    </div>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item text-center small text-primary" href="<?php echo BASE_URL; ?>/<?php echo $role; ?>/notifications.php">View all</a></li>
                </ul>
            </div>

            <?php endif; ?>
            <div class="dropdown">
                <button class="btn btn-light d-flex align-items-center gap-2 profile-btn" type="button" data-bs-toggle="dropdown" aria-label="Account menu" aria-expanded="false">
                    <div class="avatar-sm bg-primary text-white rounded-circle d-flex align-items-center justify-content-center">
                        <?php echo strtoupper(substr($display_name, 0, 1)); ?>
                    </div>
                    <span class="d-none d-md-inline small fw-medium"><?php echo e($display_name); ?></span>
                    <i class="fas fa-chevron-down small d-none d-md-inline"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                    <li class="px-3 py-2">
                        <div class="fw-semibold"><?php echo e($display_name); ?></div>
                        <div class="text-muted small text-capitalize"><?php echo e($role); ?></div>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <?php if ($role === 'parent'): ?>
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/parent/profile.php"><i class="fas fa-user me-2"></i>My Profile</a></li>
                    <?php elseif ($role === 'hospital'): ?>
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/hospital/profile.php"><i class="fas fa-hospital me-2"></i>Hospital Profile</a></li>
                    <?php elseif ($role === 'doctor' && is_file(__DIR__ . '/../doctor/profile.php')): ?>
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/doctor/profile.php"><i class="fas fa-user me-2"></i>My Profile</a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item text-danger" href="<?php echo BASE_URL; ?>/public/logout.php" data-confirm="Are you sure you want to log out?"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </div>
</header>