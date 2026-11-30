<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('hod');
$pageTitle  = 'Panel Reports';
$activePage = 'reports.php';

$hodId    = currentUserId();
$deptIds  = hodDepartmentIds($hodId);
$campusId = hodCampusId($hodId);
$session  = activeSession();

if (empty($deptIds)) {
    require_once dirname(__DIR__) . '/includes/header.php';
    echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> No department assigned.</div>';
    require_once dirname(__DIR__) . '/includes/footer.php';
    exit;
}

$deptPlaceholders = implode(',', array_fill(0, count($deptIds), '?'));

// Filter
$filterDept  = (int)($_GET['dept_id']   ?? 0);
$filterPanel = (int)($_GET['panel_id']  ?? 0);

// All completed panels for this HoD
$completedPanels = db()->fetchAll(
    "SELECT pp.*, d.name AS dept_name,
            COUNT(DISTINCT ps.id) AS student_count,
            COUNT(DISTINCT pm2.id) AS marked_count
     FROM panel_presentations pp
     JOIN departments d ON pp.department_id = d.id
     LEFT JOIN panel_students ps ON ps.presentation_id = pp.id
     LEFT JOIN panel_marks pm2 ON pm2.presentation_id = pp.id
     WHERE pp.department_id IN ($deptPlaceholders)
       AND pp.campus_id = ?
       AND pp.status = 'completed'
     GROUP BY pp.id
     ORDER BY pp.presentation_date DESC",
    array_merge($deptIds, [$campusId])
);

// If a specific panel is selected, load its detail
$selectedPanel  = null;
$panelResults   = [];
$panelists      = [];

if ($filterPanel) {
    $selectedPanel = db()->fetchOne(
        "SELECT pp.*, d.name AS dept_name
         FROM panel_presentations pp
         JOIN departments d ON pp.department_id = d.id
         WHERE pp.id = ? AND pp.department_id IN ($deptPlaceholders)",
        array_merge([$filterPanel], $deptIds)
    );

    if ($selectedPanel) {
        // Panelists
        $panelists = db()->fetchAll(
            "SELECT u.full_name FROM panel_members pm
             JOIN users u ON pm.supervisor_id = u.id
             WHERE pm.presentation_id = ?",
            [$filterPanel]
        );

        // Students and their marks
        $panelResults = db()->fetchAll(
            "SELECT u.id AS student_id, u.full_name, u.reg_number,
                    sa.supervisor_id,
                    sup.full_name AS supervisor_name,
                    pm.id AS mark_id,
                    pm.mark_out_of_20,
                    pm.mark_out_of_100,
                    pm.comments,
                    pm.submitted_at AS marked_at,
                    submitter.full_name AS submitted_by_name
             FROM panel_students ps
             JOIN users u ON ps.student_id = u.id
             JOIN student_assignments sa ON sa.student_id = u.id
             JOIN users sup ON sa.supervisor_id = sup.id
             LEFT JOIN panel_marks pm ON pm.student_id = u.id AND pm.presentation_id = ps.presentation_id
             LEFT JOIN users submitter ON pm.submitted_by = submitter.id
             WHERE ps.presentation_id = ?
             ORDER BY u.full_name",
            [$filterPanel]
        );
    }
}

// Department list for filter
$myDepts = db()->fetchAll(
    "SELECT d.* FROM departments d JOIN hod_departments hd ON hd.department_id = d.id WHERE hd.hod_id = ?",
    [$hodId]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-clipboard-data" style="color:var(--primary-light)"></i> Panel Reports</h1>
    <p>View marks submitted by panelists for completed panel presentations.</p>
</div>

<!-- Summary Stats -->
<?php
$totalPanels   = count($completedPanels);
$totalMarked   = array_sum(array_column($completedPanels, 'marked_count'));
$totalStudents = array_sum(array_column($completedPanels, 'student_count'));
?>
<div class="grid grid-3 mb-3">
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--success-light)">
            <i class="bi bi-check-circle" style="color:var(--success)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalPanels ?></div>
            <div class="stat-label">Completed Panels</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--warning-light)">
            <i class="bi bi-mortarboard" style="color:var(--warning)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalStudents ?></div>
            <div class="stat-label">Students Presented</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--accent-light)">
            <i class="bi bi-pencil-square" style="color:var(--accent)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalMarked ?></div>
            <div class="stat-label">Marks Submitted</div>
        </div>
    </div>
</div>

<!-- Completed Panels List -->
<div class="card mb-3">
    <div class="card-header">
        <div class="card-title"><i class="bi bi-list-check"></i> Completed Panels</div>
    </div>
    <?php if (empty($completedPanels)): ?>
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-clipboard-x"></i>
            <h4>No completed panels yet</h4>
            <p>Once panels are marked as completed on the Panel Schedule page, they will appear here.</p>
        </div>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Department</th>
                    <th>Venue</th>
                    <th>Students</th>
                    <th>Marks Submitted</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($completedPanels as $p): ?>
                <tr style="<?= $filterPanel == $p['id'] ? 'background:var(--accent-light)' : '' ?>">
                    <td style="font-weight:600"><?= fdate($p['presentation_date'], 'd M Y') ?></td>
                    <td style="font-size:12.5px"><?= date('H:i', strtotime($p['presentation_time'])) ?></td>
                    <td style="font-size:12.5px"><?= e($p['dept_name']) ?></td>
                    <td style="font-size:12.5px"><?= e($p['venue'] ?? '—') ?></td>
                    <td>
                        <span class="badge badge-primary"><?= $p['student_count'] ?></span>
                    </td>
                    <td>
                        <?php if ($p['marked_count'] >= $p['student_count'] && $p['student_count'] > 0): ?>
                        <span class="badge badge-success">
                            <i class="bi bi-check"></i> All marked
                        </span>
                        <?php elseif ($p['marked_count'] > 0): ?>
                        <span class="badge badge-warning">
                            <?= $p['marked_count'] ?>/<?= $p['student_count'] ?> marked
                        </span>
                        <?php else: ?>
                        <span class="badge badge-secondary">No marks yet</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="?panel_id=<?= $p['id'] ?>"
                           class="btn btn-sm btn-<?= $filterPanel == $p['id'] ? 'primary' : 'outline-primary' ?>">
                            <i class="bi bi-eye"></i> View Results
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Panel Detail Results -->
<?php if ($selectedPanel && !empty($panelResults)): ?>
<div class="card">
    <div class="card-header">
        <div style="flex:1">
            <div class="card-title">
                <i class="bi bi-bar-chart"></i>
                Results — <?= fdate($selectedPanel['presentation_date'], 'd F Y') ?>
                at <?= date('H:i', strtotime($selectedPanel['presentation_time'])) ?>
            </div>
            <div style="font-size:12px;color:var(--text-muted);margin-top:2px">
                <?= e($selectedPanel['dept_name']) ?>
                <?= $selectedPanel['venue'] ? ' &mdash; ' . e($selectedPanel['venue']) : '' ?>
                &mdash; Panelists:
                <?= implode(', ', array_map(fn($p) => e($p['full_name']), $panelists)) ?>
            </div>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Reg Number</th>
                    <th>Supervisor</th>
                    <th>Mark /20</th>
                    <th>Mark /100</th>
                    <th>Grade</th>
                    <th>Panelist Comments</th>
                    <th>Marked At</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($panelResults as $r): ?>
                <tr>
                    <td style="font-weight:600"><?= e($r['full_name']) ?></td>
                    <td><span class="badge badge-secondary"><?= e($r['reg_number']) ?></span></td>
                    <td style="font-size:12.5px"><?= e($r['supervisor_name']) ?></td>
                    <td>
                        <?php if ($r['mark_id']): ?>
                        <span style="font-size:18px;font-weight:800;color:var(--primary)">
                            <?= $r['mark_out_of_20'] ?>
                        </span>
                        <span style="font-size:12px;color:var(--text-muted)">/20</span>
                        <?php else: ?>
                        <span class="badge badge-warning">Pending</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r['mark_id']): ?>
                        <?php [$grade, $color] = markGrade($r['mark_out_of_100']); ?>
                        <span style="font-size:16px;font-weight:800;color:var(--<?= $color ?>)">
                            <?= $r['mark_out_of_100'] ?>
                        </span>
                        <span style="font-size:12px;color:var(--text-muted)">/100</span>
                        <?php else: ?>
                        <span style="color:var(--text-muted)">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r['mark_id']): ?>
                        <?php [$grade, $color] = markGrade($r['mark_out_of_100']); ?>
                        <span class="badge badge-<?= $color ?>"><?= $grade ?></span>
                        <?php else: ?>
                        <span style="color:var(--text-muted)">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12.5px;max-width:200px;color:var(--text-secondary)">
                        <?= $r['comments'] ? e($r['comments']) : '<span style="color:var(--text-muted)">—</span>' ?>
                    </td>
                    <td style="font-size:11.5px;color:var(--text-muted)">
                        <?= $r['marked_at'] ? fdatetime($r['marked_at']) : '—' ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Summary footer -->
    <?php
    $markedStudents = array_filter($panelResults, fn($r) => $r['mark_id']);
    if (!empty($markedStudents)):
        $marks100      = array_column(array_values($markedStudents), 'mark_out_of_100');
        $avg           = array_sum($marks100) / count($marks100);
        $highest       = max($marks100);
        $lowest        = min($marks100);
    ?>
    <div class="card-footer">
        <div style="display:flex;gap:24px;flex-wrap:wrap;font-size:13px">
            <div>
                <span style="color:var(--text-muted)">Students marked:</span>
                <strong><?= count($markedStudents) ?> / <?= count($panelResults) ?></strong>
            </div>
            <div>
                <span style="color:var(--text-muted)">Average mark:</span>
                <strong style="color:var(--primary)"><?= number_format($avg, 1) ?>/100</strong>
            </div>
            <div>
                <span style="color:var(--text-muted)">Highest:</span>
                <strong style="color:var(--success)"><?= $highest ?>/100</strong>
            </div>
            <div>
                <span style="color:var(--text-muted)">Lowest:</span>
                <strong style="color:var(--warning)"><?= $lowest ?>/100</strong>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php elseif ($filterPanel && $selectedPanel && empty($panelResults)): ?>
<div class="alert alert-info">
    <i class="bi bi-info-circle"></i>
    No students found for this panel. The panel may have been created without assigning students.
</div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>