<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('student');
$pageTitle  = 'Library Submission';
$activePage = 'library.php';
$uid = currentUserId();
$error = '';

$project = db()->fetchOne("SELECT * FROM projects WHERE student_id = ? LIMIT 1", [$uid]);

// Check corrections approved
$correctionsApproved = $project ? db()->count(
    "SELECT COUNT(*) FROM corrections WHERE project_id = ? AND status = 'approved'", [$project['id']]
) : 0;

$existing = $project ? db()->fetchOne("SELECT * FROM library_submissions WHERE project_id = ?", [$project['id']]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $project && !$existing) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) { $error = 'Invalid form.'; }
    else {
        $abstract = trim($_POST['abstract'] ?? '');
        $keywords = trim($_POST['keywords'] ?? '');
        if (empty($_FILES['final_document']['name'])) { $error = 'Final document is required.'; }
        else {
            $up = uploadFile($_FILES['final_document'], 'library');
            if (!$up['success']) { $error = $up['error']; }
            else {
                db()->execute(
                    "INSERT INTO library_submissions (project_id,student_id,final_document,abstract,keywords) VALUES (?,?,?,?,?)",
                    [$project['id'],$uid,$up['filename'],$abstract,$keywords]
                );
                db()->execute("UPDATE projects SET status='submitted_library' WHERE id=?", [$project['id']]);
                // Notify librarians
                $librarians = db()->fetchAll("SELECT id FROM users WHERE role='librarian' AND is_active=1");
                foreach ($librarians as $lib) {
                    createNotification($lib['id'],'New Library Submission',"Project submitted: {$project['title']}",APP_URL.'/librarian/submissions.php');
                }
                logActivity('Library Submission','Project '.$project['id'].' submitted to library');
                redirect(APP_URL.'/student/library.php','Project successfully submitted to the library!');
            }
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header">
  <h1><i class="bi bi-book" style="color:var(--primary-light);margin-right:8px"></i>Library Submission</h1>
  <p>Submit your final approved project to the university library</p>
</div>

<?php if (!$project): ?>
<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> No active project found.</div>
<?php elseif ($existing): ?>
  <!-- Already submitted -->
  <div class="card">
    <div class="card-header">
      <div class="card-title"><i class="bi bi-check-circle" style="color:var(--success)"></i> Submitted to Library</div>
      <?= statusBadge($existing['status']) ?>
    </div>
    <div class="card-body">
      <div style="text-align:center;padding:24px 0">
        <div style="width:64px;height:64px;background:#d1fae5;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px">
          <i class="bi bi-check-lg" style="font-size:28px;color:var(--success)"></i>
        </div>
        <h2 style="font-size:17px;font-weight:700;margin-bottom:8px">Project Submitted Successfully</h2>
        <p style="color:var(--text-secondary);font-size:13px">Your final project has been submitted to the library and is awaiting acceptance.</p>
      </div>
      <div style="background:#f8fafc;border-radius:8px;padding:16px;font-size:13px">
        <div style="display:grid;grid-template-columns:auto 1fr;gap:8px 20px">
          <span style="color:var(--text-muted)">Submitted:</span><span><?= fdatetime($existing['submission_date']) ?></span>
          <span style="color:var(--text-muted)">Status:</span><span><?= statusBadge($existing['status']) ?></span>
          <?php if ($existing['accession_number']): ?>
          <span style="color:var(--text-muted)">Accession No:</span><span style="font-weight:700;color:var(--primary)"><?= e($existing['accession_number']) ?></span>
          <?php endif; ?>
          <?php if ($existing['librarian_comment']): ?>
          <span style="color:var(--text-muted)">Librarian Note:</span><span><?= e($existing['librarian_comment']) ?></span>
          <?php endif; ?>
        </div>
      </div>
      <div style="margin-top:16px">
        <a href="<?= e(UPLOAD_URL.$existing['final_document']) ?>" target="_blank" class="btn btn-outline-primary btn-sm">
          <?= fileIcon($existing['final_document']) ?> View Submitted Document
        </a>
      </div>
    </div>
  </div>
<?php elseif (!$correctionsApproved): ?>
  <div class="alert alert-warning">
    <i class="bi bi-lock"></i>
    <div>
      <strong>Corrections Not Yet Approved</strong><br>
      You must complete and get panel corrections approved before submitting to the library.
      <a href="<?= APP_URL ?>/student/corrections.php" class="btn btn-warning btn-sm" style="margin-top:8px;display:inline-flex">Go to Corrections</a>
    </div>
  </div>
<?php else: ?>
<?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i><?= e($error) ?></div><?php endif; ?>

<div class="grid grid-2">
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-upload"></i> Submit Final Document</div></div>
    <div class="card-body">
      <form method="POST" enctype="multipart/form-data">
        <?= csrfInput() ?>
        <div class="form-group">
          <label class="form-label">Final Document *</label>
          <div class="file-drop">
            <input type="file" name="final_document" accept=".pdf,.doc,.docx" required>
            <i class="bi bi-file-earmark-pdf" style="color:var(--danger)"></i>
            <p>Upload your final thesis/project document</p>
            <span class="file-name">PDF preferred · Max 20MB</span>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Final Abstract</label>
          <textarea name="abstract" class="form-control" rows="4" placeholder="Final abstract for library catalogue…"><?= e($project['title']) ?></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Keywords</label>
          <input type="text" name="keywords" class="form-control" placeholder="e.g. machine learning, health, mobile app (comma separated)">
          <div class="form-hint">Separate with commas — helps with library search</div>
        </div>
        <button type="submit" class="btn btn-success" style="width:100%;justify-content:center"><i class="bi bi-book"></i> Submit to Library</button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-info-circle"></i> Submission Checklist</div></div>
    <div class="card-body" style="font-size:13px">
      <?php
      $checks = [
          ['done'=>true, 'text'=>'Proposal approved by supervisor & HoD'],
          ['done'=>true, 'text'=>'Project completed and reviewed'],
          ['done'=>(bool)db()->count("SELECT COUNT(*) FROM panel_presentations WHERE project_id=? AND status='completed'",[$project['id']]), 'text'=>'Panel presentation completed'],
          ['done'=>(bool)$correctionsApproved, 'text'=>'Panel corrections approved by assessor'],
          ['done'=>false, 'text'=>'Final document ready to upload'],
      ];
      foreach ($checks as $c):
      ?>
      <div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid #f1f5f9">
        <div style="width:22px;height:22px;border-radius:50%;background:<?= $c['done']?'var(--success)':'var(--border)' ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0">
          <i class="bi bi-<?= $c['done']?'check-lg':'dash' ?>" style="font-size:12px;color:<?= $c['done']?'white':'var(--text-muted)' ?>"></i>
        </div>
        <span style="color:<?= $c['done']?'var(--text-primary)':'var(--text-muted)' ?>"><?= $c['text'] ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
