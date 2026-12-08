<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Instructor', 'Admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/instructor/analytics.php');
    exit;
}
verify_csrf();

$submissionId = (int)($_POST['submission_id'] ?? 0);
$score        = (float)($_POST['score'] ?? -1);
$feedback     = trim($_POST['feedback'] ?? '');
$userId       = (int)$_SESSION['user_id'];
$isAdmin      = ($_SESSION['role_name'] === 'Admin');

// Peer Code Review Security Fix (ASM 2 Section XIII): Enforce course ownership to prevent IDOR!
$sql = 'SELECT s.submission_id, s.student_id, a.title AS assign_title, a.max_score, c.course_id, c.instructor_id
        FROM submissions s
        JOIN assignments a ON s.assignment_id = a.assignment_id
        JOIN courses c ON a.course_id = c.course_id
        WHERE s.submission_id = :subid';
$params = [':subid' => $submissionId];
if (!$isAdmin) {
    $sql .= ' AND c.instructor_id = :iid';
    $params[':iid'] = $userId;
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(403);
    die('403 Forbidden: Submission not found or you are not authorized to grade this course.');
}

if ($score < 0 || $score > (float)$row['max_score']) {
    set_flash('danger', 'Score must be between 0 and ' . $row['max_score'] . '.');
    header('Location: ' . BASE_URL . '/instructor/analytics.php?course_id=' . (int)$row['course_id']);
    exit;
}

$up = $pdo->prepare(
    'UPDATE submissions SET score = :sc, feedback = :fb, status = "graded", graded_at = NOW()
     WHERE submission_id = :subid'
);
$up->execute([':sc' => $score, ':fb' => $feedback, ':subid' => $submissionId]);

notify_user(
    $pdo,
    (int)$row['student_id'],
    'Grade Published: ' . $row['assign_title'],
    'Your instructor recorded a score of ' . $score . ' / ' . $row['max_score'] . '. Feedback: ' . ($feedback ?: 'None'),
    'in_app'
);

set_flash('success', 'Grade saved (' . $score . '/' . $row['max_score'] . ') and student notified automatically.');
header('Location: ' . BASE_URL . '/instructor/analytics.php?course_id=' . (int)$row['course_id']);
exit;
