<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('hospital');
$page_title = 'Hospital Profile';

$user_id = current_user_id();
$h = mysqli_fetch_assoc(mysqli_query($conn, "SELECT h.*, u.email FROM hospitals h JOIN users u ON h.user_id=u.id WHERE h.user_id=$user_id"));

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = db_escape($_POST['hospital_name'] ?? '');
    $phone = db_escape($_POST['phone'] ?? '');
    $city = db_escape($_POST['city'] ?? '');
    $address = db_escape($_POST['address'] ?? '');
    $location = db_escape($_POST['location'] ?? '');
    $desc = db_escape($_POST['description'] ?? '');
    $start = db_escape($_POST['working_hours_start'] ?? '09:00');
    $end = db_escape($_POST['working_hours_end'] ?? '17:00');
    mysqli_query($conn, "UPDATE hospitals SET hospital_name='$name', phone='$phone', city='$city', address='$address', location='$location', description='$desc', working_hours_start='$start', working_hours_end='$end' WHERE user_id=$user_id");
    $msg = 'Profile updated.';
    $h = mysqli_fetch_assoc(mysqli_query($conn, "SELECT h.*, u.email FROM hospitals h JOIN users u ON h.user_id=u.id WHERE h.user_id=$user_id"));
}

$extra_js = '<script src="' . BASE_URL . '/assets/js/maps.js?v=20261129-osm"></script>';

include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center page-enter">
    <div class="col-lg-8">
        <div class="card glass-card">
            <div class="card-header d-flex align-items-center gap-2">
                <i class="fas fa-hospital text-primary"></i>
                <span>Hospital Profile</span>
            </div>
            <div class="card-body">
                <?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Hospital Name</label>
                        <input type="text" name="hospital_name" class="form-control" value="<?php echo e($h['hospital_name']); ?>" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" value="<?php echo e($h['email']); ?>" disabled>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" value="<?php echo e($h['phone']); ?>" required>
                        </div>
                    </div>

                    <!-- Interactive Google Maps location picker -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><i class="fas fa-map-marker-alt text-primary me-1"></i> Hospital Location</label>
                        <p class="text-muted small mb-2">Search, click the map, or drag the marker. Address fields update automatically from the selected pin.</p>
                        <div class="map-picker-container" data-vaxcare-map-picker>
                            <div class="map-fallback-notice" style="display:none;"></div>
                            <div class="map-search-bar">
                                <input type="text" class="form-control map-search-input" placeholder="Search hospital, area or address…" autocomplete="off">
                                <button type="button" class="btn btn-primary btn-current-location" title="Use my current location">
                                    <i class="fas fa-location-crosshairs"></i> Current
                                </button>
                            </div>
                            <div class="map-canvas" role="application" aria-label="Hospital location map"></div>
                            <div class="location-preview-card location-preview" style="display:none; margin: 0.75rem;">
                                <div class="preview-label">Selected address</div>
                                <div class="preview-address"></div>
                                <button type="button" class="btn btn-teal btn-sm mt-2 btn-confirm-location">
                                    <i class="fas fa-check me-1"></i> Confirm Location
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">City</label>
                            <input type="text" name="city" class="form-control" value="<?php echo e($h['city']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Location / Area</label>
                            <input type="text" name="location" class="form-control" value="<?php echo e($h['location'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea name="address" class="form-control" rows="2"><?php echo e($h['address']); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2"><?php echo e($h['description'] ?? ''); ?></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Working Hours Start</label>
                            <input type="time" name="working_hours_start" class="form-control" value="<?php echo e(substr($h['working_hours_start'],0,5)); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Working Hours End</label>
                            <input type="time" name="working_hours_end" class="form-control" value="<?php echo e(substr($h['working_hours_end'],0,5)); ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-ripple">
                        <i class="fas fa-save me-1"></i> Save Changes
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
