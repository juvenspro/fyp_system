<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'Dashboard';
$activePage = 'dashboard.php';

// Stats
$totalCampuses    = db()->count("SELECT COUNT(*) FROM campuses");
$totalFaculties   = db()->count("SELECT COUNT(*) FROM faculties");
$totalDepartments = db()->count("SELECT COUNT(*) FROM departments");
$totalHods        = db()->count("SELECT COUNT(*) FROM users WHERE role='hod' AND is_active=1");
$totalSupervisors = db()->count("SELECT COUNT(*) FROM users WHERE role='supervisor' AND is_active=1");
$totalStudents    = db()->count("SELECT COUNT(*) FROM users WHERE role='student' AND is_active=1");
$totalSessions    = db()->count("SELECT COUNT(*) FROM academic_sessions");
$activeSession    = activeSession();

// Recent activity logs
$recentLogs = db()->fetchAll(
    "SELECT al.*, u.full_name, u.role
     FROM activity_logs al
     LEFT JOIN users u ON al.user_id = u.id
     ORDER BY al.created_at DESC LIMIT 8"
);

// Recent registrations
$recentUsers = db()->fetchAll(
    "SELECT u.*, c.name AS campus_name, d.name AS dept_name
     FROM users u
     LEFT JOIN campuses c ON u.campus_id = c.id
     LEFT JOIN departments d ON u.department_id = d.id
     WHERE u.role != 'admin'
     ORDER BY u.created_at DESC LIMIT 6"
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-speedometer2" style="color:var(--primary-light)"></i> System Dashboard</h1>
    <p>Overview of the FYP Monitoring System —
        <?= $activeSession ? '<strong>' . e($activeSession['name']) . '</strong> session active' : '<span style="color:var(--warning)">No active academic session</span>' ?>
    </p>
</div>

<!-- Stat Cards -->
<div class="grid grid-4 mb-3">
    <div class="stat-card">
        <div class="stat-icon" style="background:#e0eaf5">
            <i class="bi bi-geo-alt" style="color:var(--primary)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalCampuses ?></div>
            <div class="stat-label">Campuses</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#e0eaf5">
            <i class="bi bi-bank" style="color:var(--primary-light)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalFaculties ?></div>
            <div class="stat-label">Faculties</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#e0eaf5">
            <i class="bi bi-diagram-3" style="color:var(--primary-light)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalDepartments ?></div>
            <div class="stat-label">Departments</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#dbeafe">
            <i class="bi bi-calendar3" style="color:#1e40af"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalSessions ?></div>
            <div class="stat-label">Academic Sessions</div>
        </div>
    </div>
</div>

<div class="grid grid-3 mb-3">
    <div class="stat-card">
        <div class="stat-icon" style="background:#d1fae5">
            <i class="bi bi-building" style="color:var(--success)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalHods ?></div>
            <div class="stat-label">Heads of Department</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--accent-light)">
            <i class="bi bi-person-workspace" style="color:var(--accent)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalSupervisors ?></div>
            <div class="stat-label">Supervisors</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--warning-light)">
            <i class="bi bi-mortarboard" style="color:var(--warning)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $totalStudents ?></div>
            <div class="stat-label">Students</div>
        </div>
    </div>
</div>

<div class="grid grid-2">

    <!-- Recent Users -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="bi bi-person-plus"></i> Recently Registered</div>
            <a href="<?= APP_URL ?>/admin/users.php" class="btn btn-sm btn-outline-primary">View All</a>
        </div>
        <?php if (empty($recentUsers)): ?>
        <div class="card-body">
            <div class="empty-state" style="padding:30px">
                <i class="bi bi-people"></i>
                <p>No users registered yet</p>
            </div>
        </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Role</th>
                        <th>Campus</th>
                        <th>Registered</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentUsers as $u): ?>
                    <tr>
                        <td>
                            <div style="font-weight:600"><?= e($u['full_name']) ?></div>
                            <div style="font-size:11.5px;color:var(--text-muted)">
                                <?= $u['email'] ? e($u['email']) : e($u['reg_number'] ?? '—') ?>
                            </div>
                        </td>
                        <td><?= statusBadge($u['role']) ?></td>
                        <td style="font-size:12px"><?= e($u['campus_name'] ?? '—') ?></td>
                        <td style="font-size:12px;color:var(--text-muted)"><?= timeAgo($u['created_at']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Recent Activity -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="bi bi-clock-history"></i> Recent Activity</div>
            <a href="<?= APP_URL ?>/admin/logs.php" class="btn btn-sm btn-outline-primary">View All</a>
        </div>
        <?php if (empty($recentLogs)): ?>
        <div class="card-body">
            <div class="empty-state" style="padding:30px">
                <i class="bi bi-journal"></i>
                <p>No activity yet</p>
            </div>
        </div>
        <?php else: ?>
        <div class="card-body" style="padding:0">
            <?php foreach ($recentLogs as $log): ?>
            <div style="display:flex;align-items:flex-start;gap:12px;padding:12px 18px;border-bottom:1px solid var(--border-light)">
                <div style="width:32px;height:32px;border-radius:50%;background:var(--border-light);
                            display:flex;align-items:center;justify-content:center;flex-shrink:0">
                    <i class="bi bi-activity" style="font-size:13px;color:var(--text-muted)"></i>
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-size:12.5px;font-weight:600">
                        <?= e($log['action']) ?>
                        <?php if ($log['full_name']): ?>
                        <span style="font-weight:400;color:var(--text-muted)">by <?= e($log['full_name']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($log['description']): ?>
                    <div style="font-size:12px;color:var(--text-muted);margin-top:2px;
                                white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                        <?= e($log['description']) ?>
                    </div>
                    <?php endif; ?>
                </div>
                <div style="font-size:11px;color:var(--text-muted);white-space:nowrap;flex-shrink:0">
                    <?= timeAgo($log['created_at']) ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>