<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole(['supervisor','hod']);
$pageTitle  = 'Panel Presentations';
$activePage = 'panels.php';
$uid = currentUserId();
$error = '';

// Handle mark/review submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $panelId  = (int)$_POST['panel_id'];
    $projId   = (int)$_POST['project_id'];
    $formAct  = $_POST['form_action'] ?? '';

    if ($formAct === 'submit_marks') {
        $criteria    = db()->fetchAll("SELECT * FROM marking_criteria WHERE is_active=1");
        $marksJson   = [];
        $total       = 0;
        foreach ($criteria as $c) {
            $val = min($c['max_marks'], max(0, (float)($_POST['mark_'.$c['id']] ?? 0)));
            $marksJson[$c['id']] = ['name'=>$c['name'],'score'=>$val,'max'=>$c['max_marks']];
            $total += $val;
        }
        $comments = trim($_POST['marks_comment'] ?? '');
        $existing = db()->fetchOne("SELECT id FROM panel_marks WHERE presentation_id=? AND panel_member_id=?",[$panelId,$uid]);
        if ($existing) {
            db()->execute("UPDATE panel_marks SET marks_json=?,total_marks=?,comments=?,updated_at=NOW() WHERE id=?",
                [json_encode($marksJson),$total,$comments,$existing['id']]);
        } else {
            db()->execute("INSERT INTO panel_marks (presentation_id,panel_member_id,project_id,marks_json,total_marks,comments) VALUES (?,?,?,?,?,?)",
                [$panelId,$uid,$projId,json_encode($marksJson),$total,$comments]);
        }
        logActivity('Submit Marks',"Panel $panelId total=$total");
        redirect(APP_URL.'/supervisor/panels.php','Marks submitted successfully.');

    } elseif ($formAct === 'submit_review') {
        $reviewText   = trim($_POST['review_text'] ?? '');
        $corrections  = trim($_POST['corrections_required'] ?? '');
        if (empty($reviewText)) { $error = 'Review text is required.'; }
        else {
            db()->execute("INSERT INTO panel_reviews (presentation_id,reviewer_id,project_id,review_text,corrections_required) VALUES (?,?,?,?,?)",
                [$panelId,$uid,$projId,$reviewText,$corrections]);
            // Notify student
            $proj = db()->fetchOne("SELECT student_id,title FROM projects WHERE id=?",[$projId]);
            if ($proj) createNotification($proj['student_id'],'Panel Review Posted','Your panel review has been posted. Please check corrections.',APP_URL.'/student/corrections.php');
            db()->execute("UPDATE projects SET status='corrections' WHERE id=? AND status NOT IN ('completed','submitted_library')",[$projId]);
            logActivity('Submit Panel Review',"Panel $panelId");
            redirect(APP_URL.'/supervisor/panels.php','Review submitted.');
        }
    } elseif ($formAct === 'approve_corrections') {
        $corrId  = (int)$_POST['correction_id'];
        $comment = trim($_POST['comment'] ?? '');
        db()->execute("UPDATE corrections SET status='approved',assessor_id=?,assessor_comment=?,reviewed_at=NOW() WHERE id=?",[$uid,$comment,$corrId]);
        $corr = db()->fetchOne("SELECT c.*,proj.student_id FROM corrections c JOIN projects proj ON c.project_id=proj.id WHERE c.id=?",[$corrId]);
        if ($corr) {
            createNotification($corr['student_id'],'Corrections Approved','Your corrections have been approved! You can now submit to the library.',APP_URL.'/student/library.php');
            db()->execute("UPDATE projects SET status='completed' WHERE id=?",[$corr['project_id']]);
        }
        redirect(APP_URL.'/supervisor/panels.php','Corrections approved.');
    } elseif ($formAct === 'reject_corrections') {
        $corrId  = (int)$_POST['correction_id'];
        $comment = trim($_POST['comment'] ?? '');
        if (empty($comment)) { $error = 'Comment required for rejection.'; }
        else {
            db()->execute("UPDATE corrections SET status='rejected',assessor_id=?,assessor_comment=?,reviewed_at=NOW() WHERE id=?",[$uid,$comment,$corrId]);
            $corr = db()->fetchOne("SELECT c.*,proj.student_id FROM corrections c JOIN projects proj ON c.project_id=proj.id WHERE c.id=?",[$corrId]);
            if ($corr) createNotification($corr['student_id'],'Corrections Rejected','Your corrections were rejected. Please revise and resubmit.',APP_URL.'/student/corrections.php');
            redirect(APP_URL.'/supervisor/panels.php','Corrections rejected.');
        }
    }
}

// My panels
$myPanels = db()->fetchAll(
    "SELECT pp.*,proj.title,proj.id AS project_id,u.full_name AS student_name,pm.role AS my_role
     FROM panel_members pm
     JOIN panel_presentations pp ON pm.presentation_id=pp.id
     JOIN projects proj ON pp.project_id=proj.id
     JOIN users u ON proj.student_id=u.id
     WHERE pm.user_id=? ORDER BY pp.presentation_date DESC",[$uid]
);
$view = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$viewPanel = $view ? db()->fetchOne("SELECT pp.*,proj.title,proj.id AS project_id,proj.status AS project_status,u.full_name AS student_name,pm.role AS my_role FROM panel_members pm JOIN panel_presentations pp ON pm.presentation_id=pp.id JOIN projects proj ON pp.project_id=proj.id JOIN users u ON proj.student_id=u.id WHERE pp.id=? AND pm.user_id=?",[$view,$uid]) : null;

$criteria = db()->fetchAll("SELECT * FROM marking_criteria WHERE is_active=1");
$myMarks  = $viewPanel ? db()->fetchOne("SELECT * FROM panel_marks WHERE presentation_id=? AND panel_member_id=?",[$view,$uid]) : null;
$myReview = $viewPanel ? db()->fetchOne("SELECT * FROM panel_reviews WHERE presentation_id=? AND reviewer_id=?",[$view,$uid]) : null;
$corrections = $viewPanel ? db()->fetchAll("SELECT * FROM corrections WHERE project_id=? ORDER BY submitted_at DESC",[$viewPanel['project_id']]) : [];

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header">
  <h1><i class="bi bi-people" style="color:var(--primary-light);margin-right:8px"></i>Panel Presentations</h1>
  <p>Submit marks, reviews, and approve student corrections</p>
</div>
<?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i><?= e($error) ?></div><?php endif; ?>

<?php if ($viewPanel): ?>
<div class="card" style="margin-bottom:24px">
  <div class="card-header">
    <div class="card-title"><i class="bi bi-clipboard-check"></i> <?= e(substr($viewPanel['title'],0,60)) ?>… &mdash; Your role: <span style="color:var(--accent)"><?= ucfirst($viewPanel['my_role']) ?></span></div>
    <a href="<?= APP_URL ?>/supervisor/panels.php" class="btn btn-secondary btn-sm">Back</a>
  </div>
  <div class="card-body">
    <div style="font-size:13px;margin-bottom:16px;display:flex;gap:20px;flex-wrap:wrap">
      <span><strong>Student:</strong> <?= e($viewPanel['student_name']) ?></span>
      <span><strong>Date:</strong> <?= fdate($viewPanel['presentation_date'],'d M Y') ?> <?= date('H:i',strtotime($viewPanel['presentation_time'])) ?></span>
      <span><strong>Venue:</strong> <?= e($viewPanel['venue']??'TBA') ?></span>
      <span><?= statusBadge($viewPanel['status']) ?></span>
    </div>

    <!-- MARKS -->
    <div style="background:#f8fafc;border:1px solid var(--border);border-radius:8px;padding:18px;margin-bottom:20px">
      <h4 style="font-size:13px;font-weight:700;margin-bottom:14px"><i class="bi bi-bar-chart" style="color:var(--primary-light)"></i> Assessment Marks</h4>
      <?php if ($myMarks): ?>
      <div class="alert alert-success" style="margin-bottom:12px"><i class="bi bi-check-circle"></i> Marks submitted. Total: <strong><?= $myMarks['total_marks'] ?> / <?= $myMarks['max_marks'] ?></strong></div>
      <?php
      $decoded = json_decode($myMarks['marks_json'],true);
      foreach ($decoded as $c): ?>
      <div style="display:flex;justify-content:space-between;font-size:12.5px;padding:6px 0;border-bottom:1px solid #f1f5f9">
        <span><?= e($c['name']) ?></span><strong><?= $c['score'] ?> / <?= $c['max'] ?></strong>
      </div>
      <?php endforeach; ?>
      <?php else: ?>
      <form method="POST">
        <?= csrfInput() ?>
        <input type="hidden" name="form_action" value="submit_marks">
        <input type="hidden" name="panel_id" value="<?= $viewPanel['id'] ?>">
        <input type="hidden" name="project_id" value="<?= $viewPanel['project_id'] ?>">
        <table style="width:100%;border-collapse:collapse;margin-bottom:12px">
          <thead><tr style="background:#f1f5f9"><th style="padding:8px;text-align:left;font-size:12px">Criteria</th><th style="padding:8px;text-align:center;font-size:12px">Max</th><th style="padding:8px;text-align:center;font-size:12px">Your Mark</th></tr></thead>
          <tbody>
          <?php foreach ($criteria as $c): ?>
          <tr style="border-bottom:1px solid #f1f5f9">
            <td style="padding:8px 6px;font-size:13px"><?= e($c['name']) ?><br><span style="font-size:11px;color:var(--text-muted)"><?= e($c['description']) ?></span></td>
            <td style="padding:8px;text-align:center;font-size:13px;font-weight:600"><?= $c['max_marks'] ?></td>
            <td style="padding:8px;text-align:center"><input type="number" name="mark_<?= $c['id'] ?>" class="marks-input" min="0" max="<?= $c['max_marks'] ?>" step="0.5" value="0" required></td>
          </tr>
          <?php endforeach; ?>
          <tr style="background:#f8fafc"><td colspan="2" style="padding:8px;font-weight:700;font-size:13px">Total</td><td style="padding:8px;text-align:center;font-size:16px;font-weight:700;color:var(--primary)" id="marks-total">0</td></tr>
          </tbody>
        </table>
        <div class="form-group"><label class="form-label">Overall Comments</label><textarea name="marks_comment" class="form-control" rows="2" placeholder="Overall assessment comment…"></textarea></div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Submit Marks</button>
      </form>
      <?php endif; ?>
    </div>

    <!-- REVIEW -->
    <div style="background:#f8fafc;border:1px solid var(--border);border-radius:8px;padding:18px;margin-bottom:20px">
      <h4 style="font-size:13px;font-weight:700;margin-bottom:12px"><i class="bi bi-clipboard-text" style="color:var(--primary-light)"></i> Panel Review & Feedback</h4>
      <?php if ($myReview): ?>
      <div class="alert alert-success"><i class="bi bi-check-circle"></i> Review submitted.</div>
      <p style="font-size:13px"><?= nl2br(e($myReview['review_text'])) ?></p>
      <?php if ($myReview['corrections_required']): ?><div style="background:#fef3c7;border-radius:6px;padding:10px;margin-top:8px;font-size:12.5px"><strong>Corrections Required:</strong><br><?= nl2br(e($myReview['corrections_required'])) ?></div><?php endif; ?>
      <?php else: ?>
      <form method="POST">
        <?= csrfInput() ?>
        <input type="hidden" name="form_action" value="submit_review">
        <input type="hidden" name="panel_id" value="<?= $viewPanel['id'] ?>">
        <input type="hidden" name="project_id" value="<?= $viewPanel['project_id'] ?>">
        <div class="form-group"><label class="form-label">Overall Review *</label><textarea name="review_text" class="form-control" rows="4" required placeholder="Comprehensive review of the project presentation…"></textarea></div>
        <div class="form-group"><label class="form-label">Corrections Required</label><textarea name="corrections_required" class="form-control" rows="3" placeholder="List specific items that need correction (or leave blank if none)…"></textarea></div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-send"></i> Submit Review</button>
      </form>
      <?php endif; ?>
    </div>

    <!-- CORRECTIONS (assessor only) -->
    <?php if ($viewPanel['my_role']==='assessor' && !empty($corrections)): ?>
    <div style="background:#f8fafc;border:1px solid var(--border);border-radius:8px;padding:18px">
      <h4 style="font-size:13px;font-weight:700;margin-bottom:12px"><i class="bi bi-check2-all" style="color:var(--primary-light)"></i> Student Corrections</h4>
      <?php foreach ($corrections as $corr): ?>
      <div style="border:1px solid var(--border);border-radius:8px;padding:14px;margin-bottom:12px;background:white">
        <div style="font-size:12px;color:var(--text-muted);margin-bottom:8px">Submitted: <?= fdatetime($corr['submitted_at']) ?> &middot; <?= statusBadge($corr['status']) ?></div>
        <p style="font-size:13px;margin-bottom:10px"><?= nl2br(e($corr['description'])) ?></p>
        <?php if ($corr['file_path']): ?><a href="<?= e(UPLOAD_URL.$corr['file_path']) ?>" target="_blank" class="btn btn-sm btn-outline-primary" style="margin-bottom:10px"><?= fileIcon($corr['file_path']) ?> View Document</a><?php endif; ?>
        <?php if ($corr['status']==='submitted'): ?>
        <div class="grid grid-2" style="margin-top:10px">
          <form method="POST">
            <?= csrfInput() ?><input type="hidden" name="form_action" value="approve_corrections"><input type="hidden" name="correction_id" value="<?= $corr['id'] ?>">
            <div class="form-group"><label class="form-label">Approval Comment</label><textarea name="comment" class="form-control" rows="2"></textarea></div>
            <button type="submit" class="btn btn-success btn-sm" onclick="return confirm('Approve corrections?')"><i class="bi bi-check-lg"></i> Approve</button>
          </form>
          <form method="POST">
            <?= csrfInput() ?><input type="hidden" name="form_action" value="reject_corrections"><input type="hidden" name="correction_id" value="<?= $corr['id'] ?>">
            <div class="form-group"><label class="form-label">Rejection Reason *</label><textarea name="comment" class="form-control" rows="2" required></textarea></div>
            <button type="submit" class="btn btn-danger btn-sm"><i class="bi bi-x-lg"></i> Reject</button>
          </form>
        </div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><div class="card-title"><i class="bi bi-calendar-event"></i> My Panel Assignments (<?= count($myPanels) ?>)</div></div>
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>Date</th><th>Student</th><th>Project</th><th>My Role</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php if (empty($myPanels)): ?><tr><td colspan="6"><div class="empty-state" style="padding:20px"><i class="bi bi-calendar-x"></i><p>No panel assignments yet</p></div></td></tr>
        <?php else: foreach ($myPanels as $p): ?>
        <tr>
          <td><strong style="font-size:13px"><?= fdate($p['presentation_date'],'d M Y') ?></strong><br><span style="font-size:11.5px;color:var(--text-muted)"><?= date('H:i',strtotime($p['presentation_time'])) ?></span></td>
          <td style="font-size:12.5px"><strong><?= e($p['student_name']) ?></strong></td>
          <td style="font-size:12px;max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($p['title']) ?></td>
          <td><span class="badge badge-primary"><?= ucfirst($p['my_role']) ?></span></td>
          <td><?= statusBadge($p['status']) ?></td>
          <td><a href="?view=<?= $p['id'] ?>" class="btn btn-sm btn-primary"><i class="bi bi-eye"></i> Open</a></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
