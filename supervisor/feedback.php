<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

requireRole('supervisor');
$pageTitle  = 'Feedback & Meetings';
$activePage = 'feedback.php';

$supId      = currentUserId();
$error      = '';
$activeStudentId = (int)($_GET['student_id'] ?? 0);

// Handle POST — send message
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form.';
    } else {
        $postAction = $_POST['post_action'] ?? '';

        if ($postAction === 'send_message') {
            $studentId = (int)$_POST['student_id'];
            $message   = trim($_POST['message'] ?? '');

            // Verify student is assigned to this supervisor
            $assigned = db()->count(
                "SELECT COUNT(*) FROM student_assignments
                 WHERE student_id = ? AND supervisor_id = ?",
                [$studentId, $supId]
            );

            if (!$assigned) {
                $error = 'Student not found.';
            } elseif (empty($message)) {
                $error = 'Message cannot be empty.';
            } else {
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
                    db()->execute(
                        "INSERT INTO feedback (student_id, supervisor_id, sender_id, message, attachment)
                         VALUES (?, ?, ?, ?, ?)",
                        [$studentId, $supId, $supId, $message, $filePath]
                    );
                    createNotification(
                        $studentId,
                        'New Message from Supervisor',
                        substr($message, 0, 80) . (strlen($message) > 80 ? '…' : ''),
                        APP_URL . '/student/feedback.php'
                    );
                    header("Location: " . APP_URL . "/supervisor/feedback.php?student_id=$studentId");
                    exit;
                }
            }

        } elseif ($postAction === 'start_session') {
            $studentId = (int)$_POST['student_id'];
            $type      = in_array($_POST['session_type'] ?? '', ['video_call','screen_share'])
                         ? $_POST['session_type'] : 'video_call';

            $assigned = db()->count(
                "SELECT COUNT(*) FROM student_assignments
                 WHERE student_id = ? AND supervisor_id = ?",
                [$studentId, $supId]
            );

            if ($assigned) {
                // End any existing active session first
                db()->execute(
                    "UPDATE meeting_sessions
                     SET status = 'ended', ended_at = NOW()
                     WHERE student_id = ? AND supervisor_id = ? AND status IN ('waiting','active')",
                    [$studentId, $supId]
                );
                $room = getOrCreateMeetingRoom($studentId, $supId, $type);
                // Mark as active
                db()->execute(
                    "UPDATE meeting_sessions SET status = 'active', started_at = NOW()
                     WHERE id = ?",
                    [$room['id']]
                );
                // Notify student
                $typeLabel = $type === 'video_call' ? 'Video Call' : 'Screen Share';
                createNotification(
                    $studentId,
                    "Supervisor Started a $typeLabel",
                    "Your supervisor has started a $typeLabel session. Join now.",
                    APP_URL . '/student/feedback.php'
                );
                // Redirect to the Jitsi room
                header("Location: " . jitsiRoomUrl($room['room_code']));
                exit;
            }
        }
    }
}

// All students with conversation history (or all assigned)
$students = db()->fetchAll(
    "SELECT u.id, u.full_name, u.reg_number,
            c.name AS campus_name,
            (SELECT COUNT(*) FROM feedback f
             WHERE f.student_id = u.id AND f.supervisor_id = ?
               AND f.sender_id = u.id AND f.is_read = 0) AS unread,
            (SELECT sent_at FROM feedback f2
             WHERE f2.student_id = u.id AND f2.supervisor_id = ?
             ORDER BY f2.sent_at DESC LIMIT 1) AS last_msg
     FROM student_assignments sa
     JOIN users u ON sa.student_id = u.id
     JOIN campuses c ON sa.campus_id = c.id
     WHERE sa.supervisor_id = ?
     ORDER BY unread DESC, last_msg DESC, u.full_name",
    [$supId, $supId, $supId]
);

// Load conversation if student selected
$activeStudent = null;
$messages      = [];
$activeSession = null;

if ($activeStudentId) {
    $activeStudent = db()->fetchOne(
        "SELECT u.*, c.name AS campus_name, d.name AS dept_name
         FROM users u
         JOIN student_assignments sa ON sa.student_id = u.id
         JOIN campuses c ON sa.campus_id = c.id
         JOIN departments d ON sa.department_id = d.id
         WHERE u.id = ? AND sa.supervisor_id = ?",
        [$activeStudentId, $supId]
    );

    if ($activeStudent) {
        // Mark student messages as read
        db()->execute(
            "UPDATE feedback SET is_read = 1
             WHERE student_id = ? AND supervisor_id = ? AND sender_id = ?",
            [$activeStudentId, $supId, $activeStudentId]
        );

        $messages = db()->fetchAll(
            "SELECT f.*, u.full_name AS sender_name
             FROM feedback f JOIN users u ON f.sender_id = u.id
             WHERE f.student_id = ? AND f.supervisor_id = ?
             ORDER BY f.sent_at ASC",
            [$activeStudentId, $supId]
        );

        $activeSession = db()->fetchOne(
            "SELECT * FROM meeting_sessions
             WHERE student_id = ? AND supervisor_id = ? AND status IN ('waiting','active')
             ORDER BY created_at DESC LIMIT 1",
            [$activeStudentId, $supId]
        );
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-chat-dots" style="color:var(--primary-light)"></i> Feedback &amp; Meetings</h1>
    <p>Message your students and start video or screen sharing sessions.</p>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:280px 1fr;gap:20px;align-items:start">

    <!-- Student List -->
    <div class="card" style="position:sticky;top:76px">
        <div class="card-header">
            <div class="card-title"><i class="bi bi-people"></i> Students</div>
        </div>
        <?php if (empty($students)): ?>
        <div class="card-body">
            <div class="empty-state" style="padding:24px">
                <i class="bi bi-people"></i>
                <p>No students assigned yet.</p>
            </div>
        </div>
        <?php else: ?>
        <div style="overflow-y:auto;max-height:65vh">
            <?php foreach ($students as $s): ?>
            <?php $isActive = $activeStudentId == $s['id']; ?>
            <a href="?student_id=<?= $s['id'] ?>"
               style="display:flex;align-items:center;gap:10px;padding:11px 14px;
                      border-bottom:1px solid var(--border-light);text-decoration:none;
                      background:<?= $isActive ? 'var(--accent-light)' : 'white' ?>;
                      transition:background .15s">
                <div style="width:36px;height:36px;border-radius:50%;flex-shrink:0;
                            background:<?= $isActive ? 'var(--primary)' : 'var(--border-light)' ?>;
                            color:<?= $isActive ? 'white' : 'var(--text-muted)' ?>;
                            display:flex;align-items:center;justify-content:center;
                            font-size:11px;font-weight:700;position:relative">
                    <?= strtoupper(substr($s['full_name'], 0, 2)) ?>
                    <?php if ($s['unread'] > 0): ?>
                    <span style="position:absolute;top:-2px;right:-2px;
                                 background:var(--danger);color:white;
                                 font-size:9px;font-weight:700;width:14px;height:14px;
                                 border-radius:50%;display:flex;align-items:center;justify-content:center">
                        <?= $s['unread'] ?>
                    </span>
                    <?php endif; ?>
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-size:13px;font-weight:<?= $s['unread'] > 0 ? '700' : '600' ?>;
                                color:var(--text-primary);white-space:nowrap;
                                overflow:hidden;text-overflow:ellipsis">
                        <?= e($s['full_name']) ?>
                    </div>
                    <div style="font-size:11px;color:var(--text-muted)">
                        <?= e($s['reg_number']) ?> &middot; <?= e($s['campus_name']) ?>
                    </div>
                    <?php if ($s['last_msg']): ?>
                    <div style="font-size:10.5px;color:var(--text-muted);margin-top:1px">
                        <?= timeAgo($s['last_msg']) ?>
                    </div>
                    <?php endif; ?>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Chat Area -->
    <div>
        <?php if (!$activeStudent): ?>
        <div class="card">
            <div class="card-body">
                <div class="empty-state" style="padding:80px 24px">
                    <i class="bi bi-chat-dots"></i>
                    <h4>Select a student</h4>
                    <p>Choose a student from the list to start a conversation or launch a meeting session.</p>
                </div>
            </div>
        </div>

        <?php else: ?>

        <!-- Chat header -->
        <div class="card mb-3">
            <div style="padding:14px 18px;display:flex;align-items:center;gap:14px">
                <div style="width:42px;height:42px;border-radius:50%;background:var(--primary);
                            color:white;display:flex;align-items:center;justify-content:center;
                            font-size:14px;font-weight:700;flex-shrink:0">
                    <?= strtoupper(substr($activeStudent['full_name'], 0, 2)) ?>
                </div>
                <div style="flex:1">
                    <div style="font-size:15px;font-weight:700"><?= e($activeStudent['full_name']) ?></div>
                    <div style="font-size:12px;color:var(--text-muted)">
                        <?= e($activeStudent['reg_number']) ?>
                        &middot; <?= e($activeStudent['campus_name']) ?>
                        &middot; <?= e($activeStudent['dept_name']) ?>
                    </div>
                </div>

                <!-- Start session buttons -->
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <form method="POST" style="display:inline">
                        <?= csrfInput() ?>
                        <input type="hidden" name="post_action"   value="start_session">
                        <input type="hidden" name="student_id"    value="<?= $activeStudent['id'] ?>">
                        <input type="hidden" name="session_type"  value="video_call">
                        <button type="submit"
                                class="btn btn-sm btn-success"
                                title="Start video call — opens in Jitsi Meet"
                                onclick="return confirm('Start a video call with <?= e(addslashes($activeStudent['full_name'])) ?>?\n\nThis will open Jitsi Meet in a new tab and notify the student.')">
                            <i class="bi bi-camera-video"></i> Video Call
                        </button>
                    </form>
                    <form method="POST" style="display:inline">
                        <?= csrfInput() ?>
                        <input type="hidden" name="post_action"   value="start_session">
                        <input type="hidden" name="student_id"    value="<?= $activeStudent['id'] ?>">
                        <input type="hidden" name="session_type"  value="screen_share">
                        <button type="submit"
                                class="btn btn-sm btn-accent"
                                style="background:var(--info);color:white"
                                title="Start screen share session"
                                onclick="return confirm('Start a screen share session with <?= e(addslashes($activeStudent['full_name'])) ?>?\n\nThis will open Jitsi Meet in a new tab and notify the student.')">
                            <i class="bi bi-display"></i> Screen Share
                        </button>
                    </form>
                </div>
            </div>

            <?php if ($activeSession): ?>
            <div style="padding:10px 18px;background:var(--success-light);
                        border-top:1px solid #a7f3d0;display:flex;align-items:center;gap:10px">
                <span class="badge badge-success" style="animation:pulse 1.5s infinite">
                    <i class="bi bi-circle-fill" style="font-size:8px"></i> Session Active
                </span>
                <span style="font-size:13px;color:var(--success)">
                    <?= $activeSession['type'] === 'video_call' ? 'Video Call' : 'Screen Share' ?> in progress
                </span>
                <a href="<?= e(jitsiRoomUrl($activeSession['room_code'])) ?>"
                   target="_blank" class="btn btn-sm btn-success" style="margin-left:auto">
                    <i class="bi bi-box-arrow-up-right"></i> Rejoin
                </a>
            </div>
            <?php endif; ?>
        </div>

        <!-- Messages -->
        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title"><i class="bi bi-chat"></i> Conversation</div>
                <span style="font-size:12px;color:var(--text-muted)">
                    <?= count($messages) ?> message<?= count($messages) != 1 ? 's' : '' ?>
                </span>
            </div>
            <div class="card-body" id="chatBox"
                 style="min-height:300px;max-height:480px;overflow-y:auto;
                        display:flex;flex-direction:column;gap:12px">

                <?php if (empty($messages)): ?>
                <div class="empty-state" style="padding:40px">
                    <i class="bi bi-chat"></i>
                    <h4>No messages yet</h4>
                    <p>Start the conversation below.</p>
                </div>
                <?php else: ?>
                <?php foreach ($messages as $msg): ?>
                <?php $isMe = $msg['sender_id'] == $supId; ?>
                <div style="display:flex;<?= $isMe ? 'flex-direction:row-reverse' : '' ?>;
                            gap:8px;align-items:flex-end">
                    <div style="width:30px;height:30px;border-radius:50%;flex-shrink:0;
                                background:<?= $isMe ? 'var(--primary)' : 'var(--accent)' ?>;
                                color:white;display:flex;align-items:center;justify-content:center;
                                font-size:10px;font-weight:700">
                        <?= $isMe ? 'ME' : strtoupper(substr($msg['sender_name'], 0, 2)) ?>
                    </div>
                    <div style="max-width:70%">
                        <div style="padding:10px 14px;border-radius:<?= $isMe ? '14px 14px 4px 14px' : '14px 14px 14px 4px' ?>;
                                    background:<?= $isMe ? 'var(--primary)' : 'var(--border-light)' ?>;
                                    color:<?= $isMe ? 'white' : 'var(--text-primary)' ?>;
                                    font-size:13.5px;line-height:1.5">
                            <?= nl2br(e($msg['message'])) ?>
                            <?php if ($msg['attachment']): ?>
                            <div style="margin-top:6px;padding-top:6px;
                                        border-top:1px solid <?= $isMe ? 'rgba(255,255,255,.3)' : 'var(--border)' ?>">
                                <a href="<?= e(UPLOAD_URL . $msg['attachment']) ?>"
                                   target="_blank"
                                   style="color:<?= $isMe ? 'rgba(255,255,255,.85)' : 'var(--accent)' ?>;
                                          font-size:12px;text-decoration:none;
                                          display:flex;align-items:center;gap:5px">
                                    <?= fileIcon($msg['attachment']) ?>
                                    View Attachment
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
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrfInput() ?>
                    <input type="hidden" name="post_action" value="send_message">
                    <input type="hidden" name="student_id"  value="<?= $activeStudent['id'] ?>">
                    <div style="display:flex;gap:10px;align-items:flex-end">
                        <div style="flex:1">
                            <textarea name="message" class="form-control"
                                      rows="3" placeholder="Write a message to <?= e($activeStudent['full_name']) ?>…"
                                      required id="msgInput"
                                      onkeydown="if(event.ctrlKey&&event.key==='Enter'){this.form.submit()}"></textarea>
                            <div class="form-hint">Ctrl+Enter to send quickly</div>
                        </div>
                        <div style="display:flex;flex-direction:column;gap:6px">
                            <label class="btn btn-sm btn-secondary" style="cursor:pointer;margin:0"
                                   title="Attach a file">
                                <i class="bi bi-paperclip"></i>
                                <input type="file" name="attachment" style="display:none"
                                       accept=".pdf,.doc,.docx,.zip,.ppt,.pptx"
                                       onchange="document.getElementById('fileName').textContent=this.files[0]?.name||''">
                            </label>
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bi bi-send"></i> Send
                            </button>
                        </div>
                    </div>
                    <div id="fileName" style="font-size:11.5px;color:var(--text-muted);margin-top:4px"></div>
                </form>
            </div>
        </div>

        <?php endif; ?>
    </div>
</div>

<style>
@keyframes pulse {
    0%, 100% { opacity: 1; }
    50%       { opacity: .5; }
}
</style>

<script>
// Auto scroll chat to bottom
const chatBox = document.getElementById('chatBox');
if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>