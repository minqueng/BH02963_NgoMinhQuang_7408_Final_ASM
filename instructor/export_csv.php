<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Instructor', 'Admin']);

$courseId = (int)($_GET['course_id'] ?? 0);
$userId   = (int)$_SESSION['user_id'];
$isAdmin  = ($_SESSION['role_name'] === 'Admin');

$cSql = $isAdmin ? 'SELECT course_code, course_title FROM courses WHERE course_id = :cid'
                 : 'SELECT course_code, course_title FROM courses WHERE course_id = :cid AND instructor_id = :iid';
$cStmt = $pdo->prepare($cSql);
$cStmt->execute($isAdmin ? [':cid' => $courseId] : [':cid' => $courseId, ':iid' => $userId]);
$course = $cStmt->fetch();

if (!$course) {
    http_response_code(403);
    die('403 Forbidden: Cannot export grades for this course.');
}

$stmt = $pdo->prepare(
    'SELECT u.full_name, u.email, a.title AS assessment, a.assignment_type, s.score, a.max_score, s.status, s.submitted_at
     FROM submissions s
     JOIN assignments a ON s.assignment_id = a.assignment_id
     JOIN users u ON s.student_id = u.user_id
     WHERE a.course_id = :cid
     ORDER BY a.assignment_id, u.full_name'
);
$stmt->execute([':cid' => $courseId]);
$rows = $stmt->fetchAll();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="LMS_Grades_' . preg_replace('/[^A-Za-z0-9_-]/', '', $course['course_code']) . '.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['Student Name', 'Email', 'Assessment', 'Type', 'Score', 'Max Score', 'Status', 'Submitted At']);
foreach ($rows as $r) {
    fputcsv($out, [$r['full_name'], $r['email'], $r['assessment'], $r['assignment_type'], $r['score'], $r['max_score'], $r['status'], $r['submitted_at']]);
}
fclose($out);
exit;
