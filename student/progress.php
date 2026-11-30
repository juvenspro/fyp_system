<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('student');
$pageTitle  = 'Submit Progress';
$activePage = 'progress.php';
$uid = currentUserId();
$error = '';

$project = db()->fetchOne(
    "SELECT proj.*, u.full_name AS supervisor_name
     FROM projects proj LEFT JOIN users u ON proj.supervisor_id = u.id
     WHERE proj.student_id = ? LIMIT 1", [$uid]
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $project) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) { $error = 'Invalid form.'; }
    else {
        $title = trim($_POST['title'] ?? '');
        $desc  = trim($_POST['description'] ?? '');
        if (empty($title)) { $error = 'Title is required.'; }
        else {
            $filePath = null;
            if (!empty($_FILES['progress_file']['name'])) {
                $up = uploadFile($_FILES['progress_file'], 'progress');
                if (!$up['success']) { $error = $up['error']; }
                else { $filePath = $up['filename']; }
            }
            if (!$error) {
                $num = db()->count("SELECT COUNT(*) FROM progress_submissions WHERE project_id = ?", [$project['id']]) + 1;
                db()->execute(
                    "INSERT INTO progress_submissions (project_id,student_id,submission_number,title,description,file_path) VALUES (?,?,?,?,?,?)",
                    [$project['id'],$uid,$num,$title,$desc,$filePath]
                );
                // Notify supervisor
                createNotification($project['supervisor_id'],'New Progress Submission',"Student submitted progress #{$num} for: {$project['title']}",APP_URL.'/supervisor/progress.php');
                logActivity('Submit Progress',"Submission #$num for project {$project['id']}");
                redirect(APP_URL.'/student/progress.php','Progress submitted successfully!');
            }
        }
    }
}

$submissions = $project ? db()->fetchAll(
    "SELECT ps.*, COUNT(pc.id) as comment_count FROM progress_submissions ps
     LEFT JOIN progress_comments pc ON pc.submission_id = ps.id
     WHERE ps.project_id = ? GROUP BY ps.id ORDER BY ps.submitted_at DESC",
    [$project['id']]
) : [];

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header">
  <h1><i class="bi bi-upload" style="color:var(--primary-light);margin-right:8px"></i>Submit Progress</h1>
  <p>Upload your project progress for supervisor and industry review</p>
</div>

<?php if (!$project): ?>
<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> You do not have an active project yet. Your proposal must be approved first.</div>
<?php else: ?>

<?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i><?= e($error) ?></div><?php endif; ?>

<div class="grid grid-2" style="margin-bottom:24px">
  <!-- Submit Form -->
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-plus-lg"></i> New Submission</div></div>
    <div class="card-body">
      <form method="POST" enctype="multipart/form-data">
        <?= csrfInput() ?>
        <div class="form-group">
          <label class="form-label">Submission Title *</label>
          <input type="text" name="title" class="form-control" required placeholder="e.g. Chapter 2 — Literature Review">
        </div>
        <div class="form-group">
          <label class="form-label">Description / Notes</label>
          <textarea name="description" class="form-control" rows="4" placeholder="What did you complete? Any notes for your supervisor?"></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Upload Document</label>
          <div class="file-drop">
            <input type="file" name="progress_file" accept=".pdf,.doc,.docx,.zip">
            <i class="bi bi-cloud-upload"></i>
            <p>Click or drag to upload</p>
            <span class="file-name">PDF, DOC, DOCX, ZIP</span>
          </div>
        </div>
        <button type="submit" class="btn btn-primary w-100" style="width:100%;justify-content:center"><i class="bi bi-send"></i> Submit Progress</button>
      </form>
    </div>
  </div>

  <!-- Project info -->
  <div>
    <div class="card" style="margin-bottom:16px">
      <div class="card-header"><div class="card-title"><i class="bi bi-info-circle"></i> Project Info</div></div>
      <div class="card-body" style="font-size:13px">
        <p style="font-weight:600;margin-bottom:8px"><?= e($project['title']) ?></p>
        <div style="color:var(--text-muted)">Supervisor: <strong style="color:var(--text-primary)"><?= e($project['supervisor_name']) ?></strong></div>
        <div style="color:var(--text-muted);margin-top:4px">Status: <?= statusBadge($project['status']) ?></div>
        <div style="color:var(--text-muted);margin-top:4px">Total Submissions: <strong><?= count($submissions) ?></strong></div>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><div class="card-title"><i class="bi bi-lightbulb"></i> Tips</div></div>
      <div class="card-body" style="font-size:12.5px;color:var(--text-secondary)">
        <p style="margin-bottom:8px">✅ Upload progress regularly to show consistent work</p>
        <p style="margin-bottom:8px">✅ Add clear titles like "Chapter 3 Draft" or "System Implementation"</p>
        <p style="margin-bottom:8px">✅ Include notes about what you completed and any challenges</p>
        <p>✅ Wait for supervisor comments before major next steps</p>
      </div>
    </div>
  </div>
</div>

<!-- Submissions History -->
<div class="card">
  <div class="card-header"><div class="card-title"><i class="bi bi-clock-history"></i> Submission History</div></div>
  <?php if (empty($submissions)): ?>
  <div class="card-body"><div class="empty-state"><i class="bi bi-upload"></i><h4>No submissions yet</h4><p>Submit your first progress above</p></div></div>
  <?php else: ?>
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>#</th><th>Title</th><th>Date</th><th>Status</th><th>Comments</th><th>File</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($submissions as $s): ?>
        <tr>
          <td style="font-weight:600"><?= $s['submission_number'] ?></td>
          <td><?= e($s['title']) ?></td>
          <td style="font-size:12px;color:var(--text-muted)"><?= fdatetime($s['submitted_at']) ?></td>
          <td><?= statusBadge($s['status']) ?></td>
          <td><span class="badge badge-info"><?= $s['comment_count'] ?> comments</span></td>
          <td>
            <?php if ($s['file_path']): ?>
            <a href="<?= e(UPLOAD_URL.$s['file_path']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
              <?= fileIcon($s['file_path']) ?> View
            </a>
            <?php else: ?>
            <span style="color:var(--text-muted);font-size:12px">No file</span>
            <?php endif; ?>
          </td>
          <td><a href="?view=<?= $s['id'] ?>" class="btn btn-sm btn-secondary"><i class="bi bi-eye"></i> Comments</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<?php
// View submission with comments
if (isset($_GET['view'])) {
    $subId = (int)$_GET['view'];
    $sub = db()->fetchOne("SELECT * FROM progress_submissions WHERE id = ? AND student_id = ?", [$subId, $uid]);
    if ($sub) {
        $comments = db()->fetchAll(
            "SELECT pc.*, u.full_name, u.role FROM progress_comments pc
             JOIN users u ON pc.reviewer_id = u.id
             WHERE pc.submission_id = ? ORDER BY pc.created_at ASC", [$subId]
        );
        echo '<div class="card" style="margin-top:20px">
          <div class="card-header"><div class="card-title"><i class="bi bi-chat-dots"></i> Comments on: '.e($sub['title']).'</div></div>
          <div class="card-body">';
        if (empty($comments)) {
            echo '<div class="empty-state"><i class="bi bi-chat"></i><p>No comments yet</p></div>';
        } else {
            foreach ($comments as $c) {
                $init = strtoupper(substr($c['full_name'],0,2));
                echo '<div class="comment-item">
                  <div class="comment-avatar">'.$init.'</div>
                  <div class="comment-body">
                    <div class="comment-meta"><strong>'.e($c['full_name']).'</strong> &middot; '.e(roleLabel($c['role'])).' &middot; '.timeAgo($c['created_at']).'</div>
                    <div class="comment-text">'.nl2br(e($c['comment'])).'</div>
                    '.($c['status']!=='comment' ? statusBadge($c['status']) : '').'
                  </div>
                </div>';
            }
        }
        echo '</div></div>';
    }
}
?>
<?php endif; ?>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
