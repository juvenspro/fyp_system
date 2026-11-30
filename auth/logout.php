<?php
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

logActivity('Logout', 'User logged out');
session_unset();
session_destroy();
header('Location: ' . APP_URL . '/auth/login.php');
exit;
