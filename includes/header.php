<?php
// ============================================================
// includes/header.php
// Shared layout: sidebar + topbar for all roles
// Expected vars before include: $pageTitle, $activePage
// ============================================================
if (!defined('APP_URL')) {
    require_once dirname(__DIR__) . '/config/db.php';
    require_once dirname(__DIR__) . '/config/session.php';
    require_once dirname(__DIR__) . '/config/helpers.php';
}
requireLogin();

$user   = currentUser();
$unread = unreadNotifications();
$role   = currentUserRole();

// ============================================================
// NAV ITEMS PER ROLE
// ============================================================
$navItems = [];

switch ($role) {

    case 'admin':
        $navItems = [
            'Management' => [
                ['icon' => 'bi-speedometer2',      'label' => 'Dashboard',          'url' => APP_URL . '/admin/dashboard.php'],
                ['icon' => 'bi-geo-alt',            'label' => 'Campuses',           'url' => APP_URL . '/admin/campus.php'],
                ['icon' => 'bi-bank',               'label' => 'Faculties',          'url' => APP_URL . '/admin/faculty.php'],
                ['icon' => 'bi-diagram-3',          'label' => 'Departments',        'url' => APP_URL . '/admin/departments.php'],
                ['icon' => 'bi-people',             'label' => 'Users',              'url' => APP_URL . '/admin/users.php'],
                ['icon' => 'bi-calendar3',          'label' => 'Academic Sessions',  'url' => APP_URL . '/admin/sessions.php'],
            ],
            'System' => [
                ['icon' => 'bi-clock-history',     'label' => 'Activity Logs',      'url' => APP_URL . '/admin/logs.php'],
                ['icon' => 'bi-gear',              'label' => 'Settings',           'url' => APP_URL . '/admin/settings.php'],
            ],
        ];
        break;

    case 'hod':
        $navItems = [
            'Main' => [
                ['icon' => 'bi-speedometer2',      'label' => 'Dashboard',          'url' => APP_URL . '/hod/dashboard.php'],
            ],
            'Students' => [
                ['icon' => 'bi-person-plus',       'label' => 'Assign Students',    'url' => APP_URL . '/hod/assign.php'],
                ['icon' => 'bi-book',              'label' => 'Book Submissions',   'url' => APP_URL . '/hod/book_submissions.php'],
            ],
            'Panel' => [
                ['icon' => 'bi-people',            'label' => 'Schedule Panel',     'url' => APP_URL . '/hod/panels.php'],
                ['icon' => 'bi-clipboard-data',    'label' => 'Panel Reports',      'url' => APP_URL . '/hod/reports.php'],
            ],
            'System' => [
                ['icon' => 'bi-bell',              'label' => 'Notifications',      'url' => APP_URL . '/notifications.php'],
            ],
        ];
        break;

    case 'supervisor':
        $navItems = [
            'Main' => [
                ['icon' => 'bi-speedometer2',      'label' => 'Dashboard',          'url' => APP_URL . '/supervisor/dashboard.php'],
                ['icon' => 'bi-people',            'label' => 'My Students',        'url' => APP_URL . '/supervisor/my_students.php'],
            ],
            'Academic' => [
                ['icon' => 'bi-file-earmark-text', 'label' => 'Proposals',          'url' => APP_URL . '/supervisor/proposals.php'],
                ['icon' => 'bi-chat-dots',         'label' => 'Feedback',           'url' => APP_URL . '/supervisor/feedback.php'],
                ['icon' => 'bi-briefcase',         'label' => 'Internship Reviews', 'url' => APP_URL . '/supervisor/internship.php'],
                ['icon' => 'bi-easel',             'label' => 'Panel Review',       'url' => APP_URL . '/supervisor/panel_review.php'],
            ],
            'System' => [
                ['icon' => 'bi-bell',              'label' => 'Notifications',      'url' => APP_URL . '/notifications.php'],
            ],
        ];
        break;

    case 'student':
        $navItems = [
            'Main' => [
                ['icon' => 'bi-speedometer2',      'label' => 'Dashboard',          'url' => APP_URL . '/student/dashboard.php'],
                ['icon' => 'bi-file-earmark-text', 'label' => 'My Proposal',        'url' => APP_URL . '/student/proposal.php'],
            ],
            'Academic' => [
                ['icon' => 'bi-chat-dots',         'label' => 'Feedback',           'url' => APP_URL . '/student/feedback.php'],
                ['icon' => 'bi-briefcase',         'label' => 'Internship Review',  'url' => APP_URL . '/student/internship.php'],
                ['icon' => 'bi-book',              'label' => 'Book Submission',    'url' => APP_URL . '/student/book_submission.php'],
            ],
            'System' => [
                ['icon' => 'bi-bell',              'label' => 'Notifications',      'url' => APP_URL . '/notifications.php'],
            ],
        ];
        break;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'FYP Monitor') ?> — <?= e(getSetting('system_name', 'FYP Monitor')) ?></title>
    <link rel="icon" type="image/jpeg" href="<?= APP_URL ?>/assets/logo.jpg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>

<!-- ============================================================
     SIDEBAR
     ============================================================ -->
<aside class="sidebar" id="sidebar">

    <!-- Brand -->
    <div class="sidebar-brand">
        <div class="sidebar-logo">
            <i class="bi bi-mortarboard-fill"></i>
        </div>
        <div class="sidebar-brand-text">
            <div class="sidebar-brand-name"><?= e(getSetting('system_name', 'FYP Monitor')) ?></div>
            <div class="sidebar-brand-sub"><?= e(getSetting('institution_name', 'UNILAK')) ?></div>
        </div>
    </div>

    <!-- Nav -->
    <nav class="sidebar-nav">
        <?php foreach ($navItems as $groupLabel => $items): ?>
        <div class="nav-group">
            <div class="nav-group-label"><?= e($groupLabel) ?></div>
            <?php foreach ($items as $item):
                $isActive = ($activePage ?? '') === basename($item['url']);
            ?>
            <a href="<?= e($item['url']) ?>"
               class="nav-item <?= $isActive ? 'active' : '' ?>">
                <i class="bi <?= e($item['icon']) ?>"></i>
                <span><?= e($item['label']) ?></span>
                <?php if (($item['url'] === APP_URL . '/notifications.php') && $unread > 0): ?>
                <span class="nav-badge"><?= $unread ?></span>
                <?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </nav>

    <!-- User info at bottom -->
    <div class="sidebar-user">
        <div class="sidebar-user-avatar">
            <?= strtoupper(substr($user['full_name'], 0, 2)) ?>
        </div>
        <div class="sidebar-user-info">
            <div class="sidebar-user-name"><?= e(explode(' ', $user['full_name'])[0]) ?></div>
            <div class="sidebar-user-role"><?= roleLabel($role) ?></div>
        </div>
        <a href="<?= APP_URL ?>/auth/logout.php" class="sidebar-logout" title="Logout">
            <i class="bi bi-box-arrow-right"></i>
        </a>
    </div>

</aside>

<!-- ============================================================
     MAIN CONTENT AREA
     ============================================================ -->
<div class="main-wrap">

    <!-- Topbar -->
    <header class="topbar">
        <button class="sidebar-toggle" onclick="toggleSidebar()" title="Toggle sidebar">
            <i class="bi bi-list"></i>
        </button>

        <div class="topbar-title"><?= e($pageTitle ?? '') ?></div>

        <div class="topbar-right">
            <!-- Notifications bell -->
            <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon" title="Notifications">
                <i class="bi bi-bell"></i>
                <?php if ($unread > 0): ?>
                <span class="topbar-badge"><?= $unread ?></span>
                <?php endif; ?>
            </a>

            <!-- Profile -->
            <a href="<?= APP_URL ?>/profile.php" class="topbar-icon" title="My Profile">
                <i class="bi bi-person-circle"></i>
            </a>

            <!-- Role chip -->
            <div class="topbar-role">
                <i class="bi <?= roleIcon($role) ?>"></i>
                <?= roleLabel($role) ?>
            </div>
        </div>
    </header>

    <!-- Flash message -->
    <?= showFlash() ?>

    <!-- Page content starts here -->
    <main class="page-content">