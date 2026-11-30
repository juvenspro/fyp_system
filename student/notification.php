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
    db()->execute("UPDATE notifications SET is_read = 1 WHERE user_id = ?", [$uid]);
    redirect(APP_URL . '/notifications.php', 'All notifications marked as read.');
}

// Mark single as read + redirect to link
if (isset($_GET['read'])) {
    $nid   = (int)$_GET['read'];
    $notif = db()->fetchOne("SELECT * FROM notifications WHERE id = ? AND user_id = ?", [$nid, $uid]);
    if ($notif) {
        db()->execute("UPDATE notifications SET is_read = 1 WHERE id = ?", [$nid]);
        if ($notif['link']) { header('Location: ' . $notif['link']); exit; }
    }
    redirect(APP_URL . '/notifications.php');
}

$filterUnread  = isset($_GET['unread']);
$query  = "SELECT * FROM notifications WHERE user_id = ?";
$params = [$uid];
if ($filterUnread) { $query .= " AND is_read = 0"; }
$query .= " ORDER BY created_at DESC LIMIT 50";
$notifications = db()->fetchAll($query, $params);
$unreadCount   = db()->count("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0", [$uid]);

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
    <div class="page-header" style="margin-bottom:0">
        <h1><i class="bi bi-bell" style="color:var(--primary-light)"></i> Notifications</h1>
        <p><?= $unreadCount ?> unread notification<?= $unreadCount != 1 ? 's' : '' ?></p>
    </div>
    <div style="display:flex;gap:8px">
        <?php if ($unreadCount): ?>
        <a href="?mark_all=1" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-check-all"></i> Mark All Read
        </a>
        <?php endif; ?>
        <a href="?unread=1" class="btn btn-sm <?= $filterUnread ? 'btn-primary' : 'btn-secondary' ?>">
            Unread Only
        </a>
        <?php if ($filterUnread): ?>
        <a href="?" class="btn btn-sm btn-secondary">Show All</a>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-top:16px">
    <?php if (empty($notifications)): ?>
    <div class="card-body">
        <div class="empty-state" style="padding:60px">
            <i class="bi bi-bell-slash"></i>
            <h4><?= $filterUnread ? 'No unread notifications' : 'No notifications yet' ?></h4>
            <p>You're all caught up!</p>
        </div>
    </div>
    <?php else: ?>
    <?php foreach ($notifications as $n): ?>
    <div style="display:flex;align-items:flex-start;gap:14px;padding:14px 18px;
                border-bottom:1px solid var(--border-light);
                background:<?= !$n['is_read'] ? '#fffbeb' : 'white' ?>">
        <div style="width:38px;height:38px;border-radius:50%;flex-shrink:0;
                    background:<?= !$n['is_read'] ? 'var(--warning-light)' : 'var(--border-light)' ?>;
                    display:flex;align-items:center;justify-content:center">
            <i class="bi bi-bell<?= !$n['is_read'] ? '-fill' : '' ?>"
               style="font-size:15px;color:<?= !$n['is_read'] ? 'var(--warning)' : 'var(--text-muted)' ?>"></i>
        </div>
        <div style="flex:1;min-width:0">
            <div style="font-size:13.5px;font-weight:<?= !$n['is_read'] ? '700' : '600' ?>;margin-bottom:3px">
                <?= e($n['title']) ?>
                <?php if (!$n['is_read']): ?>
                <span class="badge badge-warning" style="font-size:9px;margin-left:4px">New</span>
                <?php endif; ?>
            </div>
            <div style="font-size:13px;color:var(--text-secondary);margin-bottom:5px">
                <?= e($n['message']) ?>
            </div>
            <div style="font-size:11.5px;color:var(--text-muted)">
                <?= timeAgo($n['created_at']) ?> &middot; <?= fdatetime($n['created_at']) ?>
            </div>
        </div>
        <div style="display:flex;gap:6px;flex-shrink:0">
            <?php if ($n['link']): ?>
            <a href="<?= APP_URL ?>/notifications.php?read=<?= $n['id'] ?>"
               class="btn btn-sm btn-outline-primary">
                <i class="bi bi-arrow-right"></i> Open
            </a>
            <?php endif; ?>
            <?php if (!$n['is_read']): ?>
            <a href="?read=<?= $n['id'] ?>" class="btn btn-sm btn-secondary" title="Mark read">
                <i class="bi bi-check"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>