<?php
// Database Configuration — XAMPP MySQL (PDO with true prepared statements & auto-bootstrap)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306'); // Change to 3307 if your XAMPP MySQL runs on port 3307
define('DB_NAME', 'lms_university');
define('DB_USER', 'root');
define('DB_PASS', '');     // Default XAMPP password is empty

require_once __DIR__ . '/bootstrap.php';

try {
    $baseDsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    $pdoOpts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($baseDsn . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $pdoOpts);
    } catch (PDOException $e) {
        // Auto-create database if user deleted it or hasn't imported SQL yet
        $tmp = new PDO($baseDsn, DB_USER, DB_PASS, $pdoOpts);
        $tmp->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = new PDO($baseDsn . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $pdoOpts);
    }

    // Auto-heal if tables are missing or users table is empty (e.g., after importing schema-only SQL)
    $tblCheck = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
    if (!$tblCheck || (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        lms_seed_database($pdo, false);
    }
} catch (PDOException $e) {
    http_response_code(500);
    die('<div style="font-family:sans-serif;padding:24px;max-width:640px;margin:40px auto;border:1px solid #dc2626;border-radius:8px;background:#fef2f2;color:#991b1b;">'
        . '<h3>Database Connection Failed</h3>'
        . '<p>Make sure XAMPP <strong>MySQL</strong> is running. If your MySQL uses a non-empty password or port 3307, edit <code>config/db.php</code>.</p>'
        . '<small>Error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</small></div>');
}
