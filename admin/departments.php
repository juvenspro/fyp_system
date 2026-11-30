<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'Manage Departments';
$activePage = 'departments.php';
$error = '';

$filterFaculty = (int)($_GET['faculty_id'] ?? 0);
$filterCampus  = (int)($_GET['campus_id'] ?? 0);

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form submission.';
    } else {
        $action    = $_POST['action'] ?? '';
        $facultyId = (int)($_POST['faculty_id'] ?? 0);
        $campusId  = (int)($_POST['campus_id'] ?? 0);
        $name      = trim($_POST['name'] ?? '');
        $code      = strtoupper(trim($_POST['code'] ?? ''));

        if ($action === 'add') {
            if (!$facultyId || !$campusId || empty($name) || empty($code)) {
                $error = 'All fields are required.';
            } elseif (db()->count("SELECT COUNT(*) FROM departments WHERE code = ? AND faculty_id = ?", [$code, $facultyId])) {
                $error = 'A department with this code already exists in that faculty.';
            } else {
                db()->execute(
                    "INSERT INTO departments (name, code, faculty_id, campus_id) VALUES (?, ?, ?, ?)",
                    [$name, $code, $facultyId, $campusId]
                );
                logActivity('Add Department', "Added department: $name ($code)");
                redirect(APP_URL . '/admin/departments.php?faculty_id=' . $facultyId, 'Department added successfully.');
            }

        } elseif ($action === 'edit') {
            $id = (int)$_POST['id'];
            if (!$facultyId || !$campusId || empty($name) || empty($code)) {
                $error = 'All fields are required.';
            } elseif (db()->count("SELECT COUNT(*) FROM departments WHERE code = ? AND faculty_id = ? AND id != ?", [$code, $facultyId, $id])) {
                $error = 'Another department in this faculty already has this code.';
            } else {
                db()->execute(
                    "UPDATE departments SET name = ?, code = ?, faculty_id = ?, campus_id = ? WHERE id = ?",
                    [$name, $code, $facultyId, $campusId, $id]
                );
                logActivity('Edit Department', "Updated department ID: $id");
                redirect(APP_URL . '/admin/departments.php?faculty_id=' . $facultyId, 'Department updated.');
            }

        } elseif ($action === 'delete') {
            $id = (int)$_POST['id'];
            $hasUsers = db()->count("SELECT COUNT(*) FROM users WHERE department_id = ?", [$id]);
            $hasHods  = db()->count("SELECT COUNT(*) FROM hod_departments WHERE department_id = ?", [$id]);
            if ($hasUsers || $hasHods) {
                $error = 'Cannot delete — users or HoDs are assigned to this department.';
            } else {
                db()->execute("DELETE FROM departments WHERE id = ?", [$id]);
                logActivity('Delete Department', "Deleted department ID: $id");
                redirect(APP_URL . '/admin/departments.php', 'Department deleted.');
            }
        }
    }
}

$campuses  = db()->fetchAll("SELECT * FROM campuses ORDER BY name");
$faculties = db()->fetchAll(
    "SELECT f.*, c.name AS campus_name FROM faculties f JOIN campuses c ON f.campus_id = c.id ORDER BY c.name, f.name"
);

// Departments list
$deptQuery = "
    SELECT d.*, f.name AS faculty_name, c.name AS campus_name,
           COUNT(DISTINCT u.id) AS user_count,
           COUNT(DISTINCT hd.hod_id) AS hod_count,
           COUNT(DISTINCT sd.supervisor_id) AS sup_count
    FROM departments d
    JOIN faculties f ON d.faculty_id = f.id
    JOIN campuses  c ON d.campus_id  = c.id
    LEFT JOIN users u ON u.department_id = d.id
    LEFT JOIN hod_departments hd ON hd.department_id = d.id
    LEFT JOIN supervisor_departments sd ON sd.department_id = d.id
";
$params = [];
$wheres = [];
if ($filterFaculty) { $wheres[] = "d.faculty_id = ?"; $params[] = $filterFaculty; }
if ($filterCampus)  { $wheres[] = "d.campus_id = ?";  $params[] = $filterCampus; }
if ($wheres) $deptQuery .= " WHERE " . implode(' AND ', $wheres);
$deptQuery .= " GROUP BY d.id ORDER BY c.name, f.name, d.name";
$departments = db()->fetchAll($deptQuery, $params);

$editDept = null;
if (isset($_GET['edit'])) {
    $editDept = db()->fetchOne("SELECT * FROM departments WHERE id = ?", [(int)$_GET['edit']]);
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header-row">
    <div class="page-header" style="margin-bottom:0">
        <h1><i class="bi bi-diagram-3" style="color:var(--primary-light)"></i> Departments</h1>
        <p>Manage departments within each faculty. Hierarchy: Campus → Faculty → Department.</p>
    </div>
    <button class="btn btn-primary" onclick="toggleForm()">
        <i class="bi bi-plus-lg"></i> Add Department
    </button>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Breadcrumb hint -->
<div class="alert alert-info" style="margin-bottom:16px">
    <i class="bi bi-info-circle"></i>
    <span>Hierarchy: <strong>Campus</strong> → <strong>Faculty</strong> → <strong>Department</strong>.
    First add your campuses, then faculties, then departments here.</span>
</div>

<!-- Add / Edit Form -->
<div class="card mb-3" id="deptForm" style="display:<?= ($editDept || $error) ? 'block' : 'none' ?>">
    <div class="card-header">
        <div class="card-title">
            <i class="bi bi-<?= $editDept ? 'pencil' : 'plus-lg' ?>"></i>
            <?= $editDept ? 'Edit Department' : 'Add New Department' ?>
        </div>
        <a href="<?= APP_URL ?>/admin/departments.php" class="btn btn-sm btn-secondary">Cancel</a>
    </div>
    <div class="card-body">
        <form method="POST" id="deptFormEl">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="<?= $editDept ? 'edit' : 'add' ?>">
            <?php if ($editDept): ?>
            <input type="hidden" name="id" value="<?= $editDept['id'] ?>">
            <?php endif; ?>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Campus *</label>
                    <select name="campus_id" id="campusSelect" class="form-control"
                            required onchange="loadFaculties(this.value)">
                        <option value="">— Select Campus —</option>
                        <?php foreach ($campuses as $cam): ?>
                        <option value="<?= $cam['id'] ?>"
                            <?= (($editDept['campus_id'] ?? $filterCampus) == $cam['id']) ? 'selected' : '' ?>>
                            <?= e($cam['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Faculty *</label>
                    <select name="faculty_id" id="facultySelect" class="form-control" required>
                        <option value="">— Select Campus First —</option>
                        <?php foreach ($faculties as $fac): ?>
                        <option value="<?= $fac['id'] ?>"
                                data-campus="<?= $fac['campus_id'] ?>"
                            <?= (($editDept['faculty_id'] ?? $filterFaculty) == $fac['id']) ? 'selected' : '' ?>
                                style="display:none">
                            <?= e($fac['name']) ?> (<?= e($fac['campus_name']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Department Name *</label>
                    <input type="text" name="name" class="form-control"
                           value="<?= e($editDept['name'] ?? '') ?>"
                           placeholder="e.g. Computer Science" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Department Code *</label>
                    <input type="text" name="code" class="form-control"
                           value="<?= e($editDept['code'] ?? '') ?>"
                           placeholder="e.g. CS" maxlength="15"
                           style="text-transform:uppercase" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> <?= $editDept ? 'Save Changes' : 'Add Department' ?>
            </button>
        </form>
    </div>
</div>

<!-- Filter -->
<div class="card mb-3" style="padding:14px 18px">
    <form method="GET" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <label style="font-size:13px;font-weight:600;color:var(--text-muted)">Filter:</label>
        <select name="campus_id" class="form-control" style="width:auto;min-width:160px"
                onchange="this.form.submit()">
            <option value="">All Campuses</option>
            <?php foreach ($campuses as $cam): ?>
            <option value="<?= $cam['id'] ?>" <?= $filterCampus == $cam['id'] ? 'selected' : '' ?>>
                <?= e($cam['name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <select name="faculty_id" class="form-control" style="width:auto;min-width:200px"
                onchange="this.form.submit()">
            <option value="">All Faculties</option>
            <?php foreach ($faculties as $fac): ?>
            <option value="<?= $fac['id'] ?>" <?= $filterFaculty == $fac['id'] ? 'selected' : '' ?>>
                <?= e($fac['name']) ?> — <?= e($fac['campus_name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <?php if ($filterFaculty || $filterCampus): ?>
        <a href="<?= APP_URL ?>/admin/departments.php" class="btn btn-sm btn-secondary">Clear</a>
        <?php endif; ?>
    </form>
</div>

<!-- Departments Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="bi bi-list-ul"></i> Departments (<?= count($departments) ?>)</div>
    </div>
    <?php if (empty($departments)): ?>
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-diagram-3"></i>
            <h4>No departments yet</h4>
            <p>Add departments under each faculty.</p>
        </div>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Department</th>
                    <th>Code</th>
                    <th>Faculty</th>
                    <th>Campus</th>
                    <th>HoDs</th>
                    <th>Supervisors</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($departments as $i => $d): ?>
                <tr>
                    <td style="color:var(--text-muted)"><?= $i + 1 ?></td>
                    <td style="font-weight:600"><?= e($d['name']) ?></td>
                    <td><span class="badge badge-secondary"><?= e($d['code']) ?></span></td>
                    <td style="font-size:12.5px"><?= e($d['faculty_name']) ?></td>
                    <td style="font-size:12.5px"><?= e($d['campus_name']) ?></td>
                    <td>
                        <span class="badge badge-primary"><?= $d['hod_count'] ?></span>
                    </td>
                    <td>
                        <span class="badge badge-info"><?= $d['sup_count'] ?></span>
                    </td>
                    <td>
                        <div style="display:flex;gap:6px">
                            <a href="?edit=<?= $d['id'] ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-pencil"></i> Edit
                            </a>
                            <form method="POST" style="display:inline"
                                  onsubmit="return confirm('Delete <?= e(addslashes($d['name'])) ?>?')">
                                <?= csrfInput() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $d['id'] ?>">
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
// Faculty select cascades from campus
const allFaculties = <?= json_encode($faculties) ?>;

function loadFaculties(campusId) {
    const select = document.getElementById('facultySelect');
    select.innerHTML = '<option value="">— Select Faculty —</option>';
    campusId = parseInt(campusId);
    allFaculties.forEach(function(f) {
        if (f.campus_id == campusId) {
            const opt = document.createElement('option');
            opt.value       = f.id;
            opt.textContent = f.name;
            select.appendChild(opt);
        }
    });
}

// On page load — if campus is already selected, populate faculties
(function() {
    const campusSel = document.getElementById('campusSelect');
    if (campusSel && campusSel.value) {
        loadFaculties(campusSel.value);
        <?php if ($editDept): ?>
        document.getElementById('facultySelect').value = <?= $editDept['faculty_id'] ?>;
        <?php endif; ?>
    }
})();

function toggleForm() {
    const f = document.getElementById('deptForm');
    f.style.display = f.style.display === 'none' ? 'block' : 'none';
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>