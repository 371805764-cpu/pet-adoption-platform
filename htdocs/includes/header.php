<?php
/**
 * Shared page header. Expects $pageTitle (string) to be set before include.
 */
$pageTitle = $pageTitle ?? 'PawHome';
$u = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | PawHome</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(app_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark" style="background:#3d405b;">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="<?= e(app_url('index.php')) ?>">
            <span class="paw"><i class="bi bi-paw-fill"></i></span>PawHome
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="<?= e(app_url('index.php')) ?>">Browse Pets</a></li>
                <?php if (is_logged_in()): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(app_url('my_applications.php')) ?>">My Applications</a></li>
                <?php endif; ?>
                <?php if (is_admin()): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">Admin</a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/pets.php')) ?>">Manage Pets</a></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/applications.php')) ?>">Review Applications</a></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/records.php')) ?>">Adoption Records</a></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/followups.php')) ?>">Follow-up Visits</a></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/users.php')) ?>">Manage Users</a></li>
                        </ul>
                    </li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link" href="<?= e(app_url('sql_queries.php')) ?>">SQL Queries</a></li>
            </ul>
            <ul class="navbar-nav">
                <?php if ($u): ?>
                    <li class="nav-item"><span class="nav-link">Hi, <?= e($u['full_name']) ?><?= is_admin() ? ' (admin)' : '' ?></span></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(app_url('logout.php')) ?>">Logout</a></li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(app_url('login.php')) ?>">Login</a></li>
                    <li class="nav-item"><a class="btn btn-brand btn-sm mt-1 ms-2" href="<?= e(app_url('register.php')) ?>">Register</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="container py-4">
<?php foreach (flash_messages() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($f['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endforeach; ?>
