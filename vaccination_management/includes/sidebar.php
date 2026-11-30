<?php
$role = current_role();
$unread = get_unread_count(current_user_id());
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <a href="<?php echo BASE_URL; ?>/<?php echo $role; ?>/dashboard.php" class="brand d-flex align-items-center text-decoration-none">
            <div class="brand-icon">
                <i class="fas fa-syringe"></i>
            </div>
            <div class="brand-text">
                <span class="brand-name">VaxCare</span>
                <small class="brand-tagline d-none d-lg-block">Protecting Lives</small>
            </div>
        </a>
        <button class="sidebar-close d-lg-none" id="sidebarClose" type="button" aria-label="Close navigation">
            <i class="fas fa-times" aria-hidden="true"></i>
        </button>
    </div>

    <nav class="sidebar-nav">
        <?php if ($role === 'admin'): ?>
            <div class="nav-section">
                <span class="nav-section-title">Main</span>
                <a href="<?php echo BASE_URL; ?>/admin/dashboard.php" class="nav-link <?php echo $current_page === 'dashboard' ? 'active' : ''; ?>">
                    <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
                </a>
            </div>
            <div class="nav-section">
                <span class="nav-section-title">Management</span>
                <a href="<?php echo BASE_URL; ?>/admin/parents.php" class="nav-link <?php echo $current_page === 'parents' ? 'active' : ''; ?>">
                    <i class="fas fa-users"></i> <span>Manage Parents</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/admin/children.php" class="nav-link <?php echo $current_page === 'children' ? 'active' : ''; ?>">
                    <i class="fas fa-child"></i> <span>Manage Children</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/admin/hospitals.php" class="nav-link <?php echo $current_page === 'hospitals' ? 'active' : ''; ?>">
                    <i class="fas fa-hospital"></i> <span>Manage Hospitals</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/admin/vaccines.php" class="nav-link <?php echo $current_page === 'vaccines' ? 'active' : ''; ?>">
                    <i class="fas fa-syringe"></i> <span>Manage Vaccines</span>
                </a>
                <?php if (is_file(__DIR__ . '/../admin/doctors.php')): ?>
                <a href="<?php echo BASE_URL; ?>/admin/doctors.php" class="nav-link <?php echo $current_page === 'doctors' ? 'active' : ''; ?>">
                    <i class="fas fa-user-doctor"></i> <span>Manage Doctors</span>
                </a>
                <?php endif; ?>
            </div>
            <div class="nav-section">
                <span class="nav-section-title">Operations</span>
                <a href="<?php echo BASE_URL; ?>/admin/appointments.php" class="nav-link <?php echo $current_page === 'appointments' ? 'active' : ''; ?>">
                    <i class="fas fa-calendar-check"></i> <span>Appointment Requests</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/admin/schedule.php" class="nav-link <?php echo $current_page === 'schedule' ? 'active' : ''; ?>">
                    <i class="fas fa-calendar-alt"></i> <span>Vaccination Schedule</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/admin/reports.php" class="nav-link <?php echo $current_page === 'reports' ? 'active' : ''; ?>">
                    <i class="fas fa-chart-bar"></i> <span>Vaccination Reports</span>
                </a>
                <?php if (is_file(__DIR__ . '/../admin/billing.php')): ?>
                <a href="<?php echo BASE_URL; ?>/admin/billing.php" class="nav-link <?php echo $current_page === 'billing' ? 'active' : ''; ?>">
                    <i class="fas fa-file-invoice-dollar"></i> <span>Billing</span>
                </a>
                <?php endif; ?>
            </div>
            <div class="nav-section">
                <span class="nav-section-title">System</span>
                <a href="<?php echo BASE_URL; ?>/admin/notifications.php" class="nav-link <?php echo $current_page === 'notifications' ? 'active' : ''; ?>">
                    <i class="fas fa-bell"></i> <span>Notifications</span>
                    <?php if ($unread > 0): ?><span class="badge bg-danger ms-auto"><?php echo $unread; ?></span><?php endif; ?>
                </a>
                <a href="<?php echo BASE_URL; ?>/admin/settings.php" class="nav-link <?php echo $current_page === 'settings' ? 'active' : ''; ?>">
                    <i class="fas fa-cog"></i> <span>Settings</span>
                </a>
            </div>

        <?php elseif ($role === 'parent'): ?>
            <div class="nav-section">
                <span class="nav-section-title">Main</span>
                <a href="<?php echo BASE_URL; ?>/parent/dashboard.php" class="nav-link <?php echo $current_page === 'dashboard' ? 'active' : ''; ?>">
                    <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
                </a>
            </div>
            <div class="nav-section">
                <span class="nav-section-title">Children</span>
                <a href="<?php echo BASE_URL; ?>/parent/children.php" class="nav-link <?php echo $current_page === 'children' ? 'active' : ''; ?>">
                    <i class="fas fa-child"></i> <span>My Children</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/parent/add_child.php" class="nav-link <?php echo $current_page === 'add_child' ? 'active' : ''; ?>">
                    <i class="fas fa-plus-circle"></i> <span>Add Child</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/parent/schedule.php" class="nav-link <?php echo $current_page === 'schedule' ? 'active' : ''; ?>">
                    <i class="fas fa-calendar-alt"></i> <span>Vaccination Schedule</span>
                </a>
            </div>
            <div class="nav-section">
                <span class="nav-section-title">Appointments</span>
                <a href="<?php echo BASE_URL; ?>/parent/book.php" class="nav-link <?php echo $current_page === 'book' ? 'active' : ''; ?>">
                    <i class="fas fa-hospital"></i> <span>Book Hospital</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/parent/appointments.php" class="nav-link <?php echo $current_page === 'appointments' ? 'active' : ''; ?>">
                    <i class="fas fa-calendar-check"></i> <span>My Appointments</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/parent/history.php" class="nav-link <?php echo $current_page === 'history' ? 'active' : ''; ?>">
                    <i class="fas fa-history"></i> <span>Vaccination History</span>
                </a>
                <?php if (is_file(__DIR__ . '/../parent/billing.php')): ?>
                <a href="<?php echo BASE_URL; ?>/parent/billing.php" class="nav-link <?php echo $current_page === 'billing' ? 'active' : ''; ?>">
                    <i class="fas fa-file-invoice-dollar"></i> <span>Billing</span>
                </a>
                <?php endif; ?>
            </div>
            <div class="nav-section">
                <span class="nav-section-title">Account</span>
                <a href="<?php echo BASE_URL; ?>/parent/notifications.php" class="nav-link <?php echo $current_page === 'notifications' ? 'active' : ''; ?>">
                    <i class="fas fa-bell"></i> <span>Notifications</span>
                    <?php if ($unread > 0): ?><span class="badge bg-danger ms-auto"><?php echo $unread; ?></span><?php endif; ?>
                </a>
                <a href="<?php echo BASE_URL; ?>/parent/profile.php" class="nav-link <?php echo $current_page === 'profile' ? 'active' : ''; ?>">
                    <i class="fas fa-user"></i> <span>My Profile</span>
                </a>
            </div>

        <?php elseif ($role === 'hospital'): ?>
            <div class="nav-section">
                <span class="nav-section-title">Main</span>
                <a href="<?php echo BASE_URL; ?>/hospital/dashboard.php" class="nav-link <?php echo $current_page === 'dashboard' ? 'active' : ''; ?>">
                    <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
                </a>
            </div>
            <div class="nav-section">
                <span class="nav-section-title">Appointments</span>
                <a href="<?php echo BASE_URL; ?>/hospital/appointments.php" class="nav-link <?php echo $current_page === 'appointments' ? 'active' : ''; ?>">
                    <i class="fas fa-calendar-check"></i> <span>Appointment Requests</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/hospital/manage_appointments.php" class="nav-link <?php echo $current_page === 'manage_appointments' ? 'active' : ''; ?>">
                    <i class="fas fa-tasks"></i> <span>Manage Appointments</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/hospital/history.php" class="nav-link <?php echo $current_page === 'history' ? 'active' : ''; ?>">
                    <i class="fas fa-history"></i> <span>Vaccination History</span>
                </a>
            </div>
            <div class="nav-section">
                <span class="nav-section-title">Inventory</span>
                <a href="<?php echo BASE_URL; ?>/hospital/inventory.php" class="nav-link <?php echo $current_page === 'inventory' ? 'active' : ''; ?>">
                    <i class="fas fa-boxes"></i> <span>Vaccine Inventory</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/hospital/batches.php" class="nav-link <?php echo $current_page === 'batches' ? 'active' : ''; ?>">
                    <i class="fas fa-box"></i> <span>Vaccine Batches</span>
                </a>
                <?php if (is_file(__DIR__ . '/../hospital/doctors.php')): ?>
                <a href="<?php echo BASE_URL; ?>/hospital/doctors.php" class="nav-link <?php echo $current_page === 'doctors' ? 'active' : ''; ?>">
                    <i class="fas fa-user-doctor"></i> <span>Manage Doctors</span>
                </a>
                <?php endif; ?>
                <?php if (is_file(__DIR__ . '/../hospital/billing.php')): ?>
                <a href="<?php echo BASE_URL; ?>/hospital/billing.php" class="nav-link <?php echo $current_page === 'billing' ? 'active' : ''; ?>">
                    <i class="fas fa-file-invoice-dollar"></i> <span>Billing</span>
                </a>
                <?php endif; ?>
            </div>
            <div class="nav-section">
                <span class="nav-section-title">Account</span>
                <a href="<?php echo BASE_URL; ?>/hospital/profile.php" class="nav-link <?php echo $current_page === 'profile' ? 'active' : ''; ?>">
                    <i class="fas fa-hospital-user"></i> <span>Hospital Profile</span>
                </a>
                <a href="<?php echo BASE_URL; ?>/hospital/notifications.php" class="nav-link <?php echo $current_page === 'notifications' ? 'active' : ''; ?>">
                    <i class="fas fa-bell"></i> <span>Notifications</span>
                    <?php if ($unread > 0): ?><span class="badge bg-danger ms-auto"><?php echo $unread; ?></span><?php endif; ?>
                </a>
                <a href="<?php echo BASE_URL; ?>/hospital/reports.php" class="nav-link <?php echo $current_page === 'reports' ? 'active' : ''; ?>">
                    <i class="fas fa-chart-bar"></i> <span>Reports</span>
                </a>
            </div>
        <?php elseif ($role === 'doctor'): ?>
            <div class="nav-section">
                <span class="nav-section-title">Main</span>
                <a href="<?php echo BASE_URL; ?>/doctor/dashboard.php" class="nav-link <?php echo $current_page === 'dashboard' ? 'active' : ''; ?>">
                    <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
                </a>
                <?php if (is_file(__DIR__ . '/../doctor/profile.php')): ?>
                <a href="<?php echo BASE_URL; ?>/doctor/profile.php" class="nav-link <?php echo $current_page === 'profile' ? 'active' : ''; ?>">
                    <i class="fas fa-user"></i> <span>My Profile</span>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <a href="<?php echo BASE_URL; ?>/public/logout.php" class="nav-link logout-link" data-confirm="Are you sure you want to log out?">
            <i class="fas fa-sign-out-alt"></i> <span>Logout</span>
        </a>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>