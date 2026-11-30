<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('hod');
$pageTitle  = 'Book Submissions';
$activePage = 'book_submissions.php';

$hodId    = currentUserId();
$deptIds  = hodDepartmentIds($hodId);
$campusId = hodCampusId($hodId);
$session  = activeSession();
$error    = '';

if (empty($deptIds)) {
    require_once dirname(__DIR__) . '/includes/header.php';
    echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> No department assigned.</div>';
    require_once dirname(__DIR__) . '/includes/footer.php';
    exit;
}

$deptPlaceholders = implode(',', array_fill(0, count($deptIds), '?'));

// ============================================================
// Handle POST — HoD confirms hard copy received
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } else {
        $submissionId = (int)($_POST['submission_id'] ?? 0);

        $sub = db()->fetchOne(
            "SELECT bs.*, sa.department_id, sa.campus_id
             FROM book_submissions bs
             JOIN student_assignments sa ON sa.student_id = bs.student_id
             WHERE bs.id = ?",
            [$submissionId]
        );

        if (!$sub || !in_array($sub['department_id'], $deptIds) || $sub['campus_id'] != $campusId) {
            $error = 'Submission not found or access denied.';
        } else {
            db()->execute(
                "UPDATE book_submissions
                 SET status = 'received', hod_id = ?, received_at = NOW()
                 WHERE id = ?",
                [$hodId, $submissionId]
            );

            // Notify student
            createNotification(
                $sub['student_id'],
                'Hard Copy Received',
                'Your HoD has confirmed receipt of your hard copy submission. You are now on the panel waiting list.',
                APP_URL . '/student/dashboard.php'
            );

            logActivity('Confirm Book Submission', "Confirmed book submission ID $submissionId");
            redirect(APP_URL . '/hod/book_submissions.php', 'Hard copy receipt confirmed. Student moved to panel waiting list.');
        }
    }
}

// ============================================================
// Load submissions
// ============================================================
$filterStatus = $_GET['status'] ?? 'requested';

$submissions = db()->fetchAll(
    "SELECT bs.*,
            u.full_name AS student_name, u.reg_number,
            sup.full_name AS supervisor_name,
            d.name AS dept_name
     FROM book_submissions bs
     JOIN users u   ON bs.student_id    = u.id
     JOIN users sup ON bs.supervisor_id = sup.id
     JOIN student_assignments sa ON sa.student_id = bs.student_id
     JOIN departments d ON sa.department_id = d.id
     WHERE sa.department_id IN ($deptPlaceholders)
       AND sa.campus_id = ?
       AND bs.status = ?
     ORDER BY bs.requested_at DESC",
    array_merge($deptIds, [$campusId, $filterStatus])
);

// Counts for tabs
$pendingCount  = db()->count(
    "SELECT COUNT(*) FROM book_submissions bs
     JOIN student_assignments sa ON sa.student_id = bs.student_id
     WHERE sa.department_id IN ($deptPlaceholders)
       AND sa.campus_id = ? AND bs.status = 'requested'",
    array_merge($deptIds, [$campusId])
);
$receivedCount = db()->count(
    "SELECT COUNT(*) FROM book_submissions bs
     JOIN student_assignments sa ON sa.student_id = bs.student_id
     WHERE sa.department_id IN ($deptPlaceholders)
       AND sa.campus_id = ? AND bs.status = 'received'",
    array_merge($deptIds, [$campusId])
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-book" style="color:var(--primary-light)"></i> Book Submissions</h1>
    <p>Students notify you when their hard copy thesis is ready. Confirm receipt here to move them to the panel waiting list.</p>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- How it works -->
<div class="alert alert-info mb-3">
    <i class="bi bi-info-circle"></i>
    <div>
        <strong>How it works:</strong>
        Student logs in → clicks "Book Submission" → you receive the physical hard copy →
        confirm receipt here → student appears on the panel waiting list.
    </div>
</div>

<!-- Status tabs -->
<div style="display:flex;gap:8px;margin-bottom:16px">
    <a href="?status=requested"
       class="btn btn-sm <?= $filterStatus === 'requested' ? 'btn-primary' : 'btn-secondary' ?>">
        <i class="bi bi-hourglass-split"></i>
        Pending Receipt
        <?php if ($pendingCount): ?>
        <span style="background:var(--danger);color:white;font-size:10px;font-weight:700;
                     padding:1px 6px;border-radius:10px;margin-left:4px"><?= $pendingCount ?></span>
        <?php endif; ?>
    </a>
    <a href="?status=received"
       class="btn btn-sm <?= $filterStatus === 'received' ? 'btn-primary' : 'btn-secondary' ?>">
        <i class="bi bi-check-circle"></i>
        Confirmed Received
        <span style="background:rgba(255,255,255,.25);color:<?= $filterStatus === 'received' ? 'white' : 'var(--text-muted)' ?>;
                     font-size:10px;font-weight:700;padding:1px 6px;border-radius:10px;margin-left:4px">
            <?= $receivedCount ?>
        </span>
    </a>
</div>

<!-- Submissions -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="bi bi-list-ul"></i>
            <?= $filterStatus === 'requested' ? 'Awaiting Confirmation' : 'Confirmed Received' ?>
            (<?= count($submissions) ?>)
        </div>
    </div>

    <?php if (empty($submissions)): ?>
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-book"></i>
            <h4>
                <?= $filterStatus === 'requested'
                    ? 'No pending submissions'
                    : 'No confirmed submissions yet' ?>
            </h4>
            <p>
                <?= $filterStatus === 'requested'
                    ? 'When students request hard copy submission, they will appear here.'
                    : 'Confirmed submissions will appear here.' ?>
            </p>
        </div>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Student</th>
                    <th>Reg Number</th>
                    <th>Department</th>
                    <th>Supervisor</th>
                    <th>Requested</th>
                    <?php if ($filterStatus === 'requested'): ?>
                    <th>Student Note</th>
                    <th>Action</th>
                    <?php else: ?>
                    <th>Confirmed</th>
                    <th>Status</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($submissions as $i => $sub): ?>
                <tr>
                    <td style="color:var(--text-muted)"><?= $i + 1 ?></td>
                    <td>
                        <div style="font-weight:600"><?= e($sub['student_name']) ?></div>
                    </td>
                    <td><span class="badge badge-secondary"><?= e($sub['reg_number']) ?></span></td>
                    <td style="font-size:12.5px"><?= e($sub['dept_name']) ?></td>
                    <td style="font-size:12.5px"><?= e($sub['supervisor_name']) ?></td>
                    <td style="font-size:12px;color:var(--text-muted)"><?= fdatetime($sub['requested_at']) ?></td>

                    <?php if ($filterStatus === 'requested'): ?>
                    <td style="font-size:12.5px;max-width:200px">
                        <?= $sub['student_note'] ? e($sub['student_note']) : '<span style="color:var(--text-muted)">—</span>' ?>
                    </td>
                    <td>
                        <form method="POST" style="display:inline"
                              onsubmit="return confirm('Confirm you have received the hard copy from <?= e(addslashes($sub['student_name'])) ?>?')">
                            <?= csrfInput() ?>
                            <input type="hidden" name="submission_id" value="<?= $sub['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-success">
                                <i class="bi bi-check-circle"></i> Confirm Receipt
                            </button>
                        </form>
                    </td>

                    <?php else: ?>
                    <td style="font-size:12px;color:var(--success);font-weight:600">
                        <?= fdatetime($sub['received_at']) ?>
                    </td>
                    <td><?= statusBadge('received') ?></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Panel Waiting List -->
<?php
$waitingList = db()->fetchAll(
    "SELECT u.full_name, u.reg_number,
            sup.full_name AS supervisor_name,
            d.name AS dept_name,
            bs.received_at,
            -- Check if already in a panel
            (SELECT COUNT(*) FROM panel_students ps
             JOIN panel_presentations pp ON ps.presentation_id = pp.id
             WHERE ps.student_id = u.id AND pp.status = 'scheduled') AS in_panel
     FROM book_submissions bs
     JOIN users u ON bs.student_id = u.id
     JOIN student_assignments sa ON sa.student_id = u.id
     JOIN users sup ON sa.supervisor_id = sup.id
     JOIN departments d ON sa.department_id = d.id
     WHERE sa.department_id IN ($deptPlaceholders)
       AND sa.campus_id = ?
       AND bs.status = 'received'
     ORDER BY bs.received_at ASC",
    array_merge($deptIds, [$campusId])
);
?>

<?php if (!empty($waitingList)): ?>
<div class="card" style="margin-top:24px">
    <div class="card-header">
        <div class="card-title">
            <i class="bi bi-list-ol"></i> Panel Waiting List
        </div>
        <a href="<?= APP_URL ?>/hod/panels.php" class="btn btn-sm btn-primary">
            <i class="bi bi-people"></i> Schedule Panel
        </a>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Queue</th>
                    <th>Student</th>
                    <th>Reg Number</th>
                    <th>Department</th>
                    <th>Supervisor</th>
                    <th>Book Received</th>
                    <th>Panel Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($waitingList as $i => $w): ?>
                <tr>
                    <td>
                        <div style="width:28px;height:28px;background:var(--primary);color:white;
                                    border-radius:50%;display:flex;align-items:center;
                                    justify-content:center;font-size:12px;font-weight:700">
                            <?= $i + 1 ?>
                        </div>
                    </td>
                    <td style="font-weight:600"><?= e($w['full_name']) ?></td>
                    <td><span class="badge badge-secondary"><?= e($w['reg_number']) ?></span></td>
                    <td style="font-size:12.5px"><?= e($w['dept_name']) ?></td>
                    <td style="font-size:12.5px"><?= e($w['supervisor_name']) ?></td>
                    <td style="font-size:12px;color:var(--text-muted)"><?= fdatetime($w['received_at']) ?></td>
                    <td>
                        <?php if ($w['in_panel'] > 0): ?>
                        <span class="badge badge-success"><i class="bi bi-check"></i> Panel Scheduled</span>
                        <?php else: ?>
                        <span class="badge badge-warning">Waiting for Panel</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>