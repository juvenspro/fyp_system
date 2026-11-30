<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('student');
$pageTitle  = 'Internship Review';
$activePage = 'internship.php';

$uid   = currentUserId();
$error = '';

// Load assignment
$assignment = db()->fetchOne(
    "SELECT sa.*, sup.full_name AS supervisor_name
     FROM student_assignments sa
     JOIN users sup ON sa.supervisor_id = sup.id
     WHERE sa.student_id = ? LIMIT 1",
    [$uid]
);

if (!$assignment) {
    require_once dirname(__DIR__) . '/includes/header.php';
    echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
          You have not been assigned to a supervisor yet.</div>';
    require_once dirname(__DIR__) . '/includes/footer.php';
    exit;
}

// Load existing internship
$internship = db()->fetchOne(
    "SELECT * FROM internship_reviews WHERE student_id = ?
     ORDER BY submitted_at DESC LIMIT 1",
    [$uid]
);

$canEdit = !$internship || $internship['status'] === 'submitted';

// ============================================================
// Handle POST — submit or update internship
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } else {
        $institutionName   = trim($_POST['institution_name']       ?? '');
        $district          = trim($_POST['district']               ?? '');
        $sector            = trim($_POST['sector']                 ?? '');
        $cell              = trim($_POST['cell']                   ?? '');
        $village           = trim($_POST['village']                ?? '');
        $startDate         = $_POST['start_date']                  ?? '';
        $endDate           = $_POST['end_date']                    ?? '';
        $hostName          = trim($_POST['host_supervisor_name']   ?? '');
        $hostPhone         = trim($_POST['host_supervisor_phone']  ?? '');
        $hostEmail         = strtolower(trim($_POST['host_supervisor_email'] ?? ''));

        if (empty($institutionName) || empty($district) || empty($sector) ||
            empty($startDate) || empty($endDate) ||
            empty($hostName)  || empty($hostPhone)) {
            $error = 'Please fill all required fields (marked with *).';
        } elseif ($startDate >= $endDate) {
            $error = 'End date must be after start date.';
        } else {
            $session = activeSession();

            if ($internship) {
                // Update existing
                db()->execute(
                    "UPDATE internship_reviews
                     SET institution_name       = ?,
                         district               = ?,
                         sector                 = ?,
                         cell                   = ?,
                         village                = ?,
                         start_date             = ?,
                         end_date               = ?,
                         host_supervisor_name   = ?,
                         host_supervisor_phone  = ?,
                         host_supervisor_email  = ?,
                         status                 = 'submitted',
                         updated_at             = NOW()
                     WHERE id = ?",
                    [$institutionName, $district, $sector, $cell, $village,
                     $startDate, $endDate, $hostName, $hostPhone,
                     $hostEmail ?: null, $internship['id']]
                );
                $msgAction = 'Updated internship details';
            } else {
                // New submission
                db()->execute(
                    "INSERT INTO internship_reviews
                        (student_id, supervisor_id, session_id,
                         institution_name, district, sector, cell, village,
                         start_date, end_date,
                         host_supervisor_name, host_supervisor_phone, host_supervisor_email)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$uid, $assignment['supervisor_id'],
                     $session ? $session['id'] : null,
                     $institutionName, $district, $sector, $cell, $village,
                     $startDate, $endDate, $hostName, $hostPhone,
                     $hostEmail ?: null]
                );
                $msgAction = 'Submitted internship details';
            }

            // Notify supervisor
            createNotification(
                $assignment['supervisor_id'],
                'Internship Details Submitted',
                currentUserName() . ' submitted internship details: ' . $institutionName . ', ' . $district . '.',
                APP_URL . '/supervisor/internship.php?student_id=' . $uid
            );

            logActivity($msgAction, "Student $uid — $institutionName, $district");
            redirect(
                APP_URL . '/student/internship.php',
                $internship
                    ? 'Internship details updated. Your supervisor has been notified.'
                    : 'Internship details submitted successfully. Your supervisor has been notified.'
            );
        }
    }
}

// Reload
$internship = db()->fetchOne(
    "SELECT * FROM internship_reviews WHERE student_id = ?
     ORDER BY submitted_at DESC LIMIT 1",
    [$uid]
);
$canEdit = !$internship || $internship['status'] === 'submitted';

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-briefcase" style="color:var(--primary-light)"></i> Internship Review</h1>
    <p>Submit your internship placement details so your supervisor can plan a visit.</p>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Info banner -->
<div class="alert alert-info mb-3">
    <i class="bi bi-info-circle"></i>
    <div>
        <strong>Why fill this?</strong> Your supervisor
        <strong><?= e($assignment['supervisor_name']) ?></strong>
        will use this information to visit you during your internship.
        Provide accurate location details.
    </div>
</div>

<?php if ($internship && !$canEdit): ?>
<!-- Locked — visited or completed -->
<div class="alert alert-success mb-3">
    <i class="bi bi-check-circle"></i>
    <div>
        Your internship has been marked as <strong><?= e(ucfirst($internship['status'])) ?></strong>
        by your supervisor. Details can no longer be edited.
    </div>
</div>
<?php endif; ?>

<div class="grid grid-2" style="align-items:start">

    <!-- Form / View -->
    <div>
        <?php if ($internship && !$canEdit): ?>
        <!-- Read-only view when supervisor has visited/completed -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-building"></i> Submitted Details</div>
                <?= statusBadge($internship['status']) ?>
            </div>
            <div class="card-body">
                <div class="info-grid">
                    <span class="info-key">Institution:</span>
                    <span class="info-val" style="font-weight:700;color:var(--primary)">
                        <?= e($internship['institution_name']) ?>
                    </span>
                    <span class="info-key">District:</span>
                    <span class="info-val"><?= e($internship['district']) ?></span>
                    <span class="info-key">Sector:</span>
                    <span class="info-val"><?= e($internship['sector']) ?></span>
                    <?php if ($internship['cell']): ?>
                    <span class="info-key">Cell:</span>
                    <span class="info-val"><?= e($internship['cell']) ?></span>
                    <?php endif; ?>
                    <?php if ($internship['village']): ?>
                    <span class="info-key">Village:</span>
                    <span class="info-val"><?= e($internship['village']) ?></span>
                    <?php endif; ?>
                    <span class="info-key">Start Date:</span>
                    <span class="info-val"><?= fdate($internship['start_date'], 'd F Y') ?></span>
                    <span class="info-key">End Date:</span>
                    <span class="info-val"><?= fdate($internship['end_date'], 'd F Y') ?></span>
                    <span class="info-key">Host Supervisor:</span>
                    <span class="info-val"><?= e($internship['host_supervisor_name']) ?></span>
                    <span class="info-key">Host Phone:</span>
                    <span class="info-val"><?= e($internship['host_supervisor_phone']) ?></span>
                    <?php if ($internship['host_supervisor_email']): ?>
                    <span class="info-key">Host Email:</span>
                    <span class="info-val"><?= e($internship['host_supervisor_email']) ?></span>
                    <?php endif; ?>
                    <span class="info-key">Submitted:</span>
                    <span class="info-val"><?= fdatetime($internship['submitted_at']) ?></span>
                </div>
            </div>
        </div>

        <?php else: ?>
        <!-- Editable form -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="bi bi-<?= $internship ? 'pencil' : 'plus-lg' ?>"></i>
                    <?= $internship ? 'Update Internship Details' : 'Submit Internship Details' ?>
                </div>
                <?php if ($internship): ?>
                <?= statusBadge($internship['status']) ?>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="POST">
                    <?= csrfInput() ?>

                    <!-- Section: Institution -->
                    <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;
                                letter-spacing:.5px;color:var(--text-muted);margin-bottom:12px;
                                padding-bottom:6px;border-bottom:1px solid var(--border)">
                        <i class="bi bi-building"></i> Institution Information
                    </div>

                    <div class="form-group">
                        <label class="form-label">Institution / Company Name *</label>
                        <input type="text" name="institution_name" class="form-control" required
                               value="<?= e($internship['institution_name'] ?? '') ?>"
                               placeholder="e.g. Rwanda Revenue Authority">
                    </div>

                    <!-- Location -->
                    <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;
                                letter-spacing:.5px;color:var(--text-muted);margin-bottom:12px;
                                margin-top:20px;padding-bottom:6px;border-bottom:1px solid var(--border)">
                        <i class="bi bi-geo-alt"></i> Location
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">District *</label>
                            <input type="text" name="district" class="form-control" required
                                   value="<?= e($internship['district'] ?? '') ?>"
                                   placeholder="e.g. Gasabo">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Sector *</label>
                            <input type="text" name="sector" class="form-control" required
                                   value="<?= e($internship['sector'] ?? '') ?>"
                                   placeholder="e.g. Kimironko">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Cell</label>
                            <input type="text" name="cell" class="form-control"
                                   value="<?= e($internship['cell'] ?? '') ?>"
                                   placeholder="e.g. Bibare">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Village</label>
                            <input type="text" name="village" class="form-control"
                                   value="<?= e($internship['village'] ?? '') ?>"
                                   placeholder="e.g. Agatare">
                        </div>
                    </div>

                    <!-- Dates -->
                    <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;
                                letter-spacing:.5px;color:var(--text-muted);margin-bottom:12px;
                                margin-top:20px;padding-bottom:6px;border-bottom:1px solid var(--border)">
                        <i class="bi bi-calendar3"></i> Internship Period
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Start Date *</label>
                            <input type="date" name="start_date" class="form-control" required
                                   value="<?= e($internship['start_date'] ?? '') ?>"
                                   id="startDate" onchange="updateDuration()">
                        </div>
                        <div class="form-group">
                            <label class="form-label">End Date *</label>
                            <input type="date" name="end_date" class="form-control" required
                                   value="<?= e($internship['end_date'] ?? '') ?>"
                                   id="endDate" onchange="updateDuration()">
                        </div>
                    </div>
                    <div id="durationDisplay"
                         style="font-size:12.5px;color:var(--primary);font-weight:600;
                                margin-top:-8px;margin-bottom:16px;padding-left:2px">
                        <?php if ($internship && $internship['start_date'] && $internship['end_date']): ?>
                        <?php
                        $s = new DateTime($internship['start_date']);
                        $e = new DateTime($internship['end_date']);
                        $d = $s->diff($e);
                        echo '<i class="bi bi-clock"></i> Duration: ' . $d->days . ' days (' . $d->m . ' month' . ($d->m != 1 ? 's' : '') . ')';
                        ?>
                        <?php endif; ?>
                    </div>

                    <!-- Host supervisor -->
                    <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;
                                letter-spacing:.5px;color:var(--text-muted);margin-bottom:12px;
                                padding-bottom:6px;border-bottom:1px solid var(--border)">
                        <i class="bi bi-person-badge"></i> Host Institution Supervisor
                    </div>
                    <div class="form-hint" style="margin-bottom:12px">
                        The person responsible for you at the internship site — not your UNILAK supervisor.
                    </div>

                    <div class="form-group">
                        <label class="form-label">Full Name *</label>
                        <input type="text" name="host_supervisor_name" class="form-control" required
                               value="<?= e($internship['host_supervisor_name'] ?? '') ?>"
                               placeholder="Full name of your host supervisor">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Phone Number *</label>
                            <input type="text" name="host_supervisor_phone" class="form-control" required
                                   value="<?= e($internship['host_supervisor_phone'] ?? '') ?>"
                                   placeholder="+250 7xx xxx xxx">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="host_supervisor_email" class="form-control"
                                   value="<?= e($internship['host_supervisor_email'] ?? '') ?>"
                                   placeholder="supervisor@institution.com (optional)">
                        </div>
                    </div>

                    <div style="margin-top:8px">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-send"></i>
                            <?= $internship ? 'Update Details' : 'Submit Internship Details' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Right: Status + supervisor note -->
    <div style="display:flex;flex-direction:column;gap:16px">

        <!-- Status timeline -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-signpost-split"></i> Internship Status</div>
            </div>
            <div class="card-body">
                <?php
                $stages = [
                    'submitted' => ['Not submitted yet', 'You have not submitted your internship details yet.'],
                    'submitted_done' => ['Details Submitted', 'Your supervisor has received your internship details.'],
                    'visited'   => ['Supervisor Visited', 'Your supervisor has visited you at the internship site.'],
                    'completed' => ['Internship Completed', 'Your internship has been marked as completed.'],
                ];
                $currentStatus = $internship ? $internship['status'] : null;
                $stageOrder    = ['submitted', 'visited', 'completed'];
                $currentIndex  = $currentStatus ? array_search($currentStatus, $stageOrder) : -1;
                ?>
                <div style="display:flex;flex-direction:column;gap:0">
                    <?php
                    $displayStages = [
                        ['key' => null,        'label' => 'Details Not Submitted', 'desc' => 'Fill the form to submit your internship location.'],
                        ['key' => 'submitted', 'label' => 'Details Submitted',      'desc' => 'Supervisor can see your internship location.'],
                        ['key' => 'visited',   'label' => 'Visited by Supervisor',  'desc' => 'Your supervisor has visited your internship site.'],
                        ['key' => 'completed', 'label' => 'Internship Completed',   'desc' => 'Your internship is officially complete.'],
                    ];
                    foreach ($displayStages as $i => $st):
                        $isDone    = $currentStatus && (
                            ($st['key'] === null && false) ||
                            ($st['key'] !== null && array_search($currentStatus, $stageOrder) >= array_search($st['key'], $stageOrder))
                        );
                        $isActive  = ($st['key'] === null && !$internship) ||
                                     ($st['key'] === $currentStatus);
                        $isDone    = $currentStatus && $st['key'] !== null &&
                                     array_search($currentStatus, $stageOrder) > array_search($st['key'], $stageOrder);
                        if ($st['key'] === null) {
                            $isDone   = false;
                            $isActive = !$internship;
                        }
                    ?>
                    <div style="display:flex;gap:14px;padding-bottom:<?= $i < count($displayStages)-1 ? '16px' : '0' ?>">
                        <!-- Line + dot -->
                        <div style="display:flex;flex-direction:column;align-items:center;width:24px;flex-shrink:0">
                            <div style="width:24px;height:24px;border-radius:50%;flex-shrink:0;
                                        background:<?= $isDone ? 'var(--success)' : ($isActive ? 'var(--primary)' : 'var(--border)') ?>;
                                        display:flex;align-items:center;justify-content:center">
                                <?php if ($isDone): ?>
                                <i class="bi bi-check-lg" style="font-size:11px;color:white"></i>
                                <?php elseif ($isActive): ?>
                                <div style="width:8px;height:8px;border-radius:50%;background:white"></div>
                                <?php else: ?>
                                <div style="width:8px;height:8px;border-radius:50%;background:var(--text-muted)"></div>
                                <?php endif; ?>
                            </div>
                            <?php if ($i < count($displayStages)-1): ?>
                            <div style="width:2px;flex:1;margin-top:4px;
                                        background:<?= $isDone ? 'var(--success)' : 'var(--border)' ?>;
                                        min-height:20px"></div>
                            <?php endif; ?>
                        </div>
                        <!-- Label -->
                        <div style="padding-top:2px;flex:1">
                            <div style="font-size:13px;font-weight:<?= $isActive ? '700' : '600' ?>;
                                        color:<?= $isDone ? 'var(--success)' : ($isActive ? 'var(--primary)' : 'var(--text-muted)') ?>">
                                <?= $st['label'] ?>
                            </div>
                            <div style="font-size:12px;color:var(--text-muted);margin-top:2px">
                                <?= $st['desc'] ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Supervisor note -->
        <?php if ($internship && $internship['supervisor_note']): ?>
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-sticky"></i> Supervisor's Note</div>
            </div>
            <div class="card-body">
                <div style="font-size:13.5px;color:var(--text-secondary);line-height:1.7;
                            padding:12px 14px;background:var(--accent-light);border-radius:8px;
                            border-left:3px solid var(--accent)">
                    <?= nl2br(e($internship['supervisor_note'])) ?>
                </div>
                <div style="font-size:11.5px;color:var(--text-muted);margin-top:8px">
                    Last updated: <?= fdatetime($internship['updated_at']) ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Tips -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-lightbulb"></i> Tips</div>
            </div>
            <div class="card-body" style="font-size:13px;color:var(--text-secondary);
                                          display:flex;flex-direction:column;gap:10px">
                <div style="display:flex;gap:10px">
                    <i class="bi bi-check-circle" style="color:var(--success);flex-shrink:0;margin-top:1px"></i>
                    <span>Submit your details as early as possible so your supervisor can plan a visit.</span>
                </div>
                <div style="display:flex;gap:10px">
                    <i class="bi bi-check-circle" style="color:var(--success);flex-shrink:0;margin-top:1px"></i>
                    <span>Make sure the district, sector and cell are accurate — your supervisor will use them for navigation.</span>
                </div>
                <div style="display:flex;gap:10px">
                    <i class="bi bi-check-circle" style="color:var(--success);flex-shrink:0;margin-top:1px"></i>
                    <span>Provide a valid phone number for your host supervisor in case your UNILAK supervisor needs to call ahead.</span>
                </div>
                <div style="display:flex;gap:10px">
                    <i class="bi bi-check-circle" style="color:var(--success);flex-shrink:0;margin-top:1px"></i>
                    <span>You can update your details anytime while status is "Submitted".</span>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
function updateDuration() {
    const s   = document.getElementById('startDate').value;
    const e   = document.getElementById('endDate').value;
    const div = document.getElementById('durationDisplay');
    if (!s || !e) { div.textContent = ''; return; }
    const start = new Date(s);
    const end   = new Date(e);
    if (end <= start) {
        div.innerHTML = '<span style="color:var(--danger)"><i class="bi bi-exclamation-circle"></i> End date must be after start date</span>';
        return;
    }
    const days   = Math.round((end - start) / (1000 * 60 * 60 * 24));
    const months = Math.floor(days / 30);
    div.innerHTML = '<i class="bi bi-clock"></i> Duration: <strong>' + days + ' days</strong>' +
                    (months > 0 ? ' (' + months + ' month' + (months != 1 ? 's' : '') + ')' : '');
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>