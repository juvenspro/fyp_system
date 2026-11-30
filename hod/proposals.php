<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('hod');
$pageTitle  = 'Proposals';
$activePage = 'proposals.php';
$uid  = currentUserId();
$user = currentUser();
$dept = $user['department_id'];
$error = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $pid    = (int)$_POST['proposal_id'];
    $action = $_POST['action'] ?? '';
    $comment= trim($_POST['comment'] ?? '');

    $proposal = db()->fetchOne("SELECT * FROM proposals WHERE id=? AND department_id=?", [$pid, $dept]);
    if ($proposal) {
        if ($action === 'assign_supervisor') {
            $supId = (int)$_POST['supervisor_id'];
            db()->execute(
                "UPDATE proposals SET supervisor_id=?,assigned_by=?,assigned_at=NOW(),status='supervisor_assigned' WHERE id=?",
                [$supId,$uid,$pid]
            );
            createNotification($supId,'Proposal Assigned','You have been assigned to review a proposal',APP_URL.'/supervisor/proposals.php');
            createNotification($proposal['student_id'],'Supervisor Assigned','A supervisor has been assigned to your proposal',APP_URL.'/student/proposal.php');
            logActivity('Assign Supervisor',"Proposal $pid → Supervisor $supId");
            redirect(APP_URL.'/hod/proposals.php','Supervisor assigned successfully.');

        } elseif ($action === 'hod_approve') {
            db()->execute("UPDATE proposals SET hod_status='approved',hod_comment=?,hod_reviewed_at=NOW(),status='approved' WHERE id=?",[$comment,$pid]);
            // Create project
            db()->execute(
                "INSERT INTO projects (proposal_id,student_id,supervisor_id,department_id,session_id,title)
                 SELECT id,student_id,supervisor_id,department_id,session_id,title FROM proposals WHERE id=?",[$pid]
            );
            $projId = db()->lastInsertId();
            createNotification($proposal['student_id'],'Proposal Approved','Your proposal has been approved! Project started.',APP_URL.'/student/project.php');
            createNotification($proposal['supervisor_id'],'Project Created','A project has been created for your supervisee',APP_URL.'/supervisor/projects.php');
            logActivity('Approve Proposal',"Proposal $pid approved, Project $projId created");
            redirect(APP_URL.'/hod/proposals.php','Proposal approved and project created.');

        } elseif ($action === 'hod_reject') {
            db()->execute("UPDATE proposals SET hod_status='rejected',hod_comment=?,hod_reviewed_at=NOW(),status='rejected' WHERE id=?",[$comment,$pid]);
            createNotification($proposal['student_id'],'Proposal Rejected','Your proposal was rejected. Please check comments.',APP_URL.'/student/proposal.php');
            logActivity('Reject Proposal',"Proposal $pid rejected");
            redirect(APP_URL.'/hod/proposals.php','Proposal rejected.');
        }
    }
}

$filter = $_GET['status'] ?? '';
$view   = isset($_GET['view']) ? (int)$_GET['view'] : 0;

$where = ['p.department_id=?']; $params=[$dept];
if ($filter) { $where[]='p.status=?'; $params[]=$filter; }

$proposals = db()->fetchAll(
    "SELECT p.*, u.full_name AS student_name, s.full_name AS supervisor_name
     FROM proposals p JOIN users u ON p.student_id=u.id LEFT JOIN users s ON p.supervisor_id=s.id
     WHERE ".implode(' AND ',$where)." ORDER BY p.submitted_at DESC", $params
);
$supervisors = db()->fetchAll("SELECT * FROM users WHERE role='supervisor' AND department_id=? AND is_active=1 ORDER BY full_name", [$dept]);
$viewProposal= $view ? db()->fetchOne("SELECT p.*,u.full_name AS student_name,s.full_name AS supervisor_name FROM proposals p JOIN users u ON p.student_id=u.id LEFT JOIN users s ON p.supervisor_id=s.id WHERE p.id=? AND p.department_id=?",[$view,$dept]) : null;

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:12px">
  <div class="page-header" style="margin:0">
    <h1><i class="bi bi-file-earmark-text" style="color:var(--primary-light);margin-right:8px"></i>Proposals</h1>
    <p>Review and manage student proposals, assign supervisors</p>
  </div>
</div>

<!-- Filter tabs -->
<div style="display:flex;gap:6px;margin-bottom:20px;flex-wrap:wrap">
  <?php foreach ([''=> 'All','pending'=>'Pending','supervisor_assigned'=>'Assigned','approved'=>'Approved','rejected'=>'Rejected'] as $k=>$l): ?>
  <a href="?status=<?= $k ?>" class="btn btn-sm <?= $filter===$k?'btn-primary':'btn-secondary' ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>

<!-- Detail View -->
<?php if ($viewProposal): ?>
<div class="card" style="margin-bottom:24px">
  <div class="card-header">
    <div class="card-title"><i class="bi bi-eye"></i> Proposal Review: <?= e(substr($viewProposal['title'],0,60)) ?>…</div>
    <a href="<?= APP_URL ?>/hod/proposals.php" class="btn btn-secondary btn-sm"><i class="bi bi-x"></i> Close</a>
  </div>
  <div class="card-body">
    <div class="grid grid-2" style="margin-bottom:20px;font-size:13px">
      <div><span style="color:var(--text-muted)">Student:</span> <strong><?= e($viewProposal['student_name']) ?></strong></div>
      <div><span style="color:var(--text-muted)">Submitted:</span> <strong><?= fdatetime($viewProposal['submitted_at']) ?></strong></div>
      <div><span style="color:var(--text-muted)">Supervisor:</span> <strong><?= $viewProposal['supervisor_name']??'Not assigned' ?></strong></div>
      <div><span style="color:var(--text-muted)">Status:</span> <?= statusBadge($viewProposal['status']) ?></div>
      <div><span style="color:var(--text-muted)">Supervisor Decision:</span> <?= statusBadge($viewProposal['supervisor_status']) ?></div>
    </div>
    <h3 style="font-size:15px;font-weight:700;margin-bottom:12px;color:var(--primary)"><?= e($viewProposal['title']) ?></h3>
    <h4 style="font-size:12.5px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--text-muted);margin-bottom:6px">Abstract</h4>
    <p style="font-size:13px;color:var(--text-secondary);margin-bottom:14px"><?= nl2br(e($viewProposal['abstract'])) ?></p>
    <?php if ($viewProposal['objectives']): ?>
    <h4 style="font-size:12.5px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--text-muted);margin-bottom:6px">Objectives</h4>
    <p style="font-size:13px;color:var(--text-secondary);margin-bottom:14px"><?= nl2br(e($viewProposal['objectives'])) ?></p>
    <?php endif; ?>
    <?php if ($viewProposal['supervisor_comment']): ?>
    <div class="alert alert-info"><i class="bi bi-chat-quote"></i><div><strong>Supervisor Comment:</strong><br><?= e($viewProposal['supervisor_comment']) ?></div></div>
    <?php endif; ?>
    <?php if ($viewProposal['proposal_file']): ?>
    <a href="<?= e(UPLOAD_URL.$viewProposal['proposal_file']) ?>" target="_blank" class="btn btn-outline-primary btn-sm" style="margin-bottom:16px"><?= fileIcon($viewProposal['proposal_file']) ?> View Proposal File</a>
    <?php endif; ?>

    <?php if (!$viewProposal['supervisor_id'] && $viewProposal['status']==='pending'): ?>
    <!-- Assign Supervisor -->
    <div style="background:#f8fafc;border-radius:8px;padding:16px;margin-top:8px">
      <h4 style="font-size:13px;font-weight:600;margin-bottom:12px">Assign Supervisor</h4>
      <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap">
        <?= csrfInput() ?>
        <input type="hidden" name="proposal_id" value="<?= $viewProposal['id'] ?>">
        <input type="hidden" name="action" value="assign_supervisor">
        <select name="supervisor_id" class="form-select" required style="flex:1;min-width:200px">
          <option value="">— Select Supervisor —</option>
          <?php foreach ($supervisors as $s): ?>
          <option value="<?= $s['id'] ?>"><?= e($s['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary"><i class="bi bi-person-check"></i> Assign</button>
      </form>
    </div>
    <?php endif; ?>

    <?php if ($viewProposal['supervisor_status']==='approved' && $viewProposal['hod_status']==='pending'): ?>
    <!-- HoD Approve/Reject -->
    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:16px;margin-top:16px">
      <h4 style="font-size:13px;font-weight:600;margin-bottom:12px">Your Decision</h4>
      <div class="grid grid-2">
        <form method="POST">
          <?= csrfInput() ?>
          <input type="hidden" name="proposal_id" value="<?= $viewProposal['id'] ?>">
          <input type="hidden" name="action" value="hod_approve">
          <div class="form-group"><label class="form-label">Approval Comment</label><textarea name="comment" class="form-control" rows="2" placeholder="Optional comment…"></textarea></div>
          <button type="submit" class="btn btn-success" onclick="return confirm('Approve this proposal?')"><i class="bi bi-check-lg"></i> Approve & Create Project</button>
        </form>
        <form method="POST">
          <?= csrfInput() ?>
          <input type="hidden" name="proposal_id" value="<?= $viewProposal['id'] ?>">
          <input type="hidden" name="action" value="hod_reject">
          <div class="form-group"><label class="form-label">Rejection Reason *</label><textarea name="comment" class="form-control" rows="2" placeholder="Explain why…" required></textarea></div>
          <button type="submit" class="btn btn-danger" onclick="return confirm('Reject this proposal?')"><i class="bi bi-x-lg"></i> Reject</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<!-- Proposals Table -->
<div class="card">
  <div class="card-header"><div class="card-title"><i class="bi bi-list-ul"></i> Proposals (<?= count($proposals) ?>)</div></div>
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>Student</th><th>Title</th><th>Submitted</th><th>Supervisor</th><th>Sup. Decision</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php if (empty($proposals)): ?>
        <tr><td colspan="7"><div class="empty-state" style="padding:24px"><i class="bi bi-file-earmark"></i><p>No proposals found</p></div></td></tr>
        <?php else: foreach ($proposals as $p): ?>
        <tr>
          <td><strong style="font-size:12.5px"><?= e($p['student_name']) ?></strong></td>
          <td style="max-width:200px"><span style="font-size:12.5px"><?= e(substr($p['title'],0,60)) ?><?= strlen($p['title'])>60?'…':'' ?></span></td>
          <td style="font-size:12px;color:var(--text-muted)"><?= fdate($p['submitted_at'],'d M Y') ?></td>
          <td style="font-size:12.5px"><?= e($p['supervisor_name']??'—') ?></td>
          <td><?= statusBadge($p['supervisor_status']) ?></td>
          <td><?= statusBadge($p['status']) ?></td>
          <td><a href="?view=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i> Review</a></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
