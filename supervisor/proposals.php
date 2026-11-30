<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('supervisor');
$pageTitle  = 'Proposals Review';
$activePage = 'proposals.php';

$supId = currentUserId();
$error = '';

// Handle POST — approve / reject / request changes
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } else {
        $proposalId = (int)($_POST['proposal_id'] ?? 0);
        $action     = $_POST['action'] ?? '';
        $comment    = trim($_POST['comment'] ?? '');

        // Verify this proposal belongs to this supervisor
        $proposal = db()->fetchOne(
            "SELECT * FROM proposals WHERE id = ? AND supervisor_id = ?",
            [$proposalId, $supId]
        );

        if (!$proposal) {
            $error = 'Proposal not found or access denied.';
        } elseif ($action === 'approve') {
            db()->execute(
                "UPDATE proposals
                 SET status = 'approved', supervisor_comment = ?,
                     reviewed_at = NOW()
                 WHERE id = ?",
                [$comment, $proposalId]
            );
            createNotification(
                $proposal['student_id'],
                'Proposal Approved',
                'Your supervisor has approved your proposal.',
                APP_URL . '/student/proposal.php'
            );
            logActivity('Approve Proposal', "Proposal $proposalId approved");
            redirect(APP_URL . '/supervisor/proposals.php', 'Proposal approved successfully.');

        } elseif ($action === 'reject') {
            if (empty($comment)) {
                $error = 'A comment is required when rejecting a proposal.';
            } else {
                db()->execute(
                    "UPDATE proposals
                     SET status = 'rejected', supervisor_comment = ?,
                         reviewed_at = NOW()
                     WHERE id = ?",
                    [$comment, $proposalId]
                );
                createNotification(
                    $proposal['student_id'],
                    'Proposal Rejected',
                    'Your supervisor has rejected your proposal. Please check the comments and resubmit.',
                    APP_URL . '/student/proposal.php'
                );
                logActivity('Reject Proposal', "Proposal $proposalId rejected");
                redirect(APP_URL . '/supervisor/proposals.php', 'Proposal rejected.');
            }

        } elseif ($action === 'changes') {
            if (empty($comment)) {
                $error = 'Please provide details on what changes are needed.';
            } else {
                db()->execute(
                    "UPDATE proposals
                     SET status = 'changes_requested', supervisor_comment = ?,
                         reviewed_at = NOW()
                     WHERE id = ?",
                    [$comment, $proposalId]
                );
                createNotification(
                    $proposal['student_id'],
                    'Changes Requested on Proposal',
                    'Your supervisor has requested changes to your proposal. Please check the comments.',
                    APP_URL . '/student/proposal.php'
                );
                logActivity('Request Changes Proposal', "Proposal $proposalId — changes requested");
                redirect(APP_URL . '/supervisor/proposals.php', 'Changes requested. Student has been notified.');
            }
        }
    }
}

$filterStatus = $_GET['status'] ?? '';
$viewId       = (int)($_GET['view'] ?? 0);

// Proposal counts by status
$counts = [];
foreach (['pending', 'approved', 'rejected', 'changes_requested'] as $st) {
    $counts[$st] = db()->count(
        "SELECT COUNT(*) FROM proposals WHERE supervisor_id = ? AND status = ?",
        [$supId, $st]
    );
}

// Proposals list
$proposalQuery = "
    SELECT p.*,
           u.full_name AS student_name, u.reg_number,
           d.name AS dept_name,
           c.name AS campus_name
    FROM proposals p
    JOIN users u ON p.student_id = u.id
    JOIN departments d ON p.department_id = d.id
    LEFT JOIN campuses c ON u.campus_id = c.id
    WHERE p.supervisor_id = ?
";
$params = [$supId];
if ($filterStatus) {
    $proposalQuery .= " AND p.status = ?";
    $params[] = $filterStatus;
}
$proposalQuery .= " ORDER BY FIELD(p.status,'pending','changes_requested','approved','rejected'), p.submitted_at DESC";
$proposals = db()->fetchAll($proposalQuery, $params);

$viewProposal = $viewId ? db()->fetchOne(
    "SELECT p.*, u.full_name AS student_name, u.reg_number,
            d.name AS dept_name, c.name AS campus_name
     FROM proposals p
     JOIN users u ON p.student_id = u.id
     JOIN departments d ON p.department_id = d.id
     LEFT JOIN campuses c ON u.campus_id = c.id
     WHERE p.id = ? AND p.supervisor_id = ?",
    [$viewId, $supId]
) : null;

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-file-earmark-text" style="color:var(--primary-light)"></i> Proposals Review</h1>
    <p>Review proposals submitted by your assigned students.</p>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Status tabs -->
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
    <a href="?" class="btn btn-sm <?= !$filterStatus ? 'btn-primary' : 'btn-secondary' ?>">
        All (<?= array_sum($counts) ?>)
    </a>
    <?php
    $tabConfig = [
        'pending'           => ['label' => 'Pending',          'badge' => 'badge-warning'],
        'changes_requested' => ['label' => 'Changes Requested','badge' => 'badge-info'],
        'approved'          => ['label' => 'Approved',          'badge' => 'badge-success'],
        'rejected'          => ['label' => 'Rejected',          'badge' => 'badge-danger'],
    ];
    foreach ($tabConfig as $st => $cfg):
    ?>
    <a href="?status=<?= $st ?>"
       class="btn btn-sm <?= $filterStatus === $st ? 'btn-primary' : 'btn-secondary' ?>">
        <?= $cfg['label'] ?>
        <?php if ($counts[$st]): ?>
        <span class="<?= $cfg['badge'] ?>" style="margin-left:4px;padding:1px 6px;border-radius:8px">
            <?= $counts[$st] ?>
        </span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>

<div class="grid grid-2" style="align-items:start">

    <!-- Proposals List -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="bi bi-list-ul"></i>
                <?= $filterStatus ? ucwords(str_replace('_',' ',$filterStatus)) : 'All Proposals' ?>
                (<?= count($proposals) ?>)
            </div>
        </div>
        <?php if (empty($proposals)): ?>
        <div class="card-body">
            <div class="empty-state">
                <i class="bi bi-file-earmark"></i>
                <h4>No proposals</h4>
                <p>No proposals match this filter.</p>
            </div>
        </div>
        <?php else: ?>
        <div style="overflow-y:auto;max-height:72vh">
            <?php foreach ($proposals as $p): ?>
            <?php $isViewing = $viewProposal && $viewProposal['id'] == $p['id']; ?>
            <a href="?view=<?= $p['id'] ?><?= $filterStatus ? '&status='.$filterStatus : '' ?>"
               style="display:flex;align-items:flex-start;gap:12px;padding:14px 16px;
                      border-bottom:1px solid var(--border-light);text-decoration:none;
                      background:<?= $isViewing ? 'var(--accent-light)' : ($p['status'] === 'pending' ? '#fffbeb' : 'white') ?>;
                      transition:background .15s">
                <div style="flex-shrink:0;margin-top:2px">
                    <?php
                    $icons = [
                        'pending'           => ['bi-clock', 'var(--warning)'],
                        'approved'          => ['bi-check-circle', 'var(--success)'],
                        'rejected'          => ['bi-x-circle', 'var(--danger)'],
                        'changes_requested' => ['bi-arrow-counterclockwise', 'var(--info)'],
                    ];
                    [$ico, $col] = $icons[$p['status']] ?? ['bi-file', 'var(--text-muted)'];
                    ?>
                    <i class="bi <?= $ico ?>" style="font-size:18px;color:<?= $col ?>"></i>
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-size:13px;font-weight:600;color:var(--text-primary);
                                margin-bottom:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                        <?= e($p['title']) ?>
                    </div>
                    <div style="font-size:12px;color:var(--text-muted)">
                        <?= e($p['student_name']) ?> &middot; <?= e($p['reg_number']) ?>
                        &middot; <?= e($p['campus_name'] ?? '') ?>
                    </div>
                    <div style="display:flex;align-items:center;gap:6px;margin-top:5px">
                        <?= statusBadge($p['status']) ?>
                        <span style="font-size:11px;color:var(--text-muted)">
                            <?= timeAgo($p['submitted_at']) ?>
                        </span>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Proposal Detail + Review Form -->
    <div>
        <?php if (!$viewProposal): ?>
        <div class="card">
            <div class="card-body">
                <div class="empty-state" style="padding:48px">
                    <i class="bi bi-file-earmark-text"></i>
                    <h4>Select a proposal</h4>
                    <p>Click any proposal on the left to read and review it.</p>
                </div>
            </div>
        </div>
        <?php else: ?>

        <!-- Proposal header -->
        <div class="card mb-3">
            <div class="card-header">
                <div style="flex:1">
                    <div style="font-size:15px;font-weight:700;color:var(--primary);margin-bottom:4px">
                        <?= e($viewProposal['title']) ?>
                    </div>
                    <div style="font-size:12px;color:var(--text-muted)">
                        By <?= e($viewProposal['student_name']) ?>
                        (<?= e($viewProposal['reg_number']) ?>)
                        &middot; <?= e($viewProposal['dept_name']) ?>
                        &middot; Submitted <?= fdatetime($viewProposal['submitted_at']) ?>
                    </div>
                </div>
                <?= statusBadge($viewProposal['status']) ?>
            </div>
            <div class="card-body">
                <?php
                $sections = [
                    'abstract'          => 'Abstract',
                    'problem_statement' => 'Problem Statement',
                    'objectives'        => 'Objectives',
                    'methodology'       => 'Methodology',
                ];
                foreach ($sections as $field => $label):
                    if (!$viewProposal[$field]) continue;
                ?>
                <div style="margin-bottom:16px">
                    <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;
                                letter-spacing:.5px;color:var(--text-muted);margin-bottom:6px">
                        <?= $label ?>
                    </div>
                    <div style="font-size:13.5px;color:var(--text-secondary);line-height:1.7">
                        <?= nl2br(e($viewProposal[$field])) ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <?php if ($viewProposal['proposal_file']): ?>
                <a href="<?= e(UPLOAD_URL . $viewProposal['proposal_file']) ?>"
                   target="_blank" class="btn btn-sm btn-outline-primary">
                    <?= fileIcon($viewProposal['proposal_file']) ?> Download Proposal File
                </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Previous comment -->
        <?php if ($viewProposal['supervisor_comment']): ?>
        <div class="alert alert-info mb-3">
            <i class="bi bi-chat-quote"></i>
            <div>
                <strong>Your previous comment:</strong><br>
                <?= nl2br(e($viewProposal['supervisor_comment'])) ?>
                <div style="font-size:11px;margin-top:4px;opacity:.7">
                    <?= fdatetime($viewProposal['reviewed_at']) ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Review form — only show for non-final statuses -->
        <?php if (in_array($viewProposal['status'], ['pending', 'changes_requested'])): ?>
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-pencil"></i> Your Decision</div>
            </div>
            <div class="card-body">
                <form method="POST" id="reviewForm">
                    <?= csrfInput() ?>
                    <input type="hidden" name="proposal_id" value="<?= $viewProposal['id'] ?>">
                    <input type="hidden" name="action" id="reviewAction" value="">

                    <div class="form-group">
                        <label class="form-label">Comment</label>
                        <textarea name="comment" class="form-control" rows="4"
                                  id="reviewComment"
                                  placeholder="Add a comment for the student (required when rejecting or requesting changes)…"></textarea>
                    </div>

                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <button type="button" class="btn btn-success"
                                onclick="submitReview('approve')">
                            <i class="bi bi-check-circle"></i> Approve
                        </button>
                        <button type="button" class="btn btn-warning"
                                onclick="submitReview('changes')">
                            <i class="bi bi-arrow-counterclockwise"></i> Request Changes
                        </button>
                        <button type="button" class="btn btn-danger"
                                onclick="submitReview('reject')">
                            <i class="bi bi-x-circle"></i> Reject
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php elseif ($viewProposal['status'] === 'approved'): ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle"></i>
            This proposal has been <strong>approved</strong>. The student can now proceed with their project.
        </div>
        <?php elseif ($viewProposal['status'] === 'rejected'): ?>
        <div class="alert alert-danger">
            <i class="bi bi-x-circle"></i>
            This proposal was <strong>rejected</strong>. The student will need to submit a new proposal.
        </div>
        <?php endif; ?>

        <?php endif; ?>
    </div>

</div>

<script>
function submitReview(action) {
    const comment = document.getElementById('reviewComment').value.trim();
    if ((action === 'reject' || action === 'changes') && !comment) {
        alert('Please add a comment before ' + (action === 'reject' ? 'rejecting' : 'requesting changes') + '.');
        document.getElementById('reviewComment').focus();
        return;
    }
    const confirmMsg = {
        approve: 'Approve this proposal?',
        reject:  'Reject this proposal? The student will need to resubmit.',
        changes: 'Send a changes request to the student?',
    };
    if (!confirm(confirmMsg[action])) return;
    document.getElementById('reviewAction').value = action;
    document.getElementById('reviewForm').submit();
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>