<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Student']);

$studentId = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare(
    'SELECT c.course_code, c.course_title, a.title AS assign_title, a.assignment_type, a.max_score,
            s.score, s.feedback, s.status, s.submitted_at
     FROM submissions s
     JOIN assignments a ON s.assignment_id = a.assignment_id
     JOIN courses c ON a.course_id = c.course_id
     WHERE s.student_id = :sid
     ORDER BY s.submitted_at DESC'
);
$stmt->execute([':sid' => $studentId]);
$grades = $stmt->fetchAll();

$pageTitle = 'My Grades';
require_once __DIR__ . '/../includes/header.php';
?>
<h3 class="fw-bold mb-3" style="color:#1B365D;">My Personal Gradebook</h3>
<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>Course</th><th>Assessment</th><th>Type</th><th>Score</th><th>Status</th><th>Instructor Feedback</th></tr>
            </thead>
            <tbody>
            <?php foreach ($grades as $g): ?>
                <tr>
                    <td><span class="badge bg-primary"><?= e($g['course_code']) ?></span> <?= e($g['course_title']) ?></td>
                    <td class="fw-semibold"><?= e($g['assign_title']) ?></td>
                    <td class="text-uppercase small"><?= e($g['assignment_type']) ?></td>
                    <td class="fw-bold"><?= $g['score'] !== null ? e($g['score'] . ' / ' . $g['max_score']) : 'Pending' ?></td>
                    <td><span class="badge bg-<?= $g['status'] === 'graded' ? 'success' : 'warning text-dark' ?>"><?= e(ucfirst($g['status'])) ?></span></td>
                    <td class="small text-muted"><?= e($g['feedback'] ?? 'Awaiting review') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$grades): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No graded assessments yet. Open an enrolled course to take the Midterm Quiz!</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
