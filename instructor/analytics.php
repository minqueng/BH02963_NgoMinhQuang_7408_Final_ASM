<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Instructor', 'Admin']);

$userId  = (int)$_SESSION['user_id'];
$isAdmin = ($_SESSION['role_name'] === 'Admin');

$cSql = $isAdmin ? 'SELECT course_id, course_code, course_title FROM courses ORDER BY course_id ASC'
                 : 'SELECT course_id, course_code, course_title FROM courses WHERE instructor_id = :iid ORDER BY course_id ASC';
$cStmt = $pdo->prepare($cSql);
$cStmt->execute($isAdmin ? [] : [':iid' => $userId]);
$courses = $cStmt->fetchAll();

$courseId = (int)($_GET['course_id'] ?? ($courses[0]['course_id'] ?? 0));

// KPI Aggregates (Data-Driven — UC-06 / FR-12 / TC-20 / D4)
$enrStmt = $pdo->prepare('SELECT COUNT(*) FROM enrollments WHERE course_id = :cid');
$enrStmt->execute([':cid' => $courseId]);
$enrolledCount = (int)$enrStmt->fetchColumn();

$assignStmt = $pdo->prepare('SELECT COUNT(*) FROM assignments WHERE course_id = :cid');
$assignStmt->execute([':cid' => $courseId]);
$assignCount = (int)$assignStmt->fetchColumn();

$subStmt = $pdo->prepare(
    'SELECT s.submission_id, s.score, s.status, s.feedback, s.file_path, s.submitted_at,
            a.title AS assign_title, a.max_score, a.assignment_type, u.full_name AS student_name, u.email
     FROM submissions s
     JOIN assignments a ON s.assignment_id = a.assignment_id
     JOIN users u ON s.student_id = u.user_id
     WHERE a.course_id = :cid
     ORDER BY (s.score IS NULL) DESC, s.submitted_at DESC'
);
$subStmt->execute([':cid' => $courseId]);
$submissions = $subStmt->fetchAll();

$totalExpected = max(1, $enrolledCount * max(1, $assignCount));
$totalSubs     = count($submissions);
$subRate       = $enrolledCount > 0 ? min(100, round(($totalSubs / $totalExpected) * 100, 1)) : 0;

$gradedScores = [];
$dist = ['Fail (<50)' => 0, 'Pass (50-64)' => 0, 'Merit (65-79)' => 0, 'Dist. (80-89)' => 0, 'High D (90+)' => 0];
$onTime = 0; $late = 0;

foreach ($submissions as $s) {
    if ($s['status'] === 'late') { $late++; } else { $onTime++; }
    if ($s['score'] !== null && (float)$s['max_score'] > 0) {
        $pct = ((float)$s['score'] / (float)$s['max_score']) * 100;
        $gradedScores[] = $pct;
        if ($pct < 50) $dist['Fail (<50)']++;
        elseif ($pct < 65) $dist['Pass (50-64)']++;
        elseif ($pct < 80) $dist['Merit (65-79)']++;
        elseif ($pct < 90) $dist['Dist. (80-89)']++;
        else $dist['High D (90+)']++;
    }
}
$avgScore = count($gradedScores) ? round(array_sum($gradedScores) / count($gradedScores), 1) : 0;
$passCount = count(array_filter($gradedScores, function($v) { return $v >= 50; }));
$passRate  = count($gradedScores) ? round(($passCount / count($gradedScores)) * 100, 1) : 0;
$missing   = max(0, $totalExpected - $totalSubs);

$pageTitle = 'Analytics & Grading Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0" style="color:#1B365D;">Course Analytics &amp; Grading Dashboard</h3>
        <small class="text-muted">Monitor course enrollment, submission timeliness, grade distribution, and pending evaluations.</small>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <form method="GET" class="d-flex gap-2">
            <select name="course_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['course_id'] ?>" <?= $courseId === (int)$c['course_id'] ? 'selected' : '' ?>>
                        <?= e($c['course_code'] . ' — ' . $c['course_title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php if ($courseId > 0): ?>
            <a href="<?= e(BASE_URL . '/instructor/export_csv.php?course_id=' . $courseId) ?>" class="btn btn-sm btn-lms-primary">Export CSV</a>
        <?php endif; ?>
    </div>
</div>

<!-- 4 Live KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card kpi-card shadow-sm border-0"><div class="card-body">
            <div class="small text-muted">Enrolled Students</div>
            <div class="fs-3 fw-bold" style="color:#1B365D;"><?= $enrolledCount ?></div>
        </div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card kpi-card shadow-sm border-0" style="border-left-color:#2E8B8B;"><div class="card-body">
            <div class="small text-muted">Submission Rate</div>
            <div class="fs-3 fw-bold text-success"><?= $subRate ?>%</div>
        </div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card kpi-card shadow-sm border-0" style="border-left-color:#2C5E8A;"><div class="card-body">
            <div class="small text-muted">Average Score</div>
            <div class="fs-3 fw-bold text-primary"><?= $avgScore ?> / 100</div>
        </div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card kpi-card shadow-sm border-0" style="border-left-color:#C97B2A;"><div class="card-body">
            <div class="small text-muted">Pass Rate (&gt;=50%)</div>
            <div class="fs-3 fw-bold" style="color:#C97B2A;"><?= $passRate ?>%</div>
        </div></div>
    </div>
</div>

<!-- 2 Chart.js Interactive Visualizations -->
<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-bold" style="color:#1B365D;">Grade Distribution</div>
            <div class="card-body"><canvas id="gradeChart" height="145"></canvas></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-bold" style="color:#1B365D;">Submission Timeliness</div>
            <div class="card-body d-flex justify-content-center align-items-center">
                <div style="max-width:280px;width:100%;"><canvas id="timelinessChart"></canvas></div>
            </div>
        </div>
    </div>
</div>

<!-- Manual Grading Queue & Gradebook -->
<div class="card shadow-sm border-0">
    <div class="card-header bg-white fw-bold" style="color:#1B365D;">Submissions &amp; Grading Queue</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Assessment</th>
                    <th>Student</th>
                    <th>Status / File</th>
                    <th>Score &amp; Feedback</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($submissions as $s): ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($s['assign_title']) ?></div>
                        <small class="text-muted text-uppercase"><?= e($s['assignment_type']) ?> • Max <?= e($s['max_score']) ?></small>
                    </td>
                    <td>
                        <div><?= e($s['student_name']) ?></div>
                        <small class="text-muted"><?= e($s['email']) ?></small>
                    </td>
                    <td>
                        <span class="badge bg-<?= $s['status'] === 'graded' ? 'success' : ($s['status'] === 'late' ? 'warning text-dark' : 'info text-dark') ?>">
                            <?= e(ucfirst($s['status'])) ?>
                        </span>
                        <?php if ($s['file_path']): ?>
                            <div class="mt-1"><a href="<?= e(BASE_URL . '/uploads/submissions/' . $s['file_path']) ?>" target="_blank" class="small">View File</a></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="POST" action="<?= e(BASE_URL . '/instructor/grade.php') ?>" class="row g-2 align-items-center">
                            <?= csrf_input() ?>
                            <input type="hidden" name="submission_id" value="<?= (int)$s['submission_id'] ?>">
                            <div class="col-auto">
                                <input type="number" step="0.5" min="0" max="<?= e($s['max_score']) ?>" name="score"
                                       class="form-control form-control-sm" style="width:90px;"
                                       value="<?= $s['score'] !== null ? e($s['score']) : '' ?>" placeholder="Score" required>
                            </div>
                            <div class="col">
                                <input type="text" name="feedback" class="form-control form-control-sm"
                                       value="<?= e($s['feedback'] ?? '') ?>" placeholder="Instructor feedback...">
                            </div>
                            <div class="col-auto">
                                <button type="submit" class="btn btn-sm btn-lms-teal">Save &amp; Notify</button>
                            </div>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$submissions): ?>
                <tr><td colspan="4" class="text-center text-muted py-4">No student submissions recorded for this course yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('gradeChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_keys($dist)) ?>,
        datasets: [{
            label: 'Number of Students',
            data: <?= json_encode(array_values($dist)) ?>,
            backgroundColor: ['#C97B2A', '#4A7C9B', '#2C5E8A', '#2E8B8B', '#1B365D'],
            borderRadius: 6
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
    }
});

new Chart(document.getElementById('timelinessChart'), {
    type: 'doughnut',
    data: {
        labels: ['On-Time', 'Late', 'Missing'],
        datasets: [{
            data: [<?= $onTime ?>, <?= $late ?>, <?= $missing ?>],
            backgroundColor: ['#2E8B8B', '#C97B2A', '#DC2626']
        }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
