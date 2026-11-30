<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/helpers.php';

if (isLoggedIn()) {
    header('Location: ' . dashboardUrl());
} else {
    header('Location: ' . APP_URL . '/auth/login.php');
}
exit;
