<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Instructor', 'Admin']);

$userId  = (int)$_SESSION['user_id'];
$isAdmin = ($_SESSION['role_name'] === 'Admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $code  = strtoupper(trim($_POST['course_code'] ?? ''));
        $title = trim($_POST['course_title'] ?? '');
        $dept  = trim($_POST['department'] ?? 'Computing');
        $desc  = trim($_POST['description'] ?? '');
        $inst  = $isAdmin ? (int)($_POST['instructor_id'] ?? $userId) : $userId;

        if ($code === '' || $title === '') {
            set_flash('danger', 'Course code and course title are required.');
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO courses (course_code, course_title, department, instructor_id, description)
                     VALUES (:code, :title, :dept, :iid, :desc)'
                );
                $stmt->execute([':code' => $code, ':title' => $title, ':dept' => $dept, ':iid' => $inst, ':desc' => $desc]);
                set_flash('success', 'Course ' . $code . ' created successfully.');
            } catch (PDOException $ex) {
                set_flash('danger', $ex->getCode() === '23000' ? 'Course code already exists.' : 'Database error creating course.');
            }
        }
    } elseif ($action === 'update') {
        $cid   = (int)($_POST['course_id'] ?? 0);
        $title = trim($_POST['course_title'] ?? '');
        $dept  = trim($_POST['department'] ?? 'Computing');
        $desc  = trim($_POST['description'] ?? '');
        $sql   = $isAdmin
            ? 'UPDATE courses SET course_title=:title, department=:dept, description=:desc WHERE course_id=:cid'
            : 'UPDATE courses SET course_title=:title, department=:dept, description=:desc WHERE course_id=:cid AND instructor_id=:iid';
        $params = [':title' => $title, ':dept' => $dept, ':desc' => $desc, ':cid' => $cid];
        if (!$isAdmin) { $params[':iid'] = $userId; }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        set_flash('success', 'Course updated successfully.');
    } elseif ($action === 'delete') {
        $cid = (int)($_POST['course_id'] ?? 0);
        $sql = $isAdmin
            ? 'DELETE FROM courses WHERE course_id=:cid'
            : 'DELETE FROM courses WHERE course_id=:cid AND instructor_id=:iid';
        $params = [':cid' => $cid];
        if (!$isAdmin) { $params[':iid'] = $userId; }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        set_flash('info', 'Course deleted successfully.');
    }
    header('Location: ' . BASE_URL . '/instructor/courses.php');
    exit;
}

$sql = 'SELECT c.*, u.full_name AS instructor_name,
               (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.course_id) AS student_count,
               (SELECT COUNT(*) FROM materials m WHERE m.course_id = c.course_id) AS mat_count,
               (SELECT COUNT(*) FROM assignments a WHERE a.course_id = c.course_id) AS assign_count
        FROM courses c JOIN users u ON c.instructor_id = u.user_id';
$params = [];
if (!$isAdmin) {
    $sql .= ' WHERE c.instructor_id = :iid';
    $params[':iid'] = $userId;
}
$sql .= ' ORDER BY c.course_id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$courses = $stmt->fetchAll();

$allInstructors = $pdo->query('SELECT u.user_id, u.full_name FROM users u JOIN roles r ON u.role_id = r.role_id WHERE r.role_name = "Instructor"')->fetchAll();

$pageTitle = 'Course Management';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0" style="color:#1B365D;"><?= $isAdmin ? 'All University Courses' : 'My Teaching Courses' ?></h3>
        <small class="text-muted">Create, edit, and manage courses, learning materials, and assessments.</small>
    </div>
    <button class="btn btn-lms-teal fw-semibold" data-bs-toggle="modal" data-bs-target="#createCourseModal">+ Create New Course</button>
</div>

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Code</th>
                    <th>Course Title</th>
                    <th>Department</th>
                    <th>Instructor</th>
                    <th>Stats</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($courses as $c): ?>
                <tr>
                    <td><span class="badge bg-primary"><?= e($c['course_code']) ?></span></td>
                    <td>
                        <div class="fw-semibold"><?= e($c['course_title']) ?></div>
                        <small class="text-muted"><?= e(mb_strimwidth($c['description'] ?? '', 0, 80, '...')) ?></small>
                    </td>
                    <td><?= e($c['department']) ?></td>
                    <td><?= e($c['instructor_name']) ?></td>
                    <td class="small">
                        👥 <?= (int)$c['student_count'] ?> | 📄 <?= (int)$c['mat_count'] ?> | 📝 <?= (int)$c['assign_count'] ?>
                    </td>
                    <td class="text-end">
                        <a href="<?= e(BASE_URL . '/course_detail.php?id=' . (int)$c['course_id']) ?>" class="btn btn-sm btn-lms-primary">Open / Upload</a>
                        <a href="<?= e(BASE_URL . '/instructor/analytics.php?course_id=' . (int)$c['course_id']) ?>" class="btn btn-sm btn-outline-secondary">Analytics</a>
                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?= (int)$c['course_id'] ?>">Edit</button>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this course and all linked records?');">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="course_id" value="<?= (int)$c['course_id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </td>
                </tr>

                <!-- Edit Course Modal -->
                <div class="modal fade" id="editModal<?= (int)$c['course_id'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <form method="POST" class="modal-content">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="course_id" value="<?= (int)$c['course_id'] ?>">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold">Edit Course — <?= e($c['course_code']) ?></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Course Title</label>
                                    <input type="text" name="course_title" class="form-control" value="<?= e($c['course_title']) ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Department</label>
                                    <input type="text" name="department" class="form-control" value="<?= e($c['department']) ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label fw-semibold">Description</label>
                                    <textarea name="description" class="form-control" rows="3"><?= e($c['description']) ?></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-lms-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Course Modal -->
<div class="modal fade" id="createCourseModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Create New Course</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="form-label fw-semibold">Course Code</label>
                        <input type="text" name="course_code" class="form-control" placeholder="SE7409" required>
                    </div>
                    <div class="col-8">
                        <label class="form-label fw-semibold">Department</label>
                        <select name="department" class="form-select">
                            <option value="Computing">Computing</option>
                            <option value="Information Technology">Information Technology</option>
                            <option value="Business IT">Business IT</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Course Title</label>
                    <input type="text" name="course_title" class="form-control" required>
                </div>
                <?php if ($isAdmin): ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Assigned Instructor</label>
                    <select name="instructor_id" class="form-select">
                        <?php foreach ($allInstructors as $ins): ?>
                            <option value="<?= (int)$ins['user_id'] ?>"><?= e($ins['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea name="description" class="form-control" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-lms-teal">Create Course</button>
            </div>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
