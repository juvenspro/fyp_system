<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'Manage Faculties';
$activePage = 'faculty.php';
$error = '';

// Filter by campus
$filterCampus = (int)($_GET['campus_id'] ?? 0);

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form submission.';
    } else {
        $action    = $_POST['action'] ?? '';
        $campusId  = (int)($_POST['campus_id'] ?? 0);
        $name      = trim($_POST['name'] ?? '');
        $code      = strtoupper(trim($_POST['code'] ?? ''));

        if ($action === 'add') {
            if (!$campusId || empty($name) || empty($code)) {
                $error = 'Campus, faculty name and code are required.';
            } elseif (db()->count("SELECT COUNT(*) FROM faculties WHERE code = ? AND campus_id = ?", [$code, $campusId])) {
                $error = 'A faculty with this code already exists in that campus.';
            } else {
                db()->execute(
                    "INSERT INTO faculties (name, code, campus_id) VALUES (?, ?, ?)",
                    [$name, $code, $campusId]
                );
                logActivity('Add Faculty', "Added faculty: $name ($code) to campus $campusId");
                redirect(APP_URL . '/admin/faculty.php?campus_id=' . $campusId, 'Faculty added successfully.');
            }

        } elseif ($action === 'edit') {
            $id = (int)$_POST['id'];
            if (!$campusId || empty($name) || empty($code)) {
                $error = 'All fields are required.';
            } elseif (db()->count("SELECT COUNT(*) FROM faculties WHERE code = ? AND campus_id = ? AND id != ?", [$code, $campusId, $id])) {
                $error = 'Another faculty in this campus already has this code.';
            } else {
                db()->execute(
                    "UPDATE faculties SET name = ?, code = ?, campus_id = ? WHERE id = ?",
                    [$name, $code, $campusId, $id]
                );
                logActivity('Edit Faculty', "Updated faculty ID: $id");
                redirect(APP_URL . '/admin/faculty.php?campus_id=' . $campusId, 'Faculty updated.');
            }

        } elseif ($action === 'delete') {
            $id = (int)$_POST['id'];
            $hasDepts = db()->count("SELECT COUNT(*) FROM departments WHERE faculty_id = ?", [$id]);
            if ($hasDepts) {
                $error = 'Cannot delete — this faculty has departments. Remove them first.';
            } else {
                $fac = db()->fetchOne("SELECT campus_id FROM faculties WHERE id = ?", [$id]);
                db()->execute("DELETE FROM faculties WHERE id = ?", [$id]);
                logActivity('Delete Faculty', "Deleted faculty ID: $id");
                redirect(APP_URL . '/admin/faculty.php?campus_id=' . ($fac['campus_id'] ?? 0), 'Faculty deleted.');
            }
        }
    }
}

$campuses = db()->fetchAll("SELECT * FROM campuses ORDER BY name");

$facultyQuery = "
    SELECT f.*, c.name AS campus_name,
           COUNT(DISTINCT d.id) AS dept_count
    FROM faculties f
    JOIN campuses c ON f.campus_id = c.id
    LEFT JOIN departments d ON d.faculty_id = f.id
";
$params = [];
if ($filterCampus) {
    $facultyQuery .= " WHERE f.campus_id = ?";
    $params[] = $filterCampus;
}
$facultyQuery .= " GROUP BY f.id ORDER BY c.name, f.name";
$faculties = db()->fetchAll($facultyQuery, $params);

$editFaculty = null;
if (isset($_GET['edit'])) {
    $editFaculty = db()->fetchOne("SELECT * FROM faculties WHERE id = ?", [(int)$_GET['edit']]);
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header-row">
    <div class="page-header" style="margin-bottom:0">
        <h1><i class="bi bi-bank" style="color:var(--primary-light)"></i> Faculties</h1>
        <p>Manage faculties within each campus. Each faculty contains departments.</p>
    </div>
    <button class="btn btn-primary" onclick="toggleForm()">
        <i class="bi bi-plus-lg"></i> Add Faculty
    </button>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Add / Edit Form -->
<div class="card mb-3" id="facultyForm" style="display:<?= ($editFaculty || $error) ? 'block' : 'none' ?>">
    <div class="card-header">
        <div class="card-title">
            <i class="bi bi-<?= $editFaculty ? 'pencil' : 'plus-lg' ?>"></i>
            <?= $editFaculty ? 'Edit Faculty' : 'Add New Faculty' ?>
        </div>
        <a href="<?= APP_URL ?>/admin/faculty.php" class="btn btn-sm btn-secondary">Cancel</a>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="<?= $editFaculty ? 'edit' : 'add' ?>">
            <?php if ($editFaculty): ?>
            <input type="hidden" name="id" value="<?= $editFaculty['id'] ?>">
            <?php endif; ?>
            <div class="form-row-3">
                <div class="form-group">
                    <label class="form-label">Campus *</label>
                    <select name="campus_id" class="form-control" required>
                        <option value="">— Select Campus —</option>
                        <?php foreach ($campuses as $cam): ?>
                        <option value="<?= $cam['id'] ?>"
                            <?= (($editFaculty['campus_id'] ?? $filterCampus) == $cam['id']) ? 'selected' : '' ?>>
                            <?= e($cam['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Faculty Name *</label>
                    <input type="text" name="name" class="form-control"
                           value="<?= e($editFaculty['name'] ?? '') ?>"
                           placeholder="e.g. Faculty of ICT" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Faculty Code *</label>
                    <input type="text" name="code" class="form-control"
                           value="<?= e($editFaculty['code'] ?? '') ?>"
                           placeholder="e.g. FICT" maxlength="15"
                           style="text-transform:uppercase" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> <?= $editFaculty ? 'Save Changes' : 'Add Faculty' ?>
            </button>
        </form>
    </div>
</div>

<!-- Filter by campus -->
<div class="card mb-3" style="padding:14px 18px">
    <form method="GET" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <label style="font-size:13px;font-weight:600;color:var(--text-muted)">Filter by campus:</label>
        <select name="campus_id" class="form-control" style="width:auto;min-width:180px"
                onchange="this.form.submit()">
            <option value="">All Campuses</option>
            <?php foreach ($campuses as $cam): ?>
            <option value="<?= $cam['id'] ?>" <?= $filterCampus == $cam['id'] ? 'selected' : '' ?>>
                <?= e($cam['name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <?php if ($filterCampus): ?>
        <a href="<?= APP_URL ?>/admin/faculty.php" class="btn btn-sm btn-secondary">Clear Filter</a>
        <?php endif; ?>
    </form>
</div>

<!-- Faculties Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="bi bi-list-ul"></i> Faculties (<?= count($faculties) ?>)</div>
    </div>
    <?php if (empty($faculties)): ?>
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-bank"></i>
            <h4>No faculties yet</h4>
            <p>Add faculties to each campus above.</p>
        </div>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Faculty Name</th>
                    <th>Code</th>
                    <th>Campus</th>
                    <th>Departments</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($faculties as $i => $f): ?>
                <tr>
                    <td style="color:var(--text-muted)"><?= $i + 1 ?></td>
                    <td style="font-weight:600"><?= e($f['name']) ?></td>
                    <td><span class="badge badge-info"><?= e($f['code']) ?></span></td>
                    <td style="font-size:12.5px"><?= e($f['campus_name']) ?></td>
                    <td>
                        <a href="<?= APP_URL ?>/admin/departments.php?faculty_id=<?= $f['id'] ?>"
                           style="color:var(--accent);font-weight:600">
                            <?= $f['dept_count'] ?> dept<?= $f['dept_count'] == 1 ? '' : 's' ?>
                        </a>
                    </td>
                    <td>
                        <div style="display:flex;gap:6px">
                            <a href="?edit=<?= $f['id'] ?>&campus_id=<?= $f['campus_id'] ?>"
                               class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-pencil"></i> Edit
                            </a>
                            <form method="POST" style="display:inline"
                                  onsubmit="return confirm('Delete this faculty?')">
                                <?= csrfInput() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $f['id'] ?>">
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
    const f = document.getElementById('facultyForm');
    f.style.display = f.style.display === 'none' ? 'block' : 'none';
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>