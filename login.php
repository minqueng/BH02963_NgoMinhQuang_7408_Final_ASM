<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_middleware.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$error = '';
if (isset($_GET['expired'])) {
    $error = 'Your session expired due to inactivity. Please sign in again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter both your institutional email and password.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT u.user_id, u.full_name, u.email, u.password_hash, u.status, r.role_name
             FROM users u
             JOIN roles r ON u.role_id = r.role_id
             WHERE u.email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid email or password. Please verify your credentials.';
        } elseif ($user['status'] !== 'active') {
            $error = 'Your account is currently locked by the administrator. Please contact IT Support.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']   = (int)$user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email']     = $user['email'];
            $_SESSION['role_name'] = $user['role_name'];
            $_SESSION['last_activity'] = time();

            set_flash('success', 'Welcome back, ' . $user['full_name'] . '.');
            header('Location: ' . BASE_URL . '/index.php');
            exit;
        }
    }
}

$pageTitle = 'Sign In';
require_once __DIR__ . '/includes/header.php';
?>
<div class="row g-4 align-items-center py-4">
    <div class="col-lg-6">
        <div class="p-4 p-md-5 bg-white rounded-3 shadow-sm border">
            <h2 class="fw-bold mb-3" style="color:#1B365D;">University Learning Management System</h2>
            <p class="text-muted mb-4">
                A centralized digital academic portal supporting course administration, instructional resources,
                online assessments, interactive discussions, and real-time learning analytics.
            </p>
            <ul class="list-unstyled small text-secondary mb-0">
                <li class="mb-2">✔ <strong>Role-Based Access:</strong> Dedicated portals for Administrators, Instructors, and Students</li>
                <li class="mb-2">✔ <strong>Course &amp; Resource Hub:</strong> Multi-criteria search, online enrollment, materials, and forums</li>
                <li class="mb-0">✔ <strong>Assessments &amp; Analytics:</strong> Timed quizzes, assignment submissions, grading, and performance reports</li>
            </ul>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white border-bottom py-3">
                <h4 class="mb-0 fw-bold text-center" style="color:#1B365D;">Sign In to University LMS</h4>
            </div>
            <div class="card-body p-4">
                <?php if ($error): ?>
                    <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
                <?php endif; ?>
                <form method="POST" action="<?= e(BASE_URL . '/login.php') ?>" novalidate>
                    <?= csrf_input() ?>
                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold">Institutional Email</label>
                        <input type="email" class="form-control" id="email" name="email"
                               value="<?= e($_POST['email'] ?? '') ?>" placeholder="name@university.edu.vn" required>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label fw-semibold">Password</label>
                        <input type="password" class="form-control" id="password" name="password"
                               placeholder="Enter password" required>
                    </div>
                    <div class="d-grid mb-3">
                        <button type="submit" class="btn btn-lms-primary py-2 fw-semibold">Sign In</button>
                    </div>
                    <div class="text-center small text-muted">
                        New Student? <a href="<?= e(BASE_URL . '/register.php') ?>" class="fw-semibold">Create an Account</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
