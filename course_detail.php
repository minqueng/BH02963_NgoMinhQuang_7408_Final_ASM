<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_middleware.php';
require_login();

$courseId = (int)($_GET['id'] ?? 0);
$userId   = (int)$_SESSION['user_id'];
$role     = $_SESSION['role_name'];

$cStmt = $pdo->prepare(
    'SELECT c.*, u.full_name AS instructor_name
     FROM courses c JOIN users u ON c.instructor_id = u.user_id
     WHERE c.course_id = :cid'
);
$cStmt->execute([':cid' => $courseId]);
$course = $cStmt->fetch();

if (!$course) {
    set_flash('danger', 'Course not found.');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// Strict Server-Side Access Check: Students must be enrolled; Instructors must own course (Admin has full access)
$canManage = ($role === 'Admin') || ($role === 'Instructor' && (int)$course['instructor_id'] === $userId);
if ($role === 'Student') {
    $eStmt = $pdo->prepare('SELECT 1 FROM enrollments WHERE student_id = :sid AND course_id = :cid');
    $eStmt->execute([':sid' => $userId, ':cid' => $courseId]);
    if (!$eStmt->fetchColumn()) {
        set_flash('warning', 'You must enroll in this course before viewing materials or forums.');
        header('Location: ' . BASE_URL . '/student/courses.php');
        exit;
    }
} elseif ($role === 'Instructor' && !$canManage) {
    http_response_code(403);
    die('403 Forbidden: You are not the assigned instructor for this course.');
}

// Forum JSON storage path (preserves exact 8-table MySQL ERD while delivering full FR-08 Forum)
$forumFile = __DIR__ . '/data/forums/course_' . $courseId . '.json';
$forumPosts = file_exists($forumFile) ? (json_decode(file_get_contents($forumFile), true) ?: []) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'upload_material' && $canManage) {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            set_flash('danger', 'Material title is required.');
        } else {
            $allowed = [
                'application/pdf' => 'pdf',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                'video/mp4' => 'mp4',
                'text/plain' => 'txt',
            ];
            $res = validate_and_save_upload($_FILES['material_file'] ?? [], $allowed, __DIR__ . '/uploads/materials');
            if (!$res['ok']) {
                set_flash('danger', $res['error']);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO materials (course_id, uploaded_by, title, file_path, file_type, file_size_kb)
                     VALUES (:cid, :uid, :title, :path, :type, :kb)'
                );
                $stmt->execute([
                    ':cid'   => $courseId,
                    ':uid'   => $userId,
                    ':title' => $title,
                    ':path'  => $res['filename'],
                    ':type'  => $res['ext'],
                    ':kb'    => $res['size_kb'],
                ]);
                set_flash('success', 'Learning material uploaded successfully.');
            }
        }
    } elseif ($action === 'post_forum') {
        $msg = trim($_POST['forum_message'] ?? '');
        if ($msg !== '') {
            $forumPosts[] = [
                'user_name' => $_SESSION['full_name'],
                'role'      => $role,
                'time'      => date('Y-m-d H:i'),
                'message'   => $msg, // Escaped with e() on output (anti-XSS TC-15)
            ];
            file_put_contents($forumFile, json_encode($forumPosts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            set_flash('success', 'Message posted to course discussion forum.');
        }
    }
    header('Location: ' . BASE_URL . '/course_detail.php?id=' . $courseId);
    exit;
}

$materials = $pdo->prepare('SELECT * FROM materials WHERE course_id = :cid ORDER BY uploaded_at DESC');
$materials->execute([':cid' => $courseId]);
$materials = $materials->fetchAll();

$assignments = $pdo->prepare('SELECT * FROM assignments WHERE course_id = :cid ORDER BY due_date ASC');
$assignments->execute([':cid' => $courseId]);
$assignments = $assignments->fetchAll();

$pageTitle = $course['course_code'] . ' — ' . $course['course_title'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <span class="badge bg-primary me-1"><?= e($course['course_code']) ?></span>
        <span class="badge bg-light text-dark border"><?= e($course['department']) ?></span>
        <h3 class="fw-bold mt-1 mb-0" style="color:#1B365D;"><?= e($course['course_title']) ?></h3>
        <small class="text-muted">Instructor: <strong><?= e($course['instructor_name']) ?></strong></small>
    </div>
    <div class="d-flex gap-2">
        <?php if ($canManage): ?>
            <button class="btn btn-lms-teal btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#uploadMatModal">+ Upload Material (PDF/DOCX/MP4)</button>
            <a href="<?= e(BASE_URL . '/instructor/quiz_create.php?course_id=' . $courseId) ?>" class="btn btn-lms-primary btn-sm">+ Create Quiz / Assignment</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Materials & Assessments -->
    <div class="col-lg-7">
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white fw-bold" style="color:#1B365D;">Learning Materials</div>
            <div class="list-group list-group-flush">
                <?php foreach ($materials as $m): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <span class="badge bg-secondary text-uppercase me-1"><?= e($m['file_type']) ?></span>
                            <span class="fw-semibold"><?= e($m['title']) ?></span>
                            <div class="small text-muted"><?= (int)$m['file_size_kb'] ?> KB • Uploaded <?= e($m['uploaded_at']) ?></div>
                        </div>
                        <a href="<?= e(BASE_URL . '/uploads/materials/' . $m['file_path']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Download</a>
                    </div>
                <?php endforeach; ?>
                <?php if (!$materials): ?>
                    <div class="list-group-item text-muted small py-3">No materials uploaded yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-header bg-white fw-bold" style="color:#1B365D;">Quizzes &amp; File Assignments</div>
            <div class="list-group list-group-flush">
                <?php foreach ($assignments as $a): ?>
                    <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <span class="badge bg-<?= $a['assignment_type'] === 'quiz' ? 'warning text-dark' : 'info text-dark' ?> text-uppercase me-1">
                                <?= e($a['assignment_type']) ?>
                            </span>
                            <span class="fw-semibold"><?= e($a['title']) ?></span>
                            <div class="small text-muted">
                                Max Score: <?= e($a['max_score']) ?>
                                <?php if ($a['time_limit_minutes']): ?> • Timer: <?= (int)$a['time_limit_minutes'] ?> mins<?php endif; ?>
                                • Due: <?= e($a['due_date']) ?>
                            </div>
                        </div>
                        <?php if ($role === 'Student'): ?>
                            <a href="<?= e(BASE_URL . '/student/assessment.php?id=' . (int)$a['assignment_id']) ?>" class="btn btn-sm btn-warning fw-semibold">
                                <?= $a['assignment_type'] === 'quiz' ? 'Start Quiz' : 'Submit File' ?>
                            </a>
                        <?php else: ?>
                            <a href="<?= e(BASE_URL . '/instructor/analytics.php?course_id=' . $courseId) ?>" class="btn btn-sm btn-outline-primary">View Grades</a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$assignments): ?>
                    <div class="list-group-item text-muted small py-3">No quizzes or assignments posted yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    
    <div class="col-lg-5">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-bold" style="color:#1B365D;">Course Discussion Forum</div>
            <div class="card-body d-flex flex-column">
                <div class="flex-grow-1 mb-3" style="max-height:380px;overflow-y:auto;">
                    <?php foreach ($forumPosts as $fp): ?>
                        <div class="p-3 mb-2 rounded border <?= $fp['role'] === 'Instructor' ? 'bg-success-subtle border-success-subtle' : 'bg-light' ?>">
                            <div class="d-flex justify-content-between small mb-1">
                                <strong><?= e($fp['user_name']) ?> <span class="badge bg-secondary"><?= e($fp['role']) ?></span></strong>
                                <span class="text-muted"><?= e($fp['time']) ?></span>
                            </div>
                            <div class="small"><?= nl2br(e($fp['message'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$forumPosts): ?>
                        <p class="text-muted small">No forum messages yet. Start a discussion below!</p>
                    <?php endif; ?>
                </div>
                <form method="POST">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="post_forum">
                    <textarea name="forum_message" class="form-control mb-2" rows="3" placeholder="Ask a question or post an academic reply..." required></textarea>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-lms-primary btn-sm fw-semibold">Post Message</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="uploadMatModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" enctype="multipart/form-data" class="modal-content">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="upload_material">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Upload Learning Material</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Resource Title</label>
                    <input type="text" name="title" class="form-control" placeholder="e.g., Week 4: Testing & Peer Code Review" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Select File (PDF, DOCX, MP4, TXT — Max 20MB)</label>
                    <input type="file" name="material_file" class="form-control" required>
                    <div class="form-text">Supported formats: PDF, DOCX, MP4, TXT (Maximum size: 20MB).</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-lms-teal">Upload Securely</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
