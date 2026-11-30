<?php
// ============================================================
// Helper / Utility Functions
// FYP Monitoring System — UNILAK
// ============================================================

// ------------------------------------------------------------
// Output sanitization
// ------------------------------------------------------------

function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

// ------------------------------------------------------------
// Date & time formatting
// ------------------------------------------------------------

function fdate($date, $format = 'D, d M Y') {
    if (!$date || $date === '0000-00-00') return '—';
    return date($format, strtotime($date));
}

function fdatetime($dt, $format = 'd M Y, H:i') {
    if (!$dt || $dt === '0000-00-00 00:00:00') return '—';
    return date($format, strtotime($dt));
}

function timeAgo($dt) {
    $diff = time() - strtotime($dt);
    if ($diff < 60)     return 'just now';
    if ($diff < 3600)   return floor($diff / 60)   . ' min ago';
    if ($diff < 86400)  return floor($diff / 3600)  . ' hr ago';
    if ($diff < 604800) return floor($diff / 86400) . ' days ago';
    return fdate($dt, 'd M Y');
}

// ------------------------------------------------------------
// Status badge HTML
// ------------------------------------------------------------

function statusBadge($status) {
    $map = [
        'pending'            => ['badge-warning',  'Pending'],
        'approved'           => ['badge-success',  'Approved'],
        'rejected'           => ['badge-danger',   'Rejected'],
        'changes_requested'  => ['badge-info',     'Changes Requested'],
        'submitted'          => ['badge-info',     'Submitted'],
        'visited'            => ['badge-primary',  'Visited'],
        'completed'          => ['badge-success',  'Completed'],
        'requested'          => ['badge-warning',  'Requested'],
        'received'           => ['badge-success',  'Received'],
        'scheduled'          => ['badge-info',     'Scheduled'],
        'postponed'          => ['badge-warning',  'Postponed'],
        'waiting'            => ['badge-warning',  'Waiting'],
        'active'             => ['badge-success',  'Active'],
        'ended'              => ['badge-secondary','Ended'],
        'in_progress'        => ['badge-primary',  'In Progress'],
    ];
    $s = $map[$status] ?? ['badge-secondary', ucfirst(str_replace('_', ' ', $status))];
    return '<span class="badge ' . $s[0] . '">' . e($s[1]) . '</span>';
}

// ------------------------------------------------------------
// Role label & icon
// ------------------------------------------------------------

function roleLabel($role) {
    $map = [
        'admin'      => 'System Administrator',
        'hod'        => 'Head of Department',
        'supervisor' => 'Supervisor',
        'student'    => 'Student',
    ];
    return $map[$role] ?? ucfirst($role);
}

function roleIcon($role) {
    $icons = [
        'admin'      => 'bi-shield-check',
        'hod'        => 'bi-building',
        'supervisor' => 'bi-person-workspace',
        'student'    => 'bi-mortarboard',
    ];
    return $icons[$role] ?? 'bi-person';
}

// ------------------------------------------------------------
// File upload helper
// ------------------------------------------------------------

function uploadFile($file, $subdirectory = 'documents') {
    if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Upload error: ' . ($file['error'] ?? 'Unknown')];
    }
    if ($file['size'] > MAX_FILE_SIZE) {
        return ['success' => false, 'error' => 'File too large. Max ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB'];
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    // Determine allowed types based on subdirectory
    $allowedTypes = ALLOWED_DOC_TYPES;
    $allowedList = implode(', ', ALLOWED_DOC_TYPES);
    
    if ($subdirectory === 'avatars') {
        $allowedTypes = ALLOWED_IMG_TYPES;
        $allowedList = implode(', ', ALLOWED_IMG_TYPES);
    }
    
    if (!in_array($ext, $allowedTypes)) {
        return ['success' => false, 'error' => 'File type not allowed. Allowed: ' . $allowedList];
    }

    $dir = UPLOAD_DIR . $subdirectory . '/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $filename = uniqid() . '_' . time() . '.' . $ext;
    $dest     = $dir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['success' => false, 'error' => 'Could not save file. Check folder permissions.'];
    }

    return [
        'success'  => true,
        'filename' => $subdirectory . '/' . $filename,
        'original' => $file['name'],
    ];
}

// ------------------------------------------------------------
// File icon HTML by extension
// ------------------------------------------------------------

function fileIcon($filename) {
    $ext   = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $icons = [
        'pdf'  => 'bi-file-earmark-pdf text-danger',
        'doc'  => 'bi-file-earmark-word text-primary',
        'docx' => 'bi-file-earmark-word text-primary',
        'ppt'  => 'bi-file-earmark-ppt text-warning',
        'pptx' => 'bi-file-earmark-ppt text-warning',
        'zip'  => 'bi-file-earmark-zip text-secondary',
        'jpg'  => 'bi-file-earmark-image text-info',
        'png'  => 'bi-file-earmark-image text-info',
    ];
    return '<i class="bi ' . ($icons[$ext] ?? 'bi-file-earmark') . '"></i>';
}

// ------------------------------------------------------------
// System settings (cached)
// ------------------------------------------------------------

function getSetting($key, $default = '') {
    static $cache = [];
    if (!isset($cache[$key])) {
        $row          = db()->fetchOne(
            "SELECT setting_value FROM system_settings WHERE setting_key = ?",
            [$key]
        );
        $cache[$key]  = $row ? $row['setting_value'] : $default;
    }
    return $cache[$key];
}

// ------------------------------------------------------------
// Pagination helper
// ------------------------------------------------------------

function paginate($total, $perPage, $page, $url) {
    $pages = (int) ceil($total / $perPage);
    if ($pages <= 1) return '';

    $html = '<nav><ul class="pagination pagination-sm mb-0">';
    if ($page > 1)
        $html .= '<li class="page-item"><a class="page-link" href="' . $url . '?page=' . ($page - 1) . '">&laquo;</a></li>';

    for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) {
        $active = ($i === $page) ? ' active' : '';
        $html  .= '<li class="page-item' . $active . '"><a class="page-link" href="' . $url . '?page=' . $i . '">' . $i . '</a></li>';
    }
    if ($page < $pages)
        $html .= '<li class="page-item"><a class="page-link" href="' . $url . '?page=' . ($page + 1) . '">&raquo;</a></li>';

    $html .= '</ul></nav>';
    return $html;
}

// ------------------------------------------------------------
// Mark conversion helper
// Panel mark is out of 20, converts to /100
// ------------------------------------------------------------

function markTo100($markOutOf20) {
    return round($markOutOf20 * 5, 2);
}

function markGrade($markOutOf100) {
    if ($markOutOf100 >= 80) return ['A', 'success'];
    if ($markOutOf100 >= 70) return ['B', 'primary'];
    if ($markOutOf100 >= 60) return ['C', 'info'];
    if ($markOutOf100 >= 50) return ['D', 'warning'];
    return ['F', 'danger'];
}

// ------------------------------------------------------------
// Generate unique Jitsi room code for a student-supervisor pair
// ------------------------------------------------------------

function getOrCreateMeetingRoom($studentId, $supervisorId, $type = 'video_call') {
    // Check if an active or waiting room exists
    $existing = db()->fetchOne(
        "SELECT * FROM meeting_sessions
         WHERE student_id = ? AND supervisor_id = ?
           AND status IN ('waiting','active')
         ORDER BY created_at DESC LIMIT 1",
        [$studentId, $supervisorId]
    );

    if ($existing) return $existing;

    // Create new room
    $roomCode = 'fyp-' . strtoupper(substr(md5($studentId . $supervisorId . time()), 0, 10));
    db()->execute(
        "INSERT INTO meeting_sessions (student_id, supervisor_id, room_code, type, status)
         VALUES (?, ?, ?, ?, 'waiting')",
        [$studentId, $supervisorId, $roomCode, $type]
    );

    return db()->fetchOne(
        "SELECT * FROM meeting_sessions WHERE room_code = ?",
        [$roomCode]
    );
}

function jitsiRoomUrl($roomCode) {
    return 'https://meet.jit.si/' . $roomCode;
}

// ------------------------------------------------------------
// Student login identifier
// Students identify themselves by reg_number
// Others identify by email
// ------------------------------------------------------------

function isStudentLogin($identifier) {
    // If it contains @ it's an email (staff login)
    // Otherwise treat as reg_number (student)
    return strpos($identifier, '@') === false;
}

// ------------------------------------------------------------
// Active academic session
// ------------------------------------------------------------

function activeSession() {
    static $session = null;
    if ($session === null) {
        $session = db()->fetchOne(
            "SELECT * FROM academic_sessions WHERE is_active = 1 LIMIT 1"
        );
    }
    return $session;
}

// ------------------------------------------------------------
// Campus name by id
// ------------------------------------------------------------

function campusName($campusId) {
    $row = db()->fetchOne("SELECT name FROM campuses WHERE id = ?", [$campusId]);
    return $row ? $row['name'] : '—';
}

// ------------------------------------------------------------
// Flash message display HTML
// (call once at top of page body)
// ------------------------------------------------------------

function showFlash() {
    $flash = getFlash();
    if (!$flash) return '';

    $icons = [
        'success' => 'bi-check-circle-fill',
        'danger'  => 'bi-exclamation-triangle-fill',
        'warning' => 'bi-exclamation-circle-fill',
        'info'    => 'bi-info-circle-fill',
    ];
    $icon = $icons[$flash['type']] ?? 'bi-info-circle-fill';

    return '<div class="alert alert-' . e($flash['type']) . '">'
         . '<i class="bi ' . $icon . '"></i> '
         . e($flash['message'])
         . '</div>';
}