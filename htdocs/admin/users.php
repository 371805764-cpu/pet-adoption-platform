<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();

// Freeze / unfreeze a user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_freeze'])) {
    $uid = (int)$_POST['user_id'];
    $reason = trim($_POST['reason'] ?? '');
    $target = get_pdo()->prepare('SELECT * FROM users WHERE user_id = ?');
    $target->execute([$uid]);
    $t = $target->fetch();

    if (!$t) {
        flash('User not found.', 'danger');
    } elseif ((int)$t['user_id'] === (int)$_SESSION['user_id']) {
        flash('You cannot freeze your own account.', 'danger');
    } elseif ($t['status'] === 'frozen') {
        get_pdo()->prepare("UPDATE users SET status='active' WHERE user_id=?")->execute([$uid]);
        audit('unfreeze_user', 'users', $uid, 'Unfroze user ' . $t['username']);
        flash('User unfrozen.');
    } else {
        get_pdo()->prepare("UPDATE users SET status='frozen', frozen_reason=? WHERE user_id=?")->execute([$reason ?: 'Violation of shelter rules', $uid]);
        audit('freeze_user', 'users', $uid, 'Froze user ' . $t['username'] . ': ' . $reason);
        flash('User frozen.');
    }
    redirect('admin/users.php');
}

$users = get_pdo()->query(
    'SELECT u.user_id, u.username, u.full_name, u.email, u.role, u.status, u.frozen_reason, u.frozen_at,
            u.created_at, u.last_login_at,
            (SELECT COUNT(*) FROM adoption_applications a WHERE a.user_id = u.user_id) AS app_count
     FROM users u ORDER BY u.user_id'
)->fetchAll();

$pageTitle = 'Manage Users';
require __DIR__ . '/../includes/header.php';
?>
<h2 class="mb-3">Manage Users</h2>
<p class="text-muted">Freeze an account to stop a user from submitting new applications.</p>

<div class="table-responsive">
    <table class="table bg-white align-middle">
        <thead><tr><th>#</th><th>Username</th><th>Full name</th><th>Email</th><th>Role</th><th>Status</th><th>Apps</th><th>Freeze reason</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= (int)$u['user_id'] ?></td>
                <td><?= e($u['username']) ?></td>
                <td><?= e($u['full_name']) ?></td>
                <td class="small"><?= e($u['email']) ?></td>
                <td><?= e(ucfirst($u['role'])) ?></td>
                <td><span class="badge-soft bg-<?= e($u['status']) ?>"><?= e(ucfirst($u['status'])) ?></span></td>
                <td><?= (int)$u['app_count'] ?></td>
                <td class="small"><?= e($u['frozen_reason'] ?? '—') ?></td>
                <td>
                    <?php if ((int)$u['user_id'] !== (int)$_SESSION['user_id'] && $u['role'] !== 'admin'): ?>
                        <form method="post" class="d-flex gap-1">
                            <input type="hidden" name="toggle_freeze" value="1">
                            <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                            <?php if ($u['status'] === 'active'): ?>
                                <input class="form-control form-control-sm" name="reason" placeholder="Reason" style="max-width:120px">
                                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Freeze this user?');">Freeze</button>
                            <?php else: ?>
                                <button class="btn btn-sm btn-outline-success">Unfreeze</button>
                            <?php endif; ?>
                        </form>
                    <?php else: ?>
                        <span class="text-muted small">—</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
