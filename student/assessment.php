<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Student']);

$studentId    = (int)$_SESSION['user_id'];
$assignmentId = (int)($_GET['id'] ?? 0);

// Verify assignment exists AND student is enrolled (Security + EFSM precondition)
$stmt = $pdo->prepare(
    'SELECT a.*, c.course_code, c.course_title
     FROM assignments a
     JOIN courses c ON a.course_id = c.course_id
     JOIN enrollments e ON e.course_id = c.course_id AND e.student_id = :sid
     WHERE a.assignment_id = :aid LIMIT 1'
);
$stmt->execute([':sid' => $studentId, ':aid' => $assignmentId]);
$assignment = $stmt->fetch();

if (!$assignment) {
    set_flash('danger', 'Assessment not found or you are not enrolled in this course.');
    header('Location: ' . BASE_URL . '/student/courses.php');
    exit;
}

$subStmt = $pdo->prepare('SELECT * FROM submissions WHERE assignment_id = :aid AND student_id = :sid');
$subStmt->execute([':aid' => $assignmentId, ':sid' => $studentId]);
$existingSub = $subStmt->fetch();

$quizData = ($assignment['assignment_type'] === 'quiz') ? json_decode($assignment['description'], true) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $isLate = (time() > strtotime($assignment['due_date']));

    if ($assignment['assignment_type'] === 'quiz' && $quizData && !empty($quizData['questions'])) {
        $answers = $_POST['ans'] ?? [];
        $totalQ  = count($quizData['questions']);
        $correct = 0;
        foreach ($quizData['questions'] as $q) {
            $qid = (string)$q['id'];
            if (isset($answers[$qid]) && strtoupper($answers[$qid]) === strtoupper($q['answer'])) {
                $correct++;
            }
        }
        $score = round(($correct / max(1, $totalQ)) * (float)$assignment['max_score'], 2);
        $autoFlag = !empty($_POST['auto_submitted']) ? ' (Auto-submitted at 00:00)' : '';
        $feedback = "Auto-graded objective quiz{$autoFlag}: {$correct}/{$totalQ} correct.";

        $up = $pdo->prepare(
            'INSERT INTO submissions (assignment_id, student_id, submission_text, score, feedback, status, graded_at)
             VALUES (:aid, :sid, :txt, :sc, :fb, "graded", NOW())
             ON DUPLICATE KEY UPDATE submission_text = VALUES(submission_text), score = VALUES(score),
                                     feedback = VALUES(feedback), status = "graded", submitted_at = NOW(), graded_at = NOW()'
        );
        $up->execute([
            ':aid' => $assignmentId,
            ':sid' => $studentId,
            ':txt' => json_encode($answers),
            ':sc'  => $score,
            ':fb'  => $feedback,
        ]);

        notify_user(
            $pdo,
            $studentId,
            'Quiz Auto-Graded: ' . $assignment['title'],
            'You scored ' . $score . ' / ' . $assignment['max_score'] . '. ' . $feedback,
            'in_app'
        );
        set_flash('success', 'Quiz submitted & auto-graded immediately! Score: ' . $score . ' / ' . $assignment['max_score'] . '.');
        header('Location: ' . BASE_URL . '/student/assessment.php?id=' . $assignmentId);
        exit;
    } else {
        // File assignment upload with strict MIME & extension filtering (R03 / TC-14 / TC-18)
        $allowed = [
            'application/pdf' => 'pdf',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/zip' => 'zip',
            'application/x-zip-compressed' => 'zip',
        ];
        $res = validate_and_save_upload($_FILES['submission_file'] ?? [], $allowed, __DIR__ . '/../uploads/submissions');
        if (!$res['ok']) {
            set_flash('danger', $res['error']);
            header('Location: ' . BASE_URL . '/student/assessment.php?id=' . $assignmentId);
            exit;
        }
        $status = $isLate ? 'late' : 'submitted';
        $note   = trim($_POST['submission_note'] ?? '');
        $up = $pdo->prepare(
            'INSERT INTO submissions (assignment_id, student_id, file_path, submission_text, status)
             VALUES (:aid, :sid, :fp, :txt, :st)
             ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), submission_text = VALUES(submission_text),
                                     status = VALUES(status), submitted_at = NOW()'
        );
        $up->execute([
            ':aid' => $assignmentId,
            ':sid' => $studentId,
            ':fp'  => $res['filename'],
            ':txt' => $note,
            ':st'  => $status,
        ]);
        notify_user($pdo, $studentId, 'Assignment Submitted: ' . $assignment['title'], 'Your file was received with status: ' . strtoupper($status) . '.', 'in_app');
        set_flash('success', 'Assignment file validated and submitted (' . strtoupper($status) . ').');
        header('Location: ' . BASE_URL . '/student/assessment.php?id=' . $assignmentId);
        exit;
    }
}

$timerSeconds = (int)($assignment['time_limit_minutes'] ?? 15) * 60;

$pageTitle = $assignment['title'];
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <span class="badge bg-primary"><?= e($assignment['course_code']) ?></span>
        <h3 class="fw-bold mt-1 mb-0" style="color:#1B365D;"><?= e($assignment['title']) ?></h3>
        <small class="text-muted">Max Score: <?= e($assignment['max_score']) ?> | Due: <?= e($assignment['due_date']) ?></small>
    </div>
    <?php if ($assignment['assignment_type'] === 'quiz' && !$existingSub): ?>
        <div class="d-flex align-items-center gap-2">
            <span id="timerBadge" class="badge bg-warning text-dark px-3 py-2 quiz-timer-badge">TIME LEFT: --:--</span>
        </div>
    <?php endif; ?>
</div>

<?php if ($existingSub): ?>
    <div class="alert alert-success border-success shadow-sm">
        <h5 class="fw-bold mb-1">Submission Recorded — Status: <?= e(strtoupper($existingSub['status'])) ?></h5>
        <p class="mb-1"><strong>Submitted At:</strong> <?= e($existingSub['submitted_at']) ?></p>
        <?php if ($existingSub['score'] !== null): ?>
            <p class="mb-1"><strong>Score:</strong> <span class="badge bg-success fs-6"><?= e($existingSub['score']) ?> / <?= e($assignment['max_score']) ?></span></p>
        <?php endif; ?>
        <?php if ($existingSub['feedback']): ?>
            <p class="mb-1"><strong>Feedback:</strong> <?= e($existingSub['feedback']) ?></p>
        <?php endif; ?>
        <?php if ($existingSub['file_path']): ?>
            <p class="mb-0"><strong>Uploaded File:</strong> <a href="<?= e(BASE_URL . '/uploads/submissions/' . $existingSub['file_path']) ?>" target="_blank"><?= e($existingSub['file_path']) ?></a></p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($assignment['assignment_type'] === 'quiz' && $quizData && !empty($quizData['questions'])): ?>
    <div id="oneMinAlert" class="alert alert-danger fw-bold d-none">
        ⚠ Warning: Less than 1 minute remaining! Your quiz will be submitted automatically when the timer reaches 00:00.
    </div>

    <form method="POST" id="quizForm">
        <?= csrf_input() ?>
        <input type="hidden" name="auto_submitted" id="autoSubmitted" value="0">
        <div class="row g-4">
            <div class="col-lg-8">
                <p class="small text-muted mb-3"><?= e($quizData['instructions'] ?? '') ?></p>
                <?php foreach ($quizData['questions'] as $idx => $q): ?>
                    <div class="card shadow-sm border-0 mb-3" id="qCard<?= (int)$q['id'] ?>">
                        <div class="card-body">
                            <h6 class="fw-bold mb-3">Question <?= $idx + 1 ?> of <?= count($quizData['questions']) ?>: <?= e($q['question']) ?></h6>
                            <?php foreach ($q['options'] as $optKey => $optText): ?>
                                <div class="form-check mb-2 p-2 ps-4 rounded border bg-light">
                                    <input class="form-check-input quiz-radio" type="radio"
                                           name="ans[<?= (int)$q['id'] ?>]"
                                           id="q<?= (int)$q['id'] ?>_<?= e($optKey) ?>"
                                           value="<?= e($optKey) ?>"
                                           data-qid="<?= (int)$q['id'] ?>">
                                    <label class="form-check-label w-100" for="q<?= (int)$q['id'] ?>_<?= e($optKey) ?>">
                                        <strong><?= e($optKey) ?>.</strong> <?= e($optText) ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="col-lg-4">
                <div class="card shadow-sm border-0 sticky-top" style="top:16px;">
                    <div class="card-header bg-white fw-bold" style="color:#1B365D;">Question Navigator</div>
                    <div class="card-body">
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <?php foreach ($quizData['questions'] as $idx => $q): ?>
                                <a href="#qCard<?= (int)$q['id'] ?>" id="navBtn<?= (int)$q['id'] ?>"
                                   class="btn btn-outline-secondary q-nav-btn d-flex align-items-center justify-content-center"><?= $idx + 1 ?></a>
                            <?php endforeach; ?>
                        </div>
                        <div class="small text-muted mb-3" id="draftStatus">Auto-save runs every 30 seconds.</div>
                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="saveDraftNow()">Save Draft Now</button>
                            <button type="submit" id="submitQuizBtn" class="btn btn-lms-primary fw-semibold py-2">Submit Quiz</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <script>
    const STORAGE_KEY = 'lms_quiz_draft_<?= $studentId ?>_<?= $assignmentId ?>';
    let timeLeft = <?= $timerSeconds ?>;
    let submitted = false;

    // Restore saved draft if student lost Wi-Fi (NFR-03)
    const saved = localStorage.getItem(STORAGE_KEY);
    if (saved) {
        try {
            const parsed = JSON.parse(saved);
            Object.entries(parsed).forEach(([qid, val]) => {
                const el = document.querySelector(`input[name="ans[${qid}]"][value="${val}"]`);
                if (el) { el.checked = true; markAnswered(qid); }
            });
            document.getElementById('draftStatus').textContent = 'Restored locally saved draft.';
        } catch (e) {}
    }

    function markAnswered(qid) {
        const btn = document.getElementById('navBtn' + qid);
        if (btn) { btn.classList.remove('btn-outline-secondary'); btn.classList.add('btn-success', 'text-white'); }
    }

    document.querySelectorAll('.quiz-radio').forEach(r => {
        r.addEventListener('change', () => markAnswered(r.dataset.qid));
    });

    function saveDraftNow() {
        const draft = {};
        document.querySelectorAll('.quiz-radio:checked').forEach(r => { draft[r.dataset.qid] = r.value; });
        localStorage.setItem(STORAGE_KEY, JSON.stringify(draft));
        document.getElementById('draftStatus').textContent = 'Draft auto-saved at ' + new Date().toLocaleTimeString();
    }

    setInterval(saveDraftNow, 30000);

    document.getElementById('quizForm').addEventListener('submit', () => {
        submitted = true;
        localStorage.removeItem(STORAGE_KEY);
        document.getElementById('submitQuizBtn').disabled = true;
    });

    <?php if (!$existingSub): ?>
    const timerBadge = document.getElementById('timerBadge');
    const oneMinAlert = document.getElementById('oneMinAlert');
    const tick = setInterval(() => {
        if (submitted) { clearInterval(tick); return; }
        const mins = String(Math.floor(timeLeft / 60)).padStart(2, '0');
        const secs = String(timeLeft % 60).padStart(2, '0');
        timerBadge.textContent = `TIME LEFT: ${mins}:${secs}`;
        if (timeLeft <= 60) {
            oneMinAlert.classList.remove('d-none');
            timerBadge.classList.remove('bg-warning', 'text-dark');
            timerBadge.classList.add('bg-danger', 'text-white');
        }
        if (timeLeft <= 0) {
            clearInterval(tick);
            document.getElementById('autoSubmitted').value = '1';
            localStorage.removeItem(STORAGE_KEY);
            submitted = true;
            document.getElementById('quizForm').submit();
        }
        timeLeft--;
    }, 1000);
    <?php endif; ?>
    </script>

<?php else: ?>
    <!-- File Assignment Upload Interface -->
    <div class="card shadow-sm border-0">
        <div class="card-body p-4">
            <p class="mb-3"><?= nl2br(e($assignment['description'] ?? '')) ?></p>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_input() ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Upload Assignment File (.PDF, .DOCX, .ZIP — Max 20MB)</label>
                    <input type="file" name="submission_file" class="form-control" required>
                    <div class="form-text">Supported formats: PDF, DOCX, ZIP (Maximum size: 20MB).</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Submission Note (Optional)</label>
                    <textarea name="submission_note" class="form-control" rows="2" placeholder="Add brief comments for your instructor..."></textarea>
                </div>
                <button type="submit" class="btn btn-lms-teal fw-semibold">Upload &amp; Submit Assignment</button>
            </form>
        </div>
    </div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
