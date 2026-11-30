<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('supervisor');
$pageTitle  = 'Supervisor Dashboard';
$activePage = 'dashboard.php';

$supId   = currentUserId();
$session = activeSession();

// Stats
$totalStudents = db()->count(
    "SELECT COUNT(*) FROM student_assignments WHERE supervisor_id = ?",
    [$supId]
);

$pendingProposals = db()->count(
    "SELECT COUNT(*) FROM proposals
     WHERE supervisor_id = ? AND status = 'pending'",
    [$supId]
);

$unreadFeedback = db()->count(
    "SELECT COUNT(*) FROM feedback
     WHERE supervisor_id = ? AND sender_id != ? AND is_read = 0",
    [$supId, $supId]
);

$assignedPanels = db()->count(
    "SELECT COUNT(*) FROM panel_members pm
     JOIN panel_presentations pp ON pm.presentation_id = pp.id
     WHERE pm.supervisor_id = ? AND pp.status = 'scheduled'",
    [$supId]
);

$internshipCount = db()->count(
    "SELECT COUNT(*) FROM internship_reviews WHERE supervisor_id = ?",
    [$supId]
);

// Students by campus
$studentsByCampus = db()->fetchAll(
    "SELECT c.name AS campus_name, COUNT(sa.id) AS total
     FROM student_assignments sa
     JOIN campuses c ON sa.campus_id = c.id
     WHERE sa.supervisor_id = ?
     GROUP BY c.id, c.name
     ORDER BY total DESC",
    [$supId]
);

// Recent feedback (unread first)
$recentFeedback = db()->fetchAll(
    "SELECT f.*, u.full_name AS student_name, u.reg_number
     FROM feedback f
     JOIN users u ON f.student_id = u.id
     WHERE f.supervisor_id = ?
     ORDER BY f.is_read ASC, f.sent_at DESC
     LIMIT 5",
    [$supId]
);

// Pending proposals
$pendingProposalList = db()->fetchAll(
    "SELECT p.*, u.full_name AS student_name, u.reg_number,
            d.name AS dept_name
     FROM proposals p
     JOIN users u ON p.student_id = u.id
     JOIN departments d ON p.department_id = d.id
     WHERE p.supervisor_id = ? AND p.status = 'pending'
     ORDER BY p.submitted_at DESC LIMIT 5",
    [$supId]
);

// Upcoming panels
$upcomingPanels = db()->fetchAll(
    "SELECT pp.*, d.name AS dept_name,
            COUNT(DISTINCT ps.id) AS student_count
     FROM panel_members pm
     JOIN panel_presentations pp ON pm.presentation_id = pp.id
     JOIN departments d ON pp.department_id = d.id
     LEFT JOIN panel_students ps ON ps.presentation_id = pp.id
     WHERE pm.supervisor_id = ?
       AND pp.status = 'scheduled'
       AND pp.presentation_date >= CURDATE()
     GROUP BY pp.id
     ORDER BY pp.presentation_date ASC LIMIT 3",
    [$supId]
);

require_once dirname(__DIR__) . '/includes/header.php';
$user = currentUser();
?>

<div class="page-header">
    <h1><i class="bi bi-speedometer2" style="color:var(--primary-light)"></i>
        Welcome, <?= e(explode(' ', $user['full_name'])[0]) ?>
    </h1>
    <p>Supervisor Dashboard
        <?= $session ? '&mdash; Session <strong>' . e($session['name']) . '</strong>' : '' ?>
    </p>
</div>

<!-- Stat Cards -->
<div class="grid grid-4 mb-3">
    <a href="<?= APP_URL ?>/supervisor/my_students.php" style="text-decoration:none">
        <div class="stat-card">
            <div class="stat-icon" style="background:var(--warning-light)">
                <i class="bi bi-mortarboard" style="color:var(--warning)"></i>
            </div>
            <div class="stat-info">
                <div class="stat-number"><?= $totalStudents ?></div>
                <div class="stat-label">My Students</div>
            </div>
        </div>
    </a>
    <a href="<?= APP_URL ?>/supervisor/proposals.php" style="text-decoration:none">
        <div class="stat-card">
            <div class="stat-icon" style="background:var(--accent-light)">
                <i class="bi bi-file-earmark-text" style="color:var(--accent)"></i>
            </div>
            <div class="stat-info">
                <div class="stat-number"><?= $pendingProposals ?></div>
                <div class="stat-label">Pending Proposals</div>
            </div>
        </div>
    </a>
    <a href="<?= APP_URL ?>/supervisor/feedback.php" style="text-decoration:none">
        <div class="stat-card">
            <div class="stat-icon" style="background:<?= $unreadFeedback ? 'var(--danger-light)' : 'var(--success-light)' ?>">
                <i class="bi bi-chat-dots" style="color:<?= $unreadFeedback ? 'var(--danger)' : 'var(--success)' ?>"></i>
            </div>
            <div class="stat-info">
                <div class="stat-number"><?= $unreadFeedback ?></div>
                <div class="stat-label">Unread Messages</div>
            </div>
        </div>
    </a>
    <a href="<?= APP_URL ?>/supervisor/panel_review.php" style="text-decoration:none">
        <div class="stat-card">
            <div class="stat-icon" style="background:var(--success-light)">
                <i class="bi bi-easel" style="color:var(--success)"></i>
            </div>
            <div class="stat-info">
                <div class="stat-number"><?= $assignedPanels ?></div>
                <div class="stat-label">Panels Assigned</div>
            </div>
        </div>
    </a>
</div>

<!-- Students by campus breakdown -->
<?php if (!empty($studentsByCampus)): ?>
<div class="card mb-3">
    <div class="card-header">
        <div class="card-title"><i class="bi bi-geo-alt"></i> My Students by Campus</div>
        <a href="<?= APP_URL ?>/supervisor/my_students.php" class="btn btn-sm btn-outline-primary">
            View All
        </a>
    </div>
    <div class="card-body">
        <div style="display:flex;gap:16px;flex-wrap:wrap">
            <?php foreach ($studentsByCampus as $c): ?>
            <div style="display:flex;align-items:center;gap:12px;padding:12px 20px;
                        background:var(--border-light);border-radius:10px;flex:1;min-width:160px">
                <div style="width:40px;height:40px;border-radius:10px;background:var(--accent-light);
                            display:flex;align-items:center;justify-content:center">
                    <i class="bi bi-geo-alt" style="color:var(--accent);font-size:18px"></i>
                </div>
                <div>
                    <div style="font-size:20px;font-weight:800;color:var(--primary)">
                        <?= $c['total'] ?>
                    </div>
                    <div style="font-size:12px;color:var(--text-muted)">
                        <?= e($c['campus_name']) ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <div style="display:flex;align-items:center;gap:12px;padding:12px 20px;
                        background:var(--primary);border-radius:10px;flex:1;min-width:160px">
                <div style="width:40px;height:40px;border-radius:10px;background:rgba(255,255,255,.15);
                            display:flex;align-items:center;justify-content:center">
                    <i class="bi bi-people" style="color:white;font-size:18px"></i>
                </div>
                <div>
                    <div style="font-size:20px;font-weight:800;color:white"><?= $totalStudents ?></div>
                    <div style="font-size:12px;color:rgba(255,255,255,.7)">Total</div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="grid grid-2">

    <!-- Pending Proposals -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="bi bi-file-earmark-text"></i> Pending Proposals
                <?php if ($pendingProposals): ?>
                <span class="badge badge-warning"><?= $pendingProposals ?></span>
                <?php endif; ?>
            </div>
            <a href="<?= APP_URL ?>/supervisor/proposals.php" class="btn btn-sm btn-outline-primary">
                View All
            </a>
        </div>
        <?php if (empty($pendingProposalList)): ?>
        <div class="card-body">
            <div class="empty-state" style="padding:28px">
                <i class="bi bi-check-circle" style="color:var(--success)"></i>
                <h4>All caught up!</h4>
                <p>No proposals waiting for your review.</p>
            </div>
        </div>
        <?php else: ?>
        <div class="card-body" style="padding:0">
            <?php foreach ($pendingProposalList as $p): ?>
            <div style="padding:12px 18px;border-bottom:1px solid var(--border-light);
                        display:flex;align-items:center;gap:12px">
                <div style="width:36px;height:36px;border-radius:50%;background:var(--warning-light);
                            display:flex;align-items:center;justify-content:center;flex-shrink:0">
                    <i class="bi bi-file-earmark-text" style="color:var(--warning)"></i>
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-size:13px;font-weight:600;white-space:nowrap;
                                overflow:hidden;text-overflow:ellipsis">
                        <?= e($p['title']) ?>
                    </div>
                    <div style="font-size:11.5px;color:var(--text-muted)">
                        <?= e($p['student_name']) ?> &middot; <?= e($p['reg_number']) ?>
                    </div>
                </div>
                <a href="<?= APP_URL ?>/supervisor/proposals.php?view=<?= $p['id'] ?>"
                   class="btn btn-sm btn-warning">Review</a>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Recent Feedback -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="bi bi-chat-dots"></i> Recent Messages
                <?php if ($unreadFeedback): ?>
                <span class="badge badge-danger"><?= $unreadFeedback ?> new</span>
                <?php endif; ?>
            </div>
            <a href="<?= APP_URL ?>/supervisor/feedback.php" class="btn btn-sm btn-outline-primary">
                Open
            </a>
        </div>
        <?php if (empty($recentFeedback)): ?>
        <div class="card-body">
            <div class="empty-state" style="padding:28px">
                <i class="bi bi-chat"></i>
                <h4>No messages yet</h4>
                <p>Feedback from students will appear here.</p>
            </div>
        </div>
        <?php else: ?>
        <div class="card-body" style="padding:0">
            <?php foreach ($recentFeedback as $f): ?>
            <a href="<?= APP_URL ?>/supervisor/feedback.php?student_id=<?= $f['student_id'] ?>"
               style="display:flex;align-items:center;gap:12px;padding:12px 18px;
                      border-bottom:1px solid var(--border-light);text-decoration:none;
                      background:<?= !$f['is_read'] && $f['sender_id'] != $supId ? '#fffbeb' : 'white' ?>">
                <div style="width:36px;height:36px;border-radius:50%;
                            background:<?= $f['sender_id'] == $supId ? 'var(--primary-light)' : 'var(--accent)' ?>;
                            color:white;display:flex;align-items:center;justify-content:center;
                            font-size:11px;font-weight:700;flex-shrink:0">
                    <?= strtoupper(substr($f['student_name'], 0, 2)) ?>
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-size:13px;font-weight:<?= !$f['is_read'] && $f['sender_id'] != $supId ? '700' : '500' ?>;
                                color:var(--text-primary)">
                        <?= e($f['student_name']) ?>
                        <?php if (!$f['is_read'] && $f['sender_id'] != $supId): ?>
                        <span class="badge badge-danger" style="font-size:9px">New</span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size:12px;color:var(--text-muted);white-space:nowrap;
                                overflow:hidden;text-overflow:ellipsis">
                        <?= e(substr($f['message'], 0, 60)) ?><?= strlen($f['message']) > 60 ? '…' : '' ?>
                    </div>
                </div>
                <div style="font-size:11px;color:var(--text-muted);flex-shrink:0">
                    <?= timeAgo($f['sent_at']) ?>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

</div>

<!-- Upcoming Panels -->
<?php if (!empty($upcomingPanels)): ?>
<div class="card" style="margin-top:20px">
    <div class="card-header">
        <div class="card-title"><i class="bi bi-easel"></i> My Upcoming Panels</div>
        <a href="<?= APP_URL ?>/supervisor/panel_review.php" class="btn btn-sm btn-outline-primary">View All</a>
    </div>
    <div class="card-body" style="display:flex;gap:14px;flex-wrap:wrap">
        <?php foreach ($upcomingPanels as $p): ?>
        <div style="flex:1;min-width:200px;padding:16px;background:var(--border-light);
                    border-radius:10px;border-left:3px solid var(--primary)">
            <div style="font-size:16px;font-weight:800;color:var(--primary)">
                <?= fdate($p['presentation_date'], 'd M Y') ?>
            </div>
            <div style="font-size:12.5px;color:var(--text-muted);margin-top:2px">
                <?= date('H:i', strtotime($p['presentation_time'])) ?>
                <?= $p['venue'] ? ' &mdash; ' . e($p['venue']) : '' ?>
            </div>
            <div style="font-size:12px;margin-top:6px">
                <span class="badge badge-info"><?= e($p['dept_name']) ?></span>
                <span style="margin-left:6px;color:var(--text-muted)">
                    <?= $p['student_count'] ?> student<?= $p['student_count'] != 1 ? 's' : '' ?>
                </span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>