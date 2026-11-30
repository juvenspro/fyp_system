<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'All Proposals';
$activePage = 'proposals.php';

$filter = $_GET['status'] ?? '';
$page   = max(1,(int)($_GET['page']??1));
$perPage= 20;
$offset = ($page-1)*$perPage;

$where = ['1=1']; $params=[];
if ($filter) { $where[]='p.status=?'; $params[]=$filter; }
$whereStr=implode(' AND ',$where);

$total = db()->count("SELECT COUNT(*) FROM proposals p WHERE $whereStr",$params);
$proposals = db()->fetchAll(
    "SELECT p.*,u.full_name AS student_name,s.full_name AS supervisor_name,d.name AS dept_name
     FROM proposals p JOIN users u ON p.student_id=u.id LEFT JOIN users s ON p.supervisor_id=s.id LEFT JOIN departments d ON p.department_id=d.id
     WHERE $whereStr ORDER BY p.submitted_at DESC LIMIT $perPage OFFSET $offset",$params
);

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header"><h1><i class="bi bi-file-earmark-text" style="color:var(--primary-light);margin-right:8px"></i>All Proposals</h1><p><?= $total ?> proposals total</p></div>

<div style="display:flex;gap:6px;margin-bottom:16px;flex-wrap:wrap">
  <?php foreach ([''=> 'All','pending'=>'Pending','supervisor_assigned'=>'Assigned','approved'=>'Approved','rejected'=>'Rejected'] as $k=>$l): ?>
  <a href="?status=<?= $k ?>" class="btn btn-sm <?= $filter===$k?'btn-primary':'btn-secondary' ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>

<div class="card">
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>#</th><th>Student</th><th>Title</th><th>Department</th><th>Supervisor</th><th>Sup. Decision</th><th>HoD Decision</th><th>Submitted</th></tr></thead>
      <tbody>
        <?php if (empty($proposals)): ?><tr><td colspan="8"><div class="empty-state" style="padding:24px"><i class="bi bi-file-earmark"></i><h4>No proposals</h4></div></td></tr>
        <?php else: foreach ($proposals as $i=>$p): ?>
        <tr>
          <td style="color:var(--text-muted)"><?= $offset+$i+1 ?></td>
          <td><strong style="font-size:12.5px"><?= e($p['student_name']) ?></strong></td>
          <td style="font-size:12.5px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($p['title']) ?></td>
          <td style="font-size:12px"><?= e($p['dept_name']??'—') ?></td>
          <td style="font-size:12.5px"><?= e($p['supervisor_name']??'—') ?></td>
          <td><?= statusBadge($p['supervisor_status']) ?></td>
          <td><?= statusBadge($p['hod_status']) ?></td>
          <td style="font-size:12px;color:var(--text-muted)"><?= fdate($p['submitted_at'],'d M Y') ?></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($total>$perPage): ?><div class="card-footer" style="display:flex;justify-content:flex-end"><?= paginate($total,$perPage,$page,APP_URL.'/admin/proposals.php') ?></div><?php endif; ?>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
