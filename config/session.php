<?php
// ============================================================
// Session & Authentication Helper
// FYP Monitoring System — UNILAK
// ============================================================
// LOGIN LOGIC:
//   - admin, hod, supervisor  → login with EMAIL + password
//   - student                 → login with REG_NUMBER + password
//   - student account is only active after HoD assigns them
// ============================================================

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

// ------------------------------------------------------------
// Core auth checks
// ------------------------------------------------------------

function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . '/auth/login.php');
        exit;
    }
    // Session timeout
    if (isset($_SESSION['last_activity']) &&
        (time() - $_SESSION['last_activity'] > SESSION_LIFETIME)) {
        session_unset();
        session_destroy();
        header('Location: ' . APP_URL . '/auth/login.php?timeout=1');
        exit;
    }
    $_SESSION['last_activity'] = time();
}

function requireRole($roles) {
    requireLogin();
    $roles = is_array($roles) ? $roles : [$roles];
    if (!in_array($_SESSION['role'], $roles)) {
        header('Location: ' . dashboardUrl() . '?error=unauthorized');
        exit;
    }
}

// ------------------------------------------------------------
// Current user helpers
// ------------------------------------------------------------

function currentUser() {
    if (!isLoggedIn()) return null;
    static $user = null;
    if ($user === null) {
        $user = db()->fetchOne(
            "SELECT u.*,
                    c.name  AS campus_name,
                    d.name  AS department_name,
                    f.name  AS faculty_name
             FROM   users u
             LEFT JOIN campuses    c ON u.campus_id    = c.id
             LEFT JOIN departments d ON u.department_id = d.id
             LEFT JOIN faculties   f ON d.faculty_id    = f.id
             WHERE  u.id = ?",
            [$_SESSION['user_id']]
        );
    }
    return $user;
}

function currentUserId()   { return $_SESSION['user_id']   ?? null; }
function currentUserRole() { return $_SESSION['role']       ?? null; }
function currentUserName() { return $_SESSION['full_name']  ?? 'User'; }

function hasRole($roles) {
    $roles = is_array($roles) ? $roles : [$roles];
    return in_array(currentUserRole(), $roles);
}

// ------------------------------------------------------------
// Role-based dashboard URL
// ------------------------------------------------------------

function dashboardUrl($role = null) {
    $role = $role ?? currentUserRole();
    $map  = [
        'admin'      => APP_URL . '/admin/dashboard.php',
        'hod'        => APP_URL . '/hod/dashboard.php',
        'supervisor' => APP_URL . '/supervisor/dashboard.php',
        'student'    => APP_URL . '/student/dashboard.php',
    ];
    return $map[$role] ?? APP_URL . '/auth/login.php';
}

// ------------------------------------------------------------
// Flash messages
// ------------------------------------------------------------

function setFlash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash() {
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

// ------------------------------------------------------------
// CSRF Protection
// ------------------------------------------------------------

function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf($token) {
    return isset($_SESSION['csrf_token']) &&
           hash_equals($_SESSION['csrf_token'], (string)$token);
}

function csrfInput() {
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}

// ------------------------------------------------------------
// Redirect helper
// ------------------------------------------------------------

function redirect($url, $message = null, $type = 'success') {
    if ($message) setFlash($type, $message);
    header("Location: $url");
    exit;
}

// ------------------------------------------------------------
// Notifications
// ------------------------------------------------------------

function createNotification($userId, $title, $message, $link = null) {
    db()->execute(
        "INSERT INTO notifications (user_id, title, message, link)
         VALUES (?, ?, ?, ?)",
        [$userId, $title, $message, $link]
    );
}

function unreadNotifications($userId = null) {
    $userId = $userId ?? currentUserId();
    return db()->count(
        "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0",
        [$userId]
    );
}

// ------------------------------------------------------------
// Activity log
// ------------------------------------------------------------

function logActivity($action, $description = null) {
    db()->execute(
        "INSERT INTO activity_logs (user_id, action, description, ip_address)
         VALUES (?, ?, ?, ?)",
        [currentUserId(), $action, $description, $_SERVER['REMOTE_ADDR'] ?? '']
    );
}

// ------------------------------------------------------------
// HoD scope helpers
// HoD is scoped to his campus — fetch his departments
// ------------------------------------------------------------

function hodDepartments($hodId = null) {
    $hodId = $hodId ?? currentUserId();
    return db()->fetchAll(
        "SELECT hd.*, d.name AS dept_name, d.code AS dept_code,
                c.name AS campus_name
         FROM   hod_departments hd
         JOIN   departments d ON hd.department_id = d.id
         JOIN   campuses    c ON hd.campus_id     = c.id
         WHERE  hd.hod_id = ?",
        [$hodId]
    );
}

function hodCampusId($hodId = null) {
    $hodId = $hodId ?? currentUserId();
    $row   = db()->fetchOne(
        "SELECT campus_id FROM hod_departments WHERE hod_id = ? LIMIT 1",
        [$hodId]
    );
    return $row ? $row['campus_id'] : null;
}

function hodDepartmentIds($hodId = null) {
    $hodId = $hodId ?? currentUserId();
    $rows  = db()->fetchAll(
        "SELECT department_id FROM hod_departments WHERE hod_id = ?",
        [$hodId]
    );
    return array_column($rows, 'department_id');
}

// ------------------------------------------------------------
// Supervisor scope helpers
// ------------------------------------------------------------

function supervisorDepartmentIds($supId = null) {
    $supId = $supId ?? currentUserId();
    $rows  = db()->fetchAll(
        "SELECT department_id FROM supervisor_departments WHERE supervisor_id = ?",
        [$supId]
    );
    return array_column($rows, 'department_id');
}