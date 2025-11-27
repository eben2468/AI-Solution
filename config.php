<?php
// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'aidfos_db');

// Session Configuration
session_start();

// Database Connection
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    die("Database Error: " . $e->getMessage());
}

// Base URL
define('BASE_URL', 'http://localhost/AI-Solution/');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('PYTHON_PATH', __DIR__ . '/src/python/');

// Currency Configuration - Ghana Cedis
define('CURRENCY_SYMBOL', '₵');
define('CURRENCY_CODE', 'GHS');
define('CURRENCY_NAME', 'Ghana Cedis');

// Helper Function - Check if user is logged in
function checkAuth() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . 'index.php');
        exit();
    }
}

// Helper Function - Sanitize input
function sanitize($data) {
    return htmlspecialchars(stripslashes(trim($data)));
}

// Helper Function - Run Python script
function runPython($scriptName, $args = []) {
    $pythonPath = 'python';
    $scriptPath = PYTHON_PATH . $scriptName;
    $argString = implode(' ', array_map('escapeshellarg', $args));
    $command = "{$pythonPath} {$scriptPath} {$argString}";
    
    $output = shell_exec($command);
    return json_decode($output, true);
}

// Helper Function - Log activity
function logActivity($user_id, $action, $details = '') {
    global $conn;
    $timestamp = date('Y-m-d H:i:s');
    $stmt = $conn->prepare("INSERT INTO system_logs (user_id, action, details, timestamp) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $user_id, $action, $details, $timestamp);
    $stmt->execute();
}
?>
