<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('hod');
$pageTitle  = 'Panel Schedule';
$activePage = 'panels.php';

$hodId    = currentUserId();
$deptIds  = hodDepartmentIds($hodId);
$campusId = hodCampusId($hodId);
$session  = activeSession();
$error    = '';

if (empty($deptIds)) {
    require_once dirname(__DIR__) . '/includes/header.php';
    echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> No department assigned.</div>';
    require_once dirname(__DIR__) . '/includes/footer.php';
    exit;
}

$deptPlaceholders = implode(',', array_fill(0, count($deptIds), '?'));

// ============================================================
// Handle POST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } else {
        $postAction = $_POST['post_action'] ?? '';

        // ---- Create new panel ----
        if ($postAction === 'create_panel') {
            $deptId    = (int)($_POST['department_id'] ?? 0);
            $date      = $_POST['presentation_date'] ?? '';
            $time      = $_POST['presentation_time'] ?? '';
            $venue     = trim($_POST['venue'] ?? '');
            $notes     = trim($_POST['notes'] ?? '');
            $panelists = $_POST['panelist_ids'] ?? [];
            $students  = $_POST['student_ids']  ?? [];

            if (!$deptId || empty($date) || empty($time) || count($panelists) !== 2) {
                $error = 'Department, date, time and exactly 2 panelists are required.';
            } elseif (!in_array($deptId, $deptIds)) {
                $error = 'Invalid department.';
            } elseif (empty($students)) {
                $error = 'Please select at least one student for this panel.';
            } else {
                // Validate: no panelist should be supervisor of any selected student
                foreach ($panelists as $pId) {
                    $pId = (int)$pId;
                    foreach ($students as $sId) {
                        $sId = (int)$sId;
                        $conflict = db()->count(
                            "SELECT COUNT(*) FROM student_assignments
                             WHERE student_id = ? AND supervisor_id = ?",
                            [$sId, $pId]
                        );
                        if ($conflict) {
                            $supName = db()->fetchOne("SELECT full_name FROM users WHERE id = ?", [$pId]);
                            $stuName = db()->fetchOne("SELECT full_name FROM users WHERE id = ?", [$sId]);
                            $error   = 'Conflict: ' . $supName['full_name'] . ' supervises ' .
                                       $stuName['full_name'] . ' and cannot be their panelist.';
                            break 2;
                        }
                    }
                }

                if (!$error) {
                    db()->beginTransaction();
                    try {
                        db()->execute(
                            "INSERT INTO panel_presentations
                                (session_id, department_id, campus_id, scheduled_by,
                                 presentation_date, presentation_time, venue, notes)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                            [$session['id'], $deptId, $campusId, $hodId, $date, $time, $venue, $notes]
                        );
                        $panelId = db()->lastInsertId();

                        // Add panelists
                        foreach ($panelists as $pId) {
                            $pId = (int)$pId;
                            db()->execute(
                                "INSERT INTO panel_members (presentation_id, supervisor_id) VALUES (?, ?)",
                                [$panelId, $pId]
                            );
                            // Notify panelist
                            createNotification(
                                $pId,
                                'You Have Been Assigned as Panelist',
                                "You are assigned as a panelist on " . fdate($date) . " at $time" . ($venue ? " in $venue" : '') . ".",
                                APP_URL . '/supervisor/panel_review.php'
                            );
                        }

                        // Add students
                        foreach ($students as $sId) {
                            $sId = (int)$sId;
                            db()->execute(
                                "INSERT INTO panel_students (presentation_id, student_id) VALUES (?, ?)",
                                [$panelId, $sId]
                            );
                            // Notify student
                            createNotification(
                                $sId,
                                'Panel Presentation Scheduled',
                                "Your panel presentation is scheduled for " . fdate($date) . " at $time" . ($venue ? " in $venue" : '') . ".",
                                APP_URL . '/student/dashboard.php'
                            );
                        }

                        db()->commit();
                        logActivity('Schedule Panel', "Panel $panelId created for dept $deptId on $date");
                        redirect(APP_URL . '/hod/panels.php', 'Panel scheduled successfully.');
                    } catch (Exception $e) {
                        db()->rollback();
                        $error = 'Failed to create panel: ' . $e->getMessage();
                    }
                }
            }

        // ---- Mark panel as completed ----
        } elseif ($postAction === 'complete_panel') {
            $panelId = (int)$_POST['panel_id'];
            $panel   = db()->fetchOne(
                "SELECT * FROM panel_presentations WHERE id = ? AND department_id IN ($deptPlaceholders)",
                array_merge([$panelId], $deptIds)
            );
            if ($panel) {
                db()->execute(
                    "UPDATE panel_presentations SET status = 'completed' WHERE id = ?",
                    [$panelId]
                );
                logActivity('Complete Panel', "Panel $panelId marked as completed");
                redirect(APP_URL . '/hod/panels.php', 'Panel marked as completed.');
            } else {
                $error = 'Panel not found.';
            }

        // ---- Postpone panel ----
        } elseif ($postAction === 'postpone_panel') {
            $panelId = (int)$_POST['panel_id'];
            $panel   = db()->fetchOne(
                "SELECT * FROM panel_presentations WHERE id = ? AND department_id IN ($deptPlaceholders)",
                array_merge([$panelId], $deptIds)
            );
            if ($panel) {
                db()->execute(
                    "UPDATE panel_presentations SET status = 'postponed' WHERE id = ?",
                    [$panelId]
                );
                logActivity('Postpone Panel', "Panel $panelId postponed");
                redirect(APP_URL . '/hod/panels.php', 'Panel postponed.');
            } else {
                $error = 'Panel not found.';
            }
        }
    }
}

// ============================================================
// Load data for create form
// ============================================================

// All supervisors in HoD's departments (for panelist selection)
$allSupervisors = db()->fetchAll(
    "SELECT DISTINCT u.id, u.full_name
     FROM supervisor_departments sd
     JOIN users u ON sd.supervisor_id = u.id AND u.is_active = 1
     WHERE sd.department_id IN ($deptPlaceholders)
     ORDER BY u.full_name",
    $deptIds
);

// Students who have had their book confirmed (waiting for panel)
// and are NOT already in a scheduled panel
$waitingStudents = db()->fetchAll(
    "SELECT u.id, u.full_name, u.reg_number,
            sa.supervisor_id,
            sup.full_name AS supervisor_name,
            sa.department_id,
            d.name AS dept_name,
            bs.received_at
     FROM book_submissions bs
     JOIN users u ON bs.student_id = u.id
     JOIN student_assignments sa ON sa.student_id = u.id
     JOIN users sup ON sa.supervisor_id = sup.id
     JOIN departments d ON sa.department_id = d.id
     WHERE sa.department_id IN ($deptPlaceholders)
       AND sa.campus_id = ?
       AND bs.status = 'received'
       AND u.id NOT IN (
           SELECT ps.student_id
           FROM panel_students ps
           JOIN panel_presentations pp ON ps.presentation_id = pp.id
           WHERE pp.status = 'scheduled'
       )
     ORDER BY d.name, sup.full_name, u.full_name",
    array_merge($deptIds, [$campusId])
);

// All panels for this HoD's departments
$filterStatus = $_GET['status'] ?? '';
$panelQuery = "
    SELECT pp.*,
           d.name AS dept_name,
           hod.full_name AS scheduled_by_name,
           COUNT(DISTINCT pm.id) AS member_count,
           COUNT(DISTINCT ps.id) AS student_count
    FROM panel_presentations pp
    JOIN departments d ON pp.department_id = d.id
    JOIN users hod ON pp.scheduled_by = hod.id
    LEFT JOIN panel_members  pm ON pm.presentation_id = pp.id
    LEFT JOIN panel_students ps ON ps.presentation_id = pp.id
    WHERE pp.department_id IN ($deptPlaceholders)
      AND pp.campus_id = ?
";
$params = array_merge($deptIds, [$campusId]);
if ($filterStatus) { $panelQuery .= " AND pp.status = ?"; $params[] = $filterStatus; }
$panelQuery .= " GROUP BY pp.id ORDER BY pp.presentation_date DESC";
$panels = db()->fetchAll($panelQuery, $params);

// HoD's departments for the form
$myDepts = db()->fetchAll(
    "SELECT d.* FROM departments d
     JOIN hod_departments hd ON hd.department_id = d.id WHERE hd.hod_id = ?",
    [$hodId]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header-row">
    <div class="page-header" style="margin-bottom:0">
        <h1><i class="bi bi-people" style="color:var(--primary-light)"></i> Panel Schedule</h1>
        <p>Schedule and manage panel presentations. Supervisors cannot panel their own students.</p>
    </div>
    <?php if (!empty($waitingStudents)): ?>
    <button class="btn btn-primary" onclick="toggleCreateForm()">
        <i class="bi bi-plus-lg"></i> Create Panel
        <span style="background:rgba(255,255,255,.25);padding:1px 7px;border-radius:10px;font-size:11px;margin-left:4px">
            <?= count($waitingStudents) ?> waiting
        </span>
    </button>
    <?php else: ?>
    <button class="btn btn-secondary" title="No students in the waiting list yet" disabled>
        <i class="bi bi-plus-lg"></i> Create Panel
    </button>
    <?php endif; ?>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<?php if (empty($waitingStudents) && empty($panels)): ?>
<div class="alert alert-info">
    <i class="bi bi-info-circle"></i>
    No students are ready for panel yet. Students must submit their book and you must confirm receipt on the
    <a href="<?= APP_URL ?>/hod/book_submissions.php" style="font-weight:600">Book Submissions</a> page first.
</div>
<?php endif; ?>

<!-- ============================================================
     CREATE PANEL FORM
     ============================================================ -->
<div class="card mb-3" id="createPanelForm"
     style="display:<?= ($error && isset($_POST['post_action'])) ? 'block' : 'none' ?>">
    <div class="card-header">
        <div class="card-title"><i class="bi bi-plus-circle"></i> Create New Panel</div>
        <button class="btn btn-sm btn-secondary" onclick="toggleCreateForm()">Cancel</button>
    </div>
    <div class="card-body">
        <form method="POST" id="panelForm">
            <?= csrfInput() ?>
            <input type="hidden" name="post_action" value="create_panel">

            <!-- Step 1: Basic info -->
            <div style="background:var(--border-light);border-radius:var(--radius);
                        padding:14px 16px;margin-bottom:18px">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;
                            letter-spacing:.5px;color:var(--text-muted);margin-bottom:12px">
                    Step 1 — Panel Details
                </div>
                <div class="form-row">
                    <div class="form-group" style="margin-bottom:0">
                        <label class="form-label">Department *</label>
                        <select name="department_id" class="form-control" required>
                            <option value="">— Select Department —</option>
                            <?php foreach ($myDepts as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0">
                        <label class="form-label">Venue</label>
                        <input type="text" name="venue" class="form-control"
                               placeholder="e.g. Conference Room A">
                    </div>
                </div>
                <div class="form-row" style="margin-top:14px">
                    <div class="form-group" style="margin-bottom:0">
                        <label class="form-label">Presentation Date *</label>
                        <input type="date" name="presentation_date" class="form-control"
                               min="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group" style="margin-bottom:0">
                        <label class="form-label">Presentation Time *</label>
                        <input type="time" name="presentation_time" class="form-control" required>
                    </div>
                </div>
                <div class="form-group" style="margin-top:14px;margin-bottom:0">
                    <label class="form-label">Notes (optional)</label>
                    <textarea name="notes" class="form-control" rows="2"
                              placeholder="Additional instructions..."></textarea>
                </div>
            </div>

            <!-- Step 2: Select panelists -->
            <div style="background:var(--border-light);border-radius:var(--radius);
                        padding:14px 16px;margin-bottom:18px">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;
                            letter-spacing:.5px;color:var(--text-muted);margin-bottom:4px">
                    Step 2 — Select Panelists (exactly 2)
                </div>
                <div class="form-hint" style="margin-bottom:12px">
                    <i class="bi bi-info-circle"></i>
                    After selecting panelists, only students <strong>NOT supervised by them</strong>
                    will appear in Step 3.
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px">
                    <?php foreach ($allSupervisors as $sup): ?>
                    <label style="display:flex;align-items:center;gap:8px;padding:10px 12px;
                                  border-radius:8px;border:1.5px solid var(--border);
                                  cursor:pointer;font-size:13px;background:white;
                                  transition:border-color .15s"
                           id="pLabel_<?= $sup['id'] ?>">
                        <input type="checkbox" name="panelist_ids[]" value="<?= $sup['id'] ?>"
                               class="panelist-cb" style="accent-color:var(--primary)"
                               onchange="updateStudentList()">
                        <span><?= e($sup['full_name']) ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div id="panelistCount" style="margin-top:10px;font-size:12.5px;font-weight:600;color:var(--text-muted)">
                    0 / 2 panelists selected
                </div>
            </div>

            <!-- Step 3: Select students -->
            <div style="background:var(--border-light);border-radius:var(--radius);
                        padding:14px 16px;margin-bottom:18px">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;
                            letter-spacing:.5px;color:var(--text-muted);margin-bottom:4px">
                    Step 3 — Assign Students to This Panel
                </div>
                <div class="form-hint" style="margin-bottom:12px">
                    Students supervised by selected panelists are automatically hidden.
                </div>

                <?php if (empty($waitingStudents)): ?>
                <div class="alert alert-warning" style="margin-bottom:0">
                    <i class="bi bi-exclamation-triangle"></i>
                    No students in the waiting list. Confirm book submissions first.
                </div>
                <?php else: ?>
                <div id="studentList"
                     style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:8px">
                    <?php foreach ($waitingStudents as $stu): ?>
                    <label class="student-item"
                           data-supervisor="<?= $stu['supervisor_id'] ?>"
                           data-dept="<?= $stu['department_id'] ?>"
                           style="display:flex;align-items:center;gap:8px;padding:10px 12px;
                                  border-radius:8px;border:1.5px solid var(--border);
                                  cursor:pointer;font-size:13px;background:white;
                                  transition:border-color .15s">
                        <input type="checkbox" name="student_ids[]" value="<?= $stu['id'] ?>"
                               style="accent-color:var(--primary)">
                        <div>
                            <div style="font-weight:600"><?= e($stu['full_name']) ?></div>
                            <div style="font-size:11px;color:var(--text-muted)">
                                <?= e($stu['reg_number']) ?> &middot; <?= e($stu['dept_name']) ?>
                            </div>
                            <div style="font-size:11px;color:var(--accent)">
                                Sup: <?= e($stu['supervisor_name']) ?>
                            </div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div style="display:flex;justify-content:flex-end;margin-top:10px;gap:8px">
                    <button type="button" onclick="selectAllVisible()" class="btn btn-sm btn-secondary">
                        Select All Visible
                    </button>
                    <button type="button" onclick="deselectAll()" class="btn btn-sm btn-secondary">
                        Deselect All
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary btn-lg"
                    onclick="return validatePanel()">
                <i class="bi bi-calendar-plus"></i> Create Panel
            </button>
        </form>
    </div>
</div>

<!-- Filter -->
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
    <a href="?" class="btn btn-sm <?= !$filterStatus ? 'btn-primary' : 'btn-secondary' ?>">All Panels</a>
    <a href="?status=scheduled"  class="btn btn-sm <?= $filterStatus === 'scheduled'  ? 'btn-primary' : 'btn-secondary' ?>">Scheduled</a>
    <a href="?status=completed"  class="btn btn-sm <?= $filterStatus === 'completed'  ? 'btn-primary' : 'btn-secondary' ?>">Completed</a>
    <a href="?status=postponed"  class="btn btn-sm <?= $filterStatus === 'postponed'  ? 'btn-primary' : 'btn-secondary' ?>">Postponed</a>
</div>

<!-- Panels List -->
<?php if (empty($panels)): ?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-calendar-x"></i>
            <h4>No panels yet</h4>
            <p>Create your first panel when students are on the waiting list.</p>
        </div>
    </div>
</div>
<?php else: ?>
<?php foreach ($panels as $panel): ?>
<?php
$panelists = db()->fetchAll(
    "SELECT u.full_name, u.id FROM panel_members pm
     JOIN users u ON pm.supervisor_id = u.id
     WHERE pm.presentation_id = ?",
    [$panel['id']]
);
$panelStudents = db()->fetchAll(
    "SELECT u.full_name, u.reg_number,
            pm2.total_marks, pm2.mark_out_of_100
     FROM panel_students ps
     JOIN users u ON ps.student_id = u.id
     LEFT JOIN panel_marks pm2 ON pm2.student_id = u.id AND pm2.presentation_id = ps.presentation_id
     WHERE ps.presentation_id = ?
     ORDER BY u.full_name",
    [$panel['id']]
);
?>
<div class="card mb-3">
    <div class="card-header">
        <div style="flex:1">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <div style="font-size:15px;font-weight:700">
                    <i class="bi bi-calendar-event" style="color:var(--primary-light)"></i>
                    <?= fdate($panel['presentation_date'], 'l, d F Y') ?>
                    at <?= date('H:i', strtotime($panel['presentation_time'])) ?>
                </div>
                <?= statusBadge($panel['status']) ?>
                <span class="badge badge-secondary"><?= e($panel['dept_name']) ?></span>
                <?php if ($panel['venue']): ?>
                <span style="font-size:12px;color:var(--text-muted)">
                    <i class="bi bi-geo-alt"></i> <?= e($panel['venue']) ?>
                </span>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($panel['status'] === 'scheduled'): ?>
        <div style="display:flex;gap:6px">
            <form method="POST" style="display:inline"
                  onsubmit="return confirm('Mark this panel as completed?')">
                <?= csrfInput() ?>
                <input type="hidden" name="post_action" value="complete_panel">
                <input type="hidden" name="panel_id" value="<?= $panel['id'] ?>">
                <button type="submit" class="btn btn-sm btn-success">
                    <i class="bi bi-check-circle"></i> Mark Complete
                </button>
            </form>
            <form method="POST" style="display:inline">
                <?= csrfInput() ?>
                <input type="hidden" name="post_action" value="postpone_panel">
                <input type="hidden" name="panel_id" value="<?= $panel['id'] ?>">
                <button type="submit" class="btn btn-sm btn-warning"
                        onclick="return confirm('Postpone this panel?')">
                    <i class="bi bi-clock"></i> Postpone
                </button>
            </form>
        </div>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <div class="grid grid-2">
            <!-- Panelists -->
            <div>
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;
                            letter-spacing:.5px;color:var(--text-muted);margin-bottom:10px">
                    Panelists
                </div>
                <div style="display:flex;flex-direction:column;gap:8px">
                    <?php foreach ($panelists as $p): ?>
                    <div style="display:flex;align-items:center;gap:10px;padding:8px 12px;
                                background:var(--border-light);border-radius:8px">
                        <div style="width:32px;height:32px;border-radius:50%;
                                    background:var(--primary-light);color:white;
                                    display:flex;align-items:center;justify-content:center;
                                    font-size:11px;font-weight:700;flex-shrink:0">
                            <?= strtoupper(substr($p['full_name'], 0, 2)) ?>
                        </div>
                        <span style="font-size:13px;font-weight:500"><?= e($p['full_name']) ?></span>
                        <span class="badge badge-info" style="margin-left:auto">Panelist</span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Students -->
            <div>
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;
                            letter-spacing:.5px;color:var(--text-muted);margin-bottom:10px">
                    Students (<?= count($panelStudents) ?>)
                </div>
                <div style="display:flex;flex-direction:column;gap:6px">
                    <?php foreach ($panelStudents as $stu): ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;
                                padding:8px 12px;background:var(--border-light);border-radius:8px">
                        <div>
                            <div style="font-size:13px;font-weight:600"><?= e($stu['full_name']) ?></div>
                            <div style="font-size:11.5px;color:var(--text-muted)"><?= e($stu['reg_number']) ?></div>
                        </div>
                        <?php if ($stu['total_marks'] !== null): ?>
                        <div style="text-align:right">
                            <div style="font-size:16px;font-weight:800;color:var(--primary)">
                                <?= $stu['total_marks'] ?>/20
                            </div>
                            <div style="font-size:11px;color:var(--text-muted)">
                                = <?= $stu['mark_out_of_100'] ?>/100
                            </div>
                        </div>
                        <?php else: ?>
                        <span class="badge badge-warning">Marks Pending</span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php if ($panel['notes']): ?>
        <div style="margin-top:14px;padding:10px 14px;background:#f8fafc;border-radius:8px;
                    font-size:13px;color:var(--text-secondary)">
            <i class="bi bi-sticky"></i> <?= e($panel['notes']) ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<script>
// Student data for filtering
const studentItems = document.querySelectorAll('.student-item');
const panelistCbs  = document.querySelectorAll('.panelist-cb');

function updateStudentList() {
    // Get selected panelist IDs
    const selected = [];
    panelistCbs.forEach(function(cb) {
        if (cb.checked) selected.push(parseInt(cb.value));
        // Limit to 2
        const totalChecked = document.querySelectorAll('.panelist-cb:checked').length;
        if (totalChecked > 2) { cb.checked = false; }
    });

    const checkedNow = Array.from(document.querySelectorAll('.panelist-cb:checked'))
                            .map(cb => parseInt(cb.value));

    // Update counter
    document.getElementById('panelistCount').textContent =
        checkedNow.length + ' / 2 panelists selected';
    document.getElementById('panelistCount').style.color =
        checkedNow.length === 2 ? 'var(--success)' : 'var(--text-muted)';

    // Show/hide students based on their supervisor
    studentItems.forEach(function(item) {
        const supId = parseInt(item.dataset.supervisor);
        const cb    = item.querySelector('input[type="checkbox"]');
        if (checkedNow.includes(supId)) {
            // This student's supervisor is a panelist — hide
            item.style.display = 'none';
            cb.checked         = false;
        } else {
            item.style.display = '';
        }
    });
}

function selectAllVisible() {
    studentItems.forEach(function(item) {
        if (item.style.display !== 'none') {
            item.querySelector('input').checked = true;
        }
    });
}

function deselectAll() {
    studentItems.forEach(function(item) {
        item.querySelector('input').checked = false;
    });
}

function validatePanel() {
    const panelists = document.querySelectorAll('.panelist-cb:checked').length;
    const students  = document.querySelectorAll('#studentList input:checked').length;
    if (panelists !== 2) {
        alert('Please select exactly 2 panelists.');
        return false;
    }
    if (students === 0) {
        alert('Please select at least one student for this panel.');
        return false;
    }
    return true;
}

function toggleCreateForm() {
    const f = document.getElementById('createPanelForm');
    f.style.display = f.style.display === 'none' ? 'block' : 'none';
    if (f.style.display === 'block') f.scrollIntoView({ behavior: 'smooth' });
}

// Highlight panelist labels when checked
panelistCbs.forEach(function(cb) {
    cb.addEventListener('change', function() {
        const label = cb.closest('label');
        label.style.borderColor = cb.checked ? 'var(--primary)' : 'var(--border)';
        label.style.background  = cb.checked ? 'var(--accent-light)' : 'white';
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>