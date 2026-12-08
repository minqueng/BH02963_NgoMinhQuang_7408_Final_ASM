<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_middleware.php';
require_role(['Student']);

$studentId = (int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :sid')->execute([':sid' => $studentId]);
    set_flash('info', 'All notifications marked as read.');
    header('Location: ' . BASE_URL . '/student/notifications.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = :sid ORDER BY created_at DESC');
$stmt->execute([':sid' => $studentId]);
$notifs = $stmt->fetchAll();

$pageTitle = 'Notifications';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="fw-bold mb-0" style="color:#1B365D;">Automated Notifications &amp; Academic Alerts</h3>
    <form method="POST"><?= csrf_input() ?><button class="btn btn-sm btn-outline-primary">Mark All Read</button></form>
</div>
<div class="list-group shadow-sm">
    <?php foreach ($notifs as $n): ?>
        <div class="list-group-item <?= !(int)$n['is_read'] ? 'list-group-item-warning' : '' ?>">
            <div class="d-flex justify-content-between">
                <h6 class="mb-1 fw-bold"><?= e($n['title']) ?> <span class="badge bg-secondary text-uppercase"><?= e($n['channel']) ?></span></h6>
                <small class="text-muted"><?= e($n['created_at']) ?></small>
            </div>
            <p class="mb-0 small"><?= e($n['message']) ?></p>
        </div>
    <?php endforeach; ?>
    <?php if (!$notifs): ?>
        <div class="list-group-item text-muted text-center py-4">No notifications yet.</div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
