<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();

$_SESSION['user_action_token'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['account_action'] ?? '';
    if (!hash_equals($_SESSION['user_action_token'], (string)($_POST['token'] ?? ''))
        || !in_array($action, ['freeze','unfreeze'], true)) {
        flash('Refresh the user list and try again.', 'warning');
        redirect('admin/users.php');
    }
    $freeze = $action === 'freeze';
    $reason = trim($_POST['reason'] ?? '') ?: 'Violation of shelter rules';
    if ($freeze && preg_match('/^.{256}/us', $reason)) {
        flash('Keep the freeze reason within 255 characters.', 'warning');
        redirect('admin/users.php');
    }
    $name = get_pdo()->prepare('SELECT username FROM users WHERE user_id = ?');
    $name->execute([$uid]);
    $username = $name->fetchColumn();

    // Only apply the requested transition, even if another admin updated the account.
    $update = get_pdo()->prepare("UPDATE users SET status=?, frozen_reason=?
        WHERE user_id=? AND status=? AND role='user' AND user_id<>?");
    $update->execute([$freeze ? 'frozen' : 'active', $freeze ? $reason : null,
                      $uid, $freeze ? 'active' : 'frozen', $_SESSION['user_id']]);
    if ($update->rowCount()) {
        $message = ($freeze ? 'Froze ' : 'Unfroze ') . '@' . $username;
        audit($action . '_user', 'users', $uid, $message . ($freeze ? ': ' . $reason : ''));
        flash($message . '.');
    } else {
        flash('This account has changed or cannot be updated. Check the current status.', 'warning');
    }
    redirect('admin/users.php');
}

$users = get_pdo()->query(
    'SELECT u.user_id, u.username, u.full_name, u.email, u.role, u.status, u.frozen_reason,
            (SELECT COUNT(*) FROM adoption_applications a WHERE a.user_id = u.user_id) AS app_count
     FROM users u ORDER BY u.user_id'
)->fetchAll();

$counts = array_count_values(array_column($users, 'status'));
$counts['all'] = count($users);
$userManager = true;
$pageTitle = 'Manage Users';
require __DIR__ . '/../includes/header.php';
?>
<section class="um">
    <header class="um-hero">
        <h1>Manage users</h1>
        <p>Find an account, check its status or manage access.</p>
        <div aria-hidden="true">
            <?php foreach ([6,1,5] as $pet): ?>
                <img src="<?= e(app_url("assets/art/peek-$pet.svg")) ?>" alt="">
            <?php endforeach; ?>
        </div>
    </header>
    <div class="um-panel">
        <div class="um-tools">
            <div role="group" aria-label="Account status">
                <?php foreach (['all'=>'All users','active'=>'Active','frozen'=>'Frozen'] as $key=>$label): ?>
                    <button type="button" data-filter="<?= $key ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>">
                        <?= $label ?> <small><?= $counts[$key] ?? 0 ?></small>
                    </button>
                <?php endforeach; ?>
            </div>
            <input type="search" class="form-control" aria-label="Search name, username or email" placeholder="Search name, username or email">
            <select class="form-select" aria-label="Filter by role">
                <option value="">All roles</option>
                <option value="admin">Admin</option>
                <option value="user">User</option>
            </select>
        </div>
        <table aria-label="User accounts">
            <thead><tr><th>Account</th><th>Email</th><th>Role</th><th>Account status</th><th>Applications</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($users as $user):
                $id = (int)$user['user_id'];
                $name = $user['full_name'] ?: $user['username'];
                $frozen = $user['status'] === 'frozen';
                $self = $id === (int)$_SESSION['user_id'];
                preg_match_all('/(?:^|\s)(\S)/u', $name, $parts);
                $initials = strtoupper(implode('', array_slice($parts[1], 0, 2)));
            ?>
                <tr data-status="<?= e($user['status']) ?>" data-role="<?= e($user['role']) ?>">
                    <td><div class="um-name">
                        <span class="um-avatar" aria-hidden="true"><?= e($initials) ?></span>
                        <div><strong><?= e($name) ?></strong><small>@<?= e($user['username']) ?> · #<?= $id ?></small></div>
                    </div></td>
                    <td><?= e($user['email']) ?></td>
                    <td><?= e(ucfirst($user['role'])) ?></td>
                    <td>
                        <span class="badge-soft bg-<?= e($user['status']) ?>"><?= e(ucfirst($user['status'])) ?></span>
                        <?php if ($frozen): ?>
                            <small>Reason: <?= e($user['frozen_reason'] ?: 'Not recorded') ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?= (int)$user['app_count'] ?><span> <?= (int)$user['app_count'] === 1 ? 'application' : 'applications' ?></span></td>
                    <td>
                        <?php if ($self || $user['role'] === 'admin'): ?>
                            <small><?= $self ? 'Your account' : 'Admin account' ?></small>
                        <?php else: ?>
                            <button type="button" data-id="<?= $id ?>" data-user="<?= e($user['username']) ?>"
                                    data-action="<?= $frozen ? 'unfreeze' : 'freeze' ?>"><?= $frozen ? 'Unfreeze' : 'Freeze' ?></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="um-empty" hidden>No accounts match these filters. <button type="button">Clear filters</button></div>
        <div class="um-foot"><span role="status"><?= count($users) ?> accounts</span> · Frozen users cannot submit new adoption applications.</div>
    </div>
    <dialog aria-labelledby="um-title">
        <form method="post">
            <input type="hidden" name="token" value="<?= e($_SESSION['user_action_token']) ?>">
            <input type="hidden" name="user_id">
            <input type="hidden" name="account_action">
            <h2 id="um-title"></h2>
            <p></p>
            <label>Freeze reason (optional)
                <textarea class="form-control" name="reason" rows="3" maxlength="255" placeholder="Violation of shelter rules"></textarea>
            </label>
            <div class="um-confirm">
                <button type="button">Cancel</button>
                <button type="submit"></button>
            </div>
        </form>
    </dialog>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
