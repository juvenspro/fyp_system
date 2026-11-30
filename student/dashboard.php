<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('student');
$pageTitle  = 'My Dashboard';
$activePage = 'dashboard.php';

$uid     = currentUserId();
$session = activeSession();

// Load student assignment — supervisor + campus + dept
$assignment = db()->fetchOne(
    "SELECT sa.*,
            sup.full_name AS supervisor_name,
            sup.email     AS supervisor_email,
            sup.phone     AS supervisor_phone,
            c.name        AS campus_name,
            d.name        AS dept_name
     FROM   student_assignments sa
     JOIN   users       sup ON sa.supervisor_id  = sup.id
     JOIN   campuses    c   ON sa.campus_id      = c.id
     JOIN   departments d   ON sa.department_id  = d.id
     WHERE  sa.student_id = ?
     LIMIT  1",
    [$uid]
);

// Proposal
$proposal = db()->fetchOne(
    "SELECT * FROM proposals WHERE student_id = ?
     ORDER BY submitted_at DESC LIMIT 1",
    [$uid]
);

// Unread feedback from supervisor
$unreadFeedback = db()->count(
    "SELECT COUNT(*) FROM feedback
     WHERE student_id = ? AND sender_id != ? AND is_read = 0",
    [$uid, $uid]
);

// Internship
$internship = db()->fetchOne(
    "SELECT * FROM internship_reviews WHERE student_id = ?
     ORDER BY submitted_at DESC LIMIT 1",
    [$uid]
);

// Book submission
$bookSub = db()->fetchOne(
    "SELECT * FROM book_submissions WHERE student_id = ? LIMIT 1",
    [$uid]
);

// Panel presentation
$panel = db()->fetchOne(
    "SELECT pp.*, d.name AS dept_name
     FROM   panel_students ps
     JOIN   panel_presentations pp ON ps.presentation_id = pp.id
     JOIN   departments d ON pp.department_id = d.id
     WHERE  ps.student_id = ?
     ORDER  BY pp.presentation_date DESC LIMIT 1",
    [$uid]
);

// Panel mark
$panelMark = $panel ? db()->fetchOne(
    "SELECT * FROM panel_marks
     WHERE student_id = ? AND presentation_id = ?",
    [$uid, $panel['id']]
) : null;

// Active meeting session
$activeMeeting = db()->fetchOne(
    "SELECT * FROM meeting_sessions
     WHERE student_id = ? AND status IN ('waiting','active')
     ORDER BY created_at DESC LIMIT 1",
    [$uid]
);

// Journey stage calculation
// 1=Assigned, 2=Proposal, 3=Approved, 4=Panel, 5=Done
$stage = 1;
if ($proposal)                                             $stage = 2;
if ($proposal && $proposal['status'] === 'approved')       $stage = 3;
if ($panel)                                                $stage = 4;
if ($panelMark)                                            $stage = 5;

require_once dirname(__DIR__) . '/includes/header.php';
$user = currentUser();
?>

<div class="page-header">
    <h1><i class="bi bi-mortarboard" style="color:var(--primary-light)"></i>
        Welcome, <?= e(explode(' ', $user['full_name'])[0]) ?>
    </h1>
    <p>
        <?= e($user['reg_number']) ?>
        <?= $assignment ? '&mdash; ' . e($assignment['dept_name']) . ' &mdash; ' . e($assignment['campus_name']) . ' Campus' : '' ?>
    </p>
</div>

<?php if ($activeMeeting): ?>
<!-- Active meeting alert -->
<div style="background:var(--success);border-radius:var(--radius);padding:14px 18px;
            margin-bottom:20px;display:flex;align-items:center;gap:14px;
            box-shadow:0 4px 16px rgba(16,185,129,.3)">
    <div style="width:42px;height:42px;border-radius:10px;background:rgba(255,255,255,.2);
                display:flex;align-items:center;justify-content:center;flex-shrink:0">
        <i class="bi bi-camera-video" style="font-size:20px;color:white"></i>
    </div>
    <div style="flex:1">
        <div style="font-size:14px;font-weight:700;color:white">
            <?= $activeMeeting['type'] === 'video_call' ? 'Video Call' : 'Screen Share' ?> session is active!
        </div>
        <div style="font-size:12.5px;color:rgba(255,255,255,.8)">
            Your supervisor has started a session — join now
        </div>
    </div>
    <a href="<?= e(jitsiRoomUrl($activeMeeting['room_code'])) ?>"
       target="_blank"
       style="background:white;color:var(--success);border:none;padding:10px 20px;
              border-radius:8px;font-size:13px;font-weight:700;text-decoration:none;
              display:flex;align-items:center;gap:6px;flex-shrink:0">
        <i class="bi bi-box-arrow-up-right"></i> Join Now
    </a>
</div>
<?php endif; ?>

<!-- Journey Progress -->
<div class="card mb-3">
    <div class="card-header">
        <div class="card-title"><i class="bi bi-signpost-split"></i> Your FYP Journey</div>
    </div>
    <div class="card-body">
        <div class="step-indicator">
            <?php
            $steps = [
                ['label' => 'Assigned',  'icon' => 'bi-person-check'],
                ['label' => 'Proposal',  'icon' => 'bi-file-earmark-text'],
                ['label' => 'Approved',  'icon' => 'bi-patch-check'],
                ['label' => 'Panel',     'icon' => 'bi-people'],
                ['label' => 'Completed', 'icon' => 'bi-trophy'],
            ];
            foreach ($steps as $i => $step):
                $num = $i + 1;
                $cls = $num < $stage ? 'done' : ($num === $stage ? 'active' : '');
            ?>
            <div class="step-item <?= $cls ?>">
                <div class="step-circle">
                    <?php if ($num < $stage): ?>
                    <i class="bi bi-check-lg" style="font-size:13px"></i>
                    <?php else: ?>
                    <i class="bi <?= $step['icon'] ?>" style="font-size:13px"></i>
                    <?php endif; ?>
                </div>
                <div class="step-label"><?= $step['label'] ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Quick Stats -->
<div class="grid grid-4 mb-3">
    <!-- Proposal status -->
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--accent-light)">
            <i class="bi bi-file-earmark-text" style="color:var(--accent)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number" style="font-size:16px">
                <?= $proposal ? statusBadge($proposal['status']) : '<span style="font-size:13px;color:var(--text-muted)">None</span>' ?>
            </div>
            <div class="stat-label">Proposal</div>
        </div>
    </div>

    <!-- Unread messages -->
    <a href="<?= APP_URL ?>/student/feedback.php" style="text-decoration:none">
        <div class="stat-card">
            <div class="stat-icon" style="background:<?= $unreadFeedback ? 'var(--danger-light)' : 'var(--success-light)' ?>">
                <i class="bi bi-chat-dots" style="color:<?= $unreadFeedback ? 'var(--danger)' : 'var(--success)' ?>"></i>
            </div>
            <div class="stat-info">
                <div class="stat-number"><?= $unreadFeedback ?></div>
                <div class="stat-label">New Messages</div>
            </div>
        </div>
    </a>

    <!-- Internship -->
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--warning-light)">
            <i class="bi bi-briefcase" style="color:var(--warning)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number" style="font-size:16px">
                <?= $internship ? statusBadge($internship['status']) : '<span style="font-size:13px;color:var(--text-muted)">Not submitted</span>' ?>
            </div>
            <div class="stat-label">Internship</div>
        </div>
    </div>

    <!-- Panel -->
    <div class="stat-card">
        <div class="stat-icon" style="background:<?= $panel ? 'var(--success-light)' : 'var(--border-light)' ?>">
            <i class="bi bi-easel" style="color:<?= $panel ? 'var(--success)' : 'var(--text-muted)' ?>"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number" style="font-size:15px">
                <?= $panel
                    ? '<strong>' . fdate($panel['presentation_date'], 'd M') . '</strong>'
                    : '<span style="font-size:13px;color:var(--text-muted)">Not scheduled</span>' ?>
            </div>
            <div class="stat-label">Panel Date</div>
        </div>
    </div>
</div>

<div class="grid grid-2">

    <!-- Left: Supervisor + Quick Actions -->
    <div style="display:flex;flex-direction:column;gap:20px">

        <!-- Supervisor Card -->
        <?php if ($assignment): ?>
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-person-workspace"></i> My Supervisor</div>
            </div>
            <div class="card-body">
                <div style="display:flex;align-items:center;gap:14px">
                    <div style="width:52px;height:52px;border-radius:50%;background:var(--primary);
                                color:white;display:flex;align-items:center;justify-content:center;
                                font-size:16px;font-weight:700;flex-shrink:0">
                        <?= strtoupper(substr($assignment['supervisor_name'], 0, 2)) ?>
                    </div>
                    <div style="flex:1">
                        <div style="font-size:15px;font-weight:700;color:var(--primary)">
                            <?= e($assignment['supervisor_name']) ?>
                        </div>
                        <?php if ($assignment['supervisor_email']): ?>
                        <div style="font-size:12.5px;color:var(--text-muted);margin-top:2px">
                            <i class="bi bi-envelope"></i>
                            <a href="mailto:<?= e($assignment['supervisor_email']) ?>"
                               style="color:var(--accent)">
                                <?= e($assignment['supervisor_email']) ?>
                            </a>
                        </div>
                        <?php endif; ?>
                        <?php if ($assignment['supervisor_phone']): ?>
                        <div style="font-size:12.5px;color:var(--text-muted);margin-top:2px">
                            <i class="bi bi-telephone"></i>
                            <a href="tel:<?= e($assignment['supervisor_phone']) ?>"
                               style="color:var(--accent)">
                                <?= e($assignment['supervisor_phone']) ?>
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div style="margin-top:14px">
                    <a href="<?= APP_URL ?>/student/feedback.php"
                       class="btn btn-primary" style="width:100%;justify-content:center">
                        <i class="bi bi-chat-dots"></i> Message Supervisor
                    </a>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle"></i>
            You have not been assigned to a supervisor yet. Contact your Head of Department.
        </div>
        <?php endif; ?>

        <!-- Quick Actions -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-lightning-charge"></i> Quick Actions</div>
            </div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
                <?php
                $actions = [
                    [
                        'icon'  => 'bi-file-earmark-plus',
                        'label' => $proposal ? 'View My Proposal' : 'Submit Proposal',
                        'url'   => APP_URL . '/student/proposal.php',
                        'color' => 'var(--primary)',
                        'bg'    => '#e0eaf5',
                        'show'  => true,
                    ],
                    [
                        'icon'  => 'bi-chat-dots',
                        'label' => 'Feedback & Meetings',
                        'url'   => APP_URL . '/student/feedback.php',
                        'color' => 'var(--accent)',
                        'bg'    => 'var(--accent-light)',
                        'badge' => $unreadFeedback ?: null,
                        'show'  => (bool)$assignment,
                    ],
                    [
                        'icon'  => 'bi-briefcase',
                        'label' => $internship ? 'View Internship Details' : 'Submit Internship Details',
                        'url'   => APP_URL . '/student/internship.php',
                        'color' => 'var(--warning)',
                        'bg'    => 'var(--warning-light)',
                        'show'  => (bool)$assignment,
                    ],
                    [
                        'icon'  => 'bi-book',
                        'label' => $bookSub ? 'Hard Copy: ' . ucfirst($bookSub['status']) : 'Request Book Submission',
                        'url'   => APP_URL . '/student/book_submission.php',
                        'color' => 'var(--success)',
                        'bg'    => 'var(--success-light)',
                        'show'  => $proposal && $proposal['status'] === 'approved',
                    ],
                    [
                        'icon'  => 'bi-bell',
                        'label' => 'Notifications',
                        'url'   => APP_URL . '/notifications.php',
                        'color' => 'var(--info)',
                        'bg'    => 'var(--info-light)',
                        'show'  => true,
                    ],
                ];
                foreach ($actions as $a):
                    if (!$a['show']) continue;
                ?>
                <a href="<?= $a['url'] ?>"
                   style="display:flex;align-items:center;gap:12px;padding:12px 14px;
                          border-radius:var(--radius);border:1px solid var(--border);
                          text-decoration:none;color:var(--text-primary);
                          transition:background .15s,box-shadow .15s;background:white"
                   onmouseover="this.style.background='var(--border-light)'"
                   onmouseout="this.style.background='white'">
                    <div style="width:36px;height:36px;border-radius:8px;
                                background:<?= $a['bg'] ?>;display:flex;
                                align-items:center;justify-content:center;flex-shrink:0;position:relative">
                        <i class="bi <?= $a['icon'] ?>"
                           style="font-size:16px;color:<?= $a['color'] ?>"></i>
                        <?php if (!empty($a['badge'])): ?>
                        <span style="position:absolute;top:-4px;right:-4px;background:var(--danger);
                                     color:white;font-size:9px;font-weight:700;width:15px;height:15px;
                                     border-radius:50%;display:flex;align-items:center;justify-content:center">
                            <?= $a['badge'] ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <span style="font-size:13px;font-weight:500;flex:1"><?= $a['label'] ?></span>
                    <i class="bi bi-chevron-right" style="color:var(--text-muted);font-size:12px"></i>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Right: Status Cards -->
    <div style="display:flex;flex-direction:column;gap:20px">

        <!-- Proposal Status -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-file-earmark-text"></i> My Proposal</div>
                <?php if ($proposal): ?>
                <?= statusBadge($proposal['status']) ?>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (!$proposal): ?>
                <div class="empty-state" style="padding:24px">
                    <i class="bi bi-file-earmark-plus"></i>
                    <h4>No proposal yet</h4>
                    <p>Submit your FYP proposal to get started.</p>
                    <a href="<?= APP_URL ?>/student/proposal.php"
                       class="btn btn-primary btn-sm" style="margin-top:10px">
                        <i class="bi bi-plus-lg"></i> Submit Proposal
                    </a>
                </div>
                <?php else: ?>
                <div style="font-size:14px;font-weight:700;color:var(--primary);margin-bottom:10px">
                    <?= e($proposal['title']) ?>
                </div>
                <div style="font-size:13px;color:var(--text-secondary);margin-bottom:14px;line-height:1.6">
                    <?= e(substr($proposal['abstract'], 0, 180)) ?>
                    <?= strlen($proposal['abstract']) > 180 ? '…' : '' ?>
                </div>

                <?php if ($proposal['supervisor_comment']): ?>
                <div style="background:var(--accent-light);border-radius:8px;padding:12px 14px;
                            margin-bottom:14px;font-size:13px">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;
                                letter-spacing:.5px;color:var(--primary-light);margin-bottom:4px">
                        Supervisor Comment
                    </div>
                    <?= nl2br(e($proposal['supervisor_comment'])) ?>
                </div>
                <?php endif; ?>

                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <a href="<?= APP_URL ?>/student/proposal.php"
                       class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-eye"></i> View Full Proposal
                    </a>
                    <?php if (in_array($proposal['status'], ['rejected','changes_requested'])): ?>
                    <a href="<?= APP_URL ?>/student/proposal.php#resubmit"
                       class="btn btn-sm btn-warning">
                        <i class="bi bi-arrow-counterclockwise"></i> Resubmit
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Panel Info -->
        <?php if ($panel): ?>
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-easel"></i> Panel Presentation</div>
                <?= statusBadge($panel['status']) ?>
            </div>
            <div class="card-body">
                <div class="info-grid" style="margin-bottom:14px">
                    <span class="info-key">Date:</span>
                    <span class="info-val" style="font-weight:700">
                        <?= fdate($panel['presentation_date'], 'l, d F Y') ?>
                    </span>
                    <span class="info-key">Time:</span>
                    <span class="info-val">
                        <?= date('H:i', strtotime($panel['presentation_time'])) ?>
                    </span>
                    <span class="info-key">Venue:</span>
                    <span class="info-val"><?= e($panel['venue'] ?? 'To be announced') ?></span>
                    <span class="info-key">Department:</span>
                    <span class="info-val"><?= e($panel['dept_name']) ?></span>
                </div>

                <?php if ($panelMark): ?>
                <div style="background:var(--primary);border-radius:10px;padding:16px;
                            text-align:center;margin-top:4px">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;
                                letter-spacing:.5px;color:rgba(255,255,255,.6);margin-bottom:6px">
                        Your Panel Mark
                    </div>
                    <div style="font-size:36px;font-weight:800;color:white;line-height:1">
                        <?= $panelMark['mark_out_of_20'] ?>
                    </div>
                    <div style="font-size:14px;color:rgba(255,255,255,.7);margin-bottom:6px">/20</div>
                    <div style="font-size:22px;font-weight:700;color:white">
                        <?= $panelMark['mark_out_of_100'] ?> / 100
                    </div>
                    <?php [$grade, $color] = markGrade($panelMark['mark_out_of_100']); ?>
                    <span class="badge badge-<?= $color ?>" style="margin-top:8px;font-size:14px;padding:4px 14px">
                        Grade <?= $grade ?>
                    </span>
                    <?php if ($panelMark['comments']): ?>
                    <div style="margin-top:12px;background:rgba(255,255,255,.1);border-radius:8px;
                                padding:10px;font-size:12.5px;color:rgba(255,255,255,.85);text-align:left">
                        <?= nl2br(e($panelMark['comments'])) ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <div class="alert alert-warning" style="margin-bottom:0">
                    <i class="bi bi-hourglass-split"></i>
                    Marks have not been submitted yet by the panelists.
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Book Submission -->
        <?php if ($proposal && $proposal['status'] === 'approved'): ?>
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-book"></i> Hard Copy Submission</div>
                <?= $bookSub ? statusBadge($bookSub['status']) : statusBadge('pending') ?>
            </div>
            <div class="card-body">
                <?php if (!$bookSub): ?>
                <p style="font-size:13px;color:var(--text-secondary);margin-bottom:14px">
                    When your thesis is ready to submit as a hard copy, click below to notify your HoD.
                    They will confirm receipt and you will be added to the panel waiting list.
                </p>
                <a href="<?= APP_URL ?>/student/book_submission.php"
                   class="btn btn-success" style="width:100%;justify-content:center">
                    <i class="bi bi-book"></i> Request Book Submission
                </a>
                <?php elseif ($bookSub['status'] === 'requested'): ?>
                <div class="alert alert-warning" style="margin-bottom:0">
                    <i class="bi bi-hourglass-split"></i>
                    <div>
                        <strong>Waiting for HoD confirmation</strong><br>
                        Deliver your hard copy to the HoD office.
                        Requested on <?= fdatetime($bookSub['requested_at']) ?>.
                    </div>
                </div>
                <?php else: ?>
                <div class="alert alert-success" style="margin-bottom:0">
                    <i class="bi bi-check-circle"></i>
                    <div>
                        <strong>Hard copy received by HoD</strong><br>
                        Confirmed on <?= fdatetime($bookSub['received_at']) ?>.
                        You are on the panel waiting list.
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>