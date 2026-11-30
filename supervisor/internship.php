<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('supervisor');
$pageTitle  = 'Internship Reviews';
$activePage = 'internship.php';

$supId        = currentUserId();
$error        = '';
$filterStudent = (int)($_GET['student_id'] ?? 0);

// Handle POST — supervisor adds a visit note
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } else {
        $reviewId = (int)($_POST['review_id'] ?? 0);
        $note     = trim($_POST['supervisor_note'] ?? '');
        $status   = in_array($_POST['status'] ?? '', ['submitted','visited','completed'])
                    ? $_POST['status'] : 'visited';

        $review = db()->fetchOne(
            "SELECT * FROM internship_reviews WHERE id = ? AND supervisor_id = ?",
            [$reviewId, $supId]
        );

        if (!$review) {
            $error = 'Review not found.';
        } else {
            db()->execute(
                "UPDATE internship_reviews
                 SET supervisor_note = ?, status = ?, updated_at = NOW()
                 WHERE id = ?",
                [$note, $status, $reviewId]
            );
            createNotification(
                $review['student_id'],
                'Internship Status Updated',
                'Your supervisor has updated your internship review status to: ' . ucfirst($status) . '.',
                APP_URL . '/student/internship.php'
            );
            logActivity('Update Internship', "Review $reviewId status: $status");
            redirect(
                APP_URL . '/supervisor/internship.php?student_id=' . $review['student_id'],
                'Internship review updated.'
            );
        }
    }
}

// All internship reviews for this supervisor
$reviews = db()->fetchAll(
    "SELECT ir.*,
            u.full_name AS student_name, u.reg_number,
            c.name AS campus_name, d.name AS dept_name
     FROM internship_reviews ir
     JOIN users u ON ir.student_id = u.id
     JOIN student_assignments sa ON sa.student_id = u.id AND sa.supervisor_id = ir.supervisor_id
     JOIN campuses c ON sa.campus_id = c.id
     JOIN departments d ON sa.department_id = d.id
     WHERE ir.supervisor_id = ?
     ORDER BY FIELD(ir.status,'submitted','visited','completed'), ir.submitted_at DESC",
    [$supId]
);

// Detail view
$viewReview = null;
if ($filterStudent) {
    $viewReview = db()->fetchOne(
        "SELECT ir.*,
                u.full_name AS student_name, u.reg_number,
                c.name AS campus_name, d.name AS dept_name
         FROM internship_reviews ir
         JOIN users u ON ir.student_id = u.id
         JOIN student_assignments sa ON sa.student_id = u.id AND sa.supervisor_id = ir.supervisor_id
         JOIN campuses c ON sa.campus_id = c.id
         JOIN departments d ON sa.department_id = d.id
         WHERE ir.supervisor_id = ? AND ir.student_id = ?
         ORDER BY ir.submitted_at DESC LIMIT 1",
        [$supId, $filterStudent]
    );
}

// Counts
$counts = [
    'submitted' => 0,
    'visited'   => 0,
    'completed' => 0,
];
foreach ($reviews as $r) {
    $counts[$r['status']] = ($counts[$r['status']] ?? 0) + 1;
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-briefcase" style="color:var(--primary-light)"></i> Internship Reviews</h1>
    <p>View internship details submitted by your students. Use this to plan field visits.</p>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Summary -->
<div class="grid grid-3 mb-3">
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--warning-light)">
            <i class="bi bi-hourglass-split" style="color:var(--warning)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $counts['submitted'] ?></div>
            <div class="stat-label">Submitted</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--accent-light)">
            <i class="bi bi-eye" style="color:var(--accent)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $counts['visited'] ?></div>
            <div class="stat-label">Visited</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:var(--success-light)">
            <i class="bi bi-check-circle" style="color:var(--success)"></i>
        </div>
        <div class="stat-info">
            <div class="stat-number"><?= $counts['completed'] ?></div>
            <div class="stat-label">Completed</div>
        </div>
    </div>
</div>

<div class="grid grid-2" style="align-items:start">

    <!-- List -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="bi bi-list-ul"></i> All Internship Submissions (<?= count($reviews) ?>)
            </div>
        </div>
        <?php if (empty($reviews)): ?>
        <div class="card-body">
            <div class="empty-state">
                <i class="bi bi-briefcase"></i>
                <h4>No internship submissions yet</h4>
                <p>Students will submit their internship details from their portal.</p>
            </div>
        </div>
        <?php else: ?>
        <div style="overflow-y:auto;max-height:72vh">
            <?php foreach ($reviews as $r): ?>
            <?php $isViewing = $filterStudent == $r['student_id']; ?>
            <a href="?student_id=<?= $r['student_id'] ?>"
               style="display:flex;align-items:flex-start;gap:12px;padding:14px 16px;
                      border-bottom:1px solid var(--border-light);text-decoration:none;
                      background:<?= $isViewing ? 'var(--accent-light)' : ($r['status'] === 'submitted' ? '#fffbeb' : 'white') ?>;
                      transition:background .15s">
                <div style="flex-shrink:0;margin-top:2px">
                    <?php
                    $statusIcons = [
                        'submitted' => ['bi-clock',         'var(--warning)'],
                        'visited'   => ['bi-eye',            'var(--accent)'],
                        'completed' => ['bi-check-circle',   'var(--success)'],
                    ];
                    [$ico, $col] = $statusIcons[$r['status']] ?? ['bi-circle', 'var(--text-muted)'];
                    ?>
                    <i class="bi <?= $ico ?>" style="font-size:18px;color:<?= $col ?>"></i>
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-size:13px;font-weight:600;color:var(--text-primary);margin-bottom:2px">
                        <?= e($r['student_name']) ?>
                        <span style="font-size:11.5px;font-weight:400;color:var(--text-muted)">
                            (<?= e($r['reg_number']) ?>)
                        </span>
                    </div>
                    <div style="font-size:12.5px;font-weight:600;color:var(--primary);margin-bottom:3px;
                                white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                        <?= e($r['institution_name']) ?>
                    </div>
                    <div style="font-size:11.5px;color:var(--text-muted)">
                        <i class="bi bi-geo-alt"></i>
                        <?= e($r['district']) ?>, <?= e($r['sector']) ?>
                    </div>
                    <div style="font-size:11px;color:var(--text-muted);margin-top:3px">
                        <?= fdate($r['start_date'], 'd M Y') ?> → <?= fdate($r['end_date'], 'd M Y') ?>
                    </div>
                    <div style="margin-top:5px"><?= statusBadge($r['status']) ?></div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Detail -->
    <div>
        <?php if (!$viewReview): ?>
        <div class="card">
            <div class="card-body">
                <div class="empty-state" style="padding:48px">
                    <i class="bi bi-briefcase"></i>
                    <h4>Select a student</h4>
                    <p>Click any student to view their full internship details and update the status.</p>
                </div>
            </div>
        </div>
        <?php else: ?>

        <!-- Student Info -->
        <div class="card mb-3">
            <div class="card-header">
                <div style="flex:1">
                    <div style="font-size:15px;font-weight:700"><?= e($viewReview['student_name']) ?></div>
                    <div style="font-size:12px;color:var(--text-muted)">
                        <?= e($viewReview['reg_number']) ?>
                        &middot; <?= e($viewReview['campus_name']) ?>
                        &middot; <?= e($viewReview['dept_name']) ?>
                    </div>
                </div>
                <?= statusBadge($viewReview['status']) ?>
            </div>
        </div>

        <!-- Institution Details -->
        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title">
                    <i class="bi bi-building"></i> Institution Details
                </div>
            </div>
            <div class="card-body">
                <div class="info-grid">
                    <span class="info-key">Institution:</span>
                    <span class="info-val" style="font-weight:700;color:var(--primary)">
                        <?= e($viewReview['institution_name']) ?>
                    </span>
                    <span class="info-key">District:</span>
                    <span class="info-val"><?= e($viewReview['district']) ?></span>
                    <span class="info-key">Sector:</span>
                    <span class="info-val"><?= e($viewReview['sector']) ?></span>
                    <?php if ($viewReview['cell']): ?>
                    <span class="info-key">Cell:</span>
                    <span class="info-val"><?= e($viewReview['cell']) ?></span>
                    <?php endif; ?>
                    <?php if ($viewReview['village']): ?>
                    <span class="info-key">Village:</span>
                    <span class="info-val"><?= e($viewReview['village']) ?></span>
                    <?php endif; ?>
                    <span class="info-key">Start Date:</span>
                    <span class="info-val"><?= fdate($viewReview['start_date'], 'd F Y') ?></span>
                    <span class="info-key">End Date:</span>
                    <span class="info-val"><?= fdate($viewReview['end_date'], 'd F Y') ?></span>
                    <span class="info-key">Duration:</span>
                    <span class="info-val">
                        <?php
                        $start = new DateTime($viewReview['start_date']);
                        $end   = new DateTime($viewReview['end_date']);
                        $diff  = $start->diff($end);
                        echo $diff->days . ' days (' . $diff->m . ' month' . ($diff->m != 1 ? 's' : '') . ')';
                        ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Host Supervisor -->
        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title">
                    <i class="bi bi-person-badge"></i> Host Institution Supervisor
                </div>
            </div>
            <div class="card-body">
                <div class="info-grid">
                    <span class="info-key">Name:</span>
                    <span class="info-val" style="font-weight:600">
                        <?= e($viewReview['host_supervisor_name']) ?>
                    </span>
                    <span class="info-key">Phone:</span>
                    <span class="info-val">
                        <a href="tel:<?= e($viewReview['host_supervisor_phone']) ?>"
                           style="color:var(--accent)">
                            <?= e($viewReview['host_supervisor_phone']) ?>
                        </a>
                    </span>
                    <?php if ($viewReview['host_supervisor_email']): ?>
                    <span class="info-key">Email:</span>
                    <span class="info-val">
                        <a href="mailto:<?= e($viewReview['host_supervisor_email']) ?>"
                           style="color:var(--accent)">
                            <?= e($viewReview['host_supervisor_email']) ?>
                        </a>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Previous note -->
        <?php if ($viewReview['supervisor_note']): ?>
        <div class="alert alert-info mb-3">
            <i class="bi bi-sticky"></i>
            <div>
                <strong>Your previous note:</strong><br>
                <?= nl2br(e($viewReview['supervisor_note'])) ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Update form -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-pencil"></i> Update Status &amp; Add Note</div>
            </div>
            <div class="card-body">
                <form method="POST">
                    <?= csrfInput() ?>
                    <input type="hidden" name="review_id" value="<?= $viewReview['id'] ?>">

                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-control">
                            <option value="submitted" <?= $viewReview['status'] === 'submitted' ? 'selected' : '' ?>>
                                Submitted — Not yet visited
                            </option>
                            <option value="visited" <?= $viewReview['status'] === 'visited' ? 'selected' : '' ?>>
                                Visited — You have visited the student
                            </option>
                            <option value="completed" <?= $viewReview['status'] === 'completed' ? 'selected' : '' ?>>
                                Completed — Internship fully done
                            </option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Visit Note / Comment</label>
                        <textarea name="supervisor_note" class="form-control" rows="4"
                                  placeholder="Add your visit notes, observations, or any comments for the student…"><?= e($viewReview['supervisor_note'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg"></i> Save Update
                    </button>
                </form>
            </div>
        </div>

        <?php endif; ?>
    </div>

</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>