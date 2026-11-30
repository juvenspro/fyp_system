<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('hod');
$pageTitle  = 'Industry Reviewers';
$activePage = 'industry.php';
$uid  = currentUserId();
$user = currentUser();
$dept = $user['department_id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $projId  = (int)$_POST['project_id'];
    $indId   = (int)$_POST['industry_id'];
    $project = db()->fetchOne("SELECT * FROM projects WHERE id=? AND department_id=?",[$projId,$dept]);
    if ($project && $indId) {
        $exists = db()->count("SELECT COUNT(*) FROM project_industry WHERE project_id=? AND industry_id=?",[$projId,$indId]);
        if ($exists) { $error = 'This reviewer is already assigned to this project.'; }
        else {
            db()->execute("INSERT INTO project_industry (project_id,industry_id,assigned_by) VALUES (?,?,?)",[$projId,$indId,$uid]);
            // Insert pending approval record
            db()->execute("INSERT IGNORE INTO project_approvals (project_id,approver_id,approver_role) VALUES (?,?,'industry')",[$projId,$indId]);
            createNotification($indId,'Project Assigned','You have been assigned to review a project.',APP_URL.'/industry/dashboard.php');
            logActivity('Assign Industry','Project '.$projId.' → Industry '.$indId);
            redirect(APP_URL.'/hod/industry.php','Industry reviewer assigned.');
        }
    }
}

$projects  = db()->fetchAll("SELECT p.*,u.full_name AS student_name FROM projects p JOIN users u ON p.student_id=u.id WHERE p.department_id=? AND p.status NOT IN ('completed','submitted_library') ORDER BY p.title",[$dept]);
$industry  = db()->fetchAll("SELECT * FROM users WHERE role='industry' AND is_active=1 ORDER BY full_name");
$assigned  = db()->fetchAll(
    "SELECT pi.*,proj.title,u.full_name AS student_name,ind.full_name AS industry_name, pa.status AS approval_status
     FROM project_industry pi JOIN projects proj ON pi.project_id=proj.id JOIN users u ON proj.student_id=u.id
     JOIN users ind ON pi.industry_id=ind.id LEFT JOIN project_approvals pa ON pa.project_id=pi.project_id AND pa.approver_id=pi.industry_id
     WHERE proj.department_id=? ORDER BY pi.assigned_at DESC",[$dept]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header">
  <h1><i class="bi bi-briefcase" style="color:var(--primary-light);margin-right:8px"></i>Industry Reviewers</h1>
  <p>Assign industry professionals to review student projects</p>
</div>
<?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i><?= e($error) ?></div><?php endif; ?>

<div class="grid grid-2" style="margin-bottom:24px">
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-plus-lg"></i> Assign Reviewer</div></div>
    <div class="card-body">
      <?php if (empty($industry)): ?>
      <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> No industry users found. <a href="<?= APP_URL ?>/admin/users.php?action=add">Add one in Admin → Users</a>.</div>
      <?php else: ?>
      <form method="POST">
        <?= csrfInput() ?>
        <div class="form-group">
          <label class="form-label">Select Project *</label>
          <select name="project_id" class="form-select" required>
            <option value="">— Choose Project —</option>
            <?php foreach ($projects as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['student_name']) ?> — <?= e(substr($p['title'],0,50)) ?>…</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Industry Reviewer *</label>
          <select name="industry_id" class="form-select" required>
            <option value="">— Choose Reviewer —</option>
            <?php foreach ($industry as $i): ?>
            <option value="<?= $i['id'] ?>"><?= e($i['full_name']) ?> <?= $i['phone']?'('.$i['phone'].')':'' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-person-plus"></i> Assign Reviewer</button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-briefcase"></i> Industry Users</div></div>
    <?php if (empty($industry)): ?>
    <div class="card-body"><div class="empty-state"><i class="bi bi-briefcase"></i><p>No industry users</p></div></div>
    <?php else: ?>
    <div class="card-body" style="padding:12px">
      <?php foreach ($industry as $i): ?>
      <div style="display:flex;align-items:center;gap:10px;padding:8px;border-radius:6px;border:1px solid var(--border);margin-bottom:6px">
        <div style="width:34px;height:34px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;font-weight:700;color:white;font-size:12px;flex-shrink:0"><?= strtoupper(substr($i['full_name'],0,2)) ?></div>
        <div>
          <div style="font-size:13px;font-weight:600"><?= e($i['full_name']) ?></div>
          <div style="font-size:11.5px;color:var(--text-muted)"><?= e($i['email']) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-header"><div class="card-title"><i class="bi bi-list-ul"></i> Assignments (<?= count($assigned) ?>)</div></div>
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>Project</th><th>Student</th><th>Industry Reviewer</th><th>Assigned</th><th>Approval Status</th></tr></thead>
      <tbody>
        <?php if (empty($assigned)): ?><tr><td colspan="5"><div class="empty-state" style="padding:16px"><p>No assignments yet</p></div></td></tr>
        <?php else: foreach ($assigned as $a): ?>
        <tr>
          <td style="font-size:12.5px;max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($a['title']) ?></td>
          <td style="font-size:12.5px"><?= e($a['student_name']) ?></td>
          <td style="font-size:12.5px"><strong><?= e($a['industry_name']) ?></strong></td>
          <td style="font-size:12px;color:var(--text-muted)"><?= timeAgo($a['assigned_at']) ?></td>
          <td><?= statusBadge($a['approval_status']??'pending') ?></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
