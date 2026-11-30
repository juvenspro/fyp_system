<?php
// ============================================================
// AJAX endpoint — check if there's an active meeting session
// Called by student/feedback.php every 30 seconds
// Returns JSON: { active: true/false, room_code: "..." }
// ============================================================
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

header('Content-Type: application/json');

if (!isLoggedIn() || currentUserRole() !== 'student') {
    echo json_encode(['active' => false]);
    exit;
}

$uid = currentUserId();

$session = db()->fetchOne(
    "SELECT room_code, type FROM meeting_sessions
     WHERE student_id = ? AND status IN ('waiting','active')
     ORDER BY created_at DESC LIMIT 1",
    [$uid]
);

echo json_encode([
    'active'    => (bool)$session,
    'room_code' => $session['room_code'] ?? null,
    'type'      => $session['type']      ?? null,
]);