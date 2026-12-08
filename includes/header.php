<?php
$pageTitle = $pageTitle ?? 'University LMS Portal';
$role = $_SESSION['role_name'] ?? null;
$userName = $_SESSION['full_name'] ?? '';
$unread = (isset($pdo, $_SESSION['user_id'])) ? get_unread_count($pdo, (int)$_SESSION['user_id']) : 0;
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — University LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= e(BASE_URL . '/assets/css/style.css') ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark navbar-lms">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= e(BASE_URL . '/index.php') ?>">
            <span class="badge bg-info text-dark me-1">LMS</span> University Portal
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#lmsNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="lmsNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php if ($role === 'Admin'): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL . '/admin/users.php') ?>">Users &amp; RBAC</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL . '/instructor/courses.php') ?>">All Courses</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL . '/instructor/analytics.php') ?>">Analytics Dashboard</a></li>
                <?php elseif ($role === 'Instructor'): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL . '/instructor/analytics.php') ?>">Analytics &amp; Grading</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL . '/instructor/courses.php') ?>">My Courses</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL . '/instructor/quiz_create.php') ?>">+ Create Assessment</a></li>
                <?php elseif ($role === 'Student'): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL . '/student/courses.php') ?>">Course Catalog</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL . '/student/grades.php') ?>">My Grades</a></li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(BASE_URL . '/student/notifications.php') ?>">
                            Notifications
                            <?php if ($unread > 0): ?>
                                <span class="badge rounded-pill bg-warning text-dark"><?= $unread ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <?php if ($role): ?>
                    <span class="text-light small d-none d-md-inline">
                        <strong><?= e($userName) ?></strong>
                        <span class="badge bg-light text-dark ms-1"><?= e($role) ?></span>
                    </span>
                    <a href="<?= e(BASE_URL . '/logout.php') ?>" class="btn btn-outline-light btn-sm">Logout</a>
                <?php else: ?>
                    <a href="<?= e(BASE_URL . '/login.php') ?>" class="btn btn-outline-light btn-sm">Login</a>
                    <a href="<?= e(BASE_URL . '/register.php') ?>" class="btn btn-warning btn-sm fw-semibold">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
<main class="container py-4 flex-grow-1">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($flash['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
