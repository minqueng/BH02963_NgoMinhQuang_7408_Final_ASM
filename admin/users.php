<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Admin']); // Strictly blocks Students & Instructors (TC-04)

// Handle Create / Update / Toggle Status POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $roleId   = (int)($_POST['role_id'] ?? 3);
        $dept     = trim($_POST['department'] ?? 'Computing');
        $pass     = $_POST['password'] ?? '';

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
            set_flash('danger', 'Invalid input: full name, valid email, and password (6+ chars) are required.');
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (role_id, full_name, email, password_hash, department, status)
                     VALUES (:rid, :name, :email, :hash, :dept, "active")'
                );
                $stmt->execute([
                    ':rid'   => $roleId,
                    ':name'  => $fullName,
                    ':email' => $email,
                    ':hash'  => password_hash($pass, PASSWORD_BCRYPT),
                    ':dept'  => $dept,
                ]);
                set_flash('success', 'User account created successfully for ' . $fullName . '.');
            } catch (PDOException $ex) {
                set_flash('danger', $ex->getCode() === '23000'
                    ? 'That email address is already registered.'
                    : 'Database error while creating user.');
            }
        }
    } elseif ($action === 'toggle_status') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId === (int)$_SESSION['user_id']) {
            set_flash('warning', 'You cannot lock your own currently logged-in Admin account.');
        } else {
            $newStatus = ($_POST['current_status'] ?? 'active') === 'active' ? 'locked' : 'active';
            $stmt = $pdo->prepare('UPDATE users SET status = :st WHERE user_id = :uid');
            $stmt->execute([':st' => $newStatus, ':uid' => $targetId]);
            set_flash('info', 'User #' . $targetId . ' status updated to ' . strtoupper($newStatus) . '.');
        }
    } elseif ($action === 'update_role') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $roleId   = (int)($_POST['role_id'] ?? 3);
        $dept     = trim($_POST['department'] ?? 'Computing');
        $stmt = $pdo->prepare('UPDATE users SET role_id = :rid, department = :dept WHERE user_id = :uid');
        $stmt->execute([':rid' => $roleId, ':dept' => $dept, ':uid' => $targetId]);
        set_flash('success', 'Updated role & department for User #' . $targetId . '.');
    }
    header('Location: ' . BASE_URL . '/admin/users.php');
    exit;
}

// Filters
$q      = trim($_GET['q'] ?? '');
$roleF  = trim($_GET['role'] ?? '');
$statF  = trim($_GET['status'] ?? '');

$sql = 'SELECT u.user_id, u.full_name, u.email, u.department, u.status, u.created_at, r.role_id, r.role_name
        FROM users u JOIN roles r ON u.role_id = r.role_id WHERE 1=1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (u.full_name LIKE :q1 OR u.email LIKE :q2)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
}
if ($roleF !== '') {
    $sql .= ' AND r.role_name = :role';
    $params[':role'] = $roleF;
}
if ($statF !== '') {
    $sql .= ' AND u.status = :st';
    $params[':st'] = $statF;
}
$sql .= ' ORDER BY u.user_id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$roles = $pdo->query('SELECT role_id, role_name FROM roles ORDER BY role_id')->fetchAll();

$pageTitle = 'Admin — Users & RBAC';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0" style="color:#1B365D;">User Account &amp; RBAC Management</h3>
        <small class="text-muted">Manage institutional user accounts, role assignments, and access status.</small>
    </div>
    <button class="btn btn-lms-teal fw-semibold" data-bs-toggle="modal" data-bs-target="#addUserModal">+ Add New User</button>
</div>

<form method="GET" class="row g-2 mb-3 bg-white p-3 rounded shadow-sm border">
    <div class="col-md-5">
        <input type="text" name="q" class="form-control" placeholder="Search by full name or email..." value="<?= e($q) ?>">
    </div>
    <div class="col-md-3">
        <select name="role" class="form-select">
            <option value="">Role: All</option>
            <?php foreach ($roles as $r): ?>
                <option value="<?= e($r['role_name']) ?>" <?= $roleF === $r['role_name'] ? 'selected' : '' ?>><?= e($r['role_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2">
        <select name="status" class="form-select">
            <option value="">Status: All</option>
            <option value="active" <?= $statF === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="locked" <?= $statF === 'locked' ? 'selected' : '' ?>>Locked</option>
        </select>
    </div>
    <div class="col-md-2 d-grid">
        <button type="submit" class="btn btn-lms-primary">Filter</button>
    </div>
</form>

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Full Name</th>
                    <th>Institutional Email</th>
                    <th>Department</th>
                    <th>RBAC Role</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td class="fw-semibold"><?= (int)$u['user_id'] ?></td>
                    <td><?= e($u['full_name']) ?></td>
                    <td><code><?= e($u['email']) ?></code></td>
                    <td><?= e($u['department']) ?></td>
                    <td>
                        <form method="POST" class="d-flex gap-1 align-items-center">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="update_role">
                            <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                            <input type="hidden" name="department" value="<?= e($u['department']) ?>">
                            <select name="role_id" class="form-select form-select-sm" style="width:120px;">
                                <?php foreach ($roles as $r): ?>
                                    <option value="<?= (int)$r['role_id'] ?>" <?= (int)$u['role_id'] === (int)$r['role_id'] ? 'selected' : '' ?>><?= e($r['role_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-outline-primary btn-sm">Save</button>
                        </form>
                    </td>
                    <td>
                        <span class="badge bg-<?= $u['status'] === 'active' ? 'success' : 'danger' ?>">
                            <?= e(ucfirst($u['status'])) ?>
                        </span>
                    </td>
                    <td class="text-end">
                        <form method="POST" class="d-inline">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                            <input type="hidden" name="current_status" value="<?= e($u['status']) ?>">
                            <button type="submit" class="btn btn-sm btn-outline-<?= $u['status'] === 'active' ? 'danger' : 'success' ?>">
                                <?= $u['status'] === 'active' ? 'Lock' : 'Unlock' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$users): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No matching users found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white small text-muted">
        Total displayed users: <strong><?= count($users) ?></strong>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Create New User Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Full Name</label>
                    <input type="text" name="full_name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Institutional Email</label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Role</label>
                        <select name="role_id" class="form-select">
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= (int)$r['role_id'] ?>"><?= e($r['role_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Department</label>
                        <select name="department" class="form-select">
                            <option value="Computing">Computing</option>
                            <option value="Information Technology">Information Technology</option>
                            <option value="Business IT">Business IT</option>
                            <option value="Administration">Administration</option>
                        </select>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Initial Password</label>
                    <input type="password" name="password" class="form-control" minlength="6" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-lms-teal">Create User</button>
            </div>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
