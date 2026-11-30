<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/helpers.php';

requireLogin();
$pageTitle  = 'Notifications';
$activePage = 'notifications.php';
$uid = currentUserId();

// Mark all as read
if (isset($_GET['mark_all'])) {
    db()->execute("UPDATE notifications SET is_read=1 WHERE user_id=?",[$uid]);
    redirect(APP_URL.'/notifications.php');
}
if (isset($_GET['mark']) && is_numeric($_GET['mark'])) {
    db()->execute("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?",[(int)$_GET['mark'],$uid]);
    if ($_GET['redirect'] ?? false) { header('Location: '.urldecode($_GET['redirect'])); exit; }
    redirect(APP_URL.'/notifications.php');
}

$page    = max(1,(int)($_GET['page']??1));
$perPage = 20;
$offset  = ($page-1)*$perPage;
$total   = db()->count("SELECT COUNT(*) FROM notifications WHERE user_id=?",[$uid]);
$notifs  = db()->fetchAll("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT $perPage OFFSET $offset",[$uid]);
$unread  = db()->count("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0",[$uid]);

require_once __DIR__ . '/includes/header.php';
?>
<div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px">
  <div class="page-header" style="margin:0">
    <h1><i class="bi bi-bell" style="color:var(--primary-light);margin-right:8px"></i>Notifications</h1>
    <p><?= $unread ?> unread notification<?= $unread!=1?'s':'' ?></p>
  </div>
  <?php if ($unread > 0): ?>
  <a href="?mark_all=1" class="btn btn-secondary btn-sm"><i class="bi bi-check-all"></i> Mark All Read</a>
  <?php endif; ?>
</div>

<div class="card">
  <?php if (empty($notifs)): ?>
  <div class="card-body"><div class="empty-state"><i class="bi bi-bell-slash"></i><h4>No notifications</h4><p>You're all caught up!</p></div></div>
  <?php else: ?>
  <?php foreach ($notifs as $n): ?>
  <div style="padding:14px 20px;border-bottom:1px solid #f1f5f9;display:flex;align-items:flex-start;gap:12px;background:<?= !$n['is_read']?'#f0f7ff':'white' ?>;transition:background .2s">
    <div style="width:36px;height:36px;border-radius:50%;background:<?= !$n['is_read']?'var(--primary)':'#e2e8f0' ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0">
      <i class="bi bi-bell" style="font-size:14px;color:<?= !$n['is_read']?'white':'var(--text-muted)' ?>"></i>
    </div>
    <div style="flex:1;min-width:0">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px">
        <div>
          <div style="font-size:13px;font-weight:<?= !$n['is_read']?'600':'400' ?>;color:var(--text-primary)"><?= e($n['title']) ?></div>
          <div style="font-size:12.5px;color:var(--text-secondary);margin-top:2px"><?= e($n['message']) ?></div>
          <div style="font-size:11px;color:var(--text-muted);margin-top:4px"><?= timeAgo($n['created_at']) ?></div>
        </div>
        <div style="display:flex;gap:6px;flex-shrink:0">
          <?php if ($n['link']): ?>
          <a href="<?= e(APP_URL.'/notifications.php?mark='.$n['id'].'&redirect='.urlencode($n['link'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-right"></i> Go</a>
          <?php endif; ?>
          <?php if (!$n['is_read']): ?>
          <a href="?mark=<?= $n['id'] ?>" class="btn btn-sm btn-secondary" title="Mark read"><i class="bi bi-check"></i></a>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php if (!$n['is_read']): ?>
    <div style="width:8px;height:8px;border-radius:50%;background:var(--accent);flex-shrink:0;margin-top:5px"></div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php if ($total > $perPage): ?>
  <div style="padding:14px 20px;display:flex;justify-content:flex-end"><?= paginate($total,$perPage,$page,APP_URL.'/notifications.php') ?></div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
