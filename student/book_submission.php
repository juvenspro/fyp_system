<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('student');
$pageTitle  = 'Book Submission';
$activePage = 'book_submission.php';

$uid   = currentUserId();
$error = '';

$assignment = db()->fetchOne(
    "SELECT sa.*, sup.full_name AS supervisor_name,
            d.name AS dept_name, c.name AS campus_name
     FROM student_assignments sa
     JOIN users sup ON sa.supervisor_id = sup.id
     JOIN departments d ON sa.department_id = d.id
     JOIN campuses c ON sa.campus_id = c.id
     WHERE sa.student_id = ? LIMIT 1",
    [$uid]
);

$proposal = db()->fetchOne(
    "SELECT * FROM proposals WHERE student_id = ? AND status = 'approved' LIMIT 1",
    [$uid]
);

$existing = db()->fetchOne(
    "SELECT * FROM book_submissions WHERE student_id = ? LIMIT 1",
    [$uid]
);

$session = activeSession();

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$existing && $proposal) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } else {
        $note = trim($_POST['student_note'] ?? '');

        db()->execute(
            "INSERT INTO book_submissions
                (student_id, supervisor_id, session_id, department_id, student_note)
             VALUES (?, ?, ?, ?, ?)",
            [$uid, $assignment['supervisor_id'],
             $session ? $session['id'] : null,
             $assignment['department_id'], $note]
        );

        // Notify HoDs in this department
        $hods = db()->fetchAll(
            "SELECT hod_id FROM hod_departments WHERE department_id = ?",
            [$assignment['department_id']]
        );
        $user = currentUser();
        foreach ($hods as $hod) {
            createNotification(
                $hod['hod_id'],
                'Book Submission Request',
                $user['full_name'] . ' (' . $user['reg_number'] . ') is requesting hard copy submission.',
                APP_URL . '/hod/book_submissions.php'
            );
        }

        logActivity('Book Submission Request', "Student $uid requested hard copy submission");
        redirect(APP_URL . '/student/book_submission.php', 'Hard copy submission request sent to HoD.');
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-book" style="color:var(--primary-light)"></i> Hard Copy Submission</h1>
    <p>Notify your HoD that your thesis hard copy is ready for submission.</p>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<?php if (!$proposal): ?>
<div class="alert alert-warning">
    <i class="bi bi-lock"></i>
    <div>
        <strong>Proposal not approved yet</strong><br>
        Your proposal must be approved before you can submit your hard copy.
        <a href="<?= APP_URL ?>/student/proposal.php" class="btn btn-sm btn-warning"
           style="margin-top:8px;display:inline-flex">View Proposal</a>
    </div>
</div>

<?php elseif ($existing): ?>
<!-- Already submitted -->
<div class="card">
    <div class="card-body" style="text-align:center;padding:40px">
        <div style="width:72px;height:72px;border-radius:50%;margin:0 auto 16px;
                    display:flex;align-items:center;justify-content:center;
                    background:<?= $existing['status'] === 'received' ? 'var(--success-light)' : 'var(--warning-light)' ?>">
            <i class="bi bi-<?= $existing['status'] === 'received' ? 'check-circle' : 'hourglass-split' ?>"
               style="font-size:32px;color:<?= $existing['status'] === 'received' ? 'var(--success)' : 'var(--warning)' ?>"></i>
        </div>
        <h2 style="font-size:18px;font-weight:700;margin-bottom:8px">
            <?= $existing['status'] === 'received'
                ? 'Hard Copy Received by HoD!'
                : 'Request Submitted — Waiting for HoD' ?>
        </h2>
        <p style="font-size:13.5px;color:var(--text-muted);margin-bottom:20px">
            <?= $existing['status'] === 'received'
                ? 'Your HoD confirmed receipt of your hard copy. You are on the panel waiting list.'
                : 'Take your hard copy to the HoD office. They will confirm receipt here.' ?>
        </p>
        <div style="display:inline-grid;grid-template-columns:auto 1fr;gap:8px 20px;
                    font-size:13px;text-align:left;background:var(--border-light);
                    border-radius:10px;padding:16px 24px;margin-bottom:8px">
            <span style="color:var(--text-muted)">Requested:</span>
            <span><?= fdatetime($existing['requested_at']) ?></span>
            <?php if ($existing['received_at']): ?>
            <span style="color:var(--text-muted)">Received by HoD:</span>
            <span style="color:var(--success);font-weight:700"><?= fdatetime($existing['received_at']) ?></span>
            <?php endif; ?>
            <span style="color:var(--text-muted)">Status:</span>
            <span><?= statusBadge($existing['status']) ?></span>
        </div>
    </div>
</div>

<?php else: ?>
<!-- Submission form -->
<div class="grid grid-2" style="align-items:start">
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="bi bi-send"></i> Request Submission</div>
        </div>
        <div class="card-body">
            <div class="alert alert-info" style="margin-bottom:20px">
                <i class="bi bi-info-circle"></i>
                <div>
                    This tells your HoD that your printed thesis is ready.
                    After clicking submit, deliver the physical copy to the
                    <strong><?= e($assignment['dept_name']) ?></strong> office at
                    <strong><?= e($assignment['campus_name']) ?></strong> campus.
                </div>
            </div>
            <form method="POST">
                <?= csrfInput() ?>
                <div class="form-group">
                    <label class="form-label">Note for HoD (optional)</label>
                    <textarea name="student_note" class="form-control" rows="3"
                              placeholder="Any additional information for your HoD…"></textarea>
                </div>
                <button type="submit" class="btn btn-success" style="width:100%;justify-content:center">
                    <i class="bi bi-book"></i> Submit Book Submission Request
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="bi bi-list-check"></i> Before You Submit</div>
        </div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:10px">
            <?php
            $checks = [
                [true,  'Proposal approved by supervisor'],
                [(bool)$proposal, 'Thesis writing completed'],
                [false, 'Thesis printed and bound'],
                [false, 'Ready to deliver to HoD office'],
            ];
            foreach ($checks as [$done, $label]):
            ?>
            <div style="display:flex;align-items:center;gap:10px">
                <div style="width:24px;height:24px;border-radius:50%;flex-shrink:0;
                            background:<?= $done ? 'var(--success)' : 'var(--border)' ?>;
                            display:flex;align-items:center;justify-content:center">
                    <i class="bi bi-<?= $done ? 'check-lg' : 'dash' ?>"
                       style="font-size:12px;color:<?= $done ? 'white' : 'var(--text-muted)' ?>"></i>
                </div>
                <span style="font-size:13px;color:<?= $done ? 'var(--text-primary)' : 'var(--text-muted)' ?>">
                    <?= $label ?>
                </span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>