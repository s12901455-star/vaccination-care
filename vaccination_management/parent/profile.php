<?php
session_start();
require_once __DIR__ . '/../includes/auth_check.php';
require_role('parent');
$page_title = 'My Profile';

$user_id = current_user_id();
$parent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT p.*, u.email FROM parents p JOIN users u ON p.user_id=u.id WHERE p.user_id=$user_id"));

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = db_escape($_POST['full_name'] ?? '');
    $phone = db_escape($_POST['phone'] ?? '');
    $city = db_escape($_POST['city'] ?? '');
    $address = db_escape($_POST['address'] ?? '');
    mysqli_query($conn, "UPDATE parents SET full_name='$name', phone='$phone', city='$city', address='$address' WHERE user_id=$user_id");
    $msg = 'Profile updated successfully.';
    $parent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT p.*, u.email FROM parents p JOIN users u ON p.user_id=u.id WHERE p.user_id=$user_id"));
}

include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">My Profile</div>
            <div class="card-body">
                <?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" class="form-control" value="<?php echo e($parent['full_name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" value="<?php echo e($parent['email']); ?>" disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" class="form-control" value="<?php echo e($parent['phone']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">City</label>
                        <input type="text" name="city" class="form-control" value="<?php echo e($parent['city'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea name="address" class="form-control" rows="2"><?php echo e($parent['address'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>