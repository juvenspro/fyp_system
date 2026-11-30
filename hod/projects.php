<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('hod');
$pageTitle  = 'All Projects';
$activePage = 'projects.php';
$uid  = currentUserId();
$user = currentUser();
$dept = $user['department_id'];

$filter = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');
$page   = max(1,(int)($_GET['page']??1));
$perPage= 20;
$offset = ($page-1)*$perPage;

$where = ['proj.department_id=?']; $params=[$dept];
if ($filter) { $where[]='proj.status=?'; $params[]=$filter; }
if ($search) { $where[]='(proj.title LIKE ? OR u.full_name LIKE ?)'; $q="%$search%"; $params[]=$q;$params[]=$q; }
$whereStr=implode(' AND ',$where);

$total = db()->count("SELECT COUNT(*) FROM projects proj JOIN users u ON proj.student_id=u.id WHERE $whereStr",$params);
$projects = db()->fetchAll(
    "SELECT proj.*,u.full_name AS student_name,s.full_name AS supervisor_name,
     (SELECT COUNT(*) FROM progress_submissions WHERE project_id=proj.id) AS sub_count
     FROM projects proj JOIN users u ON proj.student_id=u.id JOIN users s ON proj.supervisor_id=s.id
     WHERE $whereStr ORDER BY proj.updated_at DESC LIMIT $perPage OFFSET $offset",$params
);

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header"><h1><i class="bi bi-folder2-open" style="color:var(--primary-light);margin-right:8px"></i>All Projects</h1><p>Monitor all active and completed projects in your department</p></div>

<div class="card" style="margin-bottom:16px"><div class="card-body" style="padding:14px">
  <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div style="flex:1;min-width:180px"><input type="text" name="q" class="form-control" placeholder="Search title or student name…" value="<?= e($search) ?>"></div>
    <div>
      <select name="status" class="form-select">
        <option value="">All Statuses</option>
        <?php foreach (['in_progress','panel_scheduled','corrections','completed','submitted_library'] as $s): ?>
        <option value="<?= $s ?>" <?= $filter===$s?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div><button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Search</button> <a href="<?= APP_URL ?>/hod/projects.php" class="btn btn-secondary btn-sm">Reset</a></div>
  </form>
</div></div>

<div class="card">
  <div class="card-header"><div class="card-title"><i class="bi bi-folder2-open"></i> Projects (<?= $total ?>)</div></div>
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>#</th><th>Student</th><th>Project Title</th><th>Supervisor</th><th>Submissions</th><th>Status</th><th>Started</th></tr></thead>
      <tbody>
        <?php if (empty($projects)): ?><tr><td colspan="7"><div class="empty-state" style="padding:24px"><i class="bi bi-folder2"></i><h4>No projects found</h4></div></td></tr>
        <?php else: foreach ($projects as $i=>$p): ?>
        <tr>
          <td style="color:var(--text-muted)"><?= $offset+$i+1 ?></td>
          <td>
            <div style="font-weight:600;font-size:12.5px"><?= e($p['student_name']) ?></div>
          </td>
          <td style="max-width:220px"><span style="font-size:12.5px"><?= e(substr($p['title'],0,60)) ?><?= strlen($p['title'])>60?'…':'' ?></span></td>
          <td style="font-size:12.5px"><?= e($p['supervisor_name']) ?></td>
          <td style="text-align:center"><span class="badge badge-info"><?= $p['sub_count'] ?></span></td>
          <td><?= statusBadge($p['status']) ?></td>
          <td style="font-size:12px;color:var(--text-muted)"><?= fdate($p['created_at'],'d M Y') ?></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($total>$perPage): ?><div class="card-footer" style="display:flex;justify-content:flex-end"><?= paginate($total,$perPage,$page,APP_URL.'/hod/projects.php') ?></div><?php endif; ?>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
