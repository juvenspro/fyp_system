<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'Manage Campuses';
$activePage = 'campus.php';
$error = '';

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form submission.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $name = trim($_POST['name'] ?? '');
            $code = strtoupper(trim($_POST['code'] ?? ''));
            if (empty($name) || empty($code)) {
                $error = 'Campus name and code are required.';
            } elseif (db()->count("SELECT COUNT(*) FROM campuses WHERE code = ?", [$code])) {
                $error = 'A campus with this code already exists.';
            } else {
                db()->execute("INSERT INTO campuses (name, code) VALUES (?, ?)", [$name, $code]);
                logActivity('Add Campus', "Added campus: $name ($code)");
                redirect(APP_URL . '/admin/campus.php', 'Campus added successfully.');
            }

        } elseif ($action === 'edit') {
            $id   = (int)$_POST['id'];
            $name = trim($_POST['name'] ?? '');
            $code = strtoupper(trim($_POST['code'] ?? ''));
            if (empty($name) || empty($code)) {
                $error = 'Campus name and code are required.';
            } elseif (db()->count("SELECT COUNT(*) FROM campuses WHERE code = ? AND id != ?", [$code, $id])) {
                $error = 'Another campus already has this code.';
            } else {
                db()->execute("UPDATE campuses SET name = ?, code = ? WHERE id = ?", [$name, $code, $id]);
                logActivity('Edit Campus', "Updated campus ID: $id");
                redirect(APP_URL . '/admin/campus.php', 'Campus updated successfully.');
            }

        } elseif ($action === 'delete') {
            $id = (int)$_POST['id'];
            // Check if campus has faculties or users
            $hasFaculties = db()->count("SELECT COUNT(*) FROM faculties WHERE campus_id = ?", [$id]);
            $hasUsers     = db()->count("SELECT COUNT(*) FROM users WHERE campus_id = ?", [$id]);
            if ($hasFaculties || $hasUsers) {
                $error = 'Cannot delete campus — it has faculties or users assigned to it. Remove them first.';
            } else {
                db()->execute("DELETE FROM campuses WHERE id = ?", [$id]);
                logActivity('Delete Campus', "Deleted campus ID: $id");
                redirect(APP_URL . '/admin/campus.php', 'Campus deleted.');
            }
        }
    }
}

$campuses = db()->fetchAll(
    "SELECT c.*,
            COUNT(DISTINCT f.id) AS faculty_count,
            COUNT(DISTINCT d.id) AS dept_count,
            COUNT(DISTINCT u.id) AS user_count
     FROM campuses c
     LEFT JOIN faculties   f ON f.campus_id = c.id
     LEFT JOIN departments d ON d.campus_id = c.id
     LEFT JOIN users       u ON u.campus_id = c.id AND u.role != 'admin'
     GROUP BY c.id
     ORDER BY c.name"
);

$editCampus = null;
if (isset($_GET['edit'])) {
    $editCampus = db()->fetchOne("SELECT * FROM campuses WHERE id = ?", [(int)$_GET['edit']]);
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header-row">
    <div class="page-header" style="margin-bottom:0">
        <h1><i class="bi bi-geo-alt" style="color:var(--primary-light)"></i> Campuses</h1>
        <p>Manage UNILAK campuses. Add faculties and departments within each campus.</p>
    </div>
    <button class="btn btn-primary" onclick="toggleForm()">
        <i class="bi bi-plus-lg"></i> Add Campus
    </button>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Add / Edit Form -->
<div class="card mb-3" id="campusForm" style="display:<?= ($editCampus || $error) ? 'block' : 'none' ?>">
    <div class="card-header">
        <div class="card-title">
            <i class="bi bi-<?= $editCampus ? 'pencil' : 'plus-lg' ?>"></i>
            <?= $editCampus ? 'Edit Campus' : 'Add New Campus' ?>
        </div>
        <button type="button" class="btn btn-sm btn-secondary" onclick="toggleForm()">Cancel</button>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="<?= $editCampus ? 'edit' : 'add' ?>">
            <?php if ($editCampus): ?>
            <input type="hidden" name="id" value="<?= $editCampus['id'] ?>">
            <?php endif; ?>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Campus Name *</label>
                    <input type="text" name="name" class="form-control"
                           value="<?= e($editCampus['name'] ?? '') ?>"
                           placeholder="e.g. Kigali Campus" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Campus Code *</label>
                    <input type="text" name="code" class="form-control"
                           value="<?= e($editCampus['code'] ?? '') ?>"
                           placeholder="e.g. KGL" maxlength="10"
                           style="text-transform:uppercase" required>
                    <div class="form-hint">Short unique code — used in registration numbers</div>
                </div>
            </div>
            <div style="display:flex;gap:8px">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i> <?= $editCampus ? 'Save Changes' : 'Add Campus' ?>
                </button>
                <a href="<?= APP_URL ?>/admin/campus.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<!-- Campuses Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="bi bi-list-ul"></i> All Campuses (<?= count($campuses) ?>)</div>
    </div>
    <?php if (empty($campuses)): ?>
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-geo-alt"></i>
            <h4>No campuses yet</h4>
            <p>Add your first campus using the button above.</p>
        </div>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Campus Name</th>
                    <th>Code</th>
                    <th>Faculties</th>
                    <th>Departments</th>
                    <th>Users</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($campuses as $i => $c): ?>
                <tr>
                    <td style="color:var(--text-muted)"><?= $i + 1 ?></td>
                    <td>
                        <div style="font-weight:600"><?= e($c['name']) ?></div>
                    </td>
                    <td>
                        <span class="badge badge-primary"><?= e($c['code']) ?></span>
                    </td>
                    <td>
                        <a href="<?= APP_URL ?>/admin/faculty.php?campus_id=<?= $c['id'] ?>"
                           style="color:var(--accent);font-weight:600">
                            <?= $c['faculty_count'] ?> facult<?= $c['faculty_count'] == 1 ? 'y' : 'ies' ?>
                        </a>
                    </td>
                    <td><?= $c['dept_count'] ?> dept<?= $c['dept_count'] == 1 ? '' : 's' ?></td>
                    <td><?= $c['user_count'] ?> user<?= $c['user_count'] == 1 ? '' : 's' ?></td>
                    <td>
                        <div style="display:flex;gap:6px">
                            <a href="?edit=<?= $c['id'] ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-pencil"></i> Edit
                            </a>
                            <form method="POST" style="display:inline"
                                  onsubmit="return confirm('Delete <?= e(addslashes($c['name'])) ?>? This cannot be undone.')">
                                <?= csrfInput() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<script>
function toggleForm() {
    const f = document.getElementById('campusForm');
    f.style.display = f.style.display === 'none' ? 'block' : 'none';
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>