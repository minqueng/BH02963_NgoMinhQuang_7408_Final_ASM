<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Instructor', 'Admin']);

$userId  = (int)$_SESSION['user_id'];
$isAdmin = ($_SESSION['role_name'] === 'Admin');

$cSql = $isAdmin ? 'SELECT course_id, course_code, course_title FROM courses ORDER BY course_code'
                 : 'SELECT course_id, course_code, course_title FROM courses WHERE instructor_id = :iid ORDER BY course_code';
$cStmt = $pdo->prepare($cSql);
$cStmt->execute($isAdmin ? [] : [':iid' => $userId]);
$courses = $cStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $courseId = (int)($_POST['course_id'] ?? 0);
    $title    = trim($_POST['title'] ?? '');
    $type     = ($_POST['assignment_type'] ?? 'assignment') === 'quiz' ? 'quiz' : 'assignment';
    $maxScore = max(1, min(100, (float)($_POST['max_score'] ?? 100)));
    $limit    = $type === 'quiz' ? max(1, (int)($_POST['time_limit_minutes'] ?? 15)) : null;
    $dueDate  = str_replace('T', ' ', trim($_POST['due_date'] ?? ''));

    // Ownership check
    if (!$isAdmin) {
        $own = $pdo->prepare('SELECT 1 FROM courses WHERE course_id = :cid AND instructor_id = :iid');
        $own->execute([':cid' => $courseId, ':iid' => $userId]);
        if (!$own->fetchColumn()) {
            http_response_code(403);
            die('403 Forbidden: You do not own the selected course.');
        }
    }

    if ($type === 'quiz') {
        $q1 = trim($_POST['q1_text'] ?? 'Which SDLC model uses 2-week Sprints?');
        $q2 = trim($_POST['q2_text'] ?? 'Which SQL clause joins two normalized tables?');
        $descPayload = json_encode([
            'instructions' => trim($_POST['instructions'] ?? 'Complete all questions before the countdown ends.'),
            'questions' => [
                [
                    'id' => 1, 'question' => $q1,
                    'options' => [
                        'A' => trim($_POST['q1_a'] ?? 'Waterfall'),
                        'B' => trim($_POST['q1_b'] ?? 'Agile Scrum'),
                        'C' => trim($_POST['q1_c'] ?? 'V-Model'),
                        'D' => trim($_POST['q1_d'] ?? 'Big-Bang'),
                    ],
                    'answer' => $_POST['q1_ans'] ?? 'B',
                ],
                [
                    'id' => 2, 'question' => $q2,
                    'options' => [
                        'A' => trim($_POST['q2_a'] ?? 'JOIN ... ON'),
                        'B' => trim($_POST['q2_b'] ?? 'DELETE FROM'),
                        'C' => trim($_POST['q2_c'] ?? 'DROP TABLE'),
                        'D' => trim($_POST['q2_d'] ?? 'TRUNCATE'),
                    ],
                    'answer' => $_POST['q2_ans'] ?? 'A',
                ],
            ]
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $descPayload = trim($_POST['instructions'] ?? 'Upload your completed assignment file (.pdf, .docx, or .zip up to 20MB).');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO assignments (course_id, title, assignment_type, description, max_score, time_limit_minutes, due_date)
         VALUES (:cid, :title, :type, :desc, :max, :lim, :due)'
    );
    $stmt->execute([
        ':cid'   => $courseId,
        ':title' => $title,
        ':type'  => $type,
        ':desc'  => $descPayload,
        ':max'   => $maxScore,
        ':lim'   => $limit,
        ':due'   => $dueDate ?: date('Y-m-d H:i:s', strtotime('+14 days')),
    ]);

    // Auto-notify all enrolled students (FR-12 / Data-Driven Trigger)
    $stList = $pdo->prepare('SELECT student_id FROM enrollments WHERE course_id = :cid');
    $stList->execute([':cid' => $courseId]);
    foreach ($stList->fetchAll(PDO::FETCH_COLUMN) as $sid) {
        notify_user($pdo, (int)$sid, 'New ' . ucfirst($type) . ': ' . $title, 'Due on ' . $dueDate . '. Open your course page to complete it.', 'email');
    }

    set_flash('success', ucfirst($type) . ' created and enrolled students notified.');
    header('Location: ' . BASE_URL . '/course_detail.php?id=' . $courseId);
    exit;
}

$selectedCourse = (int)($_GET['course_id'] ?? ($courses[0]['course_id'] ?? 0));
$pageTitle = 'Create Assessment';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3">
                <h4 class="mb-0 fw-bold" style="color:#1B365D;">Create Quiz or File Assignment</h4>
            </div>
            <div class="card-body p-4">
                <form method="POST">
                    <?= csrf_input() ?>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Target Course</label>
                            <select name="course_id" class="form-select" required>
                                <?php foreach ($courses as $c): ?>
                                    <option value="<?= (int)$c['course_id'] ?>" <?= $selectedCourse === (int)$c['course_id'] ? 'selected' : '' ?>>
                                        <?= e($c['course_code'] . ' — ' . $c['course_title']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Assessment Type</label>
                            <select name="assignment_type" id="assignType" class="form-select" onchange="toggleQuizFields()">
                                <option value="quiz">Timed Objective Quiz (Auto-Graded)</option>
                                <option value="assignment">File Upload Assignment (Manual Grading)</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Title</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g., Sprint 5 Knowledge Check Quiz" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Max Score</label>
                            <input type="number" name="max_score" class="form-control" value="100" min="1" max="100" required>
                        </div>
                        <div class="col-md-4" id="timerField">
                            <label class="form-label fw-semibold">Time Limit (Minutes)</label>
                            <input type="number" name="time_limit_minutes" class="form-control" value="15" min="1" max="180">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Due Date &amp; Time</label>
                            <input type="datetime-local" name="due_date" class="form-control" value="<?= date('Y-m-d\TH:i', strtotime('+7 days')) ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Instructions</label>
                        <textarea name="instructions" class="form-control" rows="2">Read each question carefully before submitting.</textarea>
                    </div>

                    <div id="quizBuilder" class="bg-light p-3 rounded border mb-3">
                        <h6 class="fw-bold text-primary mb-3">Quiz Questions (Multiple Choice)</h6>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Question 1</label>
                            <input type="text" name="q1_text" class="form-control form-control-sm mb-2" value="Which SDLC model delivers working software increments in 2-week Sprints?">
                            <div class="row g-2">
                                <div class="col-6"><input type="text" name="q1_a" class="form-control form-control-sm" value="Waterfall"></div>
                                <div class="col-6"><input type="text" name="q1_b" class="form-control form-control-sm" value="Agile Scrum"></div>
                                <div class="col-6"><input type="text" name="q1_c" class="form-control form-control-sm" value="V-Model"></div>
                                <div class="col-6"><input type="text" name="q1_d" class="form-control form-control-sm" value="Spiral"></div>
                            </div>
                            <div class="mt-2 small">Correct Answer:
                                <select name="q1_ans" class="form-select form-select-sm d-inline-block w-auto ms-1">
                                    <option value="A">A</option><option value="B" selected>B</option><option value="C">C</option><option value="D">D</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="form-label small fw-semibold">Question 2</label>
                            <input type="text" name="q2_text" class="form-control form-control-sm mb-2" value="Which PHP function securely verifies bcrypt password hashes?">
                            <div class="row g-2">
                                <div class="col-6"><input type="text" name="q2_a" class="form-control form-control-sm" value="password_verify()"></div>
                                <div class="col-6"><input type="text" name="q2_b" class="form-control form-control-sm" value="md5()"></div>
                                <div class="col-6"><input type="text" name="q2_c" class="form-control form-control-sm" value="base64_decode()"></div>
                                <div class="col-6"><input type="text" name="q2_d" class="form-control form-control-sm" value="sha1()"></div>
                            </div>
                            <div class="mt-2 small">Correct Answer:
                                <select name="q2_ans" class="form-select form-select-sm d-inline-block w-auto ms-1">
                                    <option value="A" selected>A</option><option value="B">B</option><option value="C">C</option><option value="D">D</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-lms-teal fw-semibold py-2">Publish Assessment &amp; Notify Students</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
function toggleQuizFields() {
    const isQuiz = document.getElementById('assignType').value === 'quiz';
    document.getElementById('timerField').style.display = isQuiz ? 'block' : 'none';
    document.getElementById('quizBuilder').style.display = isQuiz ? 'block' : 'none';
}
toggleQuizFields();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
