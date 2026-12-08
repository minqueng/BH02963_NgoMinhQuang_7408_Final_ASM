<?php
require_once __DIR__ . '/includes/auth_middleware.php';
if (!empty($_SESSION['role_name'])) {
    switch ($_SESSION['role_name']) {
        case 'Admin':
            header('Location: ' . BASE_URL . '/admin/users.php');
            exit;
        case 'Instructor':
            header('Location: ' . BASE_URL . '/instructor/analytics.php');
            exit;
        case 'Student':
            header('Location: ' . BASE_URL . '/student/courses.php');
            exit;
    }
}
header('Location: ' . BASE_URL . '/login.php');
exit;
