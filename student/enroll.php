<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Student']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/student/courses.php');
    exit;
}
verify_csrf();

$studentId = (int)$_SESSION['user_id'];
$courseId  = (int)($_POST['course_id'] ?? 0);

$cStmt = $pdo->prepare('SELECT course_code, course_title FROM courses WHERE course_id = :cid');
$cStmt->execute([':cid' => $courseId]);
$course = $cStmt->fetch();

if (!$course) {
    set_flash('danger', 'Selected course does not exist.');
    header('Location: ' . BASE_URL . '/student/courses.php');
    exit;
}

try {
    $stmt = $pdo->prepare('INSERT INTO enrollments (student_id, course_id, status) VALUES (:sid, :cid, "enrolled")');
    $stmt->execute([':sid' => $studentId, ':cid' => $courseId]);
    notify_user(
        $pdo,
        $studentId,
        'Enrollment Confirmed: ' . $course['course_code'],
        'You have successfully enrolled in ' . $course['course_code'] . ' — ' . $course['course_title'] . '.',
        'in_app'
    );
    set_flash('success', 'Successfully enrolled in ' . $course['course_code'] . ' — ' . $course['course_title'] . '!');
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {
        set_flash('warning', 'You are already enrolled in ' . $course['course_code'] . '.');
    } else {
        set_flash('danger', 'Could not complete enrollment due to a database error.');
    }
}
header('Location: ' . BASE_URL . '/student/courses.php');
exit;
