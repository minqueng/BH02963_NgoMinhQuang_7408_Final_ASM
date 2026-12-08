<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Compute base URL dynamically so the prototype works in /lms or any htdocs subfolder
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$baseUrl = preg_replace('#/(admin|instructor|student)$#', '', rtrim($scriptDir, '/'));
if (!defined('BASE_URL')) {
    define('BASE_URL', $baseUrl);
}

// Session inactivity timeout (30 minutes — matches Classical FSM S2: Session Expired)
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
    session_unset();
    session_destroy();
    header('Location: ' . BASE_URL . '/login.php?expired=1');
    exit;
}
$_SESSION['last_activity'] = time();

// XSS-safe output helper (NFR-04)
function e($str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

// CSRF Protection helpers (NFR-04 / TC-21)
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_input(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('<div style="font-family:sans-serif;padding:30px;max-width:600px;margin:40px auto;border:1px solid #b91c1c;border-radius:8px;background:#fef2f2;color:#991b1b;">'
            . '<h3>403 Forbidden — Invalid CSRF Token</h3>'
            . '<p>Security check failed. Please go back, refresh the form, and try again.</p>'
            . '<a href="' . e(BASE_URL . '/index.php') . '">Return Home</a></div>');
    }
}

// Flash message helpers
function set_flash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function get_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

// Authentication & Server-Side RBAC Middleware (FR-02 / TC-04)
function require_login(): void {
    if (empty($_SESSION['user_id']) || empty($_SESSION['role_name'])) {
        set_flash('warning', 'Please sign in to access that page.');
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

function require_role(array $allowedRoles): void {
    require_login();
    if (!in_array($_SESSION['role_name'], $allowedRoles, true)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>403 Forbidden — RBAC Blocked</title>'
            . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
            . '<body class="bg-light d-flex align-items-center min-vh-100"><div class="container" style="max-width:560px;">'
            . '<div class="card border-danger shadow-sm"><div class="card-header bg-danger text-white fw-bold">403 Forbidden — Role-Based Access Control</div>'
            . '<div class="card-body"><p class="mb-2">Your current role (<strong>' . e($_SESSION['role_name']) . '</strong>) is not authorized to access this endpoint.</p>'
            . '<p class="text-muted small mb-3">Allowed role(s): ' . e(implode(', ', $allowedRoles)) . '.</p>'
            . '<a class="btn btn-primary btn-sm" href="' . e(BASE_URL . '/index.php') . '">Return to My Dashboard</a></div></div></div></body></html>';
        exit;
    }
}

// Data-driven notification writer (FR-12)
function notify_user(PDO $pdo, int $userId, string $title, string $message, string $channel = 'in_app'): void {
    $stmt = $pdo->prepare('INSERT INTO notifications (user_id, title, message, channel) VALUES (:uid, :title, :msg, :ch)');
    $stmt->execute([
        ':uid'   => $userId,
        ':title' => $title,
        ':msg'   => $message,
        ':ch'    => $channel,
    ]);
}

// Unread notification counter for navbar badge
function get_unread_count(PDO $pdo, int $userId): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0');
    $stmt->execute([':uid' => $userId]);
    return (int)$stmt->fetchColumn();
}

// Secure upload validation (R03 / TC-14 / Pseudocode 2)
function validate_and_save_upload(array $file, array $allowedMimes, string $destDir, int $maxBytes = 20971520): array {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed or no file selected.'];
    }
    if ($file['size'] <= 0 || $file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => 'File size must be between 1 byte and 20 MB.'];
    }
    $origExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $blockedExts = ['php', 'phtml', 'php3', 'php4', 'php5', 'phar', 'exe', 'sh', 'bat', 'js', 'html', 'htm'];
    if (in_array($origExt, $blockedExts, true)) {
        error_log('[LMS-R03-SECURITY] Blocked executable upload attempt: ' . $file['name']);
        return ['ok' => false, 'error' => 'Invalid file type: executable or script files are not permitted.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $realMime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMimes[$realMime])) {
        error_log('[LMS-R03-SECURITY] Disallowed MIME type: ' . $realMime . ' for file ' . $file['name']);
        return ['ok' => false, 'error' => 'Invalid file format (detected MIME: ' . $realMime . '). Allowed: ' . implode(', ', array_unique(array_values($allowedMimes))) . '.'];
    }

    $safeExt = $allowedMimes[$realMime];
    $uuidName = bin2hex(random_bytes(12)) . '.' . $safeExt;
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }
    $targetPath = rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR . $uuidName;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ['ok' => false, 'error' => 'Server failed to store the uploaded file.'];
    }
    return [
        'ok'       => true,
        'filename' => $uuidName,
        'ext'      => $safeExt,
        'size_kb'  => max(1, (int)ceil($file['size'] / 1024)),
    ];
}
