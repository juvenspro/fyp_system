<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('hod');
$pageTitle  = 'Assign Students';
$activePage = 'assign.php';

$hodId    = currentUserId();
$deptIds  = hodDepartmentIds($hodId);
$campusId = hodCampusId($hodId);
$session  = activeSession();
$error    = '';
$success  = '';

if (empty($deptIds)) {
    require_once dirname(__DIR__) . '/includes/header.php';
    echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> No department assigned to your account.</div>';
    require_once dirname(__DIR__) . '/includes/footer.php';
    exit;
}

if (!$session) {
    require_once dirname(__DIR__) . '/includes/header.php';
    echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> No active academic session. Ask the System Administrator to create one.</div>';
    require_once dirname(__DIR__) . '/includes/footer.php';
    exit;
}

$deptPlaceholders = implode(',', array_fill(0, count($deptIds), '?'));

// ============================================================
// Handle POST actions
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form submission.';
    } else {
        $postAction = $_POST['post_action'] ?? '';

        // ---- Register + assign new student ----
        if ($postAction === 'add_student') {
            $fullName    = trim($_POST['full_name']    ?? '');
            $regNumber   = strtoupper(trim($_POST['reg_number'] ?? ''));
            $phone       = trim($_POST['phone']        ?? '');
            $email       = strtolower(trim($_POST['email'] ?? ''));
            $deptId      = (int)($_POST['department_id'] ?? 0);
            $supervisorId= (int)($_POST['supervisor_id'] ?? 0);

            if (empty($fullName) || empty($regNumber) || !$deptId || !$supervisorId) {
                $error = 'Full name, registration number, department and supervisor are required.';
            } elseif (!in_array($deptId, $deptIds)) {
                $error = 'Invalid department selected.';
            } elseif (db()->count("SELECT COUNT(*) FROM users WHERE reg_number = ?", [$regNumber])) {
                $error = 'A student with this registration number already exists.';
            } else {
                db()->beginTransaction();
                try {
                    // Create student user account
                    $hash = password_hash(DEFAULT_STUDENT_PASSWORD, PASSWORD_BCRYPT);
                    db()->execute(
                        "INSERT INTO users
                            (full_name, reg_number, email, password, role, campus_id, department_id, phone, is_active)
                         VALUES (?, ?, ?, ?, 'student', ?, ?, ?, 1)",
                        [$fullName, $regNumber, $email ?: null, $hash, $campusId, $deptId, $phone]
                    );
                    $studentId = db()->lastInsertId();

                    // Assign to supervisor
                    db()->execute(
                        "INSERT INTO student_assignments
                            (student_id, supervisor_id, hod_id, session_id, campus_id, department_id)
                         VALUES (?, ?, ?, ?, ?, ?)",
                        [$studentId, $supervisorId, $hodId, $session['id'], $campusId, $deptId]
                    );

                    // Notify supervisor
                    $student = db()->fetchOne("SELECT full_name FROM users WHERE id = ?", [$studentId]);
                    createNotification(
                        $supervisorId,
                        'New Student Assigned',
                        "Student {$fullName} ({$regNumber}) has been assigned to you.",
                        APP_URL . '/supervisor/my_students.php'
                    );

                    logActivity('Assign Student', "Registered & assigned student $regNumber to supervisor $supervisorId");
                    db()->commit();
                    redirect(APP_URL . '/hod/assign.php', "Student {$fullName} registered and assigned successfully.");
                } catch (Exception $e) {
                    db()->rollback();
                    $error = 'Failed: ' . $e->getMessage();
                }
            }

        // ---- Reassign student to different supervisor ----
        } elseif ($postAction === 'reassign') {
            $assignId     = (int)$_POST['assignment_id'];
            $newSupervisor= (int)$_POST['new_supervisor_id'];
            if (!$assignId || !$newSupervisor) {
                $error = 'Invalid reassignment data.';
            } else {
                $assign = db()->fetchOne("SELECT * FROM student_assignments WHERE id = ?", [$assignId]);
                if ($assign && in_array($assign['department_id'], $deptIds)) {
                    db()->execute(
                        "UPDATE student_assignments SET supervisor_id = ? WHERE id = ?",
                        [$newSupervisor, $assignId]
                    );
                    createNotification(
                        $newSupervisor,
                        'Student Reassigned to You',
                        'A student has been reassigned to your supervision.',
                        APP_URL . '/supervisor/my_students.php'
                    );
                    logActivity('Reassign Student', "Assignment $assignId reassigned to supervisor $newSupervisor");
                    redirect(APP_URL . '/hod/assign.php', 'Student reassigned successfully.');
                } else {
                    $error = 'Assignment not found or access denied.';
                }
            }

        // ---- Remove student assignment ----
        } elseif ($postAction === 'remove') {
            $studentId = (int)$_POST['student_id'];
            $assign    = db()->fetchOne(
                "SELECT * FROM student_assignments WHERE student_id = ? AND campus_id = ?",
                [$studentId, $campusId]
            );
            if ($assign && in_array($assign['department_id'], $deptIds)) {
                db()->execute("DELETE FROM student_assignments WHERE student_id = ?", [$studentId]);
                db()->execute("UPDATE users SET is_active = 0 WHERE id = ?", [$studentId]);
                logActivity('Remove Student', "Deactivated student $studentId");
                redirect(APP_URL . '/hod/assign.php', 'Student removed and deactivated.');
            } else {
                $error = 'Student not found or access denied.';
            }
        }
    }
}

// ============================================================
// Load data
// ============================================================

// Supervisors in HoD's departments
$supervisors = db()->fetchAll(
    "SELECT DISTINCT u.id, u.full_name, u.phone, u.email,
            COUNT(DISTINCT sa.student_id) AS student_count
     FROM supervisor_departments sd
     JOIN users u ON sd.supervisor_id = u.id AND u.is_active = 1
     LEFT JOIN student_assignments sa ON sa.supervisor_id = u.id
                AND sa.session_id = ? AND sa.campus_id = ?
     WHERE sd.department_id IN ($deptPlaceholders)
     GROUP BY u.id
     ORDER BY u.full_name",
    array_merge([$session['id'], $campusId], $deptIds)
);

// Departments for this HoD
$myDepts = db()->fetchAll(
    "SELECT d.* FROM departments d
     JOIN hod_departments hd ON hd.department_id = d.id
     WHERE hd.hod_id = ?",
    [$hodId]
);

// All assigned students for this session + campus
$filterSup  = (int)($_GET['supervisor_id'] ?? 0);
$filterDept = (int)($_GET['dept_id'] ?? 0);

$studentQuery = "
    SELECT u.id, u.full_name, u.reg_number, u.phone, u.email,
           sa.id AS assignment_id, sa.assigned_at,
           sup.full_name AS supervisor_name, sup.id AS supervisor_id,
           d.name AS dept_name
    FROM student_assignments sa
    JOIN users u   ON sa.student_id    = u.id
    JOIN users sup ON sa.supervisor_id = sup.id
    JOIN departments d ON sa.department_id = d.id
    WHERE sa.department_id IN ($deptPlaceholders)
      AND sa.campus_id = ?
      AND sa.session_id = ?
";
$params = array_merge($deptIds, [$campusId, $session['id']]);

if ($filterSup) {
    $studentQuery .= " AND sa.supervisor_id = ?";
    $params[] = $filterSup;
}
if ($filterDept) {
    $studentQuery .= " AND sa.department_id = ?";
    $params[] = $filterDept;
}
$studentQuery .= " ORDER BY sup.full_name, u.full_name";
$students = db()->fetchAll($studentQuery, $params);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header-row">
    <div class="page-header" style="margin-bottom:0">
        <h1><i class="bi bi-person-plus" style="color:var(--primary-light)"></i> Assign Students</h1>
        <p>Register students and assign them to supervisors &mdash; Session <strong><?= e($session['name']) ?></strong></p>
    </div>
    <button class="btn btn-primary" onclick="toggleForm()">
        <i class="bi bi-plus-lg"></i> Add Student
    </button>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Add Student Form -->
<div class="card mb-3" id="addStudentForm" style="display:none">
    <div class="card-header">
        <div class="card-title"><i class="bi bi-person-plus"></i> Register &amp; Assign New Student</div>
        <button class="btn btn-sm btn-secondary" onclick="toggleForm()">Cancel</button>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrfInput() ?>
            <input type="hidden" name="post_action" value="add_student">

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Full Name *</label>
                    <input type="text" name="full_name" class="form-control" required
                           placeholder="Student full name">
                </div>
                <div class="form-group">
                    <label class="form-label">Registration Number *</label>
                    <input type="text" name="reg_number" class="form-control" required
                           placeholder="e.g. 24UNILAK23456"
                           style="text-transform:uppercase">
                    <div class="form-hint">This will be the student's login username</div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Phone Number</label>
                    <input type="text" name="phone" class="form-control"
                           placeholder="+250 7xx xxx xxx">
                </div>
                <div class="form-group">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email" class="form-control"
                           placeholder="student@email.com (optional)">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Department *</label>
                    <select name="department_id" class="form-control" id="deptSelect"
                            onchange="loadSupervisors(this.value)" required>
                        <option value="">— Select Department —</option>
                        <?php foreach ($myDepts as $d): ?>
                        <option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Assign to Supervisor *</label>
                    <select name="supervisor_id" class="form-control" id="supSelect" required>
                        <option value="">— Select Department First —</option>
                        <?php foreach ($supervisors as $s): ?>
                        <option value="<?= $s['id'] ?>" class="sup-option" style="display:none"
                                data-count="<?= $s['student_count'] ?>">
                            <?= e($s['full_name']) ?> (<?= $s['student_count'] ?> student<?= $s['student_count'] != 1 ? 's' : '' ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="alert alert-info" style="margin-bottom:16px">
                <i class="bi bi-info-circle"></i>
                Default password for all students is <strong>M00dle!!</strong> — they can change it after first login.
            </div>

            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Register &amp; Assign Student
            </button>
        </form>
    </div>
</div>

<!-- Supervisor Summary Cards -->
<div class="grid grid-3 mb-3">
    <?php foreach ($supervisors as $sup): ?>
    <div class="card" style="padding:16px">
        <div style="display:flex;align-items:center;gap:12px">
            <div style="width:40px;height:40px;border-radius:50%;background:var(--accent-light);
                        display:flex;align-items:center;justify-content:center;flex-shrink:0;
                        font-size:13px;font-weight:700;color:var(--primary)">
                <?= strtoupper(substr($sup['full_name'], 0, 2)) ?>
            </div>
            <div style="flex:1;min-width:0">
                <div style="font-size:13px;font-weight:700;white-space:nowrap;overflow:hidden;
                            text-overflow:ellipsis"><?= e($sup['full_name']) ?></div>
                <div style="font-size:12px;color:var(--text-muted)">
                    <i class="bi bi-mortarboard"></i> <?= $sup['student_count'] ?> student<?= $sup['student_count'] != 1 ? 's' : '' ?> assigned
                </div>
            </div>
        </div>
        <div style="margin-top:10px">
            <a href="?supervisor_id=<?= $sup['id'] ?>"
               class="btn btn-sm <?= $filterSup == $sup['id'] ? 'btn-primary' : 'btn-outline-primary' ?>"
               style="width:100%;justify-content:center">
                View Students
            </a>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Filter bar -->
<div class="card mb-3" style="padding:14px 18px">
    <form method="GET" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <label style="font-size:13px;font-weight:600;color:var(--text-muted)">Filter:</label>
        <select name="supervisor_id" class="form-control" style="width:auto;min-width:200px"
                onchange="this.form.submit()">
            <option value="">All Supervisors</option>
            <?php foreach ($supervisors as $sup): ?>
            <option value="<?= $sup['id'] ?>" <?= $filterSup == $sup['id'] ? 'selected' : '' ?>>
                <?= e($sup['full_name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <select name="dept_id" class="form-control" style="width:auto;min-width:180px"
                onchange="this.form.submit()">
            <option value="">All Departments</option>
            <?php foreach ($myDepts as $d): ?>
            <option value="<?= $d['id'] ?>" <?= $filterDept == $d['id'] ? 'selected' : '' ?>>
                <?= e($d['name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <?php if ($filterSup || $filterDept): ?>
        <a href="<?= APP_URL ?>/hod/assign.php" class="btn btn-sm btn-secondary">Clear</a>
        <?php endif; ?>
        <span style="margin-left:auto;font-size:13px;color:var(--text-muted)">
            <strong><?= count($students) ?></strong> student<?= count($students) != 1 ? 's' : '' ?> found
        </span>
    </form>
</div>

<!-- Students Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="bi bi-list-ul"></i>
            Assigned Students — <?= e($session['name']) ?>
        </div>
    </div>
    <?php if (empty($students)): ?>
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-mortarboard"></i>
            <h4>No students assigned yet</h4>
            <p>Use the "Add Student" button to register and assign students.</p>
        </div>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Student Name</th>
                    <th>Reg Number</th>
                    <th>Department</th>
                    <th>Supervisor</th>
                    <th>Assigned</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $i => $s): ?>
                <tr>
                    <td style="color:var(--text-muted)"><?= $i + 1 ?></td>
                    <td>
                        <div style="font-weight:600"><?= e($s['full_name']) ?></div>
                        <?php if ($s['phone']): ?>
                        <div style="font-size:11.5px;color:var(--text-muted)"><?= e($s['phone']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge badge-secondary"><?= e($s['reg_number']) ?></span></td>
                    <td style="font-size:12.5px"><?= e($s['dept_name']) ?></td>
                    <td>
                        <div style="font-size:13px;font-weight:600"><?= e($s['supervisor_name']) ?></div>
                    </td>
                    <td style="font-size:11.5px;color:var(--text-muted)"><?= fdate($s['assigned_at']) ?></td>
                    <td>
                        <div style="display:flex;gap:5px">
                            <!-- Reassign -->
                            <button class="btn btn-sm btn-outline-primary"
                                    onclick="showReassign(<?= $s['assignment_id'] ?>, '<?= e(addslashes($s['full_name'])) ?>', <?= $s['supervisor_id'] ?>)"
                                    title="Reassign to different supervisor">
                                <i class="bi bi-arrow-left-right"></i>
                            </button>
                            <!-- Remove -->
                            <form method="POST" style="display:inline"
                                  onsubmit="return confirm('Remove <?= e(addslashes($s['full_name'])) ?>? Their account will be deactivated.')">
                                <?= csrfInput() ?>
                                <input type="hidden" name="post_action" value="remove">
                                <input type="hidden" name="student_id"  value="<?= $s['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Remove student">
                                    <i class="bi bi-person-dash"></i>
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

<!-- Reassign Modal -->
<div id="reassignModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);
     z-index:999;align-items:center;justify-content:center">
    <div style="background:white;border-radius:14px;padding:28px;max-width:400px;width:90%;
                box-shadow:0 20px 60px rgba(0,0,0,.2)">
        <h3 style="font-size:16px;font-weight:700;margin-bottom:6px">Reassign Student</h3>
        <p id="reassignStudentName" style="font-size:13px;color:var(--text-muted);margin-bottom:18px"></p>
        <form method="POST">
            <?= csrfInput() ?>
            <input type="hidden" name="post_action"    value="reassign">
            <input type="hidden" name="assignment_id"  id="reassignAssignId">
            <div class="form-group">
                <label class="form-label">New Supervisor *</label>
                <select name="new_supervisor_id" class="form-control" id="reassignSupSelect" required>
                    <option value="">— Select Supervisor —</option>
                    <?php foreach ($supervisors as $sup): ?>
                    <option value="<?= $sup['id'] ?>"><?= e($sup['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:flex;gap:8px;margin-top:8px">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Reassign</button>
                <button type="button" class="btn btn-secondary" onclick="closeReassign()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
// Supervisor data per department
const supervisorsByDept = {};
<?php foreach ($myDepts as $dept): ?>
(function() {
    const deptId = <?= $dept['id'] ?>;
    supervisorsByDept[deptId] = [];
    <?php
    $deptSups = db()->fetchAll(
        "SELECT u.id, u.full_name,
                (SELECT COUNT(*) FROM student_assignments sa
                 WHERE sa.supervisor_id = u.id AND sa.session_id = ?) AS student_count
         FROM supervisor_departments sd
         JOIN users u ON sd.supervisor_id = u.id AND u.is_active = 1
         WHERE sd.department_id = ?
         ORDER BY u.full_name",
        [$session['id'], $dept['id']]
    );
    foreach ($deptSups as $ds):
    ?>
    supervisorsByDept[deptId].push({
        id: <?= $ds['id'] ?>,
        name: <?= json_encode($ds['full_name']) ?>,
        count: <?= $ds['student_count'] ?>
    });
    <?php endforeach; ?>
})();
<?php endforeach; ?>

function loadSupervisors(deptId) {
    const sel = document.getElementById('supSelect');
    sel.innerHTML = '<option value="">— Select Supervisor —</option>';
    deptId = parseInt(deptId);
    if (!deptId || !supervisorsByDept[deptId]) return;
    supervisorsByDept[deptId].forEach(function(s) {
        const opt = document.createElement('option');
        opt.value       = s.id;
        opt.textContent = s.name + ' (' + s.count + ' student' + (s.count != 1 ? 's' : '') + ')';
        sel.appendChild(opt);
    });
}

function toggleForm() {
    const f = document.getElementById('addStudentForm');
    f.style.display = f.style.display === 'none' ? 'block' : 'none';
    if (f.style.display === 'block') f.scrollIntoView({ behavior: 'smooth' });
}

function showReassign(assignId, studentName, currentSupId) {
    document.getElementById('reassignAssignId').value     = assignId;
    document.getElementById('reassignStudentName').textContent = 'Student: ' + studentName;
    document.getElementById('reassignSupSelect').value    = '';
    // Remove current supervisor from options
    Array.from(document.getElementById('reassignSupSelect').options).forEach(function(opt) {
        opt.disabled = (opt.value == currentSupId);
    });
    document.getElementById('reassignModal').style.display = 'flex';
}

function closeReassign() {
    document.getElementById('reassignModal').style.display = 'none';
}

document.getElementById('reassignModal').addEventListener('click', function(e) {
    if (e.target === this) closeReassign();
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>