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
    <link rel="icon" href="<?= e(app_url('assets/art/paw.svg')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('assets/vendor/bootstrap.min.css')) ?>">
    <link href="<?= e(app_url('assets/css/style.css')) ?>" rel="stylesheet">
    <?php if (!empty($isDashboard)): ?>
        <link href="<?= e(app_url('assets/css/dashboard.css')) ?>" rel="stylesheet">
    <?php endif; ?>
    <?php if (!empty($isSqlPage)): ?>
        <link href="<?= e(app_url('assets/css/queries.css')) ?>" rel="stylesheet">
    <?php endif; ?>
    <?php if (isset($registering)): ?>
        <link href="<?= e(app_url('assets/css/account.css')) ?>" rel="stylesheet">
    <?php endif; ?>
    <?php if (!empty($adoptionPage)): ?>
        <link href="<?= e(app_url('assets/css/adoption.css')) ?>" rel="stylesheet">
    <?php endif; ?>
    <?php if (!empty($petManager)): ?>
        <link href="<?= e(app_url('assets/css/pet-manager.css')) ?>" rel="stylesheet">
        <script defer src="<?= e(app_url('assets/js/pet-manager.js')) ?>"></script>
    <?php endif; ?>
    <?php if (!empty($reviewPage)): ?>
        <link href="<?= e(app_url('assets/css/reviews.css')) ?>" rel="stylesheet">
    <?php endif; ?>
    <?php if (!empty($userManager)): ?>
        <link href="<?= e(app_url('assets/css/users.css')) ?>" rel="stylesheet">
        <script defer src="<?= e(app_url('assets/js/users.js')) ?>"></script>
    <?php endif; ?>
    <?php if (!empty($carePage)): ?>
        <link href="<?= e(app_url('assets/css/care.css')) ?>" rel="stylesheet">
    <?php endif; ?>
</head>
<body<?= !empty($isHome) ? ' class="home"' : '' ?>>
<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="<?= e(app_url('index.php')) ?>">
            <img src="<?= e(app_url('assets/art/paw.svg')) ?>" width="33" alt="">PawHome
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" aria-label="Toggle navigation" data-bs-target="#mainNav">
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
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/dashboard.php')) ?>">Dashboard</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/pets.php')) ?>">Manage Pets</a></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/applications.php')) ?>">Review Applications</a></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/records.php')) ?>">Adoption Records</a></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/followups.php')) ?>">Follow-up Visits</a></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('admin/users.php')) ?>">Manage Users</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?= e(app_url('sql_queries.php')) ?>">SQL Queries</a></li>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav">
                <?php if ($u): ?>
                    <li class="nav-item"><span class="nav-link">Hi, <?= e($u['full_name']) ?><?= is_admin() ? ' (admin)' : '' ?></span></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(app_url('logout.php')) ?>">Logout</a></li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(app_url('login.php' . ($petQuery ?? ''))) ?>">Log in</a></li>
                    <li class="nav-item"><a class="btn btn-brand ms-lg-2" href="<?= e(app_url('register.php' . ($petQuery ?? ''))) ?>">Sign up</a></li>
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
