<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'Activity Logs';
$activePage = 'logs.php';

$page    = max(1,(int)($_GET['page']??1));
$perPage = 30;
$offset  = ($page-1)*$perPage;
$search  = trim($_GET['q']??'');
$where   = ['1=1']; $params=[];
if ($search) { $where[]='(al.action LIKE ? OR al.description LIKE ? OR u.full_name LIKE ?)'; $q="%$search%"; $params[]=$q;$params[]=$q;$params[]=$q; }
$whereStr=implode(' AND ',$where);
$total = db()->count("SELECT COUNT(*) FROM activity_logs al LEFT JOIN users u ON al.user_id=u.id WHERE $whereStr",$params);
$logs  = db()->fetchAll("SELECT al.*,u.full_name,u.role FROM activity_logs al LEFT JOIN users u ON al.user_id=u.id WHERE $whereStr ORDER BY al.created_at DESC LIMIT $perPage OFFSET $offset",$params);

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header"><h1><i class="bi bi-clock-history" style="color:var(--primary-light);margin-right:8px"></i>Activity Logs</h1><p><?= $total ?> total records</p></div>
<div class="card" style="margin-bottom:16px"><div class="card-body" style="padding:14px">
  <form method="GET" style="display:flex;gap:10px">
    <input type="text" name="q" class="form-control" placeholder="Search action, user…" value="<?= e($search) ?>" style="flex:1">
    <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i></button>
    <a href="<?= APP_URL ?>/admin/logs.php" class="btn btn-secondary">Reset</a>
  </form>
</div></div>
<div class="card">
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>#</th><th>Time</th><th>User</th><th>Role</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
      <tbody>
        <?php if (empty($logs)): ?><tr><td colspan="7"><div class="empty-state" style="padding:20px"><i class="bi bi-clock"></i><p>No logs found</p></div></td></tr>
        <?php else: foreach ($logs as $i=>$l): ?>
        <tr>
          <td style="color:var(--text-muted)"><?= $offset+$i+1 ?></td>
          <td style="font-size:12px;white-space:nowrap"><?= fdatetime($l['created_at'],'d M Y H:i:s') ?></td>
          <td style="font-size:12.5px"><strong><?= e($l['full_name']??'System') ?></strong></td>
          <td style="font-size:12px"><?= e(roleLabel($l['role']??'system')) ?></td>
          <td style="font-size:12.5px;font-weight:500"><?= e($l['action']) ?></td>
          <td style="font-size:12px;color:var(--text-secondary);max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($l['description']??'') ?></td>
          <td style="font-size:11.5px;color:var(--text-muted);font-family:monospace"><?= e($l['ip_address']??'') ?></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($total>$perPage): ?>
  <div class="card-footer" style="display:flex;justify-content:flex-end"><?= paginate($total,$perPage,$page,APP_URL.'/admin/logs.php') ?></div>
  <?php endif; ?>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
