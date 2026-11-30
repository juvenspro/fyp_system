<?php
// ============================================================
// Login Page
// FYP Monitoring System — UNILAK
// ============================================================
// LOGIC:
//   - If identifier contains '@'  → staff login (admin/hod/supervisor) by EMAIL
//   - If no '@'                   → student login by REG NUMBER
//   - Student account only works after HoD has assigned them to a supervisor
//   - On success → redirect to role dashboard
// ============================================================

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/helpers.php';

// Already logged in — send to dashboard
if (isLoggedIn()) {
    header('Location: ' . dashboardUrl());
    exit;
}

$error      = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if (empty($identifier) || empty($password)) {
        $error = 'Please enter your login credentials and password.';

    } else {

        $isStudent = isStudentLogin($identifier); // no @ = student reg number

        if ($isStudent) {
            // ------------------------------------------------
            // STUDENT LOGIN — by reg_number
            // ------------------------------------------------
            $user = db()->fetchOne(
                "SELECT u.*,
                        c.name AS campus_name,
                        d.name AS department_name
                 FROM   users u
                 LEFT JOIN campuses    c ON u.campus_id    = c.id
                 LEFT JOIN departments d ON u.department_id = d.id
                 WHERE  u.reg_number = ?
                   AND  u.role       = 'student'
                   AND  u.is_active  = 1
                 LIMIT 1",
                [$identifier]
            );

            if (!$user) {
                $error = 'Student registration number not found or account is inactive.';
                logActivity('Failed Login', 'Student reg not found: ' . $identifier);

            } elseif (!password_verify($password, $user['password'])) {
                $error = 'Incorrect password. Default password is M00dle!!';
                logActivity('Failed Login', 'Wrong password for reg: ' . $identifier);

            } else {
                // Check student is assigned to a supervisor (activated by HoD)
                $assigned = db()->count(
                    "SELECT COUNT(*) FROM student_assignments WHERE student_id = ?",
                    [$user['id']]
                );

                if (!$assigned) {
                    $error = 'Your account is not yet activated. Please wait for your Head of Department to assign you to a supervisor.';
                } else {
                    // Success — start session
                    $_SESSION['user_id']    = $user['id'];
                    $_SESSION['role']       = 'student';
                    $_SESSION['full_name']  = $user['full_name'];
                    $_SESSION['reg_number'] = $user['reg_number'];
                    $_SESSION['last_activity'] = time();

                    logActivity('Login', 'Student logged in: ' . $user['reg_number']);
                    header('Location: ' . APP_URL . '/student/dashboard.php');
                    exit;
                }
            }

        } else {
            // ------------------------------------------------
            // STAFF LOGIN — admin / hod / supervisor by EMAIL
            // ------------------------------------------------
            $user = db()->fetchOne(
                "SELECT u.*,
                        c.name AS campus_name,
                        d.name AS department_name
                 FROM   users u
                 LEFT JOIN campuses    c ON u.campus_id    = c.id
                 LEFT JOIN departments d ON u.department_id = d.id
                 WHERE  u.email      = ?
                   AND  u.role      != 'student'
                   AND  u.is_active  = 1
                 LIMIT 1",
                [$identifier]
            );

            if (!$user) {
                $error = 'Email address not found or account is inactive.';
                logActivity('Failed Login', 'Staff email not found: ' . $identifier);

            } elseif (!password_verify($password, $user['password'])) {
                $error = 'Incorrect password.';
                logActivity('Failed Login', 'Wrong password for: ' . $identifier);

            } else {
                // Success — start session
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['last_activity'] = time();

                logActivity('Login', 'User logged in: ' . $user['email']);
                header('Location: ' . dashboardUrl($user['role']));
                exit;
            }
        }
    }
}

// Timeout message
$timeoutMsg = isset($_GET['timeout']) ? 'Your session expired. Please log in again.' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= e(getSetting('system_name', 'FYP Monitor')) ?></title>
    <link rel="icon" type="image/jpeg" href="<?= APP_URL ?>/assets/logo.jpg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --primary:       #1a3a5c;
            --primary-dark:  #0f2338;
            --primary-light: #2d6a9f;
            --accent:        #3b9edd;
            --success:       #10b981;
            --danger:        #ef4444;
            --warning:       #f59e0b;
            --text-primary:  #1e293b;
            --text-muted:    #64748b;
            --border:        #e2e8f0;
            --bg:            #f1f5f9;
        }

        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: var(--bg);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            /* Subtle background pattern */
            background-image:
                radial-gradient(circle at 20% 50%, rgba(59,158,221,0.08) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(26,58,92,0.08) 0%, transparent 50%);
        }

        .login-wrapper {
            display: flex;
            width: 100%;
            max-width: 900px;
            min-height: 520px;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0,0,0,0.15);
        }

        /* ---- Left Panel ---- */
        .login-brand {
            flex: 1;
            background: linear-gradient(145deg, var(--primary-dark) 0%, var(--primary) 50%, var(--primary-light) 100%);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 48px 40px;
            color: white;
            position: relative;
            overflow: hidden;
        }

        .login-brand::before {
            content: '';
            position: absolute;
            width: 300px;
            height: 300px;
            border-radius: 50%;
            background: rgba(255,255,255,0.04);
            top: -80px;
            right: -80px;
        }

        .login-brand::after {
            content: '';
            position: absolute;
            width: 200px;
            height: 200px;
            border-radius: 50%;
            background: rgba(255,255,255,0.04);
            bottom: -60px;
            left: -60px;
        }

        .brand-logo {
            width: 100px;
            height: 100px;
            background: rgba(255,255,255,0.95);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 24px;
            border: 3px solid rgba(255,255,255,0.3);
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(0,0,0,0.15);
        }

        .brand-logo img {
            width: 90%;
            height: 90%;
            object-fit: contain;
        }

        .brand-logo i {
            font-size: 36px;
            color: white;
        }

        .brand-title {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 8px;
            text-align: center;
            letter-spacing: -0.3px;
        }

        .brand-subtitle {
            font-size: 13px;
            color: rgba(255,255,255,0.7);
            text-align: center;
            line-height: 1.6;
            margin-bottom: 40px;
        }

        .brand-roles {
            display: flex;
            flex-direction: column;
            gap: 12px;
            width: 100%;
        }

        .brand-role-item {
            display: flex;
            align-items: center;
            gap: 12px;
            background: rgba(255,255,255,0.08);
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 12.5px;
            border: 1px solid rgba(255,255,255,0.1);
        }

        .brand-role-item i {
            font-size: 16px;
            color: rgba(255,255,255,0.85);
            flex-shrink: 0;
        }

        .brand-role-item span {
            color: rgba(255,255,255,0.85);
        }

        /* ---- Right Panel ---- */
        .login-form-panel {
            flex: 1;
            background: white;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 48px 44px;
        }

        .form-title {
            font-size: 24px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 6px;
        }

        .form-subtitle {
            font-size: 13.5px;
            color: var(--text-muted);
            margin-bottom: 32px;
        }

        .alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 10px;
            padding: 12px 16px;
            color: #dc2626;
            font-size: 13px;
            margin-bottom: 20px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }

        .alert-timeout {
            background: #fffbeb;
            border: 1px solid #fed7aa;
            border-radius: 10px;
            padding: 12px 16px;
            color: #d97706;
            font-size: 13px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 7px;
        }

        .input-wrapper {
            position: relative;
        }

        .input-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 16px;
            pointer-events: none;
        }

        .form-control {
            width: 100%;
            padding: 11px 14px 11px 42px;
            border: 1.5px solid var(--border);
            border-radius: 10px;
            font-size: 14px;
            color: var(--text-primary);
            outline: none;
            transition: border-color .2s, box-shadow .2s;
            font-family: inherit;
            background: #fafafa;
        }

        .form-control:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(59,158,221,0.12);
            background: white;
        }

        .form-hint {
            font-size: 11.5px;
            color: var(--text-muted);
            margin-top: 5px;
        }

        /* Login type toggle */
        .login-type-tabs {
            display: flex;
            background: #f1f5f9;
            border-radius: 10px;
            padding: 4px;
            margin-bottom: 24px;
            gap: 4px;
        }

        .login-tab {
            flex: 1;
            padding: 9px 12px;
            border: none;
            border-radius: 7px;
            background: transparent;
            font-size: 13px;
            font-weight: 500;
            color: var(--text-muted);
            cursor: pointer;
            transition: all .2s;
            font-family: inherit;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
        }

        .login-tab.active {
            background: white;
            color: var(--primary);
            box-shadow: 0 1px 4px rgba(0,0,0,0.1);
        }

        /* Password toggle */
        .pwd-toggle {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-muted);
            font-size: 16px;
            padding: 0;
            display: flex;
        }

        .btn-login {
            width: 100%;
            padding: 13px;
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: opacity .2s, transform .1s;
            font-family: inherit;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 8px;
        }

        .btn-login:hover   { opacity: 0.92; }
        .btn-login:active  { transform: scale(0.99); }

        .login-footer {
            margin-top: 24px;
            text-align: center;
            font-size: 12px;
            color: var(--text-muted);
        }

        /* Responsive */
        @media (max-width: 680px) {
            .login-brand { display: none; }
            .login-form-panel { padding: 36px 28px; }
            .login-wrapper { border-radius: 14px; }
        }
    </style>
</head>
<body>

<div class="login-wrapper">

    <!-- Left brand panel -->
    <div class="login-brand">
        <div class="brand-logo">
            <img src="<?= APP_URL ?>/assets/logo.jpg" alt="<?= e(getSetting('system_name', 'FYP Monitor')) ?>" style="max-width:90%; max-height:90%;">
        </div>
        <div class="brand-title"><?= e(getSetting('system_name', 'FYP Monitor')) ?></div>
        <div class="brand-subtitle">
            <?= e(getSetting('institution_name', 'UNILAK')) ?><br>
            Final Year Project Monitoring System
        </div>

        <div class="brand-roles">
            <div class="brand-role-item">
                <i class="bi bi-shield-check"></i>
                <span>System Administrator — full system control</span>
            </div>
            <div class="brand-role-item">
                <i class="bi bi-building"></i>
                <span>Head of Department — manage students &amp; panels</span>
            </div>
            <div class="brand-role-item">
                <i class="bi bi-person-workspace"></i>
                <span>Supervisor — review proposals &amp; guide students</span>
            </div>
            <div class="brand-role-item">
                <i class="bi bi-mortarboard"></i>
                <span>Student — submit proposals &amp; track progress</span>
            </div>
        </div>
    </div>

    <!-- Right form panel -->
    <div class="login-form-panel">
        <div class="form-title">Welcome back</div>
        <div class="form-subtitle">Sign in to access your dashboard</div>

        <!-- Login type tabs -->
        <div class="login-type-tabs">
            <button type="button" class="login-tab active" id="tabStaff"
                    onclick="switchTab('staff')">
                <i class="bi bi-person-badge"></i> Staff Login
            </button>
            <button type="button" class="login-tab" id="tabStudent"
                    onclick="switchTab('student')">
                <i class="bi bi-mortarboard"></i> Student Login
            </button>
        </div>

        <!-- Timeout alert -->
        <?php if ($timeoutMsg): ?>
        <div class="alert-timeout">
            <i class="bi bi-clock"></i>
            <?= e($timeoutMsg) ?>
        </div>
        <?php endif; ?>

        <!-- Error alert -->
        <?php if ($error): ?>
        <div class="alert-error">
            <i class="bi bi-exclamation-triangle-fill" style="margin-top:1px;flex-shrink:0"></i>
            <span><?= e($error) ?></span>
        </div>
        <?php endif; ?>

        <!-- Login Form -->
        <form method="POST" action="" id="loginForm">
            <?= csrfInput() ?>

            <!-- Identifier field -->
            <div class="form-group">
                <label class="form-label" id="identifierLabel">Email Address</label>
                <div class="input-wrapper">
                    <i class="bi bi-envelope input-icon" id="identifierIcon"></i>
                    <input
                        type="text"
                        name="identifier"
                        id="identifierInput"
                        class="form-control"
                        placeholder="Enter your email address"
                        value="<?= e($identifier) ?>"
                        autocomplete="username"
                        required
                        autofocus
                    >
                </div>
                <div class="form-hint" id="identifierHint">
                    Admin, HoD and Supervisors log in with their email address
                </div>
            </div>

            <!-- Password field -->
            <div class="form-group">
                <label class="form-label">Password</label>
                <div class="input-wrapper">
                    <i class="bi bi-lock input-icon"></i>
                    <input
                        type="password"
                        name="password"
                        id="passwordInput"
                        class="form-control"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >
                    <button type="button" class="pwd-toggle" onclick="togglePassword()" title="Show/hide password">
                        <i class="bi bi-eye" id="eyeIcon"></i>
                    </button>
                </div>
                <div class="form-hint" id="passwordHint" style="display:none">
                    Default password for new students is <strong>M00dle!!</strong>
                </div>
            </div>

            <button type="submit" class="btn-login">
                <i class="bi bi-box-arrow-in-right"></i>
                Sign In
            </button>
        </form>

        <div class="login-footer">
            &copy; <?= date('Y') ?> <?= e(getSetting('institution_name', 'UNILAK')) ?> —
            FYP Monitoring System
        </div>
    </div>
</div>

<script>
    // --------------------------------------------------------
    // Tab switching: Staff (email) vs Student (reg number)
    // --------------------------------------------------------
    let currentTab = 'staff';

    // Auto-detect tab from last attempted identifier
    <?php if ($identifier && isStudentLogin($identifier)): ?>
    switchTab('student');
    <?php endif; ?>

    function switchTab(tab) {
        currentTab = tab;

        const staffTab   = document.getElementById('tabStaff');
        const studentTab = document.getElementById('tabStudent');
        const input      = document.getElementById('identifierInput');
        const label      = document.getElementById('identifierLabel');
        const icon       = document.getElementById('identifierIcon');
        const hint       = document.getElementById('identifierHint');
        const pwdHint    = document.getElementById('passwordHint');

        if (tab === 'staff') {
            staffTab.classList.add('active');
            studentTab.classList.remove('active');
            label.textContent       = 'Email Address';
            input.placeholder       = 'Enter your email address';
            input.type              = 'text';
            icon.className          = 'bi bi-envelope input-icon';
            hint.textContent        = 'Admin, HoD and Supervisors log in with their email address';
            pwdHint.style.display   = 'none';
        } else {
            studentTab.classList.add('active');
            staffTab.classList.remove('active');
            label.textContent       = 'Registration Number';
            input.placeholder       = 'Enter your registration number';
            input.type              = 'text';
            icon.className          = 'bi bi-person-vcard input-icon';
            hint.textContent        = 'Enter your student registration number e.g. 24UNILAK23456';
            pwdHint.style.display   = 'block';
        }

        input.value = '';
        input.focus();
    }

    // --------------------------------------------------------
    // Password show/hide toggle
    // --------------------------------------------------------
    function togglePassword() {
        const pwd  = document.getElementById('passwordInput');
        const icon = document.getElementById('eyeIcon');
        if (pwd.type === 'password') {
            pwd.type       = 'text';
            icon.className = 'bi bi-eye-slash';
        } else {
            pwd.type       = 'password';
            icon.className = 'bi bi-eye';
        }
    }

    // --------------------------------------------------------
    // Auto-detect: if user types @ switch to staff tab hint
    // --------------------------------------------------------
    document.getElementById('identifierInput').addEventListener('input', function () {
        // Only auto-switch if user hasn't manually picked a tab
    });
</script>
</body>
</html>