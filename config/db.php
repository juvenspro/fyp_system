<?php
// ============================================================
// Database Configuration
// FYP Monitoring System — UNILAK
// ============================================================

define('DB_HOST',    getenv('DB_HOST') ?: '127.0.0.1');
define('DB_USER',    getenv('DB_USER') ?: '');
define('DB_PASS',    getenv('DB_PASS') ?: '');
define('DB_NAME',    getenv('DB_NAME') ?: 'fyp_system');
define('DB_CHARSET', 'utf8mb4');

// Application Settings
define('APP_NAME',   'FYP Monitor');
define('APP_URL',    getenv('APP_URL') ?: '');
define('UPLOAD_DIR', __DIR__ . '/../assets/uploads/');
define('UPLOAD_URL', APP_URL . '/assets/uploads/');
define('MAX_FILE_SIZE', 20 * 1024 * 1024); // 20MB

// Allowed file types
define('ALLOWED_DOC_TYPES', ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip']);
define('ALLOWED_IMG_TYPES', ['jpg', 'jpeg', 'png', 'gif']);

// Session lifetime
define('SESSION_LIFETIME', 7200); // 2 hours

// Default student password
define('DEFAULT_STUDENT_PASSWORD', getenv('DEFAULT_STUDENT_PASSWORD') ?: '');

// ============================================================
// Database Class — Singleton PDO
// ============================================================
class Database {
    private static $instance = null;
    private $conn;

    private function __construct() {
        try {
            $this->conn = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            die('
                <div style="font-family:sans-serif;padding:40px;background:#fff0f0;border:1px solid #e00;
                            border-radius:8px;max-width:600px;margin:40px auto;">
                    <h2 style="color:#c00;margin:0 0 12px">Database Connection Failed</h2>
                    <p>Could not connect to the database. Please check your XAMPP settings.</p>
                    <code style="background:#fee;padding:8px;display:block;border-radius:4px">'
                    . htmlspecialchars($e->getMessage()) .
                    '</code>
                    <p style="margin-top:12px;color:#666">
                        Make sure: 1) XAMPP MySQL is running
                        2) Database <strong>fyp_system</strong> exists
                        3) Credentials in config/db.php are correct
                    </p>
                </div>
            ');
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->conn;
    }

    // Return all rows
    public function fetchAll($sql, $params = []) {
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Return single row
    public function fetchOne($sql, $params = []) {
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }

    // INSERT / UPDATE / DELETE
    public function execute($sql, $params = []) {
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute($params);
    }

    // Last inserted ID
    public function lastInsertId() {
        return $this->conn->lastInsertId();
    }

    // Count / scalar
    public function count($sql, $params = []) {
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    // Transactions
    public function beginTransaction() {
        return $this->conn->beginTransaction();
    }

    public function commit() {
        return $this->conn->commit();
    }

    public function rollback() {
        return $this->conn->rollBack();
    }
}

// Shorthand global function
function db() {
    return Database::getInstance();
}