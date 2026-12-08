<?php
require_once __DIR__ . '/config/db.php';
lms_seed_database($pdo, true);
$check = $pdo->query("SELECT password_hash FROM users WHERE email='admin@university.edu.vn'")->fetchColumn();
$ok = password_verify('Admin@123', (string)$check);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>LMS Demo Reset</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light py-5"><div class="container" style="max-width:640px;">
<div class="card shadow-sm border-<?= $ok ? 'success' : 'danger' ?>">
    <div class="card-header bg-<?= $ok ? 'success' : 'danger' ?> text-white fw-bold">
        LMS Demo Database &amp; Native PHP Bcrypt Hashes Synchronized
    </div>
    <div class="card-body">
        <p>Local XAMPP <code>password_verify('Admin@123', hash)</code> test:
            <span class="badge bg-<?= $ok ? 'success' : 'danger' ?>"><?= $ok ? 'PASSED' : 'FAILED' ?></span>
        </p>
        <ul class="small mb-3">
            <li><strong>Admin:</strong> <code>admin@university.edu.vn</code> / <code>Admin@123</code></li>
            <li><strong>Instructor:</strong> <code>loan.ntm@university.edu.vn</code> / <code>Instructor@123</code></li>
            <li><strong>Student:</strong> <code>quang.nm@university.edu.vn</code> / <code>Student@123</code></li>
            <li><strong>Locked (TC-05):</strong> <code>locked@university.edu.vn</code> / <code>Student@123</code></li>
        </ul>
        <a href="login.php" class="btn btn-primary fw-semibold">Go to Login Page</a>
    </div>
</div></div></body></html>
