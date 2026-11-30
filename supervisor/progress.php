<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('supervisor');
$pageTitle  = 'Progress Reviews';
$activePage = 'progress.php';
$uid = currentUserId();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $subId   = (int)$_POST['submission_id'];
    $comment = trim($_POST['comment'] ?? '');
    $status  = $_POST['status'] ?? 'comment'; // comment | approved | rejected

    $sub = db()->fetchOne("SELECT ps.*,p.supervisor_id FROM progress_submissions ps JOIN projects p ON ps.project_id=p.id WHERE ps.id=? AND p.supervisor_id=?",[$subId,$uid]);
    if ($sub && !empty($comment)) {
        db()->execute("INSERT INTO progress_comments (submission_id,reviewer_id,reviewer_role,comment,status) VALUES (?,?,'supervisor',?,?)",[$subId,$uid,$comment,$status]);
        if ($status !== 'comment') {
            db()->execute("UPDATE progress_submissions SET status=? WHERE id=?",[$status,$subId]);
        }
        createNotification($sub['student_id'],'Supervisor Comment','Your supervisor commented on your progress submission',APP_URL.'/student/progress.php?view='.$subId);
        logActivity('Review Progress',"Submission $subId → $status");
        redirect(APP_URL.'/supervisor/progress.php','Review saved.');
    } else {
        $error = 'Comment text is required.';
    }
}

$view = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$submissions = db()->fetchAll(
    "SELECT ps.*,proj.title AS project_title,u.full_name AS student_name,COUNT(pc.id) as comment_count
     FROM progress_submissions ps JOIN projects proj ON ps.project_id=proj.id JOIN users u ON ps.student_id=u.id
     LEFT JOIN progress_comments pc ON pc.submission_id=ps.id
     WHERE proj.supervisor_id=? GROUP BY ps.id ORDER BY ps.submitted_at DESC",[$uid]
);
$viewSub = $view ? db()->fetchOne("SELECT ps.*,proj.title AS project_title,u.full_name AS student_name FROM progress_submissions ps JOIN projects proj ON ps.project_id=proj.id JOIN users u ON ps.student_id=u.id WHERE ps.id=? AND proj.supervisor_id=?",[$view,$uid]) : null;
$viewComments = $viewSub ? db()->fetchAll("SELECT pc.*,u.full_name,u.role FROM progress_comments pc JOIN users u ON pc.reviewer_id=u.id WHERE pc.submission_id=? ORDER BY pc.created_at ASC",[$view]) : [];

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header">
  <h1><i class="bi bi-upload" style="color:var(--primary-light);margin-right:8px"></i>Progress Reviews</h1>
  <p>Review and comment on student progress submissions</p>
</div>
<?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i><?= e($error) ?></div><?php endif; ?>

<?php if ($viewSub): ?>
<div class="card" style="margin-bottom:24px">
  <div class="card-header">
    <div class="card-title"><i class="bi bi-file-earmark-text"></i> <?= e($viewSub['title']) ?></div>
    <a href="<?= APP_URL ?>/supervisor/progress.php" class="btn btn-secondary btn-sm">Back</a>
  </div>
  <div class="card-body">
    <div style="font-size:13px;margin-bottom:12px">
      <strong>Student:</strong> <?= e($viewSub['student_name']) ?> &middot;
      <strong>Project:</strong> <?= e($viewSub['project_title']) ?> &middot;
      <strong>Submitted:</strong> <?= fdatetime($viewSub['submitted_at']) ?> &middot;
      <?= statusBadge($viewSub['status']) ?>
    </div>
    <?php if ($viewSub['description']): ?><p style="font-size:13px;color:var(--text-secondary);margin-bottom:14px;background:#f8fafc;padding:12px;border-radius:8px"><?= nl2br(e($viewSub['description'])) ?></p><?php endif; ?>
    <?php if ($viewSub['file_path']): ?><a href="<?= e(UPLOAD_URL.$viewSub['file_path']) ?>" target="_blank" class="btn btn-outline-primary btn-sm" style="margin-bottom:16px"><?= fileIcon($viewSub['file_path']) ?> Download Submission</a><?php endif; ?>

    <!-- Comments thread -->
    <div class="divider"></div>
    <h4 style="font-size:13px;font-weight:600;margin-bottom:12px">Discussion</h4>
    <?php if (empty($viewComments)): ?><p style="font-size:13px;color:var(--text-muted)">No comments yet. Be the first to comment.</p>
    <?php else: foreach ($viewComments as $c): ?>
    <div class="comment-item">
      <div class="comment-avatar" style="background:<?= $c['role']==='supervisor'?'var(--primary)':'var(--accent)' ?>"><?= strtoupper(substr($c['full_name'],0,2)) ?></div>
      <div class="comment-body">
        <div class="comment-meta"><strong><?= e($c['full_name']) ?></strong> · <?= e(roleLabel($c['role'])) ?> · <?= timeAgo($c['created_at']) ?></div>
        <div class="comment-text"><?= nl2br(e($c['comment'])) ?></div>
        <?php if ($c['status']!=='comment'): ?><div style="margin-top:4px"><?= statusBadge($c['status']) ?></div><?php endif; ?>
      </div>
    </div>
    <?php endforeach; endif; ?>

    <!-- Add comment form -->
    <?php if ($viewSub['status']==='submitted'||$viewSub['status']==='under_review'): ?>
    <div style="background:#f8fafc;border:1px solid var(--border);border-radius:8px;padding:16px;margin-top:16px">
      <form method="POST">
        <?= csrfInput() ?>
        <input type="hidden" name="submission_id" value="<?= $viewSub['id'] ?>">
        <div class="form-group"><label class="form-label">Your Review / Comment *</label><textarea name="comment" class="form-control" rows="3" placeholder="Provide feedback on this submission…" required></textarea></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button type="submit" name="status" value="comment" class="btn btn-outline-primary"><i class="bi bi-chat"></i> Comment</button>
          <button type="submit" name="status" value="approved" class="btn btn-success" onclick="return confirm('Approve this submission?')"><i class="bi bi-check-lg"></i> Approve</button>
          <button type="submit" name="status" value="rejected" class="btn btn-danger" onclick="return confirm('Reject this submission?')"><i class="bi bi-x-lg"></i> Request Revision</button>
        </div>
      </form>
    </div>
    <?php else: ?>
    <div class="alert alert-info" style="margin-top:12px"><i class="bi bi-info-circle"></i> This submission has been <?= $viewSub['status'] ?>.</div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><div class="card-title"><i class="bi bi-list-ul"></i> All Submissions (<?= count($submissions) ?>)</div></div>
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>#</th><th>Student</th><th>Project</th><th>Title</th><th>Submitted</th><th>Status</th><th>Comments</th><th></th></tr></thead>
      <tbody>
        <?php if (empty($submissions)): ?><tr><td colspan="8"><div class="empty-state" style="padding:20px"><i class="bi bi-inbox"></i><p>No submissions yet</p></div></td></tr>
        <?php else: foreach ($submissions as $s): ?>
        <tr>
          <td style="font-weight:600"><?= $s['submission_number'] ?></td>
          <td style="font-size:12.5px"><strong><?= e($s['student_name']) ?></strong></td>
          <td style="font-size:12px;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($s['project_title']) ?></td>
          <td style="font-size:12.5px"><?= e(substr($s['title'],0,45)) ?><?= strlen($s['title'])>45?'…':'' ?></td>
          <td style="font-size:12px;color:var(--text-muted)"><?= timeAgo($s['submitted_at']) ?></td>
          <td><?= statusBadge($s['status']) ?></td>
          <td><span class="badge badge-info"><?= $s['comment_count'] ?></span></td>
          <td><a href="?view=<?= $s['id'] ?>" class="btn btn-sm <?= $s['status']==='submitted'?'btn-primary':'btn-outline-primary' ?>"><i class="bi bi-eye"></i> <?= $s['status']==='submitted'?'Review':'View' ?></a></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
