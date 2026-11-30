<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('hod');
$pageTitle  = 'HoD Dashboard';
$activePage = 'dashboard.php';

$hodId      = currentUserId();
$deptIds    = hodDepartmentIds($hodId);
$campusId   = hodCampusId($hodId);
$session    = activeSession();

// Guard — HoD must have departments assigned
if (empty($deptIds)) {
    require_once dirname(__DIR__) . '/includes/header.php';
    echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
          Your account has no department assigned yet. Contact the System Administrator.</div>';
    require_once dirname(__DIR__) . '/includes/footer.php';
    exit;
}

$deptPlaceholders = implode(',', array_fill(0, count($deptIds), '?'));

// Stats
$totalStudents = db()->count(
    "SELECT COUNT(*) FROM student_assignments sa
     WHERE sa.department_id IN ($deptPlaceholders)
       AND sa.campus_id = ?",
    array_merge($deptIds, [$campusId])
);

$totalSupervisors = db()->count(
    "SELECT COUNT(DISTINCT supervisor_id) FROM student_assignments sa
     WHERE sa.department_id IN ($deptPlaceholders)
       AND sa.campus_id = ?",
    array_merge($deptIds, [$campusId])
);

$pendingBooks = db()->count(
    "SELECT COUNT(*) FROM book_submissions bs
     JOIN student_assignments sa ON sa.student_id = bs.student_id
     WHERE sa.department_id IN ($deptPlaceholders)
       AND sa.campus_id = ?
       AND bs.status = 'requested'",
    array_merge($deptIds, [$campusId])
);

$scheduledPanels = db()->count(
    "SELECT COUNT(*) FROM panel_presentations pp
     WHERE pp.department_id IN ($deptPlaceholders)
       AND pp.campus_id = ?
       AND pp.status = 'scheduled'",
    array_merge($deptIds, [$campusId])
);

$pendingProposals = db()->count(
    "SELECT COUNT(*) FROM proposals p
     WHERE p.department_id IN ($deptPlaceholders)
       AND p.status = 'pending'",
    $deptIds
);

// Recent student assignments
$recentStudents = db()->fetchAll(
    "SELECT u.full_name, u.reg_number, d.name AS dept_name,
            sup.full_name AS supervisor_name,
            sa.assigned_at
     FROM student_assignments sa
     JOIN users u   ON sa.student_id    = u.id
     JOIN users sup ON sa.supervisor_id = sup.id
     JOIN departments d ON sa.department_id = d.id
     WHERE sa.department_id IN ($deptPlaceholders)
       AND sa.campus_id = ?
     ORDER BY sa.assigned_at DESC LIMIT 6",
    array_merge($deptIds, [$campusId])
);

// Upcoming panels
$upcomingPanels = db()->fetchAll(
    "SELECT pp.*, d.name AS dept_name,
            COUNT(DISTINCT pm.id) AS member_count,
            COUNT(DISTINCT ps.id) AS student_count
     FROM panel_presentations pp
     JOIN departments d ON pp.department_id = d.id
     LEFT JOIN panel_members pm ON pm.presentation_id = pp.id
     LEFT JOIN panel_students ps ON ps.presentation_id = pp.id
     WHERE pp.department_id IN ($deptPlaceholders)
       AND pp.campus_id = ?
       AND pp.status = 'scheduled'
       AND pp.presentation_date >= CURDATE()
     GROUP BY pp.id
     ORDER BY pp.presentation_date ASC LIMIT 5",
    array_merge($deptIds, [$campusId])
);

// HoD departments info
$myDepts = hodDepartments($hodId);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-speedometer2" style="color:var(--primary-light)"></i> HoD Dashboard</h1>
    <p>
        <?php foreach ($myDepts as $i => $d): ?>
            <strong><?= e($d['dept_name']) ?></strong><?= $i < count($myDepts)-1 ? ' &amp; ' : '' ?>
        <?php endforeach; ?>
        &mdash; <?= e($myDepts[0]['campus_name'] ?? '') ?> Campus
        <?= $session ? ' &mdash; Session <strong>' . e($session['name']) . '</strong>' : '' ?>
    </p>
</div>

<!-- Stat Cards -->
<div class="grid grid-4 mb-3">
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--warning-light)">
            <i class="bi bi-mortarboard" style="color:var(--warning)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalStudents ?></div>
            <div class="stat-label">Total Students</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--accent-light)">
            <i class="bi bi-person-workspace" style="color:var(--accent)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalSupervisors ?></div>
            <div class="stat-label">Active Supervisors</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--warning-light)">
            <i class="bi bi-book" style="color:var(--warning)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $pendingBooks ?></div>
            <div class="stat-label">Book Submissions Pending</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--success-light)">
            <i class="bi bi-people" style="color:var(--success)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $scheduledPanels ?></div>
            <div class="stat-label">Panels Scheduled</div>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="grid grid-3 mb-3">
    <?php
    $actions = [
        [
            'icon'  => 'bi-person-plus',
            'label' => 'Assign Students',
            'desc'  => 'Register &amp; assign students to supervisors',
            'url'   => APP_URL . '/hod/assign.php',
            'color' => 'var(--primary)',
            'bg'    => '#e0eaf5',
        ],
        [
            'icon'  => 'bi-book',
            'label' => 'Book Submissions',
            'desc'  => 'Confirm hard copy receipt from students',
            'url'   => APP_URL . '/hod/book_submissions.php',
            'color' => 'var(--warning)',
            'bg'    => 'var(--warning-light)',
            'badge' => $pendingBooks ?: null,
        ],
        [
            'icon'  => 'bi-people',
            'label' => 'Schedule Panel',
            'desc'  => 'Create and manage panel presentations',
            'url'   => APP_URL . '/hod/panels.php',
            'color' => 'var(--success)',
            'bg'    => 'var(--success-light)',
        ],
    ];
    foreach ($actions as $a):
    ?>
    <a href="<?= $a['url'] ?>" style="text-decoration:none">
        <div class="card" style="padding:20px;transition:box-shadow .2s;cursor:pointer"
             onmouseover="this.style.boxShadow='var(--shadow-md)'"
             onmouseout="this.style.boxShadow='var(--shadow)'">
            <div style="display:flex;align-items:flex-start;gap:14px">
                <div style="width:46px;height:46px;border-radius:12px;background:<?= $a['bg'] ?>;
                            display:flex;align-items:center;justify-content:center;flex-shrink:0;position:relative">
                    <i class="bi <?= $a['icon'] ?>" style="font-size:20px;color:<?= $a['color'] ?>"></i>
                    <?php if (!empty($a['badge'])): ?>
                    <span style="position:absolute;top:-4px;right:-4px;background:var(--danger);
                                 color:white;font-size:10px;font-weight:700;width:16px;height:16px;
                                 border-radius:50%;display:flex;align-items:center;justify-content:center">
                        <?= $a['badge'] ?>
                    </span>
                    <?php endif; ?>
                </div>
                <div>
                    <div style="font-size:14px;font-weight:700;color:var(--text-primary);margin-bottom:4px">
                        <?= $a['label'] ?>
                    </div>
                    <div style="font-size:12.5px;color:var(--text-muted)"><?= $a['desc'] ?></div>
                </div>
            </div>
        </div>
    </a>
    <?php endforeach; ?>
</div>

<div class="grid grid-2">

    <!-- Recent Students -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="bi bi-mortarboard"></i> Recently Assigned Students</div>
            <a href="<?= APP_URL ?>/hod/assign.php" class="btn btn-sm btn-outline-primary">View All</a>
        </div>
        <?php if (empty($recentStudents)): ?>
        <div class="card-body">
            <div class="empty-state" style="padding:30px">
                <i class="bi bi-mortarboard"></i>
                <h4>No students yet</h4>
                <p>Start by assigning students to supervisors.</p>
            </div>
        </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Student</th><th>Reg No.</th><th>Supervisor</th><th>Assigned</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recentStudents as $s): ?>
                    <tr>
                        <td style="font-weight:600"><?= e($s['full_name']) ?></td>
                        <td style="font-size:12px"><span class="badge badge-secondary"><?= e($s['reg_number']) ?></span></td>
                        <td style="font-size:12.5px"><?= e($s['supervisor_name']) ?></td>
                        <td style="font-size:11.5px;color:var(--text-muted)"><?= timeAgo($s['assigned_at']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Upcoming Panels -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="bi bi-calendar-event"></i> Upcoming Panels</div>
            <a href="<?= APP_URL ?>/hod/panels.php" class="btn btn-sm btn-outline-primary">Manage</a>
        </div>
        <?php if (empty($upcomingPanels)): ?>
        <div class="card-body">
            <div class="empty-state" style="padding:30px">
                <i class="bi bi-calendar"></i>
                <h4>No upcoming panels</h4>
                <p>Schedule a panel from the Panel menu.</p>
            </div>
        </div>
        <?php else: ?>
        <div class="card-body" style="padding:0">
            <?php foreach ($upcomingPanels as $p): ?>
            <div style="padding:14px 18px;border-bottom:1px solid var(--border-light);
                        display:flex;align-items:center;gap:14px">
                <div style="width:44px;height:44px;background:var(--accent-light);border-radius:10px;
                            display:flex;flex-direction:column;align-items:center;justify-content:center;
                            flex-shrink:0">
                    <div style="font-size:16px;font-weight:800;color:var(--primary);line-height:1">
                        <?= date('d', strtotime($p['presentation_date'])) ?>
                    </div>
                    <div style="font-size:9px;font-weight:700;color:var(--primary-light);text-transform:uppercase">
                        <?= date('M', strtotime($p['presentation_date'])) ?>
                    </div>
                </div>
                <div style="flex:1">
                    <div style="font-size:13px;font-weight:600"><?= e($p['dept_name']) ?></div>
                    <div style="font-size:12px;color:var(--text-muted)">
                        <?= date('H:i', strtotime($p['presentation_time'])) ?>
                        <?= $p['venue'] ? ' &mdash; ' . e($p['venue']) : '' ?>
                    </div>
                </div>
                <div style="text-align:right;font-size:12px">
                    <div style="color:var(--primary);font-weight:600"><?= $p['student_count'] ?> student<?= $p['student_count'] != 1 ? 's' : '' ?></div>
                    <div style="color:var(--text-muted)"><?= $p['member_count'] ?> panelists</div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>