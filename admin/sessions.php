<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'Academic Sessions';
$activePage = 'sessions.php';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $name      = trim($_POST['name'] ?? '');
    $startDate = $_POST['start_date'] ?? '';
    $endDate   = $_POST['end_date']   ?? '';
    $isActive  = isset($_POST['is_active']) ? 1 : 0;
    $formAct   = $_POST['form_action'] ?? 'create';
    $editId    = (int)($_POST['edit_id'] ?? 0);

    if (empty($name) || empty($startDate) || empty($endDate)) { $error = 'All fields are required.'; }
    else {
        if ($isActive) db()->execute("UPDATE academic_sessions SET is_active=0");
        if ($formAct === 'create') {
            db()->execute("INSERT INTO academic_sessions (name,start_date,end_date,is_active) VALUES (?,?,?,?)", [$name,$startDate,$endDate,$isActive]);
            logActivity('Create Session', "Session: $name");
            redirect(APP_URL.'/admin/sessions.php', 'Session created.');
        } else {
            db()->execute("UPDATE academic_sessions SET name=?,start_date=?,end_date=?,is_active=? WHERE id=?", [$name,$startDate,$endDate,$isActive,$editId]);
            logActivity('Update Session', "Session ID $editId");
            redirect(APP_URL.'/admin/sessions.php', 'Session updated.');
        }
    }
}

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $inUse = db()->count("SELECT COUNT(*) FROM proposals WHERE session_id=?", [(int)$_GET['delete']]);
    if ($inUse) { $error = 'Cannot delete: session has proposals attached.'; }
    else { db()->execute("DELETE FROM academic_sessions WHERE id=?", [(int)$_GET['delete']]); redirect(APP_URL.'/admin/sessions.php','Session deleted.'); }
}

$action  = $_GET['action'] ?? 'list';
$editId  = (int)($_GET['id'] ?? 0);
$sessions = db()->fetchAll("SELECT s.*, COUNT(p.id) as proposal_count FROM academic_sessions s LEFT JOIN proposals p ON p.session_id=s.id GROUP BY s.id ORDER BY s.start_date DESC");
$editSession = $editId ? db()->fetchOne("SELECT * FROM academic_sessions WHERE id=?", [$editId]) : null;

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px">
  <div class="page-header" style="margin:0">
    <h1><i class="bi bi-calendar3" style="color:var(--primary-light);margin-right:8px"></i>Academic Sessions</h1>
    <p>Manage academic years / semesters</p>
  </div>
  <a href="?action=add" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add Session</a>
</div>

<?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i><?= e($error) ?></div><?php endif; ?>

<?php if ($action === 'add' || ($action === 'edit' && $editSession)): ?>
<div class="card" style="margin-bottom:24px">
  <div class="card-header">
    <div class="card-title"><i class="bi bi-<?= $action==='add'?'plus-lg':'pencil' ?>"></i> <?= $action==='add'?'New Session':'Edit: '.e($editSession['name']) ?></div>
    <a href="<?= APP_URL ?>/admin/sessions.php" class="btn btn-secondary btn-sm">Cancel</a>
  </div>
  <div class="card-body">
    <form method="POST">
      <?= csrfInput() ?>
      <input type="hidden" name="form_action" value="<?= $action==='add'?'create':'update' ?>">
      <?php if ($editSession): ?><input type="hidden" name="edit_id" value="<?= $editSession['id'] ?>"><?php endif; ?>
      <div class="grid grid-2">
        <div class="form-group">
          <label class="form-label">Session Name *</label>
          <input type="text" name="name" class="form-control" required value="<?= e($editSession['name']??'') ?>" placeholder="e.g. 2024/2025">
        </div>
        <div class="form-group" style="display:flex;align-items:center;gap:10px;padding-top:22px">
          <input type="checkbox" name="is_active" id="isActive" value="1" <?= ($editSession['is_active']??0)?'checked':'' ?>>
          <label for="isActive" style="margin:0;font-size:13px;font-weight:500;cursor:pointer">Set as Active Session</label>
        </div>
        <div class="form-group">
          <label class="form-label">Start Date *</label>
          <input type="date" name="start_date" class="form-control" required value="<?= e($editSession['start_date']??'') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">End Date *</label>
          <input type="date" name="end_date" class="form-control" required value="<?= e($editSession['end_date']??'') ?>">
        </div>
      </div>
      <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= $action==='add'?'Create':'Update' ?></button>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><div class="card-title"><i class="bi bi-list-ul"></i> All Sessions</div></div>
  <div style="overflow-x:auto">
    <table class="table">
      <thead><tr><th>Name</th><th>Start Date</th><th>End Date</th><th>Proposals</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if (empty($sessions)): ?><tr><td colspan="6"><div class="empty-state" style="padding:20px"><i class="bi bi-calendar-x"></i><p>No sessions yet</p></div></td></tr>
        <?php else: foreach ($sessions as $s): ?>
        <tr>
          <td><strong><?= e($s['name']) ?></strong></td>
          <td style="font-size:12.5px"><?= fdate($s['start_date']) ?></td>
          <td style="font-size:12.5px"><?= fdate($s['end_date']) ?></td>
          <td><span class="badge badge-info"><?= $s['proposal_count'] ?></span></td>
          <td><?= $s['is_active'] ? '<span class="badge badge-success"><i class="bi bi-check-circle"></i> Active</span>' : '<span class="badge badge-secondary">Inactive</span>' ?></td>
          <td>
            <div style="display:flex;gap:6px">
              <a href="?action=edit&id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
              <a href="?delete=<?= $s['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this session?')"><i class="bi bi-trash"></i></a>
            </div>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
