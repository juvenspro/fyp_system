<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'Manage Users';
$activePage = 'users.php';
$error = '';

$filterRole = $_GET['role'] ?? '';
$action     = $_GET['action'] ?? 'list';
$editId     = (int)($_GET['id'] ?? 0);

// ============================================================
// Handle POST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form submission.';
    } else {
        $postAction = $_POST['form_action'] ?? '';
        $fullName   = trim($_POST['full_name'] ?? '');
        $email      = strtolower(trim($_POST['email'] ?? ''));
        $phone      = trim($_POST['phone'] ?? '');
        $role       = $_POST['role'] ?? '';
        $password   = $_POST['password'] ?? '';
        $isActive   = isset($_POST['is_active']) ? 1 : 0;
        $deptIds    = $_POST['department_ids'] ?? []; // array for HoD (can lead multiple)
        $campusId   = (int)($_POST['campus_id'] ?? 0);

        // Admin can only register hod or supervisor
        if (!in_array($role, ['hod', 'supervisor'])) {
            $error = 'Admin can only register Heads of Department and Supervisors.';
        } elseif (empty($fullName) || empty($email)) {
            $error = 'Full name and email are required.';
        } elseif ($postAction === 'create' && empty($password)) {
            $error = 'Password is required.';
        } elseif (empty($deptIds)) {
            $error = 'Please select at least one department.';
        } else {

            if ($postAction === 'create') {
                if (db()->count("SELECT COUNT(*) FROM users WHERE email = ?", [$email])) {
                    $error = 'This email is already registered.';
                } else {
                    db()->beginTransaction();
                    try {
                        $hash = password_hash($password, PASSWORD_BCRYPT);
                        // For primary campus_id and department_id on user record — use first selection
                        $primaryDeptId = (int)$deptIds[0];
                        $primaryDept   = db()->fetchOne("SELECT campus_id FROM departments WHERE id = ?", [$primaryDeptId]);
                        $primaryCampus = $primaryDept ? (int)$primaryDept['campus_id'] : 0;

                        db()->execute(
                            "INSERT INTO users (full_name, email, password, role, campus_id, department_id, phone, is_active)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                            [$fullName, $email, $hash, $role, $primaryCampus, $primaryDeptId, $phone, $isActive]
                        );
                        $userId = db()->lastInsertId();

                        // Link to departments
                        foreach ($deptIds as $dId) {
                            $dId  = (int)$dId;
                            $dept = db()->fetchOne("SELECT campus_id FROM departments WHERE id = ?", [$dId]);
                            if (!$dept) continue;

                            if ($role === 'hod') {
                                db()->execute(
                                    "INSERT IGNORE INTO hod_departments (hod_id, department_id, campus_id)
                                     VALUES (?, ?, ?)",
                                    [$userId, $dId, $dept['campus_id']]
                                );
                            } else {
                                db()->execute(
                                    "INSERT IGNORE INTO supervisor_departments (supervisor_id, department_id)
                                     VALUES (?, ?)",
                                    [$userId, $dId]
                                );
                            }
                        }

                        db()->commit();
                        logActivity('Create User', "Created $role: $email");
                        redirect(APP_URL . '/admin/users.php?role=' . $role, ucfirst($role) . ' registered successfully.');
                    } catch (Exception $e) {
                        db()->rollback();
                        $error = 'Registration failed: ' . $e->getMessage();
                    }
                }

            } elseif ($postAction === 'update' && $editId) {
                db()->beginTransaction();
                try {
                    // Check email uniqueness
                    if (db()->count("SELECT COUNT(*) FROM users WHERE email = ? AND id != ?", [$email, $editId])) {
                        throw new Exception('This email is already used by another account.');
                    }

                    $primaryDeptId = (int)$deptIds[0];
                    $primaryDept   = db()->fetchOne("SELECT campus_id FROM departments WHERE id = ?", [$primaryDeptId]);
                    $primaryCampus = $primaryDept ? (int)$primaryDept['campus_id'] : 0;

                    if (!empty($password)) {
                        $hash = password_hash($password, PASSWORD_BCRYPT);
                        db()->execute(
                            "UPDATE users SET full_name=?,email=?,password=?,campus_id=?,department_id=?,phone=?,is_active=?
                             WHERE id=?",
                            [$fullName, $email, $hash, $primaryCampus, $primaryDeptId, $phone, $isActive, $editId]
                        );
                    } else {
                        db()->execute(
                            "UPDATE users SET full_name=?,email=?,campus_id=?,department_id=?,phone=?,is_active=?
                             WHERE id=?",
                            [$fullName, $email, $primaryCampus, $primaryDeptId, $phone, $isActive, $editId]
                        );
                    }

                    // Re-sync department links
                    if ($role === 'hod') {
                        db()->execute("DELETE FROM hod_departments WHERE hod_id = ?", [$editId]);
                        foreach ($deptIds as $dId) {
                            $dId  = (int)$dId;
                            $dept = db()->fetchOne("SELECT campus_id FROM departments WHERE id = ?", [$dId]);
                            if (!$dept) continue;
                            db()->execute(
                                "INSERT IGNORE INTO hod_departments (hod_id, department_id, campus_id) VALUES (?,?,?)",
                                [$editId, $dId, $dept['campus_id']]
                            );
                        }
                    } else {
                        db()->execute("DELETE FROM supervisor_departments WHERE supervisor_id = ?", [$editId]);
                        foreach ($deptIds as $dId) {
                            $dId = (int)$dId;
                            db()->execute(
                                "INSERT IGNORE INTO supervisor_departments (supervisor_id, department_id) VALUES (?,?)",
                                [$editId, $dId]
                            );
                        }
                    }

                    db()->commit();
                    logActivity('Update User', "Updated user ID $editId");
                    redirect(APP_URL . '/admin/users.php?role=' . $role, 'User updated successfully.');
                } catch (Exception $e) {
                    db()->rollback();
                    $error = 'Update failed: ' . $e->getMessage();
                }

            } elseif ($postAction === 'toggle' && $editId) {
                $current = db()->fetchOne("SELECT is_active FROM users WHERE id = ?", [$editId]);
                $newStatus = $current['is_active'] ? 0 : 1;
                db()->execute("UPDATE users SET is_active = ? WHERE id = ?", [$newStatus, $editId]);
                logActivity('Toggle User', "Set user $editId active=" . $newStatus);
                redirect(APP_URL . '/admin/users.php?role=' . $filterRole,
                    'User ' . ($newStatus ? 'activated' : 'deactivated') . '.');

            } elseif ($postAction === 'reset_password' && $editId) {
                $newPwd = trim($_POST['new_password'] ?? '');
                if (strlen($newPwd) < 6) {
                    $error = 'Password must be at least 6 characters.';
                } else {
                    $hash = password_hash($newPwd, PASSWORD_BCRYPT);
                    db()->execute("UPDATE users SET password = ? WHERE id = ?", [$hash, $editId]);
                    logActivity('Reset Password', "Reset password for user ID $editId");
                    redirect(APP_URL . '/admin/users.php?role=' . $filterRole, 'Password reset successfully.');
                }
            }
        }
    }
}

// ============================================================
// Load data
// ============================================================
$campuses    = db()->fetchAll("SELECT * FROM campuses ORDER BY name");
$departments = db()->fetchAll(
    "SELECT d.*, f.name AS faculty_name, c.name AS campus_name
     FROM departments d
     JOIN faculties f ON d.faculty_id = f.id
     JOIN campuses  c ON d.campus_id  = c.id
     ORDER BY c.name, f.name, d.name"
);

$editUser     = $editId ? db()->fetchOne("SELECT * FROM users WHERE id = ?", [$editId]) : null;
$editUserDepts = [];
if ($editUser) {
    if ($editUser['role'] === 'hod') {
        $rows = db()->fetchAll("SELECT department_id FROM hod_departments WHERE hod_id = ?", [$editId]);
    } else {
        $rows = db()->fetchAll("SELECT department_id FROM supervisor_departments WHERE supervisor_id = ?", [$editId]);
    }
    $editUserDepts = array_column($rows, 'department_id');
}

// Users list
$userQuery = "
    SELECT u.*,
           c.name AS campus_name,
           d.name AS dept_name
    FROM users u
    LEFT JOIN campuses    c ON u.campus_id    = c.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE u.role IN ('hod','supervisor')
";
$params = [];
if ($filterRole && in_array($filterRole, ['hod','supervisor'])) {
    $userQuery .= " AND u.role = ?";
    $params[] = $filterRole;
}
$userQuery .= " ORDER BY u.role, u.full_name";
$users = db()->fetchAll($userQuery, $params);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header-row">
    <div class="page-header" style="margin-bottom:0">
        <h1><i class="bi bi-people" style="color:var(--primary-light)"></i> Users</h1>
        <p>Register and manage Heads of Department and Supervisors.</p>
    </div>
    <button class="btn btn-primary" onclick="toggleForm()">
        <i class="bi bi-person-plus"></i> Add User
    </button>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Info -->
<div class="alert alert-info mb-3">
    <i class="bi bi-info-circle"></i>
    <div>
        <strong>Note:</strong> Students are registered by their Head of Department, not here.
        Admin registers <strong>HoDs</strong> and <strong>Supervisors</strong> only.
        Use the password reset below to change any user's password.
    </div>
</div>

<!-- Add / Edit Form -->
<div class="card mb-3" id="userForm" style="display:<?= ($editUser || ($error && isset($_POST['form_action']))) ? 'block' : 'none' ?>">
    <div class="card-header">
        <div class="card-title">
            <i class="bi bi-<?= $editUser ? 'pencil' : 'person-plus' ?>"></i>
            <?= $editUser ? 'Edit User: ' . e($editUser['full_name']) : 'Register New User' ?>
        </div>
        <a href="<?= APP_URL ?>/admin/users.php" class="btn btn-sm btn-secondary">Cancel</a>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrfInput() ?>
            <input type="hidden" name="form_action" value="<?= $editUser ? 'update' : 'create' ?>">
            <?php if ($editUser): ?>
            <input type="hidden" name="id" value="<?= $editUser['id'] ?>">
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Full Name *</label>
                    <input type="text" name="full_name" class="form-control" required
                           value="<?= e($editUser['full_name'] ?? '') ?>"
                           placeholder="Enter full name">
                </div>
                <div class="form-group">
                    <label class="form-label">Email Address *</label>
                    <input type="email" name="email" class="form-control" required
                           value="<?= e($editUser['email'] ?? '') ?>"
                           placeholder="email@example.com">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Role *</label>
                    <select name="role" class="form-control" id="roleSelect"
                            onchange="updateDeptLabel(this.value)" required
                            <?= $editUser ? 'disabled' : '' ?>>
                        <option value="">— Select Role —</option>
                        <option value="hod"        <?= ($editUser['role'] ?? '') === 'hod'        ? 'selected' : '' ?>>Head of Department</option>
                        <option value="supervisor" <?= ($editUser['role'] ?? '') === 'supervisor' ? 'selected' : '' ?>>Supervisor</option>
                    </select>
                    <?php if ($editUser): ?>
                    <input type="hidden" name="role" value="<?= e($editUser['role']) ?>">
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label class="form-label">Phone Number</label>
                    <input type="text" name="phone" class="form-control"
                           value="<?= e($editUser['phone'] ?? '') ?>"
                           placeholder="+250 7xx xxx xxx">
                </div>
            </div>

            <!-- Department Selection -->
            <div class="form-group">
                <label class="form-label" id="deptLabel">Department(s) *</label>
                <div style="border:1.5px solid var(--border);border-radius:var(--radius);
                            padding:12px;max-height:220px;overflow-y:auto;background:white">
                    <?php
                    // Group departments by campus
                    $grouped = [];
                    foreach ($departments as $dep) {
                        $grouped[$dep['campus_name']][] = $dep;
                    }
                    foreach ($grouped as $campusName => $depts):
                    ?>
                    <div style="margin-bottom:10px">
                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;
                                    letter-spacing:.5px;color:var(--text-muted);margin-bottom:6px">
                            <?= e($campusName) ?>
                        </div>
                        <?php foreach ($depts as $dep): ?>
                        <label style="display:flex;align-items:center;gap:8px;padding:4px 6px;
                                      border-radius:6px;cursor:pointer;font-size:13px"
                               onmouseover="this.style.background='#f8fafc'"
                               onmouseout="this.style.background='transparent'">
                            <input type="checkbox" name="department_ids[]"
                                   value="<?= $dep['id'] ?>"
                                   <?= in_array($dep['id'], $editUserDepts) ? 'checked' : '' ?>
                                   style="accent-color:var(--primary);width:15px;height:15px">
                            <span><?= e($dep['name']) ?></span>
                            <span style="font-size:11px;color:var(--text-muted)">
                                (<?= e($dep['faculty_name']) ?>)
                            </span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="form-hint" id="deptHint">
                    HoD: can lead multiple departments. Supervisor: select departments they cover.
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">
                        Password <?= $editUser ? '(leave blank to keep current)' : '*' ?>
                    </label>
                    <input type="password" name="password" class="form-control"
                           placeholder="<?= $editUser ? 'Leave blank = no change' : 'Set password' ?>"
                           <?= !$editUser ? 'required' : '' ?>>
                </div>
                <div class="form-group" style="display:flex;align-items:flex-end;padding-bottom:4px">
                    <label style="display:flex;align-items:center;gap:10px;cursor:pointer;font-size:13.5px">
                        <input type="checkbox" name="is_active" value="1"
                               <?= ($editUser['is_active'] ?? 1) ? 'checked' : '' ?>
                               style="width:16px;height:16px;accent-color:var(--primary)">
                        Account is Active
                    </label>
                </div>
            </div>

            <div style="display:flex;gap:8px;margin-top:8px">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i>
                    <?= $editUser ? 'Save Changes' : 'Register User' ?>
                </button>
                <a href="<?= APP_URL ?>/admin/users.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<!-- Filter tabs -->
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
    <a href="<?= APP_URL ?>/admin/users.php"
       class="btn btn-sm <?= !$filterRole ? 'btn-primary' : 'btn-secondary' ?>">
        All Users
    </a>
    <a href="?role=hod"
       class="btn btn-sm <?= $filterRole === 'hod' ? 'btn-primary' : 'btn-secondary' ?>">
        <i class="bi bi-building"></i> HoDs
    </a>
    <a href="?role=supervisor"
       class="btn btn-sm <?= $filterRole === 'supervisor' ? 'btn-primary' : 'btn-secondary' ?>">
        <i class="bi bi-person-workspace"></i> Supervisors
    </a>
</div>

<!-- Users Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="bi bi-people"></i>
            <?= $filterRole ? roleLabel($filterRole) . 's' : 'All Staff Users' ?>
            (<?= count($users) ?>)
        </div>
    </div>
    <?php if (empty($users)): ?>
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-people"></i>
            <h4>No users registered yet</h4>
            <p>Use the button above to add HoDs and Supervisors.</p>
        </div>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Campus</th>
                    <th>Dept</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $i => $u): ?>
                <tr>
                    <td style="color:var(--text-muted)"><?= $i + 1 ?></td>
                    <td>
                        <div style="font-weight:600"><?= e($u['full_name']) ?></div>
                        <?php if ($u['phone']): ?>
                        <div style="font-size:11.5px;color:var(--text-muted)"><?= e($u['phone']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12.5px"><?= e($u['email']) ?></td>
                    <td>
                        <span class="badge <?= $u['role'] === 'hod' ? 'badge-primary' : 'badge-info' ?>">
                            <?= roleLabel($u['role']) ?>
                        </span>
                    </td>
                    <td style="font-size:12.5px"><?= e($u['campus_name'] ?? '—') ?></td>
                    <td style="font-size:12.5px"><?= e($u['dept_name'] ?? '—') ?></td>
                    <td>
                        <?php if ($u['is_active']): ?>
                        <span class="badge badge-success">Active</span>
                        <?php else: ?>
                        <span class="badge badge-danger">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div style="display:flex;gap:5px;flex-wrap:wrap">
                            <a href="?action=edit&id=<?= $u['id'] ?>&role=<?= $u['role'] ?>"
                               class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-pencil"></i>
                            </a>

                            <!-- Toggle active -->
                            <form method="POST" style="display:inline">
                                <?= csrfInput() ?>
                                <input type="hidden" name="form_action" value="toggle">
                                <input type="hidden" name="role" value="<?= e($u['role']) ?>">
                                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                <input type="hidden" name="department_ids[]" value="0">
                                <button type="submit"
                                        class="btn btn-sm <?= $u['is_active'] ? 'btn-warning' : 'btn-success' ?>"
                                        title="<?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>">
                                    <i class="bi bi-<?= $u['is_active'] ? 'pause' : 'play' ?>"></i>
                                </button>
                            </form>

                            <!-- Reset password modal trigger -->
                            <button class="btn btn-sm btn-secondary"
                                    onclick="showResetPwd(<?= $u['id'] ?>, '<?= e(addslashes($u['full_name'])) ?>')"
                                    title="Reset Password">
                                <i class="bi bi-key"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Reset Password Modal -->
<div id="resetModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);
     z-index:999;align-items:center;justify-content:center">
    <div style="background:white;border-radius:14px;padding:28px;max-width:380px;width:90%;
                box-shadow:0 20px 60px rgba(0,0,0,.2)">
        <h3 style="font-size:16px;font-weight:700;margin-bottom:6px">Reset Password</h3>
        <p id="resetName" style="font-size:13px;color:var(--text-muted);margin-bottom:18px"></p>
        <form method="POST" id="resetForm">
            <?= csrfInput() ?>
            <input type="hidden" name="form_action" value="reset_password">
            <input type="hidden" name="id" id="resetUserId">
            <input type="hidden" name="role" value="hod">
            <input type="hidden" name="department_ids[]" value="0">
            <div class="form-group">
                <label class="form-label">New Password *</label>
                <input type="password" name="new_password" class="form-control"
                       placeholder="Min 6 characters" required minlength="6">
            </div>
            <div style="display:flex;gap:8px;margin-top:8px">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-key"></i> Reset Password
                </button>
                <button type="button" class="btn btn-secondary" onclick="closeReset()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleForm() {
    const f = document.getElementById('userForm');
    f.style.display = f.style.display === 'none' ? 'block' : 'none';
    if (f.style.display === 'block') f.scrollIntoView({ behavior: 'smooth' });
}

function updateDeptLabel(role) {
    const lbl  = document.getElementById('deptLabel');
    const hint = document.getElementById('deptHint');
    if (role === 'hod') {
        lbl.textContent  = 'Department(s) HoD Leads *';
        hint.textContent = 'One HoD can lead multiple departments. Check all that apply.';
    } else {
        lbl.textContent  = 'Department(s) Supervisor Covers *';
        hint.textContent = 'A supervisor can be in multiple departments across any campus.';
    }
}

function showResetPwd(userId, name) {
    document.getElementById('resetUserId').value = userId;
    document.getElementById('resetName').textContent = 'Resetting password for: ' + name;
    const modal = document.getElementById('resetModal');
    modal.style.display = 'flex';
}

function closeReset() {
    document.getElementById('resetModal').style.display = 'none';
}

// Close modal on outside click
document.getElementById('resetModal').addEventListener('click', function(e) {
    if (e.target === this) closeReset();
});

// Edit user — scroll to form
<?php if ($editUser): ?>
document.addEventListener('DOMContentLoaded', function() {
    const f = document.getElementById('userForm');
    if (f) { f.style.display = 'block'; f.scrollIntoView({ behavior: 'smooth' }); }
});
<?php endif; ?>
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>