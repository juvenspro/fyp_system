<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('student');
$pageTitle  = 'My Project';
$activePage = 'project.php';
$uid = currentUserId();

$project = db()->fetchOne(
    "SELECT proj.*,u.full_name AS supervisor_name,u.email AS supervisor_email,d.name AS dept_name
     FROM projects proj LEFT JOIN users u ON proj.supervisor_id=u.id LEFT JOIN departments d ON proj.department_id=d.id
     WHERE proj.student_id=? LIMIT 1",[$uid]
);

$panel = $project ? db()->fetchOne("SELECT pp.*,COUNT(pm.id) as member_count FROM panel_presentations pp LEFT JOIN panel_members pm ON pm.presentation_id=pp.id WHERE pp.project_id=? GROUP BY pp.id",[$project['id']]) : null;
$panelMarks = $panel ? db()->fetchAll("SELECT pm.total_marks,pm.comments,u.full_name,pm2.role FROM panel_marks pm JOIN users u ON pm.panel_member_id=u.id LEFT JOIN panel_members pm2 ON pm2.presentation_id=pm.presentation_id AND pm2.user_id=pm.panel_member_id WHERE pm.presentation_id=?",[$panel['id']]) : [];
$avgMark = !empty($panelMarks) ? array_sum(array_column($panelMarks,'total_marks'))/count($panelMarks) : null;
$submissions = $project ? db()->count("SELECT COUNT(*) FROM progress_submissions WHERE project_id=?",[$project['id']]) : 0;
$approvals = $project ? db()->fetchAll("SELECT pa.*,u.full_name,u.role FROM project_approvals pa JOIN users u ON pa.approver_id=u.id WHERE pa.project_id=?",[$project['id']]) : [];

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header"><h1><i class="bi bi-folder2-open" style="color:var(--primary-light);margin-right:8px"></i>My Project</h1><p>Project status and overview</p></div>

<?php if (!$project): ?>
<div class="alert alert-info"><i class="bi bi-info-circle"></i> Your project will appear here once your proposal is approved.</div>
<?php else: ?>

<!-- Status Steps -->
<div class="card" style="margin-bottom:20px">
  <div class="card-body">
    <div class="step-indicator">
      <?php
      $steps = ['Proposal','Approved','Development','Panel','Corrections','Library'];
      $stMap = ['in_progress'=>2,'pending_panel'=>3,'panel_scheduled'=>3,'corrections'=>4,'completed'=>5,'submitted_library'=>6];
      $curStep = $stMap[$project['status']] ?? 2;
      foreach ($steps as $i=>$s): $n=$i+1; $cls=$n<$curStep?'done':($n===$curStep?'active':'');
      ?><div class="step-item <?= $cls ?>"><div class="step-circle"><?= $n<$curStep?'<i class="bi bi-check-lg" style="font-size:13px"></i>':$n ?></div><div class="step-label"><?= $s ?></div></div><?php endforeach; ?>
    </div>
  </div>
</div>

<div class="grid grid-2" style="margin-bottom:20px">
  <!-- Project Info -->
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-info-circle"></i> Project Details</div><?= statusBadge($project['status']) ?></div>
    <div class="card-body" style="font-size:13px">
      <h3 style="font-size:15px;font-weight:700;margin-bottom:12px;color:var(--primary)"><?= e($project['title']) ?></h3>
      <div style="display:grid;grid-template-columns:auto 1fr;gap:8px 16px">
        <span style="color:var(--text-muted)">Supervisor:</span><span><?= e($project['supervisor_name']) ?></span>
        <span style="color:var(--text-muted)">Email:</span><span><a href="mailto:<?= e($project['supervisor_email']) ?>"><?= e($project['supervisor_email']) ?></a></span>
        <span style="color:var(--text-muted)">Department:</span><span><?= e($project['dept_name']) ?></span>
        <span style="color:var(--text-muted)">Started:</span><span><?= fdate($project['created_at'],'d M Y') ?></span>
        <span style="color:var(--text-muted)">Progress:</span><span><?= $submissions ?> submissions</span>
      </div>
      <div style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap">
        <a href="<?= APP_URL ?>/student/progress.php" class="btn btn-primary btn-sm"><i class="bi bi-upload"></i> Submit Progress</a>
        <a href="<?= APP_URL ?>/student/corrections.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-check2-all"></i> Corrections</a>
      </div>
    </div>
  </div>

  <!-- Approvals -->
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-shield-check"></i> Project Approvals</div></div>
    <div class="card-body" style="font-size:13px">
      <?php if (empty($approvals)): ?><div class="empty-state" style="padding:16px"><i class="bi bi-hourglass"></i><p>Awaiting approvals</p></div>
      <?php else: foreach ($approvals as $a): ?>
      <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid #f1f5f9">
        <div>
          <div style="font-weight:600"><?= e($a['full_name']) ?></div>
          <div style="font-size:11.5px;color:var(--text-muted)"><?= roleLabel($a['role']) ?></div>
          <?php if ($a['comment']): ?><div style="font-size:12px;color:var(--text-secondary);margin-top:2px"><?= e($a['comment']) ?></div><?php endif; ?>
        </div>
        <?= statusBadge($a['status']) ?>
      </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
</div>

<!-- Panel Info -->
<?php if ($panel): ?>
<div class="card" style="margin-bottom:20px">
  <div class="card-header"><div class="card-title"><i class="bi bi-people"></i> Panel Presentation</div><?= statusBadge($panel['status']) ?></div>
  <div class="card-body">
    <div class="grid grid-2" style="font-size:13px;margin-bottom:16px">
      <div><span style="color:var(--text-muted)">Date:</span> <strong><?= fdate($panel['presentation_date'],'l, d F Y') ?></strong></div>
      <div><span style="color:var(--text-muted)">Time:</span> <strong><?= date('H:i A',strtotime($panel['presentation_time'])) ?></strong></div>
      <div><span style="color:var(--text-muted)">Venue:</span> <strong><?= e($panel['venue']??'TBA') ?></strong></div>
      <div><span style="color:var(--text-muted)">Panel Members:</span> <strong><?= $panel['member_count'] ?></strong></div>
    </div>
    <?php if (!empty($panelMarks)): ?>
    <div style="background:#f8fafc;border-radius:8px;padding:14px">
      <div style="font-size:13px;font-weight:600;margin-bottom:10px">Assessment Results</div>
      <div style="display:flex;gap:20px;flex-wrap:wrap">
        <?php foreach ($panelMarks as $m): ?>
        <div style="text-align:center;padding:10px 16px;background:white;border-radius:8px;border:1px solid var(--border)">
          <div style="font-size:22px;font-weight:700;color:var(--primary)"><?= $m['total_marks'] ?></div>
          <div style="font-size:11px;color:var(--text-muted)"><?= e($m['full_name']) ?></div>
          <div style="font-size:10px;color:var(--text-muted)"><?= ucfirst($m['role']??'') ?></div>
        </div>
        <?php endforeach; ?>
        <div style="text-align:center;padding:10px 16px;background:var(--primary);border-radius:8px">
          <div style="font-size:22px;font-weight:700;color:white"><?= number_format($avgMark,1) ?></div>
          <div style="font-size:11px;color:rgba(255,255,255,.7)">Average</div>
          <div style="font-size:10px;color:rgba(255,255,255,.5)">/ 100</div>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
