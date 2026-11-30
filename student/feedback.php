<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('student');
$pageTitle  = 'Feedback & Meetings';
$activePage = 'feedback.php';

$uid   = currentUserId();
$error = '';

// Load supervisor assignment
$assignment = db()->fetchOne(
    "SELECT sa.*, sup.full_name AS supervisor_name,
            sup.email AS supervisor_email, sup.phone AS supervisor_phone,
            c.name AS campus_name, d.name AS dept_name
     FROM student_assignments sa
     JOIN users sup ON sa.supervisor_id = sup.id
     JOIN campuses c ON sa.campus_id = c.id
     JOIN departments d ON sa.department_id = d.id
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

$supId = $assignment['supervisor_id'];

// Handle POST — send message
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } else {
        $message  = trim($_POST['message'] ?? '');
        $filePath = null;

        if (!empty($_FILES['attachment']['name'])) {
            $up = uploadFile($_FILES['attachment'], 'feedback');
            if (!$up['success']) {
                $error = $up['error'];
            } else {
                $filePath = $up['filename'];
            }
        }

        if (!$error) {
            if (empty($message) && !$filePath) {
                $error = 'Please write a message or attach a file.';
            } else {
                db()->execute(
                    "INSERT INTO feedback
                        (student_id, supervisor_id, sender_id, message, attachment)
                     VALUES (?, ?, ?, ?, ?)",
                    [$uid, $supId, $uid, $message ?: '[File attachment]', $filePath]
                );
                // Notify supervisor
                createNotification(
                    $supId,
                    'New Message from ' . currentUserName(),
                    substr($message, 0, 80) . (strlen($message) > 80 ? '…' : ''),
                    APP_URL . '/supervisor/feedback.php?student_id=' . $uid
                );
                header('Location: ' . APP_URL . '/student/feedback.php');
                exit;
            }
        }
    }
}

// Mark supervisor messages as read
db()->execute(
    "UPDATE feedback SET is_read = 1
     WHERE student_id = ? AND supervisor_id = ? AND sender_id = ?",
    [$uid, $supId, $supId]
);

// Load conversation
$messages = db()->fetchAll(
    "SELECT f.*, u.full_name AS sender_name, u.role AS sender_role
     FROM feedback f
     JOIN users u ON f.sender_id = u.id
     WHERE f.student_id = ? AND f.supervisor_id = ?
     ORDER BY f.sent_at ASC",
    [$uid, $supId]
);

// Active meeting session
$activeMeeting = db()->fetchOne(
    "SELECT * FROM meeting_sessions
     WHERE student_id = ? AND supervisor_id = ? AND status IN ('waiting','active')
     ORDER BY created_at DESC LIMIT 1",
    [$uid, $supId]
);

// Past sessions (last 5)
$pastSessions = db()->fetchAll(
    "SELECT * FROM meeting_sessions
     WHERE student_id = ? AND supervisor_id = ? AND status = 'ended'
     ORDER BY ended_at DESC LIMIT 5",
    [$uid, $supId]
);

require_once dirname(__DIR__) . '/includes/header.php';
$user = currentUser();
?>

<div class="page-header">
    <h1><i class="bi bi-chat-dots" style="color:var(--primary-light)"></i> Feedback &amp; Meetings</h1>
    <p>Exchange messages with your supervisor and join video or screen sharing sessions.</p>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Active meeting banner -->
<?php if ($activeMeeting): ?>
<div style="background:linear-gradient(135deg,var(--success),#059669);border-radius:var(--radius);
            padding:16px 20px;margin-bottom:20px;
            box-shadow:0 4px 20px rgba(16,185,129,.35);
            display:flex;align-items:center;gap:16px">
    <div style="width:48px;height:48px;border-radius:12px;background:rgba(255,255,255,.2);
                display:flex;align-items:center;justify-content:center;flex-shrink:0">
        <i class="bi bi-<?= $activeMeeting['type'] === 'video_call' ? 'camera-video' : 'display' ?>"
           style="font-size:22px;color:white"></i>
    </div>
    <div style="flex:1">
        <div style="font-size:15px;font-weight:700;color:white">
            <?= $activeMeeting['type'] === 'video_call' ? 'Video Call' : 'Screen Share' ?> is ready!
        </div>
        <div style="font-size:13px;color:rgba(255,255,255,.85)">
            <?= e($assignment['supervisor_name']) ?> has started a session — join now
        </div>
        <div style="font-size:11px;color:rgba(255,255,255,.6);margin-top:2px">
            Room: <?= e($activeMeeting['room_code']) ?>
        </div>
    </div>
    <a href="<?= e(jitsiRoomUrl($activeMeeting['room_code'])) ?>"
       target="_blank"
       style="background:white;color:var(--success);padding:12px 24px;
              border-radius:10px;font-size:14px;font-weight:700;
              text-decoration:none;display:flex;align-items:center;gap:8px;
              flex-shrink:0;box-shadow:0 2px 8px rgba(0,0,0,.15)">
        <i class="bi bi-box-arrow-up-right"></i> Join Now
    </a>
</div>
<?php endif; ?>

<div class="grid grid-2" style="align-items:start">

    <!-- Supervisor info + session history -->
    <div style="display:flex;flex-direction:column;gap:16px">

        <!-- Supervisor card -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-person-workspace"></i> My Supervisor</div>
            </div>
            <div class="card-body">
                <div style="display:flex;align-items:center;gap:14px;margin-bottom:16px">
                    <div style="width:50px;height:50px;border-radius:50%;background:var(--primary);
                                color:white;display:flex;align-items:center;justify-content:center;
                                font-size:16px;font-weight:700;flex-shrink:0">
                        <?= strtoupper(substr($assignment['supervisor_name'], 0, 2)) ?>
                    </div>
                    <div>
                        <div style="font-size:15px;font-weight:700">
                            <?= e($assignment['supervisor_name']) ?>
                        </div>
                        <div style="font-size:12px;color:var(--text-muted)">
                            <?= e($assignment['dept_name']) ?> &middot; <?= e($assignment['campus_name']) ?>
                        </div>
                        <?php if ($assignment['supervisor_email']): ?>
                        <div style="font-size:12px;margin-top:2px">
                            <a href="mailto:<?= e($assignment['supervisor_email']) ?>"
                               style="color:var(--accent)">
                                <?= e($assignment['supervisor_email']) ?>
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Session info -->
                <div style="background:var(--border-light);border-radius:var(--radius);padding:14px">
                    <div style="font-size:12px;font-weight:700;text-transform:uppercase;
                                letter-spacing:.5px;color:var(--text-muted);margin-bottom:10px">
                        Online Sessions
                    </div>
                    <p style="font-size:12.5px;color:var(--text-secondary);margin-bottom:12px">
                        Your supervisor can start a <strong>Video Call</strong> or
                        <strong>Screen Share</strong> session from their portal.
                        When they do, a banner will appear here and you will receive a notification.
                    </p>
                    <?php if ($activeMeeting): ?>
                    <a href="<?= e(jitsiRoomUrl($activeMeeting['room_code'])) ?>"
                       target="_blank" class="btn btn-success" style="width:100%;justify-content:center">
                        <i class="bi bi-camera-video"></i> Join Active Session
                    </a>
                    <?php else: ?>
                    <div style="display:flex;align-items:center;gap:8px;
                                font-size:12.5px;color:var(--text-muted)">
                        <div style="width:8px;height:8px;border-radius:50%;
                                    background:var(--text-muted)"></div>
                        No active session right now
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Session history -->
        <?php if (!empty($pastSessions)): ?>
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-clock-history"></i> Past Sessions</div>
            </div>
            <div class="card-body" style="padding:0">
                <?php foreach ($pastSessions as $s): ?>
                <div style="display:flex;align-items:center;gap:10px;padding:10px 16px;
                            border-bottom:1px solid var(--border-light)">
                    <i class="bi bi-<?= $s['type'] === 'video_call' ? 'camera-video' : 'display' ?>"
                       style="color:var(--text-muted);font-size:15px;flex-shrink:0"></i>
                    <div style="flex:1">
                        <div style="font-size:12.5px;font-weight:600">
                            <?= $s['type'] === 'video_call' ? 'Video Call' : 'Screen Share' ?>
                        </div>
                        <div style="font-size:11.5px;color:var(--text-muted)">
                            <?= fdatetime($s['started_at']) ?>
                            <?php if ($s['ended_at'] && $s['started_at']): ?>
                            &mdash;
                            <?php
                            $dur = (strtotime($s['ended_at']) - strtotime($s['started_at'])) / 60;
                            echo round($dur) . ' min';
                            ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="badge badge-secondary">Ended</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <!-- Chat area -->
    <div style="display:flex;flex-direction:column;gap:16px">

        <!-- Messages -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-chat"></i> Conversation</div>
                <span style="font-size:12px;color:var(--text-muted)">
                    <?= count($messages) ?> message<?= count($messages) != 1 ? 's' : '' ?>
                </span>
            </div>
            <div class="card-body" id="chatBox"
                 style="min-height:320px;max-height:500px;overflow-y:auto;
                        display:flex;flex-direction:column;gap:14px">

                <?php if (empty($messages)): ?>
                <div class="empty-state" style="padding:48px">
                    <i class="bi bi-chat"></i>
                    <h4>No messages yet</h4>
                    <p>Start a conversation with your supervisor below.</p>
                </div>
                <?php else: ?>
                <?php foreach ($messages as $msg): ?>
                <?php $isMe = $msg['sender_id'] == $uid; ?>
                <div style="display:flex;<?= $isMe ? 'flex-direction:row-reverse' : '' ?>;
                            gap:8px;align-items:flex-end">
                    <!-- Avatar -->
                    <div style="width:32px;height:32px;border-radius:50%;flex-shrink:0;
                                background:<?= $isMe ? 'var(--accent)' : 'var(--primary)' ?>;
                                color:white;display:flex;align-items:center;justify-content:center;
                                font-size:10px;font-weight:700">
                        <?= $isMe ? strtoupper(substr($user['full_name'], 0, 2)) : strtoupper(substr($assignment['supervisor_name'], 0, 2)) ?>
                    </div>

                    <!-- Bubble -->
                    <div style="max-width:72%">
                        <div style="padding:10px 14px;
                                    border-radius:<?= $isMe ? '14px 14px 4px 14px' : '14px 14px 14px 4px' ?>;
                                    background:<?= $isMe ? 'var(--accent)' : 'var(--border-light)' ?>;
                                    color:<?= $isMe ? 'white' : 'var(--text-primary)' ?>;
                                    font-size:13.5px;line-height:1.55">
                            <?= nl2br(e($msg['message'])) ?>
                            <?php if ($msg['attachment']): ?>
                            <div style="margin-top:8px;padding-top:8px;
                                        border-top:1px solid <?= $isMe ? 'rgba(255,255,255,.3)' : 'var(--border)' ?>">
                                <a href="<?= e(UPLOAD_URL . $msg['attachment']) ?>"
                                   target="_blank"
                                   style="color:<?= $isMe ? 'rgba(255,255,255,.9)' : 'var(--accent)' ?>;
                                          font-size:12.5px;text-decoration:none;
                                          display:flex;align-items:center;gap:5px">
                                    <?= fileIcon($msg['attachment']) ?> Download attachment
                                </a>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div style="font-size:10.5px;color:var(--text-muted);margin-top:3px;
                                    text-align:<?= $isMe ? 'right' : 'left' ?>;padding:0 4px">
                            <?= timeAgo($msg['sent_at']) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Send message form -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-pencil"></i> Send Message</div>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrfInput() ?>
                    <div class="form-group">
                        <textarea name="message" class="form-control"
                                  rows="4"
                                  placeholder="Write your message to <?= e($assignment['supervisor_name']) ?>…"
                                  id="msgInput"
                                  onkeydown="if(event.ctrlKey&&event.key==='Enter'){this.form.submit()}"></textarea>
                        <div class="form-hint">Ctrl+Enter to send quickly</div>
                    </div>

                    <!-- Attachment -->
                    <div class="form-group">
                        <label class="form-label">Attach File (optional)</label>
                        <div class="file-drop" style="padding:16px">
                            <input type="file" name="attachment"
                                   accept=".pdf,.doc,.docx,.zip,.ppt,.pptx"
                                   onchange="document.getElementById('attachName').textContent=this.files[0]?.name||''">
                            <i class="bi bi-paperclip" style="font-size:20px"></i>
                            <p style="margin:4px 0 0">Click to attach a file</p>
                            <span class="file-name">PDF, DOC, DOCX, ZIP, PPT (max 20MB)</span>
                        </div>
                        <div id="attachName" style="font-size:12px;color:var(--accent);margin-top:4px;font-weight:600"></div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center">
                        <i class="bi bi-send"></i> Send Message
                    </button>
                </form>
            </div>
        </div>

    </div>
</div>

<script>
// Auto scroll chat to bottom on load
const chatBox = document.getElementById('chatBox');
if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;

// Poll for new meeting sessions every 30 seconds
// If a new active session appears, reload to show banner
<?php if (!$activeMeeting): ?>
setInterval(function() {
    fetch('<?= APP_URL ?>/student/check_session.php?t=' + Date.now())
        .then(r => r.json())
        .then(data => {
            if (data.active) {
                window.location.reload();
            }
        })
        .catch(() => {});
}, 30000);
<?php endif; ?>
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>