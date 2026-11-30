<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/helpers.php';

requireLogin();
$pageTitle  = 'My Profile';
$activePage = 'profile.php';
$uid   = currentUserId();
$user  = currentUser();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['form_action'] ?? '';

    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone    = trim($_POST['phone']     ?? '');
        if (empty($fullName)) { $error = 'Name is required.'; }
        else {
            $photo = $user['profile_photo'];
            if (!empty($_FILES['photo']['name'])) {
                $up = uploadFile($_FILES['photo'], 'avatars');
                if (!$up['success']) { $error = $up['error']; }
                else { $photo = $up['filename']; }
            }
            if (!$error) {
                db()->execute("UPDATE users SET full_name=?,phone=?,profile_photo=? WHERE id=?",[$fullName,$phone,$photo,$uid]);
                $_SESSION['full_name'] = $fullName;
                logActivity('Update Profile');
                redirect(APP_URL.'/profile.php','Profile updated.');
            }
        }
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (!password_verify($current,$user['password'])) { $error = 'Current password is incorrect.'; }
        elseif (strlen($new) < 6) { $error = 'New password must be at least 6 characters.'; }
        elseif ($new !== $confirm) { $error = 'Passwords do not match.'; }
        else {
            db()->execute("UPDATE users SET password=? WHERE id=?",[password_hash($new,PASSWORD_BCRYPT),$uid]);
            logActivity('Change Password');
            redirect(APP_URL.'/profile.php','Password changed successfully.');
        }
    }
}

$dept = $user['department_id'] ? db()->fetchOne("SELECT name FROM departments WHERE id=?",[$user['department_id']]) : null;

require_once __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <h1><i class="bi bi-person-circle" style="color:var(--primary-light);margin-right:8px"></i>My Profile</h1>
  <p>Manage your account information</p>
</div>
<?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i><?= e($error) ?></div><?php endif; ?>

<div class="grid grid-2">
  <!-- Profile Info -->
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-person"></i> Account Details</div></div>
    <div class="card-body">
      <!-- Avatar display -->
      <div style="text-align:center;margin-bottom:20px">
        <div style="width:80px;height:80px;border-radius:50%;background:var(--primary);display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:700;color:white;margin:0 auto 10px;overflow:hidden">
          <?php if ($user['profile_photo']): ?>
          <img src="<?= e(UPLOAD_URL.$user['profile_photo']) ?>" style="width:100%;height:100%;object-fit:cover" alt="">
          <?php else: ?>
          <?= strtoupper(substr($user['full_name'],0,2)) ?>
          <?php endif; ?>
        </div>
        <div style="font-size:15px;font-weight:700"><?= e($user['full_name']) ?></div>
        <div style="font-size:12px;color:var(--text-muted)"><?= e(roleLabel($user['role'])) ?></div>
        <?php if ($dept): ?><div style="font-size:12px;color:var(--text-secondary)"><?= e($dept['name']) ?></div><?php endif; ?>
      </div>
      <form method="POST" enctype="multipart/form-data">
        <?= csrfInput() ?>
        <input type="hidden" name="form_action" value="update_profile">
        <div class="form-group">
          <label class="form-label">Full Name *</label>
          <input type="text" name="full_name" class="form-control" required value="<?= e($user['full_name']) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Email</label>
          <input type="email" class="form-control" value="<?= e($user['email']) ?>" disabled style="background:#f8fafc">
          <div class="form-hint">Email cannot be changed. Contact admin.</div>
        </div>
        <div class="form-group">
          <label class="form-label">Phone</label>
          <input type="text" name="phone" class="form-control" value="<?= e($user['phone']??'') ?>" placeholder="+1234567890">
        </div>
        <?php if ($user['role'] === 'student' && $user['reg_number']): ?>
        <div class="form-group">
          <label class="form-label">Registration Number</label>
          <input type="text" class="form-control" value="<?= e($user['reg_number']) ?>" disabled style="background:#f8fafc">
        </div>
        <?php endif; ?>
        <div class="form-group">
          <label class="form-label">Profile Photo</label>
          <input type="file" name="photo" class="form-control" accept="image/*">
        </div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Save Changes</button>
      </form>
    </div>
  </div>

  <!-- Change Password -->
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-lock"></i> Change Password</div></div>
    <div class="card-body">
      <form method="POST">
        <?= csrfInput() ?>
        <input type="hidden" name="form_action" value="change_password">
        <div class="form-group">
          <label class="form-label">Current Password *</label>
          <input type="password" name="current_password" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">New Password *</label>
          <input type="password" name="new_password" class="form-control" required minlength="6">
          <div class="form-hint">Minimum 6 characters</div>
        </div>
        <div class="form-group">
          <label class="form-label">Confirm New Password *</label>
          <input type="password" name="confirm_password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-outline-primary"><i class="bi bi-lock-fill"></i> Change Password</button>
      </form>
    </div>

    <!-- Account info card -->
    <div class="card-footer">
      <div style="font-size:12px;color:var(--text-muted)">
        <div style="margin-bottom:4px"><strong>Role:</strong> <?= e(roleLabel($user['role'])) ?></div>
        <div style="margin-bottom:4px"><strong>Member since:</strong> <?= fdate($user['created_at'],'d M Y') ?></div>
        <div><strong>Status:</strong> <?= $user['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-danger">Inactive</span>' ?></div>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
