<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('admin');
$pageTitle  = 'System Settings';
$activePage = 'settings.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $fields = ['system_name','institution_name','primary_color','secondary_color','max_upload_size'];
    foreach ($fields as $f) {
        $val = trim($_POST[$f] ?? '');
        db()->execute("INSERT INTO system_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=?",[$f,$val,$val]);
    }
    // Logo upload
    if (!empty($_FILES['logo']['name'])) {
        $dest = dirname(__DIR__).'/assets/logo.jpg';
        if (move_uploaded_file($_FILES['logo']['tmp_name'], $dest)) {
            db()->execute("INSERT INTO system_settings (setting_key,setting_value) VALUES ('logo','logo.jpg') ON DUPLICATE KEY UPDATE setting_value='logo.jpg'");
        }
    }
    logActivity('Update Settings');
    redirect(APP_URL.'/admin/settings.php','Settings saved.');
}

$settings = [];
$rows = db()->fetchAll("SELECT setting_key, setting_value FROM system_settings");
foreach ($rows as $r) $settings[$r['setting_key']] = $r['setting_value'];

require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="page-header">
  <h1><i class="bi bi-gear" style="color:var(--primary-light);margin-right:8px"></i>System Settings</h1>
  <p>Configure system-wide settings</p>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-building"></i> Institution Settings</div></div>
    <div class="card-body">
      <form method="POST" enctype="multipart/form-data">
        <?= csrfInput() ?>
        <div class="form-group">
          <label class="form-label">System Name</label>
          <input type="text" name="system_name" class="form-control" value="<?= e($settings['system_name']??'FYP Monitor') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Institution Name</label>
          <input type="text" name="institution_name" class="form-control" value="<?= e($settings['institution_name']??'') ?>" placeholder="University / College name">
        </div>
        <div class="form-group">
          <label class="form-label">Logo (logo.jpg)</label>
          <?php if (file_exists(dirname(__DIR__).'/assets/logo.jpg')): ?>
          <div style="margin-bottom:8px"><img src="<?= APP_URL ?>/assets/logo.jpg?v=<?= time() ?>" style="height:50px;object-fit:contain;border:1px solid var(--border);border-radius:6px;padding:4px" alt="Current logo"></div>
          <?php endif; ?>
          <input type="file" name="logo" class="form-control" accept="image/*">
          <div class="form-hint">Upload JPG/PNG. Will be saved as logo.jpg and used throughout the system.</div>
        </div>
        <div class="form-group">
          <label class="form-label">Max Upload Size (MB)</label>
          <input type="number" name="max_upload_size" class="form-control" value="<?= e($settings['max_upload_size']??'20') ?>" min="1" max="100">
        </div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Save Settings</button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-palette"></i> Theme Colors</div></div>
    <div class="card-body">
      <p style="font-size:13px;color:var(--text-secondary);margin-bottom:16px">These color variables control the sidebar and accent colors. Upload your logo and match colors to it.</p>
      <form method="POST">
        <?= csrfInput() ?>
        <!-- Hidden fields to keep other settings intact -->
        <input type="hidden" name="system_name" value="<?= e($settings['system_name']??'') ?>">
        <input type="hidden" name="institution_name" value="<?= e($settings['institution_name']??'') ?>">
        <input type="hidden" name="max_upload_size" value="<?= e($settings['max_upload_size']??'20') ?>">
        <div class="form-group">
          <label class="form-label">Primary Color (Sidebar)</label>
          <div style="display:flex;gap:10px;align-items:center">
            <input type="color" name="primary_color" value="<?= e($settings['primary_color']??'#1a3a5c') ?>" style="width:48px;height:36px;border:1px solid var(--border);border-radius:6px;padding:2px;cursor:pointer">
            <input type="text" id="primaryHex" value="<?= e($settings['primary_color']??'#1a3a5c') ?>" class="form-control" style="flex:1" oninput="document.querySelector('input[name=primary_color]').value=this.value">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Secondary / Accent Color</label>
          <div style="display:flex;gap:10px;align-items:center">
            <input type="color" name="secondary_color" value="<?= e($settings['secondary_color']??'#2d6a9f') ?>" style="width:48px;height:36px;border:1px solid var(--border);border-radius:6px;padding:2px;cursor:pointer">
            <input type="text" value="<?= e($settings['secondary_color']??'#2d6a9f') ?>" class="form-control" style="flex:1">
          </div>
        </div>
        <div style="background:#f8fafc;border-radius:8px;padding:14px;margin-bottom:16px;font-size:12.5px">
          <strong>Suggested palette for common logo colors:</strong><br>
          <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
            <?php
            $palettes = [
                ['Navy Blue','#0f2338','#2d6a9f'],['Forest Green','#0d3321','#1a6640'],
                ['Burgundy','#3a0f1a','#8b1a35'],['Deep Purple','#1a0d3a','#5a2d9f'],
            ];
            foreach ($palettes as $p):
            ?>
            <button type="button" onclick="setPalette('<?= $p[1] ?>','<?= $p[2] ?>')"
              style="padding:6px 10px;border-radius:6px;border:1px solid var(--border);cursor:pointer;font-size:11.5px;display:flex;align-items:center;gap:6px;background:white">
              <span style="width:14px;height:14px;border-radius:3px;background:<?= $p[1] ?>"></span><?= $p[0] ?>
            </button>
            <?php endforeach; ?>
          </div>
        </div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Save Colors</button>
        <p style="font-size:11.5px;color:var(--text-muted);margin-top:10px">Note: Color changes take effect on next page load. Reload page to see changes.</p>
      </form>
    </div>
  </div>
</div>
<script>
function setPalette(primary, secondary) {
    document.querySelector('input[name=primary_color]').value = primary;
    document.querySelector('input[name=secondary_color]').value = secondary;
    document.querySelectorAll('input[type=text]')[0].value = primary;
}
</script>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
