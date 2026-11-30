<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('supervisor');
$pageTitle  = 'My Students';
$activePage = 'my_students.php';

$supId   = currentUserId();
$session = activeSession();

// Filter
$filterCampus = (int)($_GET['campus_id'] ?? 0);
$viewStudent  = (int)($_GET['view']      ?? 0);

// All campuses this supervisor has students in
$myCampuses = db()->fetchAll(
    "SELECT DISTINCT c.id, c.name
     FROM student_assignments sa
     JOIN campuses c ON sa.campus_id = c.id
     WHERE sa.supervisor_id = ?
     ORDER BY c.name",
    [$supId]
);

// Students list
$studentQuery = "
    SELECT u.id, u.full_name, u.reg_number, u.phone, u.email,
           sa.id AS assignment_id, sa.assigned_at, sa.session_id,
           sa.campus_id, sa.department_id,
           c.name AS campus_name,
           d.name AS dept_name,
           sess.name AS session_name,
           -- Proposal status
           (SELECT status FROM proposals
            WHERE student_id = u.id
            ORDER BY submitted_at DESC LIMIT 1) AS proposal_status,
           -- Unread feedback
           (SELECT COUNT(*) FROM feedback f
            WHERE f.student_id = u.id AND f.supervisor_id = ?
              AND f.sender_id = u.id AND f.is_read = 0) AS unread_count,
           -- Book submission status
           (SELECT status FROM book_submissions
            WHERE student_id = u.id LIMIT 1) AS book_status,
           -- Internship submitted
           (SELECT COUNT(*) FROM internship_reviews
            WHERE student_id = u.id AND supervisor_id = ?) AS has_internship
    FROM student_assignments sa
    JOIN users u   ON sa.student_id = u.id
    JOIN campuses c ON sa.campus_id = c.id
    JOIN departments d ON sa.department_id = d.id
    JOIN academic_sessions sess ON sa.session_id = sess.id
    WHERE sa.supervisor_id = ?
";
$params = [$supId, $supId, $supId];

if ($filterCampus) {
    $studentQuery .= " AND sa.campus_id = ?";
    $params[] = $filterCampus;
}
$studentQuery .= " ORDER BY c.name, u.full_name";
$students = db()->fetchAll($studentQuery, $params);

// Student detail view
$studentDetail = null;
$studentProposal = null;
$studentFeedback = [];
$studentInternship = null;
$studentPanel = null;
$studentBookSub = null;

if ($viewStudent) {
    $studentDetail = db()->fetchOne(
        "SELECT u.*, c.name AS campus_name, d.name AS dept_name,
                sa.assigned_at, sa.department_id, sa.campus_id
         FROM users u
         JOIN student_assignments sa ON sa.student_id = u.id
         JOIN campuses c ON sa.campus_id = c.id
         JOIN departments d ON sa.department_id = d.id
         WHERE u.id = ? AND sa.supervisor_id = ?",
        [$viewStudent, $supId]
    );

    if ($studentDetail) {
        // Mark feedback as read
        db()->execute(
            "UPDATE feedback SET is_read = 1
             WHERE student_id = ? AND supervisor_id = ? AND sender_id = ?",
            [$viewStudent, $supId, $viewStudent]
        );

        $studentProposal = db()->fetchOne(
            "SELECT * FROM proposals WHERE student_id = ? ORDER BY submitted_at DESC LIMIT 1",
            [$viewStudent]
        );
        $studentFeedback = db()->fetchAll(
            "SELECT f.*, u.full_name AS sender_name, u.role AS sender_role
             FROM feedback f JOIN users u ON f.sender_id = u.id
             WHERE f.student_id = ? AND f.supervisor_id = ?
             ORDER BY f.sent_at ASC",
            [$viewStudent, $supId]
        );
        $studentInternship = db()->fetchOne(
            "SELECT * FROM internship_reviews
             WHERE student_id = ? AND supervisor_id = ?
             ORDER BY submitted_at DESC LIMIT 1",
            [$viewStudent, $supId]
        );
        $studentBookSub = db()->fetchOne(
            "SELECT * FROM book_submissions WHERE student_id = ? LIMIT 1",
            [$viewStudent]
        );
        $studentPanel = db()->fetchOne(
            "SELECT pp.*, d.name AS dept_name
             FROM panel_students ps
             JOIN panel_presentations pp ON ps.presentation_id = pp.id
             JOIN departments d ON pp.department_id = d.id
             WHERE ps.student_id = ?
             ORDER BY pp.presentation_date DESC LIMIT 1",
            [$viewStudent]
        );
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header-row">
    <div class="page-header" style="margin-bottom:0">
        <h1><i class="bi bi-people" style="color:var(--primary-light)"></i> My Students</h1>
        <p><?= count($students) ?> student<?= count($students) != 1 ? 's' : '' ?> assigned to you</p>
    </div>
</div>

<!-- Campus Filter Tabs -->
<?php if (count($myCampuses) > 1): ?>
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
    <a href="<?= APP_URL ?>/supervisor/my_students.php"
       class="btn btn-sm <?= !$filterCampus ? 'btn-primary' : 'btn-secondary' ?>">
        <i class="bi bi-globe"></i> All Campuses
        <span style="margin-left:4px;background:rgba(255,255,255,.25);padding:1px 6px;
                     border-radius:8px;font-size:10px"><?= count($students) ?></span>
    </a>
    <?php foreach ($myCampuses as $campus): ?>
    <?php $count = db()->count(
        "SELECT COUNT(*) FROM student_assignments
         WHERE supervisor_id = ? AND campus_id = ?",
        [$supId, $campus['id']]
    ); ?>
    <a href="?campus_id=<?= $campus['id'] ?>"
       class="btn btn-sm <?= $filterCampus == $campus['id'] ? 'btn-primary' : 'btn-secondary' ?>">
        <i class="bi bi-geo-alt"></i> <?= e($campus['name']) ?>
        <span style="margin-left:4px;background:rgba(255,255,255,.25);padding:1px 6px;
                     border-radius:8px;font-size:10px"><?= $count ?></span>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid grid-2" style="align-items:start">

    <!-- Students List -->
    <div>
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="bi bi-list-ul"></i>
                    <?= $filterCampus ? e($myCampuses[array_search($filterCampus, array_column($myCampuses,'id'))]['name'] ?? '') . ' Campus' : 'All Students' ?>
                    (<?= count($students) ?>)
                </div>
            </div>
            <?php if (empty($students)): ?>
            <div class="card-body">
                <div class="empty-state">
                    <i class="bi bi-mortarboard"></i>
                    <h4>No students yet</h4>
                    <p>Students will appear here once assigned by HoD.</p>
                </div>
            </div>
            <?php else: ?>
            <div style="overflow-y:auto;max-height:70vh">
                <?php foreach ($students as $s): ?>
                <?php $isViewing = $viewStudent == $s['id']; ?>
                <div style="display:flex;align-items:center;gap:12px;padding:12px 16px;
                            border-bottom:1px solid var(--border-light);
                            background:<?= $isViewing ? 'var(--accent-light)' : 'white' ?>;
                            transition:background .15s">

                    <!-- Avatar -->
                    <div style="width:38px;height:38px;border-radius:50%;flex-shrink:0;
                                background:<?= $isViewing ? 'var(--primary)' : 'var(--border-light)' ?>;
                                display:flex;align-items:center;justify-content:center;
                                font-size:12px;font-weight:700;
                                color:<?= $isViewing ? 'white' : 'var(--text-muted)' ?>">
                        <?= strtoupper(substr($s['full_name'], 0, 2)) ?>
                    </div>

                    <!-- Info -->
                    <div style="flex:1;min-width:0">
                        <div style="font-size:13px;font-weight:<?= $isViewing ? '700' : '600' ?>;
                                    color:var(--text-primary);white-space:nowrap;
                                    overflow:hidden;text-overflow:ellipsis">
                            <?= e($s['full_name']) ?>
                            <?php if ($s['unread_count'] > 0): ?>
                            <span class="badge badge-danger" style="font-size:9px">
                                <?= $s['unread_count'] ?> new
                            </span>
                            <?php endif; ?>
                        </div>
                        <div style="font-size:11.5px;color:var(--text-muted)">
                            <?= e($s['reg_number']) ?> &middot; <?= e($s['campus_name']) ?>
                        </div>
                        <div style="display:flex;gap:4px;margin-top:4px;flex-wrap:wrap">
                            <?php if ($s['proposal_status']): ?>
                            <?= statusBadge($s['proposal_status']) ?>
                            <?php endif; ?>
                            <?php if ($s['book_status'] === 'received'): ?>
                            <span class="badge badge-success" style="font-size:9px">
                                <i class="bi bi-book"></i> Book Received
                            </span>
                            <?php elseif ($s['book_status'] === 'requested'): ?>
                            <span class="badge badge-warning" style="font-size:9px">
                                <i class="bi bi-book"></i> Book Requested
                            </span>
                            <?php endif; ?>
                            <?php if ($s['has_internship']): ?>
                            <span class="badge badge-info" style="font-size:9px">
                                <i class="bi bi-briefcase"></i> Internship
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Eye icon -->
                    <a href="?view=<?= $s['id'] ?><?= $filterCampus ? '&campus_id='.$filterCampus : '' ?>"
                       class="btn btn-sm <?= $isViewing ? 'btn-primary' : 'btn-outline-primary' ?>"
                       title="View student profile">
                        <i class="bi bi-eye"></i>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Student Detail Panel -->
    <div>
        <?php if (!$viewStudent || !$studentDetail): ?>
        <div class="card">
            <div class="card-body">
                <div class="empty-state" style="padding:48px">
                    <i class="bi bi-eye"></i>
                    <h4>Select a student</h4>
                    <p>Click the <i class="bi bi-eye"></i> icon next to any student to view their full profile, progress and details.</p>
                </div>
            </div>
        </div>

        <?php else: ?>

        <!-- Student profile header -->
        <div class="card mb-3">
            <div class="card-body" style="padding:20px">
                <div style="display:flex;align-items:center;gap:16px">
                    <div style="width:56px;height:56px;border-radius:50%;background:var(--primary);
                                color:white;display:flex;align-items:center;justify-content:center;
                                font-size:18px;font-weight:700;flex-shrink:0">
                        <?= strtoupper(substr($studentDetail['full_name'], 0, 2)) ?>
                    </div>
                    <div>
                        <div style="font-size:16px;font-weight:700"><?= e($studentDetail['full_name']) ?></div>
                        <div style="font-size:12.5px;color:var(--text-muted)">
                            <?= e($studentDetail['reg_number']) ?>
                        </div>
                        <div style="font-size:12px;color:var(--text-muted);margin-top:2px">
                            <i class="bi bi-geo-alt"></i> <?= e($studentDetail['campus_name']) ?>
                            &middot;
                            <i class="bi bi-diagram-3"></i> <?= e($studentDetail['dept_name']) ?>
                        </div>
                    </div>
                    <div style="margin-left:auto;display:flex;gap:8px;flex-wrap:wrap">
                        <a href="<?= APP_URL ?>/supervisor/feedback.php?student_id=<?= $studentDetail['id'] ?>"
                           class="btn btn-sm btn-primary">
                            <i class="bi bi-chat-dots"></i> Message
                        </a>
                        <?php if ($studentDetail['phone']): ?>
                        <a href="tel:<?= e($studentDetail['phone']) ?>"
                           class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-telephone"></i>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Proposal -->
        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-file-earmark-text"></i> Proposal</div>
                <?php if ($studentProposal): ?>
                <?= statusBadge($studentProposal['status']) ?>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (!$studentProposal): ?>
                <div class="empty-state" style="padding:20px">
                    <i class="bi bi-file-earmark"></i>
                    <p>No proposal submitted yet.</p>
                </div>
                <?php else: ?>
                <div style="font-size:14px;font-weight:700;margin-bottom:8px;color:var(--primary)">
                    <?= e($studentProposal['title']) ?>
                </div>
                <div style="font-size:13px;color:var(--text-secondary);margin-bottom:12px">
                    <?= nl2br(e(substr($studentProposal['abstract'], 0, 300))) ?>
                    <?= strlen($studentProposal['abstract']) > 300 ? '…' : '' ?>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <a href="<?= APP_URL ?>/supervisor/proposals.php?view=<?= $studentProposal['id'] ?>"
                       class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-eye"></i> Full Proposal
                    </a>
                    <?php if ($studentProposal['proposal_file']): ?>
                    <a href="<?= e(UPLOAD_URL . $studentProposal['proposal_file']) ?>"
                       target="_blank" class="btn btn-sm btn-secondary">
                        <?= fileIcon($studentProposal['proposal_file']) ?> Download
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Internship -->
        <?php if ($studentInternship): ?>
        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-briefcase"></i> Internship</div>
                <?= statusBadge($studentInternship['status']) ?>
            </div>
            <div class="card-body">
                <div class="info-grid">
                    <span class="info-key">Institution:</span>
                    <span class="info-val"><?= e($studentInternship['institution_name']) ?></span>
                    <span class="info-key">Location:</span>
                    <span class="info-val">
                        <?= e($studentInternship['district']) ?>,
                        <?= e($studentInternship['sector']) ?>
                    </span>
                    <span class="info-key">Period:</span>
                    <span class="info-val">
                        <?= fdate($studentInternship['start_date']) ?> →
                        <?= fdate($studentInternship['end_date']) ?>
                    </span>
                    <span class="info-key">Host Supervisor:</span>
                    <span class="info-val"><?= e($studentInternship['host_supervisor_name']) ?></span>
                    <span class="info-key">Host Phone:</span>
                    <span class="info-val"><?= e($studentInternship['host_supervisor_phone']) ?></span>
                </div>
                <div style="margin-top:12px">
                    <a href="<?= APP_URL ?>/supervisor/internship.php?student_id=<?= $studentDetail['id'] ?>"
                       class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-arrow-right"></i> Full Details
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Panel -->
        <?php if ($studentPanel): ?>
        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-easel"></i> Panel Presentation</div>
                <?= statusBadge($studentPanel['status']) ?>
            </div>
            <div class="card-body">
                <div class="info-grid">
                    <span class="info-key">Date:</span>
                    <span class="info-val"><?= fdate($studentPanel['presentation_date'], 'l, d F Y') ?></span>
                    <span class="info-key">Time:</span>
                    <span class="info-val"><?= date('H:i', strtotime($studentPanel['presentation_time'])) ?></span>
                    <span class="info-key">Venue:</span>
                    <span class="info-val"><?= e($studentPanel['venue'] ?? 'TBA') ?></span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Book submission -->
        <?php if ($studentBookSub): ?>
        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-book"></i> Hard Copy Submission</div>
                <?= statusBadge($studentBookSub['status']) ?>
            </div>
            <div class="card-body">
                <div class="info-grid">
                    <span class="info-key">Requested:</span>
                    <span class="info-val"><?= fdatetime($studentBookSub['requested_at']) ?></span>
                    <?php if ($studentBookSub['received_at']): ?>
                    <span class="info-key">Received:</span>
                    <span class="info-val"><?= fdatetime($studentBookSub['received_at']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Recent feedback preview -->
        <?php if (!empty($studentFeedback)): ?>
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-chat-dots"></i> Recent Messages</div>
                <a href="<?= APP_URL ?>/supervisor/feedback.php?student_id=<?= $studentDetail['id'] ?>"
                   class="btn btn-sm btn-primary">Open Chat</a>
            </div>
            <div class="card-body" style="max-height:240px;overflow-y:auto">
                <?php foreach (array_slice(array_reverse($studentFeedback), 0, 4) as $f): ?>
                <?php $isMe = $f['sender_id'] == $supId; ?>
                <div style="display:flex;<?= $isMe ? 'flex-direction:row-reverse' : '' ?>;
                            gap:8px;margin-bottom:12px">
                    <div style="width:28px;height:28px;border-radius:50%;flex-shrink:0;
                                background:<?= $isMe ? 'var(--primary)' : 'var(--accent)' ?>;
                                color:white;display:flex;align-items:center;justify-content:center;
                                font-size:10px;font-weight:700">
                        <?= $isMe ? 'ME' : strtoupper(substr($f['sender_name'], 0, 2)) ?>
                    </div>
                    <div style="max-width:75%;padding:8px 12px;border-radius:10px;
                                background:<?= $isMe ? 'var(--primary)' : 'var(--border-light)' ?>;
                                color:<?= $isMe ? 'white' : 'var(--text-primary)' ?>;
                                font-size:12.5px">
                        <?= nl2br(e($f['message'])) ?>
                        <div style="font-size:10px;opacity:.6;margin-top:3px;
                                    text-align:<?= $isMe ? 'right' : 'left' ?>">
                            <?= timeAgo($f['sent_at']) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php endif; ?>
    </div>

</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>