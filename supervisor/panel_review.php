<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('supervisor');
$pageTitle  = 'Panel Review';
$activePage = 'panel_review.php';

$supId = currentUserId();
$error = '';

// Handle POST — submit marks for a student
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } else {
        $panelId   = (int)($_POST['panel_id']   ?? 0);
        $studentId = (int)($_POST['student_id'] ?? 0);
        $mark      = (float)($_POST['mark']     ?? 0);
        $comment   = trim($_POST['comment']     ?? '');

        // Verify supervisor is a panelist on this panel
        $isPanelist = db()->count(
            "SELECT COUNT(*) FROM panel_members
             WHERE presentation_id = ? AND supervisor_id = ?",
            [$panelId, $supId]
        );

        // Verify student is in this panel
        $isInPanel = db()->count(
            "SELECT COUNT(*) FROM panel_students
             WHERE presentation_id = ? AND student_id = ?",
            [$panelId, $studentId]
        );

        if (!$isPanelist || !$isInPanel) {
            $error = 'Access denied or student not in this panel.';
        } elseif ($mark < 0 || $mark > 20) {
            $error = 'Mark must be between 0 and 20.';
        } else {
            // Upsert mark
            $existing = db()->fetchOne(
                "SELECT id FROM panel_marks
                 WHERE presentation_id = ? AND student_id = ?",
                [$panelId, $studentId]
            );

            if ($existing) {
                db()->execute(
                    "UPDATE panel_marks
                     SET mark_out_of_20 = ?, comments = ?, submitted_by = ?, submitted_at = NOW()
                     WHERE id = ?",
                    [$mark, $comment, $supId, $existing['id']]
                );
            } else {
                db()->execute(
                    "INSERT INTO panel_marks
                        (presentation_id, student_id, mark_out_of_20, comments, submitted_by)
                     VALUES (?, ?, ?, ?, ?)",
                    [$panelId, $studentId, $mark, $comment, $supId]
                );
            }

            // Notify student of their mark
            $mark100 = markTo100($mark);
            createNotification(
                $studentId,
                'Panel Mark Submitted',
                "Your panel mark has been submitted: $mark/20 ($mark100/100).",
                APP_URL . '/student/dashboard.php'
            );

            logActivity('Submit Panel Mark', "Panel $panelId, student $studentId, mark $mark/20");
            redirect(
                APP_URL . '/supervisor/panel_review.php?panel_id=' . $panelId,
                'Mark submitted successfully.'
            );
        }
    }
}

$filterStatus = $_GET['status']   ?? 'scheduled';
$viewPanelId  = (int)($_GET['panel_id'] ?? 0);

// All panels this supervisor is assigned to as panelist
$panelQuery = "
    SELECT pp.*, d.name AS dept_name, c.name AS campus_name,
           COUNT(DISTINCT ps.id) AS student_count,
           COUNT(DISTINCT pm2.id) AS marks_submitted
    FROM panel_members pm
    JOIN panel_presentations pp ON pm.presentation_id = pp.id
    JOIN departments d ON pp.department_id = d.id
    JOIN campuses c ON pp.campus_id = c.id
    LEFT JOIN panel_students ps ON ps.presentation_id = pp.id
    LEFT JOIN panel_marks pm2 ON pm2.presentation_id = pp.id AND pm2.submitted_by = ?
    WHERE pm.supervisor_id = ?
";
$params = [$supId, $supId];
if ($filterStatus) {
    $panelQuery .= " AND pp.status = ?";
    $params[] = $filterStatus;
}
$panelQuery .= " GROUP BY pp.id ORDER BY pp.presentation_date DESC";
$myPanels = db()->fetchAll($panelQuery, $params);

// Counts per status
$statusCounts = [];
foreach (['scheduled','completed','postponed'] as $st) {
    $statusCounts[$st] = db()->count(
        "SELECT COUNT(*) FROM panel_members pm
         JOIN panel_presentations pp ON pm.presentation_id = pp.id
         WHERE pm.supervisor_id = ? AND pp.status = ?",
        [$supId, $st]
    );
}

// Panel detail
$viewPanel       = null;
$panelStudents   = [];
$panelMates      = [];

if ($viewPanelId) {
    $viewPanel = db()->fetchOne(
        "SELECT pp.*, d.name AS dept_name, c.name AS campus_name
         FROM panel_members pm
         JOIN panel_presentations pp ON pm.presentation_id = pp.id
         JOIN departments d ON pp.department_id = d.id
         JOIN campuses c ON pp.campus_id = c.id
         WHERE pm.presentation_id = ? AND pm.supervisor_id = ?",
        [$viewPanelId, $supId]
    );

    if ($viewPanel) {
        // Fellow panelists (excluding self)
        $panelMates = db()->fetchAll(
            "SELECT u.full_name FROM panel_members pm
             JOIN users u ON pm.supervisor_id = u.id
             WHERE pm.presentation_id = ? AND pm.supervisor_id != ?",
            [$viewPanelId, $supId]
        );

        // Students in panel + existing marks submitted BY THIS supervisor
        $panelStudents = db()->fetchAll(
            "SELECT u.id AS student_id, u.full_name, u.reg_number,
                    sup.full_name AS supervisor_name,
                    pm.id AS mark_id,
                    pm.mark_out_of_20,
                    pm.mark_out_of_100,
                    pm.comments
             FROM panel_students ps
             JOIN users u ON ps.student_id = u.id
             JOIN student_assignments sa ON sa.student_id = u.id
             JOIN users sup ON sa.supervisor_id = sup.id
             LEFT JOIN panel_marks pm ON pm.student_id = u.id
                   AND pm.presentation_id = ps.presentation_id
                   AND pm.submitted_by = ?
             WHERE ps.presentation_id = ?
             ORDER BY u.full_name",
            [$supId, $viewPanelId]
        );
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-easel" style="color:var(--primary-light)"></i> Panel Review</h1>
    <p>View your assigned panels, panel colleagues, and submit marks for students.</p>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Status tabs -->
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
    <?php
    $tabs = [
        'scheduled'  => ['label' => 'Scheduled',  'color' => 'badge-info'],
        'completed'  => ['label' => 'Completed',  'color' => 'badge-success'],
        'postponed'  => ['label' => 'Postponed',  'color' => 'badge-warning'],
        ''           => ['label' => 'All',         'color' => 'badge-secondary'],
    ];
    foreach ($tabs as $st => $cfg):
    ?>
    <a href="?status=<?= $st ?>"
       class="btn btn-sm <?= $filterStatus === $st ? 'btn-primary' : 'btn-secondary' ?>">
        <?= $cfg['label'] ?>
        <?php if ($st && $statusCounts[$st]): ?>
        <span class="<?= $cfg['color'] ?>" style="margin-left:4px;padding:1px 6px;border-radius:8px">
            <?= $statusCounts[$st] ?>
        </span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>

<div class="grid grid-2" style="align-items:start">

    <!-- Panels list -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="bi bi-calendar-event"></i>
                My Panels (<?= count($myPanels) ?>)
            </div>
        </div>
        <?php if (empty($myPanels)): ?>
        <div class="card-body">
            <div class="empty-state">
                <i class="bi bi-calendar"></i>
                <h4>No panels assigned</h4>
                <p>You will appear here when HoD assigns you as a panelist.</p>
            </div>
        </div>
        <?php else: ?>
        <div style="overflow-y:auto;max-height:70vh">
            <?php foreach ($myPanels as $p): ?>
            <?php $isViewing = $viewPanelId == $p['id']; ?>
            <a href="?panel_id=<?= $p['id'] ?>&status=<?= $filterStatus ?>"
               style="display:flex;align-items:center;gap:14px;padding:14px 16px;
                      border-bottom:1px solid var(--border-light);text-decoration:none;
                      background:<?= $isViewing ? 'var(--accent-light)' : 'white' ?>;
                      transition:background .15s">

                <!-- Date box -->
                <div style="width:48px;height:52px;background:<?= $isViewing ? 'var(--primary)' : 'var(--border-light)' ?>;
                            border-radius:10px;display:flex;flex-direction:column;
                            align-items:center;justify-content:center;flex-shrink:0">
                    <div style="font-size:18px;font-weight:800;
                                color:<?= $isViewing ? 'white' : 'var(--primary)' ?>;line-height:1">
                        <?= date('d', strtotime($p['presentation_date'])) ?>
                    </div>
                    <div style="font-size:9px;font-weight:700;text-transform:uppercase;
                                color:<?= $isViewing ? 'rgba(255,255,255,.7)' : 'var(--text-muted)' ?>">
                        <?= date('M Y', strtotime($p['presentation_date'])) ?>
                    </div>
                </div>

                <div style="flex:1;min-width:0">
                    <div style="font-size:13px;font-weight:700;color:var(--text-primary);margin-bottom:2px">
                        <?= e($p['dept_name']) ?>
                    </div>
                    <div style="font-size:12px;color:var(--text-muted)">
                        <?= date('H:i', strtotime($p['presentation_time'])) ?>
                        <?= $p['venue'] ? ' &mdash; ' . e($p['venue']) : '' ?>
                    </div>
                    <div style="display:flex;gap:6px;margin-top:5px;flex-wrap:wrap">
                        <?= statusBadge($p['status']) ?>
                        <span style="font-size:11.5px;color:var(--text-muted)">
                            <?= $p['student_count'] ?> student<?= $p['student_count'] != 1 ? 's' : '' ?>
                        </span>
                        <?php if ($p['status'] === 'scheduled'): ?>
                        <?php if ($p['marks_submitted'] >= $p['student_count'] && $p['student_count'] > 0): ?>
                        <span class="badge badge-success" style="font-size:10px">
                            <i class="bi bi-check"></i> All marked
                        </span>
                        <?php elseif ($p['marks_submitted'] > 0): ?>
                        <span class="badge badge-warning" style="font-size:10px">
                            <?= $p['marks_submitted'] ?>/<?= $p['student_count'] ?> marked
                        </span>
                        <?php else: ?>
                        <span class="badge badge-danger" style="font-size:10px">Marks pending</span>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <i class="bi bi-chevron-right" style="color:var(--text-muted);flex-shrink:0"></i>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Panel Detail -->
    <div>
        <?php if (!$viewPanel): ?>
        <div class="card">
            <div class="card-body">
                <div class="empty-state" style="padding:48px">
                    <i class="bi bi-easel"></i>
                    <h4>Select a panel</h4>
                    <p>Click any panel to view details and submit marks for students.</p>
                </div>
            </div>
        </div>
        <?php else: ?>

        <!-- Panel header card -->
        <div class="card mb-3">
            <div class="card-body" style="padding:20px">
                <div style="display:flex;gap:4px;flex-wrap:wrap;margin-bottom:14px">
                    <?= statusBadge($viewPanel['status']) ?>
                    <span class="badge badge-secondary"><?= e($viewPanel['dept_name']) ?></span>
                    <span class="badge badge-secondary"><?= e($viewPanel['campus_name']) ?></span>
                </div>
                <div class="info-grid">
                    <span class="info-key">Date:</span>
                    <span class="info-val" style="font-weight:700">
                        <?= fdate($viewPanel['presentation_date'], 'l, d F Y') ?>
                    </span>
                    <span class="info-key">Time:</span>
                    <span class="info-val"><?= date('H:i', strtotime($viewPanel['presentation_time'])) ?></span>
                    <span class="info-key">Venue:</span>
                    <span class="info-val"><?= e($viewPanel['venue'] ?? 'Not specified') ?></span>
                    <span class="info-key">Your panel mate<?= count($panelMates) != 1 ? 's' : '' ?>:</span>
                    <span class="info-val">
                        <?php foreach ($panelMates as $pm): ?>
                        <span class="badge badge-info" style="margin-right:4px">
                            <i class="bi bi-person-workspace"></i> <?= e($pm['full_name']) ?>
                        </span>
                        <?php endforeach; ?>
                    </span>
                </div>
                <?php if ($viewPanel['notes']): ?>
                <div style="margin-top:12px;padding:10px 14px;background:var(--border-light);
                            border-radius:8px;font-size:13px;color:var(--text-secondary)">
                    <i class="bi bi-sticky"></i> <?= e($viewPanel['notes']) ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Students & Marks -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="bi bi-mortarboard"></i>
                    Students (<?= count($panelStudents) ?>)
                </div>
                <?php if ($viewPanel['status'] === 'scheduled'): ?>
                <span style="font-size:12px;color:var(--text-muted)">
                    Enter marks out of 20 agreed with your co-panelist
                </span>
                <?php endif; ?>
            </div>

            <?php if (empty($panelStudents)): ?>
            <div class="card-body">
                <div class="empty-state" style="padding:24px">
                    <i class="bi bi-mortarboard"></i>
                    <p>No students assigned to this panel.</p>
                </div>
            </div>
            <?php else: ?>
            <div class="card-body" style="display:flex;flex-direction:column;gap:16px">
                <?php foreach ($panelStudents as $stu): ?>
                <div style="background:var(--border-light);border-radius:var(--radius);padding:16px">

                    <!-- Student info -->
                    <div style="display:flex;align-items:center;gap:12px;margin-bottom:14px">
                        <div style="width:40px;height:40px;border-radius:50%;background:var(--primary);
                                    color:white;display:flex;align-items:center;justify-content:center;
                                    font-size:13px;font-weight:700;flex-shrink:0">
                            <?= strtoupper(substr($stu['full_name'], 0, 2)) ?>
                        </div>
                        <div style="flex:1">
                            <div style="font-size:14px;font-weight:700"><?= e($stu['full_name']) ?></div>
                            <div style="font-size:12px;color:var(--text-muted)">
                                <?= e($stu['reg_number']) ?>
                                &middot; Supervised by <?= e($stu['supervisor_name']) ?>
                            </div>
                        </div>
                        <?php if ($stu['mark_id']): ?>
                        <?php [$grade, $color] = markGrade($stu['mark_out_of_100']); ?>
                        <div style="text-align:center;padding:8px 16px;background:white;
                                    border-radius:10px;border:2px solid var(--<?= $color ?>)">
                            <div style="font-size:22px;font-weight:800;color:var(--<?= $color ?>)">
                                <?= $stu['mark_out_of_20'] ?>
                            </div>
                            <div style="font-size:10px;color:var(--text-muted)">/20</div>
                            <div style="font-size:12px;font-weight:700;color:var(--<?= $color ?>)">
                                <?= $stu['mark_out_of_100'] ?>/100
                            </div>
                            <span class="badge badge-<?= $color ?>"><?= $grade ?></span>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Previous comment -->
                    <?php if ($stu['mark_id'] && $stu['comments']): ?>
                    <div style="background:white;border-radius:8px;padding:10px 12px;
                                font-size:12.5px;color:var(--text-secondary);margin-bottom:12px;
                                border-left:3px solid var(--primary)">
                        <strong>Your comment:</strong> <?= nl2br(e($stu['comments'])) ?>
                    </div>
                    <?php endif; ?>

                    <!-- Mark form -->
                    <?php if ($viewPanel['status'] === 'scheduled'): ?>
                    <form method="POST">
                        <?= csrfInput() ?>
                        <input type="hidden" name="panel_id"   value="<?= $viewPanelId ?>">
                        <input type="hidden" name="student_id" value="<?= $stu['student_id'] ?>">
                        <div class="form-row">
                            <div class="form-group" style="margin-bottom:0">
                                <label class="form-label">
                                    Mark /20
                                    <?php if ($stu['mark_id']): ?>
                                    <span class="badge badge-warning" style="font-size:9px">Update</span>
                                    <?php endif; ?>
                                </label>
                                <div style="display:flex;align-items:center;gap:8px">
                                    <input type="number" name="mark" class="form-control"
                                           value="<?= $stu['mark_out_of_20'] ?? '' ?>"
                                           min="0" max="20" step="0.5" required
                                           placeholder="0–20"
                                           style="max-width:100px"
                                           oninput="updatePreview(this, '<?= $stu['student_id'] ?>')">
                                    <div id="preview_<?= $stu['student_id'] ?>"
                                         style="font-size:13px;color:var(--primary);font-weight:700">
                                        <?= $stu['mark_id'] ? '= ' . $stu['mark_out_of_100'] . '/100' : '' ?>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group" style="margin-bottom:0">
                                <label class="form-label">Comment (optional)</label>
                                <input type="text" name="comment" class="form-control"
                                       value="<?= e($stu['comments'] ?? '') ?>"
                                       placeholder="Brief feedback for this student">
                            </div>
                        </div>
                        <div style="margin-top:10px">
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-check-circle"></i>
                                <?= $stu['mark_id'] ? 'Update Mark' : 'Submit Mark' ?>
                            </button>
                        </div>
                    </form>
                    <?php elseif (!$stu['mark_id']): ?>
                    <div class="alert alert-warning" style="margin-bottom:0;padding:10px 12px">
                        <i class="bi bi-exclamation-circle"></i>
                        No mark submitted for this student. The panel is completed — contact HoD if a mark needs to be added.
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <?php endif; ?>
    </div>

</div>

<script>
function updatePreview(input, studentId) {
    const val     = parseFloat(input.value);
    const preview = document.getElementById('preview_' + studentId);
    if (!isNaN(val) && val >= 0 && val <= 20) {
        const mark100 = (val * 5).toFixed(1);
        preview.textContent = '= ' + mark100 + '/100';
    } else {
        preview.textContent = '';
    }
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>