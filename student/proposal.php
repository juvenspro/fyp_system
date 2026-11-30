<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('student');
$pageTitle  = 'My Proposal';
$activePage = 'proposal.php';

$uid     = currentUserId();
$error   = '';

// Load assignment — student must be assigned before proposing
$assignment = db()->fetchOne(
    "SELECT sa.*, sup.full_name AS supervisor_name
     FROM student_assignments sa
     JOIN users sup ON sa.supervisor_id = sup.id
     WHERE sa.student_id = ? LIMIT 1",
    [$uid]
);

// Load existing proposal
$proposal = db()->fetchOne(
    "SELECT p.*, d.name AS dept_name
     FROM proposals p
     LEFT JOIN departments d ON p.department_id = d.id
     WHERE p.student_id = ?
     ORDER BY p.submitted_at DESC LIMIT 1",
    [$uid]
);

// Can the student submit / resubmit?
$canSubmit = !$proposal ||
             in_array($proposal['status'], ['rejected', 'changes_requested']);

// ============================================================
// Handle POST — submit or resubmit proposal
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canSubmit) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } elseif (!$assignment) {
        $error = 'You must be assigned to a supervisor before submitting a proposal.';
    } else {
        $title    = trim($_POST['title']             ?? '');
        $abstract = trim($_POST['abstract']          ?? '');
        $problem  = trim($_POST['problem_statement'] ?? '');
        $obj      = trim($_POST['objectives']        ?? '');
        $method   = trim($_POST['methodology']       ?? '');

        if (empty($title) || empty($abstract)) {
            $error = 'Title and abstract are required.';
        } else {
            $session = activeSession();
            if (!$session) {
                $error = 'No active academic session. Contact your administrator.';
            } else {
                $filePath = null;
                if (!empty($_FILES['proposal_file']['name'])) {
                    $up = uploadFile($_FILES['proposal_file'], 'proposals');
                    if (!$up['success']) {
                        $error = $up['error'];
                    } else {
                        $filePath = $up['filename'];
                    }
                }

                if (!$error) {
                    $user = currentUser();

                    if ($proposal) {
                        // Resubmission — reset status
                        db()->execute(
                            "UPDATE proposals
                             SET title = ?, abstract = ?, problem_statement = ?,
                                 objectives = ?, methodology = ?,
                                 proposal_file = COALESCE(?, proposal_file),
                                 status = 'pending',
                                 supervisor_comment = NULL,
                                 reviewed_at = NULL,
                                 updated_at = NOW()
                             WHERE id = ?",
                            [$title, $abstract, $problem, $obj, $method,
                             $filePath, $proposal['id']]
                        );
                        $proposalId = $proposal['id'];
                        $action     = 'Resubmit Proposal';
                    } else {
                        // First submission
                        db()->execute(
                            "INSERT INTO proposals
                                (student_id, supervisor_id, session_id, department_id,
                                 title, abstract, problem_statement, objectives,
                                 methodology, proposal_file)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                            [$uid, $assignment['supervisor_id'], $session['id'],
                             $assignment['department_id'],
                             $title, $abstract, $problem, $obj, $method, $filePath]
                        );
                        $proposalId = db()->lastInsertId();
                        $action     = 'Submit Proposal';
                    }

                    // Notify supervisor
                    createNotification(
                        $assignment['supervisor_id'],
                        'New Proposal Submitted',
                        $user['full_name'] . ' (' . $user['reg_number'] . ') submitted a proposal: ' . $title,
                        APP_URL . '/supervisor/proposals.php'
                    );

                    logActivity($action, "Proposal ID $proposalId: $title");
                    redirect(
                        APP_URL . '/student/proposal.php',
                        $proposal
                            ? 'Proposal resubmitted successfully. Your supervisor has been notified.'
                            : 'Proposal submitted successfully. Your supervisor has been notified.'
                    );
                }
            }
        }
    }
}

// Reload after potential update
$proposal = db()->fetchOne(
    "SELECT p.*, d.name AS dept_name
     FROM proposals p
     LEFT JOIN departments d ON p.department_id = d.id
     WHERE p.student_id = ?
     ORDER BY p.submitted_at DESC LIMIT 1",
    [$uid]
);
$canSubmit = !$proposal || in_array($proposal['status'], ['rejected','changes_requested']);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-file-earmark-text" style="color:var(--primary-light)"></i> My Proposal</h1>
    <p>Submit and track your Final Year Project proposal.</p>
</div>

<?php if (!$assignment): ?>
<div class="alert alert-warning">
    <i class="bi bi-exclamation-triangle"></i>
    You have not been assigned to a supervisor yet.
    You cannot submit a proposal until your HoD assigns you.
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; exit; ?>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Existing proposal view -->
<?php if ($proposal): ?>
<div class="card mb-3">
    <div class="card-header">
        <div style="flex:1">
            <div class="card-title"><i class="bi bi-file-earmark-check"></i> Submitted Proposal</div>
            <div style="font-size:12px;color:var(--text-muted);margin-top:2px">
                Submitted <?= fdatetime($proposal['submitted_at']) ?>
                <?= $proposal['reviewed_at'] ? ' &mdash; Reviewed ' . fdatetime($proposal['reviewed_at']) : '' ?>
            </div>
        </div>
        <?= statusBadge($proposal['status']) ?>
    </div>
    <div class="card-body">
        <!-- Title -->
        <h2 style="font-size:18px;font-weight:800;color:var(--primary);margin-bottom:16px">
            <?= e($proposal['title']) ?>
        </h2>

        <!-- Supervisor comment alert -->
        <?php if ($proposal['supervisor_comment']): ?>
        <div class="alert <?= in_array($proposal['status'], ['rejected']) ? 'alert-danger' : ($proposal['status'] === 'approved' ? 'alert-success' : 'alert-warning') ?>"
             style="margin-bottom:20px">
            <i class="bi bi-chat-quote"></i>
            <div>
                <strong>Supervisor Comment:</strong><br>
                <?= nl2br(e($proposal['supervisor_comment'])) ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Proposal sections -->
        <?php
        $sections = [
            'abstract'          => ['Abstract',          'bi-card-text'],
            'problem_statement' => ['Problem Statement',  'bi-exclamation-circle'],
            'objectives'        => ['Objectives',         'bi-list-check'],
            'methodology'       => ['Methodology',        'bi-diagram-2'],
        ];
        foreach ($sections as $field => [$label, $icon]):
            if (empty($proposal[$field])) continue;
        ?>
        <div style="margin-bottom:20px">
            <div style="display:flex;align-items:center;gap:7px;margin-bottom:8px">
                <i class="bi <?= $icon ?>" style="color:var(--primary-light)"></i>
                <span style="font-size:12px;font-weight:700;text-transform:uppercase;
                             letter-spacing:.5px;color:var(--text-muted)"><?= $label ?></span>
            </div>
            <div style="font-size:13.5px;color:var(--text-secondary);line-height:1.75;
                        padding-left:4px">
                <?= nl2br(e($proposal[$field])) ?>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- File download -->
        <?php if ($proposal['proposal_file']): ?>
        <div style="margin-top:4px;padding-top:16px;border-top:1px solid var(--border-light)">
            <a href="<?= e(UPLOAD_URL . $proposal['proposal_file']) ?>"
               target="_blank" class="btn btn-outline-primary btn-sm">
                <?= fileIcon($proposal['proposal_file']) ?> Download Proposal File
            </a>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Submit / Resubmit form -->
<?php if ($canSubmit): ?>
<div class="card" id="resubmit">
    <div class="card-header">
        <div class="card-title">
            <i class="bi bi-<?= $proposal ? 'arrow-counterclockwise' : 'plus-lg' ?>"></i>
            <?= $proposal ? 'Resubmit Improved Proposal' : 'Submit New Proposal' ?>
        </div>
        <?php if ($proposal): ?>
        <span style="font-size:12px;color:var(--text-muted)">
            Address the supervisor's comments before resubmitting
        </span>
        <?php endif; ?>
    </div>
    <div class="card-body">

        <?php if ($proposal): ?>
        <div class="alert alert-info" style="margin-bottom:20px">
            <i class="bi bi-info-circle"></i>
            You are resubmitting. Fill in the improved version below.
            Your previous text is pre-filled — edit as needed.
        </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <?= csrfInput() ?>

            <div class="form-group">
                <label class="form-label">Project Title *</label>
                <input type="text" name="title" class="form-control" required
                       value="<?= e($proposal['title'] ?? $_POST['title'] ?? '') ?>"
                       placeholder="Enter a clear and specific project title">
            </div>

            <div class="form-group">
                <label class="form-label">Abstract / Overview *</label>
                <textarea name="abstract" class="form-control" rows="5" required
                          placeholder="Brief overview of your project (150–300 words)"><?= e($proposal['abstract'] ?? $_POST['abstract'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Problem Statement</label>
                <textarea name="problem_statement" class="form-control" rows="4"
                          placeholder="Describe the problem your project solves"><?= e($proposal['problem_statement'] ?? $_POST['problem_statement'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Objectives</label>
                <textarea name="objectives" class="form-control" rows="4"
                          placeholder="List your project objectives (e.g. 1. To... 2. To...)"><?= e($proposal['objectives'] ?? $_POST['objectives'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Methodology</label>
                <textarea name="methodology" class="form-control" rows="4"
                          placeholder="Describe your research approach and methodology"><?= e($proposal['methodology'] ?? $_POST['methodology'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">
                    Proposal Document
                    <?= $proposal && $proposal['proposal_file'] ? '(upload new to replace existing)' : '(optional)' ?>
                </label>
                <div class="file-drop">
                    <input type="file" name="proposal_file" accept=".pdf,.doc,.docx">
                    <i class="bi bi-cloud-upload"></i>
                    <p>Click to upload or drag &amp; drop</p>
                    <span class="file-name">PDF, DOC, DOCX — Max 20MB</span>
                </div>
            </div>

            <div style="display:flex;gap:10px">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-send"></i>
                    <?= $proposal ? 'Resubmit Proposal' : 'Submit Proposal' ?>
                </button>
                <?php if ($proposal): ?>
                <a href="<?= APP_URL ?>/student/proposal.php" class="btn btn-secondary">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php elseif ($proposal && $proposal['status'] === 'approved'): ?>
<div class="alert alert-success">
    <i class="bi bi-check-circle-fill"></i>
    <div>
        <strong>Proposal Approved!</strong><br>
        Your proposal has been approved by your supervisor.
        You can now proceed with your project development.
    </div>
</div>

<?php elseif ($proposal && $proposal['status'] === 'pending'): ?>
<div class="alert alert-info">
    <i class="bi bi-hourglass-split"></i>
    <div>
        <strong>Awaiting Review</strong><br>
        Your proposal is pending review by your supervisor.
        You will be notified once a decision is made.
    </div>
</div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>