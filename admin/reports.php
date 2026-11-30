<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'Reports';
$activePage = 'reports.php';

// Overall stats
$stats = [
    'total_users'      => db()->count("SELECT COUNT(*) FROM users WHERE is_active=1"),
    'total_students'   => db()->count("SELECT COUNT(*) FROM users WHERE role='student' AND is_active=1"),
    'total_proposals'  => db()->count("SELECT COUNT(*) FROM proposals"),
    'approved_proposals'=> db()->count("SELECT COUNT(*) FROM proposals WHERE status='approved'"),
    'total_projects'   => db()->count("SELECT COUNT(*) FROM projects"),
    'active_projects'  => db()->count("SELECT COUNT(*) FROM projects WHERE status='in_progress'"),
    'completed'        => db()->count("SELECT COUNT(*) FROM projects WHERE status='completed'"),
    'library_submitted'=> db()->count("SELECT COUNT(*) FROM library_submissions WHERE status='accepted'"),
    'panels_done'      => db()->count("SELECT COUNT(*) FROM panel_presentations WHERE status='completed'"),
    'panels_scheduled' => db()->count("SELECT COUNT(*) FROM panel_presentations WHERE status='scheduled'"),
];

// By department
$deptStats = db()->fetchAll(
    "SELECT d.name, d.code,
     COUNT(DISTINCT u.id) as students,
     COUNT(DISTINCT p.id) as proposals,
     COUNT(DISTINCT proj.id) as projects,
     SUM(CASE WHEN proj.status IN ('completed','submitted_library') THEN 1 ELSE 0 END) as completed
     FROM departments d
     LEFT JOIN users u ON u.department_id=d.id AND u.role='student'
     LEFT JOIN proposals p ON p.department_id=d.id
     LEFT JOIN projects proj ON proj.department_id=d.id
     GROUP BY d.id ORDER BY d.name"
);

// Top performing projects (by average marks)
$topProjects = db()->fetchAll(
    "SELECT proj.title, u.full_name AS student_name, AVG(pm.total_marks) AS avg_marks, COUNT(pm.id) as marker_count
     FROM panel_marks pm JOIN projects proj ON pm.project_id=proj.id JOIN users u ON proj.student_id=u.id
     GROUP BY proj.id HAVING marker_count >= 1 ORDER BY avg_marks DESC LIMIT 10"
);

// Projects per status
$statusBreakdown = db()->fetchAll(
    "SELECT status, COUNT(*) as cnt FROM projects GROUP BY status ORDER BY cnt DESC"
);

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header">
  <h1><i class="bi bi-clipboard-data" style="color:var(--primary-light);margin-right:8px"></i>Reports & Analytics</h1>
  <p>System-wide statistics and performance overview</p>
</div>

<!-- Summary Stats -->
<div class="grid grid-4" style="margin-bottom:24px">
  <div class="stat-card" style="--stat-color:var(--primary-light)">
    <div class="stat-icon" style="background:#e0eaf5"><i class="bi bi-people" style="font-size:20px;color:var(--primary)"></i></div>
    <div class="stat-info"><div class="stat-number"><?= $stats['total_students'] ?></div><div class="stat-label">Total Students</div><div class="stat-sub"><?= $stats['total_users'] ?> total users</div></div>
  </div>
  <div class="stat-card" style="--stat-color:var(--accent)">
    <div class="stat-icon" style="background:var(--accent-light)"><i class="bi bi-folder2-open" style="font-size:20px;color:var(--accent)"></i></div>
    <div class="stat-info"><div class="stat-number"><?= $stats['total_projects'] ?></div><div class="stat-label">Total Projects</div><div class="stat-sub"><?= $stats['active_projects'] ?> in progress</div></div>
  </div>
  <div class="stat-card" style="--stat-color:var(--success)">
    <div class="stat-icon" style="background:#d1fae5"><i class="bi bi-check-circle" style="font-size:20px;color:var(--success)"></i></div>
    <div class="stat-info"><div class="stat-number"><?= $stats['completed'] ?></div><div class="stat-label">Completed</div><div class="stat-sub"><?= $stats['library_submitted'] ?> in library</div></div>
  </div>
  <div class="stat-card" style="--stat-color:var(--warning)">
    <div class="stat-icon" style="background:#fef3c7"><i class="bi bi-people" style="font-size:20px;color:var(--warning)"></i></div>
    <div class="stat-info"><div class="stat-number"><?= $stats['panels_done'] ?></div><div class="stat-label">Panels Completed</div><div class="stat-sub"><?= $stats['panels_scheduled'] ?> scheduled</div></div>
  </div>
</div>

<div class="grid grid-2" style="margin-bottom:24px">
  <!-- Department Breakdown -->
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-building"></i> Department Breakdown</div></div>
    <div style="overflow-x:auto">
      <table class="table">
        <thead><tr><th>Department</th><th>Students</th><th>Proposals</th><th>Projects</th><th>Completed</th></tr></thead>
        <tbody>
          <?php if (empty($deptStats)): ?><tr><td colspan="5"><div class="empty-state" style="padding:16px"><p>No data</p></div></td></tr>
          <?php else: foreach ($deptStats as $d): ?>
          <tr>
            <td><strong><?= e($d['name']) ?></strong> <span style="font-size:11px;color:var(--text-muted)">(<?= e($d['code']) ?>)</span></td>
            <td><span class="badge badge-primary"><?= $d['students'] ?></span></td>
            <td><span class="badge badge-info"><?= $d['proposals'] ?></span></td>
            <td><span class="badge badge-warning"><?= $d['projects'] ?></span></td>
            <td><span class="badge badge-success"><?= $d['completed'] ?></span></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Project Status Breakdown -->
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-pie-chart"></i> Project Status Breakdown</div></div>
    <div class="card-body">
      <?php if (empty($statusBreakdown)): ?><div class="empty-state"><p>No projects yet</p></div>
      <?php else:
        $totalProj = array_sum(array_column($statusBreakdown,'cnt'));
        foreach ($statusBreakdown as $sb):
          $pct = $totalProj > 0 ? round($sb['cnt']/$totalProj*100) : 0;
          $colorMap = ['in_progress'=>'var(--accent)','panel_scheduled'=>'var(--info)','corrections'=>'var(--warning)','completed'=>'var(--success)','submitted_library'=>'#10b981','pending_panel'=>'#f59e0b'];
          $color = $colorMap[$sb['status']] ?? 'var(--text-muted)';
      ?>
      <div style="margin-bottom:12px">
        <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:4px">
          <span><?= statusBadge($sb['status']) ?></span>
          <strong><?= $sb['cnt'] ?> (<?= $pct ?>%)</strong>
        </div>
        <div class="progress"><div class="progress-bar" style="width:<?= $pct ?>%;background:<?= $color ?>"></div></div>
      </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
</div>

<!-- Top Projects by Marks -->
<div class="card">
  <div class="card-header"><div class="card-title"><i class="bi bi-trophy"></i> Top Projects by Panel Marks</div></div>
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>Rank</th><th>Student</th><th>Project Title</th><th>Avg Marks</th><th>Panel Size</th></tr></thead>
      <tbody>
        <?php if (empty($topProjects)): ?><tr><td colspan="5"><div class="empty-state" style="padding:20px"><i class="bi bi-trophy"></i><p>No panel marks yet</p></div></td></tr>
        <?php else: foreach ($topProjects as $i=>$p):
          $color = $i===0?'#f59e0b':($i===1?'#94a3b8':($i===2?'#cd7c4c':'var(--text-muted)'));
        ?>
        <tr>
          <td>
            <div style="width:28px;height:28px;border-radius:50%;background:<?= $color ?>;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:white"><?= $i+1 ?></div>
          </td>
          <td><strong style="font-size:12.5px"><?= e($p['student_name']) ?></strong></td>
          <td style="font-size:12.5px;max-width:280px"><?= e($p['title']) ?></td>
          <td>
            <span style="font-size:18px;font-weight:700;color:<?= $p['avg_marks']>=70?'var(--success)':($p['avg_marks']>=50?'var(--warning)':'var(--danger)') ?>"><?= number_format($p['avg_marks'],1) ?></span>
            <span style="font-size:11px;color:var(--text-muted)"> / 100</span>
          </td>
          <td><span class="badge badge-info"><?= $p['marker_count'] ?> markers</span></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
