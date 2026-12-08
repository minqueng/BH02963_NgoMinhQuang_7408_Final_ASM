<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_middleware.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $department = trim($_POST['department'] ?? 'Computing');
    $password = $_POST['password'] ?? '';
    $consent = isset($_POST['privacy_consent']);

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
        $error = 'Please enter a valid full name, email address, and password (minimum 6 characters).';
    } elseif (!$consent) {
        $error = 'You must accept the Personal Data Protection Policy (Vietnam PDPL 2026 / GDPR) to register.';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (role_id, full_name, email, password_hash, department, status)
                 VALUES (3, :name, :email, :hash, :dept, "active")'
            );
            $stmt->execute([
                ':name'  => $fullName,
                ':email' => $email,
                ':hash'  => $hash,
                ':dept'  => $department,
            ]);
            $newId = (int)$pdo->lastInsertId();
            notify_user($pdo, $newId, 'Account Created', 'Welcome to the University LMS Portal! Browse the Course Catalog to enroll in courses.');
            set_flash('success', 'Registration successful! Please sign in with your new student account.');
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $error = 'This institutional email is already registered.';
            } else {
                $error = 'Registration failed due to a database error.';
            }
        }
    }
}

$pageTitle = 'Student Registration';
require_once __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center py-2">
    <div class="col-md-7 col-lg-6">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white border-bottom py-3">
                <h4 class="mb-0 fw-bold text-center" style="color:#1B365D;">Register New Student Account</h4>
            </div>
            <div class="card-body p-4">
                <?php if ($error): ?>
                    <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
                <?php endif; ?>
                <form method="POST" action="<?= e(BASE_URL . '/register.php') ?>">
                    <?= csrf_input() ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name</label>
                        <input type="text" name="full_name" class="form-control" value="<?= e($_POST['full_name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Institutional Email</label>
                        <input type="email" name="email" class="form-control" value="<?= e($_POST['email'] ?? '') ?>" placeholder="student@university.edu.vn" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Department</label>
                        <select name="department" class="form-select">
                            <option value="Computing">Computing</option>
                            <option value="Information Technology">Information Technology</option>
                            <option value="Business IT">Business IT</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password (minimum 6 characters)</label>
                        <input type="password" name="password" class="form-control" minlength="6" required>
                    </div>
                    <div class="form-check mb-3 small">
                        <input class="form-check-input" type="checkbox" name="privacy_consent" id="privacy_consent" required>
                        <label class="form-check-label text-muted" for="privacy_consent">
                            I consent to the university processing my academic records in compliance with Vietnam's Personal Data Protection Law (2026) and GDPR security standards.
                        </label>
                    </div>
                    <div class="d-grid mb-3">
                        <button type="submit" class="btn btn-lms-teal fw-semibold py-2">Create Student Account</button>
                    </div>
                    <div class="text-center small text-muted">
                        Already have an account? <a href="<?= e(BASE_URL . '/login.php') ?>">Sign In</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
