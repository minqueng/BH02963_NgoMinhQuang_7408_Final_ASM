<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Student']);

$studentId = (int)$_SESSION['user_id'];
$keyword   = trim($_GET['q'] ?? '');
$dept      = trim($_GET['department'] ?? '');
$instId    = trim($_GET['instructor_id'] ?? '');

// Fetch filter options dynamically from database (Data-Driven — D4)
$departments = $pdo->query('SELECT DISTINCT department FROM courses ORDER BY department')->fetchAll(PDO::FETCH_COLUMN);
$instructors = $pdo->query(
    'SELECT DISTINCT u.user_id, u.full_name
     FROM users u JOIN courses c ON u.user_id = c.instructor_id
     ORDER BY u.full_name'
)->fetchAll();

// Indexed multi-criteria course search (FR-05 / TC-10)
$sql = 'SELECT c.course_id, c.course_code, c.course_title, c.department, c.description,
               u.full_name AS instructor_name,
               (SELECT COUNT(*) FROM materials m WHERE m.course_id = c.course_id) AS mat_count,
               (SELECT COUNT(*) FROM assignments a WHERE a.course_id = c.course_id) AS assign_count,
               (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.course_id AND e.student_id = :sid) AS is_enrolled
        FROM courses c
        JOIN users u ON c.instructor_id = u.user_id
        WHERE 1=1';
$params = [':sid' => $studentId];

if ($keyword !== '') {
    $sql .= ' AND (c.course_title LIKE :kw1 OR c.course_code LIKE :kw2)';
    $params[':kw1'] = '%' . $keyword . '%';
    $params[':kw2'] = '%' . $keyword . '%';
}
if ($dept !== '') {
    $sql .= ' AND c.department = :dept';
    $params[':dept'] = $dept;
}
if ($instId !== '') {
    $sql .= ' AND c.instructor_id = :iid';
    $params[':iid'] = (int)$instId;
}
$sql .= ' ORDER BY is_enrolled DESC, c.course_code ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$courses = $stmt->fetchAll();

$pageTitle = 'Course Catalog & Search';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
    <div>
        <h3 class="fw-bold mb-0" style="color:#1B365D;">Course Catalog &amp; Enrollment</h3>
        <small class="text-muted">Search and filter available courses by keyword, department, or instructor.</small>
    </div>
    <a href="<?= e(BASE_URL . '/student/grades.php') ?>" class="btn btn-outline-primary btn-sm">View My Gradebook</a>
</div>

<form method="GET" class="row g-2 mb-4 bg-white p-3 rounded shadow-sm border">
    <div class="col-md-4">
        <input type="text" name="q" class="form-control" placeholder="Search course title or code..." value="<?= e($keyword) ?>">
    </div>
    <div class="col-md-3">
        <select name="department" class="form-select">
            <option value="">Department: All</option>
            <?php foreach ($departments as $d): ?>
                <option value="<?= e($d) ?>" <?= $dept === $d ? 'selected' : '' ?>><?= e($d) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-3">
        <select name="instructor_id" class="form-select">
            <option value="">Instructor: All</option>
            <?php foreach ($instructors as $ins): ?>
                <option value="<?= (int)$ins['user_id'] ?>" <?= (string)$instId === (string)$ins['user_id'] ? 'selected' : '' ?>>
                    <?= e($ins['full_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2 d-grid">
        <button type="submit" class="btn btn-lms-primary fw-semibold">Filter</button>
    </div>
</form>

<div class="row g-3">
    <?php foreach ($courses as $c): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 course-card shadow-sm border-0">
                <div class="card-body d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-primary-subtle text-primary fw-semibold"><?= e($c['course_code']) ?></span>
                        <span class="badge bg-light text-dark border"><?= e($c['department']) ?></span>
                    </div>
                    <h5 class="card-title fw-bold mb-1"><?= e($c['course_title']) ?></h5>
                    <p class="small text-muted mb-2">Instructor: <strong><?= e($c['instructor_name']) ?></strong></p>
                    <p class="small text-secondary flex-grow-1"><?= e(mb_strimwidth($c['description'] ?? '', 0, 115, '...')) ?></p>
                    <div class="small text-muted mb-3">
                        📄 <?= (int)$c['mat_count'] ?> Materials &nbsp;|&nbsp; 📝 <?= (int)$c['assign_count'] ?> Assessments
                    </div>
                    <?php if ((int)$c['is_enrolled'] > 0): ?>
                        <div class="d-flex gap-2">
                            <span class="btn btn-sm btn-light border disabled flex-fill fw-semibold">Enrolled ✓</span>
                            <a href="<?= e(BASE_URL . '/course_detail.php?id=' . (int)$c['course_id']) ?>" class="btn btn-sm btn-lms-primary flex-fill">Open Course</a>
                        </div>
                    <?php else: ?>
                        <form method="POST" action="<?= e(BASE_URL . '/student/enroll.php') ?>" class="d-grid">
                            <?= csrf_input() ?>
                            <input type="hidden" name="course_id" value="<?= (int)$c['course_id'] ?>">
                            <button type="submit" class="btn btn-sm btn-lms-teal fw-semibold">+ Enroll Now</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$courses): ?>
        <div class="col-12">
            <div class="alert alert-info text-center">No courses matched your current search criteria.</div>
        </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
