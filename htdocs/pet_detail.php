<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/pet-filters.php';
$filters = pet_filters($_GET);

$backUrl = 'index.php' . ($filters ? '?' . http_build_query($filters) : '') . '#pets';
$petId = (int)($_GET['id'] ?? 0);
$petQuery = '?' . http_build_query(['pet'=>$petId] + $filters);
$loginUrl = 'login.php' . $petQuery;
$stmt = get_pdo()->prepare(
    'SELECT p.*, COALESCE(fn_age_months(p.birth_date), p.age_months) AS current_age, b.breed_name, c.category_name, s.name AS shelter_name, s.city AS shelter_city
     FROM pets p
     LEFT JOIN breeds b         ON b.breed_id = p.breed_id
     LEFT JOIN pet_categories c ON c.category_id = b.category_id
     LEFT JOIN shelters s       ON s.shelter_id = p.shelter_id
     WHERE p.pet_id = ?'
);
$stmt->execute([$petId]);
$pet = $stmt->fetch();
if ($pet && $pet['status'] === 'removed' && !is_admin()) {
    // Preserve access through the applicant's history, but hide archived public listings.
    $linked = get_pdo()->prepare('SELECT 1 FROM adoption_applications WHERE user_id=? AND pet_id=? LIMIT 1');
    $linked->execute([$_SESSION['user_id'] ?? 0, $petId]);
    if (!$linked->fetchColumn()) $pet = false;
}

if (!$pet) {
    http_response_code(404);
    $pageTitle = 'Pet not found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="alert alert-warning">Sorry, that pet could not be found. <a href="' . e(app_url($backUrl)) . '">Back to pets</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$applyError = null;

// Handle the adoption application form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply'])) {
    verify_csrf();
    if (!is_logged_in()) {
        redirect($loginUrl);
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
$adoptedOn = null;
if ($u) {
    $s2 = get_pdo()->prepare(
        'SELECT status, submitted_at FROM adoption_applications
         WHERE user_id = ? AND pet_id = ? ORDER BY submitted_at DESC'
    );
    $s2->execute([$u['user_id'], $petId]);
    $myApps = $s2->fetchAll();
    if ($pet['status'] === 'adopted' && in_array('approved', array_column($myApps, 'status'), true)) {
        $record = get_pdo()->prepare('SELECT adoption_date FROM adoption_records WHERE pet_id=? AND adopter_id=?');
        $record->execute([$petId, $u['user_id']]);
        $adoptedOn = $record->fetchColumn();
    }
}

$adoptionPage = true;
$pageTitle = $pet['nickname'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/portrait.php';
?>
<div class="adoption">
    <a class="back-pets" href="<?= e(app_url($backUrl)) ?>">← <?= $filters ? 'Back to results' : 'Back to all pets' ?></a>
    <div class="pet-layout">
        <aside class="pet-location">
            <?php portrait($pet); ?>
            <div>
                <img src="<?= e(app_url('assets/art/paw.svg')) ?>" alt="" width="30">
                <div>
                    <strong><?= e($pet['shelter_name'] ?? 'Shelter not listed') ?></strong>
                    <p><?= e($pet['shelter_city'] ?? '') ?> · Intake on <?= date('M j, Y', strtotime($pet['intake_date'])) ?></p>
                </div>
            </div>
        </aside>
        <article class="pet-story">
            <div class="adoption-title">
                <h1><?= e($pet['nickname']) ?></h1>
                <span class="badge-soft bg-<?= e($pet['status']) ?>"><?= e(ucfirst($pet['status'])) ?></span>
            </div>
            <p><?= e($pet['breed_name'] ?? 'Unknown breed') ?> · <?= e($pet['category_name'] ?? 'Other') ?></p>
            <dl class="pet-facts">
                <div><dt>Gender</dt><dd><?= e(ucfirst($pet['gender'])) ?></dd></div>
                <div><dt>Age (approx.)</dt><dd><?= $pet['current_age'] !== null ? (int)$pet['current_age'] . ' mo' : 'Unknown' ?></dd></div>
                <div><dt>Weight</dt><dd><?= $pet['weight_kg'] ? (float)$pet['weight_kg'] . ' kg' : 'Unknown' ?></dd></div>
                <div><dt>Color</dt><dd><?= e($pet['color'] ?: 'Unknown') ?></dd></div>
            </dl>
            <h2>About <?= e($pet['nickname']) ?></h2>
            <p><?= nl2br(e($pet['description'] ?? '')) ?></p>
            <div class="temperament">
                <?php foreach (array_filter(array_map('trim', explode(',', $pet['personality'] ?? ''))) as $trait): ?>
                    <span><?= e(ucfirst($trait)) ?></span>
                <?php endforeach; ?>
            </div>
            <p class="health-note"><strong>Health</strong> · <?= e(ucfirst(str_replace('_', ' ', $pet['health_status']))) ?></p>

        <?php if ($adoptedOn): ?>
            <section class="homecoming">
                <h2>Welcome home, <?= e($pet['nickname']) ?>!</h2>
                <p>You adopted <?= e($pet['nickname']) ?> on <?= date('M j, Y', strtotime($adoptedOn)) ?>.</p>
                <a href="<?= e(app_url('my_applications.php?status=approved')) ?>">View approved applications →</a>
            </section>
        <?php elseif (in_array('pending', array_column($myApps, 'status'), true)): ?>
            <div class="alert alert-info">
                <strong>Application pending</strong> &middot; Your application is under review.
                <a href="<?= e(app_url('my_applications.php')) ?>">View or withdraw application</a>
            </div>
        <?php elseif ($pet['status'] === 'available'): ?>
            <hr>
            <h2>Adopt <?= e($pet['nickname']) ?></h2>

            <?php if ($applyError): ?>
                <div class="alert alert-danger"><?= e($applyError) ?></div>
            <?php endif; ?>

            <?php if (!$u): ?>
                <a class="btn btn-brand" href="<?= e(app_url($loginUrl)) ?>">Log in to apply →</a>
            <?php elseif ($u['status'] === 'frozen'): ?>
                <div class="alert alert-danger">Your account is frozen, so you cannot submit new applications.</div>
            <?php else: ?>
                <?php if ($myApps): ?>
                    <div class="alert alert-info">
                        Previous applications for <?= e($pet['nickname']) ?>:
                        <?php foreach ($myApps as $a): ?>
                            <span class="badge-soft bg-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <form method="post" class="adoption-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="apply" value="1">
                    <div class="mb-3">
                        <label class="form-label" for="motivation">Why do you want to adopt <?= e($pet['nickname']) ?>? *</label>
                        <textarea class="form-control" name="motivation" id="motivation" rows="3" required><?= e($motivation ?? '') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="living_area">Your living area (province / city / district)</label>
                        <input class="form-control" name="living_area" id="living_area" maxlength="80" value="<?= e($livingArea ?? '') ?>" placeholder="e.g. Nanshan, Shenzhen">
                    </div>
                    <button class="btn btn-brand" type="submit">Submit application</button>
                    <p class="small text-muted mt-2 mb-0">Tip: complete your profile details after submitting — the admin reviews them.</p>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <div class="alert alert-secondary">This pet is not currently available for adoption (status: <?= e($pet['status']) ?>).</div>
        <?php endif; ?>
        </article>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
