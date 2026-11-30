<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('supervisor');
$pageTitle  = 'My Students';
$activePage = 'projects.php';
$uid = currentUserId();

$projects = db()->fetchAll(
    "SELECT proj.*,u.full_name AS student_name,u.email AS student_email,
     (SELECT COUNT(*) FROM progress_submissions WHERE project_id=proj.id) as sub_count,
     (SELECT COUNT(*) FROM progress_submissions WHERE project_id=proj.id AND status='submitted') as pending_count
     FROM projects proj JOIN users u ON proj.student_id=u.id
     WHERE proj.supervisor_id=? ORDER BY proj.updated_at DESC",[$uid]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header">
  <h1><i class="bi bi-mortarboard" style="color:var(--primary-light);margin-right:8px"></i>My Students</h1>
  <p>Projects you are supervising</p>
</div>

<?php if (empty($projects)): ?>
<div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-mortarboard"></i><h4>No students yet</h4><p>You have no active project assignments.</p></div></div></div>
<?php else: ?>
<div class="grid grid-2">
  <?php foreach ($projects as $p): ?>
  <div class="card">
    <div style="padding:18px">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:12px">
        <div style="display:flex;align-items:center;gap:10px">
          <div style="width:40px;height:40px;border-radius:50%;background:var(--primary);display:flex;align-items:center;justify-content:center;font-weight:700;color:white;font-size:14px"><?= strtoupper(substr($p['student_name'],0,2)) ?></div>
          <div>
            <div style="font-weight:600;font-size:13px"><?= e($p['student_name']) ?></div>
            <div style="font-size:11.5px;color:var(--text-muted)"><?= e($p['student_email']) ?></div>
          </div>
        </div>
        <?= statusBadge($p['status']) ?>
      </div>
      <div style="font-size:13px;font-weight:600;margin-bottom:8px;color:var(--primary)"><?= e(substr($p['title'],0,70)) ?><?= strlen($p['title'])>70?'…':'' ?></div>
      <div style="display:flex;gap:16px;font-size:12px;color:var(--text-secondary);margin-bottom:14px">
        <span><i class="bi bi-upload"></i> <?= $p['sub_count'] ?> submissions</span>
        <?php if ($p['pending_count'] > 0): ?><span style="color:var(--warning);font-weight:600"><i class="bi bi-clock"></i> <?= $p['pending_count'] ?> pending review</span><?php endif; ?>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="<?= APP_URL ?>/supervisor/progress.php" class="btn btn-sm btn-primary"><i class="bi bi-upload"></i> Review Progress</a>
        <a href="mailto:<?= e($p['student_email']) ?>" class="btn btn-sm btn-secondary"><i class="bi bi-envelope"></i> Email</a>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
