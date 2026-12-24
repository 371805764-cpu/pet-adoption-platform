<?php
require_once __DIR__ . '/includes/db.php';

$petId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = get_pdo()->prepare(
    'SELECT p.*, b.breed_name, c.category_name, s.name AS shelter_name, s.city AS shelter_city
     FROM pets p
     LEFT JOIN breeds b         ON b.breed_id = p.breed_id
     LEFT JOIN pet_categories c ON c.category_id = b.category_id
     LEFT JOIN shelters s       ON s.shelter_id = p.shelter_id
     WHERE p.pet_id = ?'
);
$stmt->execute([$petId]);
$pet = $stmt->fetch();

if (!$pet) {
    http_response_code(404);
    $pageTitle = 'Pet not found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="alert alert-warning">Sorry, that pet could not be found. <a href="' . e(app_url('index.php')) . '">Back to pets</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$applyError = null;

// Handle the adoption application form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply'])) {
    if (!is_logged_in()) {
        redirect('login.php');
    }
    $motivation = trim($_POST['motivation'] ?? '');
    $livingArea = trim($_POST['living_area'] ?? '');

    if ($motivation === '') {
        $applyError = 'Please tell us why you would like to adopt this pet.';
    } elseif ($pet['status'] !== 'available') {
        $applyError = 'Sorry, this pet is no longer available for adoption.';
    } else {
        try {
            $call = get_pdo()->prepare('CALL sp_submit_application(?, ?, ?, ?, @new_id)');
            $call->execute([$_SESSION['user_id'], $petId, $motivation, $livingArea]);
            $call->closeCursor();
            $newId = (int)get_pdo()->query('SELECT @new_id')->fetchColumn();
            audit('submit_application', 'adoption_applications', $newId, 'Submitted application for pet #' . $petId);
            flash('Your application has been submitted. We will review it shortly.');
            redirect('my_applications.php');
        } catch (PDOException $ex) {
            $applyError = $ex->getCode() === '45000'
                ? $ex->errorInfo[2]
                : 'Could not submit your application. Please refresh and try again.';
        }
    }
}

$u = current_user();
$myApps = [];
if ($u) {
    $s2 = get_pdo()->prepare(
        'SELECT status, submitted_at FROM adoption_applications
         WHERE user_id = ? AND pet_id = ? ORDER BY submitted_at DESC'
    );
    $s2->execute([$u['user_id'], $petId]);
    $myApps = $s2->fetchAll();
}

$pageTitle = $pet['nickname'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/portrait.php';
?>
<a href="<?= e(app_url('index.php')) ?>" class="d-inline-block mb-3">&larr; Back to all pets</a>

<div class="row g-4">
    <div class="col-md-5">
        <div class="card card-pet">
            <?php portrait($pet); ?>
        </div>
    </div>
    <div class="col-md-7">
        <div class="d-flex justify-content-between align-items-start">
            <h1 class="mb-1"><?= e($pet['nickname']) ?></h1>
            <span class="badge-soft bg-<?= e($pet['status']) ?> fs-6"><?= e(ucfirst($pet['status'])) ?></span>
        </div>
        <p class="text-muted mb-3"><?= e($pet['breed_name'] ?? 'Unknown breed') ?> &middot; <?= e($pet['category_name'] ?? 'Other') ?></p>

        <table class="table table-borderless mb-4">
            <tr><th style="width:35%">Gender</th><td><?= e(ucfirst($pet['gender'])) ?></td></tr>
            <tr><th>Color</th><td><?= e($pet['color'] ?? 'Not specified') ?></td></tr>
            <tr><th>Age (approx.)</th><td><?= $pet['age_months'] ? (int)$pet['age_months'] . ' months' : 'Unknown' ?></td></tr>
            <tr><th>Weight</th><td><?= $pet['weight_kg'] ? e((string)$pet['weight_kg']) . ' kg' : 'Unknown' ?></td></tr>
            <tr><th>Health</th><td><?= e(ucfirst(str_replace('_', ' ', $pet['health_status']))) ?></td></tr>
            <tr><th>Personality</th><td><?= e($pet['personality'] ?? '—') ?></td></tr>
            <tr><th>Shelter</th><td><?= e($pet['shelter_name'] ?? '—') ?><?= $pet['shelter_city'] ? ' (' . e($pet['shelter_city']) . ')' : '' ?></td></tr>
            <tr><th>Intake date</th><td><?= e($pet['intake_date']) ?></td></tr>
        </table>

        <p><?= nl2br(e($pet['description'] ?? '')) ?></p>

        <?php if (in_array('pending', array_column($myApps, 'status'), true)): ?>
            <div class="alert alert-info">
                <strong>Application pending</strong> &middot; Your application is under review.
                <a href="<?= e(app_url('my_applications.php')) ?>">View or withdraw application</a>
            </div>
        <?php elseif ($pet['status'] === 'available'): ?>
            <hr>
            <h4>Adopt <?= e($pet['nickname']) ?></h4>

            <?php if ($applyError): ?>
                <div class="alert alert-danger"><?= e($applyError) ?></div>
            <?php endif; ?>

            <?php if (!$u): ?>
                <a class="btn btn-brand" href="<?= e(app_url('login.php?pet=' . $petId)) ?>">Log in to apply →</a>
            <?php elseif ($u['status'] === 'frozen'): ?>
                <div class="alert alert-danger">Your account is frozen, so you cannot submit new applications.</div>
            <?php else: ?>
                <?php if ($myApps): ?>
                    <div class="alert alert-info">
                        You already applied for <?= e($pet['nickname']) ?>:
                        <?php foreach ($myApps as $a): ?>
                            <span class="badge-soft bg-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <form method="post" class="card p-3 border-0 shadow-sm">
                    <input type="hidden" name="apply" value="1">
                    <div class="mb-3">
                        <label class="form-label">Why do you want to adopt <?= e($pet['nickname']) ?>? *</label>
                        <textarea class="form-control" name="motivation" rows="3" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Your living area (province / city / district)</label>
                        <input class="form-control" name="living_area" placeholder="e.g. Nanshan, Shenzhen">
                    </div>
                    <button class="btn btn-brand" type="submit">Submit application</button>
                    <p class="small text-muted mt-2 mb-0">Tip: complete your profile details after submitting — the admin reviews them.</p>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <div class="alert alert-secondary">This pet is not currently available for adoption (status: <?= e($pet['status']) ?>).</div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
