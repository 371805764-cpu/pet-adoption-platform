<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();
require_once __DIR__ . '/../includes/portrait.php';
$_SESSION['listing_token'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && !$_FILES) {
    flash('The form was too large. Select a smaller image.', 'danger');
}

$editing = null;
$action = $_GET['action'] ?? 'list';

// Only the adoption workflow can mark a pet adopted. Listing controls are separate
// from edits so a previously opened form cannot overwrite an approval.
$db = get_pdo();
$today = $db->query('SELECT CURDATE()')->fetchColumn();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_pet'])) {
    if (!hash_equals($_SESSION['listing_token'], (string)($_POST['listing_token'] ?? ''))) {
        flash('Refresh the page and try again.', 'danger');
        redirect('admin/pets.php');
    }
    $petId = (int)($_POST['pet_id'] ?? 0);
    $birth = ($_POST['birth_date'] ?? '') ?: null;
    $age = $birth ? '' : trim($_POST['age_months'] ?? '');
    $weight = trim($_POST['weight_kg'] ?? '');
    $fields = [
        'shelter_id' => (int)($_POST['shelter_id'] ?? 0),
        'breed_id' => ($_POST['breed_id'] ?? '') !== '' ? (int)$_POST['breed_id'] : null,
        'nickname' => trim($_POST['nickname'] ?? ''),
        'birth_date' => $birth,
        'age_months' => $age === '' ? null : $age,
        'gender' => $_POST['gender'] ?? 'unknown',
        'color' => trim($_POST['color'] ?? ''),
        'personality' => trim($_POST['personality'] ?? ''),
        'weight_kg' => $weight === '' ? null : $weight,
        'health_status' => $_POST['health_status'] ?? 'healthy',
        'intake_date' => ($_POST['intake_date'] ?? '') ?: $today,
        'description' => trim($_POST['description'] ?? ''),
    ];
    $photo = trim($_POST['photo_url'] ?? '');
    $hasFile = ($_FILES['pet_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $remove = isset($_POST['remove_photo']);
    // The URL field is prefilled for external links and empty for local files.
    // An unchanged field must never write an old photo back over a newer one.
    $originalPhoto = $_POST['original_photo'] ?? null;
    $originalLink = is_pet_upload($originalPhoto) ? '' : ($originalPhoto ?? '');
    $changePhoto = $remove || $hasFile || $photo !== $originalLink;
    if ($fields['nickname'] === '' || $fields['shelter_id'] <= 0) {
        flash('Nickname and shelter are required.', 'danger');
    } elseif ($weight !== '' && (!preg_match('/^(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/D', $weight)
        || (float)$weight < 0.01 || (float)$weight > 999.99)) {
        flash('Enter a weight from 0.01 to 999.99 kg with up to two decimal places, or leave it blank.', 'danger');
    } elseif ($age !== '' && (!ctype_digit($age) || (int)$age >= 600)) {
        flash('Estimated age must be between 0 and 599 months.', 'danger');
    } elseif ($birth && ($birth > $today || $birth > $fields['intake_date'])) {
        flash('Birth date cannot be later than today or the intake date.', 'danger');
    } elseif (!$remove && !$hasFile && $photo !== '' && (strlen($photo) > 255 || !filter_var($photo, FILTER_VALIDATE_URL) || parse_url($photo, PHP_URL_SCHEME) !== 'https')) {
        flash('Use an HTTPS photo URL up to 255 characters.', 'danger');
    } else {
        $newFile = $oldPhoto = null;
        try {
            if ($hasFile && !$remove) $newFile = save_pet_upload($_FILES['pet_photo']);
            $db->beginTransaction();
            if ($petId > 0) {
                $current = $db->prepare('SELECT photo_url FROM pets WHERE pet_id=? FOR UPDATE');
                $current->execute([$petId]);
                $saved = $current->fetch();
                if (!$saved) throw new DomainException('This pet no longer exists.');
                $oldPhoto = $saved['photo_url'];
                if ($originalPhoto === null || ($changePhoto && ($oldPhoto ?? '') !== $originalPhoto)) {
                    throw new DomainException('The photo changed while you were editing. Nothing was saved. Check the latest photo before trying again.');
                }
            }
            if ($changePhoto) {
                $fields['photo_url'] = $remove ? null : ($newFile ?? ($photo !== '' ? $photo : null));
            }
            // Columns come exclusively from the fixed list above. New pets default to available.
            $columns = array_keys($fields);
            if ($petId > 0) {
                $assignments = implode('=?, ', $columns) . '=?';
                $db->prepare("UPDATE pets SET $assignments WHERE pet_id=?")
                   ->execute([...array_values($fields), $petId]);
            } else {
                $names = implode(', ', $columns);
                $slots = implode(', ', array_fill(0, count($columns), '?'));
                $db->prepare("INSERT INTO pets ($names) VALUES ($slots)")->execute(array_values($fields));
            }
            $id = $petId ?: (int)$db->lastInsertId();
            $db->commit();
            if (array_key_exists('photo_url', $fields) && $oldPhoto !== $fields['photo_url']) {
                discard_pet_upload($db, $oldPhoto);
            }
            audit($petId ? 'update_pet' : 'create_pet', 'pets', $id, $fields['nickname']);
            flash($petId ? 'Pet updated.' : 'Pet created.');
            redirect('admin/pets.php');
        } catch (DomainException | PDOException $ex) {
            if ($db->inTransaction()) $db->rollBack();
            discard_pet_upload($db, $newFile);
            flash($ex instanceof DomainException ? $ex->getMessage() : 'Could not save this pet. Check the dates and field lengths.', 'danger');
        }
    }
    if ($hasFile) flash('Select your photo again before saving.', 'warning');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['listing_action'])) {
    $id = (int)($_POST['pet_id'] ?? 0);
    $operation = $_POST['listing_action'];
    if (!hash_equals($_SESSION['listing_token'], (string)($_POST['listing_token'] ?? ''))) {
        flash('Refresh the page and try again.', 'danger');
        redirect('admin/pets.php');
    }
    try {
        // Serialize with submissions, withdrawals and approvals for this pet.
        $db->beginTransaction();
        $lock = $db->prepare('SELECT status, photo_url FROM pets WHERE pet_id=? FOR UPDATE');
        $lock->execute([$id]);
        $listing = $lock->fetch();
        $status = $listing['status'] ?? null;
        $record = $db->prepare('SELECT 1 FROM adoption_records WHERE pet_id=?');
        $record->execute([$id]);
        if (!$status || $status === 'adopted' || $record->fetchColumn()) {
            throw new DomainException('This listing no longer exists or has already been adopted.');
        }
        if ($operation === 'restore' && $status === 'removed') {
            $db->prepare("UPDATE pets SET status='available' WHERE pet_id=?")->execute([$id]);
            $message = 'Pet listed again. Previous applications remain closed.';
        } elseif ($operation === 'archive' && $status !== 'removed') {
            $db->prepare("UPDATE pets SET status='removed' WHERE pet_id=?")->execute([$id]);
            $db->prepare("UPDATE adoption_applications SET status='rejected', reviewed_by=?, reviewed_at=NOW(),
                review_comment='The shelter took this pet off the adoption list.'
                WHERE pet_id=? AND status='pending'")->execute([$_SESSION['user_id'], $id]);
            $message = 'Pet archived. Application history has been preserved.';
        } elseif ($operation === 'delete' && $status !== 'removed') {
            $history = $db->prepare('SELECT EXISTS(SELECT 1 FROM adoption_applications WHERE pet_id=?)
                OR EXISTS(SELECT 1 FROM pet_volunteer_assignments WHERE pet_id=?)');
            $history->execute([$id, $id]);
            if ($history->fetchColumn()) {
                throw new DomainException('This pet has linked records. Use Archive to keep its history.');
            }
            $db->prepare('DELETE FROM pets WHERE pet_id=?')->execute([$id]);
            $message = 'Pet deleted.';
        } else {
            throw new DomainException('The listing has changed. Please check its current status.');
        }
        $db->commit();
        if ($operation === 'delete') discard_pet_upload($db, $listing['photo_url']);
        audit($operation . '_pet', 'pets', $id, $message);
        flash($message);
    } catch (DomainException | PDOException $ex) {
        if ($db->inTransaction()) $db->rollBack();
        flash($ex instanceof DomainException ? $ex->getMessage() : 'Could not change the listing. Please refresh and try again.', 'danger');
    }
    redirect('admin/pets.php');
}


// ---------- READ ----------
if ($action === 'edit' && isset($_GET['id'])) {
    $stmt = get_pdo()->prepare('SELECT p.*, c.category_name FROM pets p LEFT JOIN breeds b ON b.breed_id=p.breed_id LEFT JOIN pet_categories c ON c.category_id=b.category_id WHERE p.pet_id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash('This pet no longer exists.', 'warning');
        redirect('admin/pets.php');
    }
}

$shelters = get_pdo()->query('SELECT shelter_id, name FROM shelters ORDER BY name')->fetchAll();
$breeds   = get_pdo()->query('SELECT b.breed_id, b.breed_name, c.category_name FROM breeds b JOIN pet_categories c ON c.category_id=b.category_id ORDER BY c.category_name, b.breed_name')->fetchAll();
$pets = $action === 'edit' ? [] : get_pdo()->query(
    'SELECT p.pet_id, p.nickname, p.photo_url, c.category_name, p.shelter_id, p.gender, p.status, p.intake_date, COALESCE(fn_age_months(p.birth_date), p.age_months) AS age_months,
            EXISTS(SELECT 1 FROM adoption_applications a WHERE a.pet_id=p.pet_id)
                OR EXISTS(SELECT 1 FROM pet_volunteer_assignments v WHERE v.pet_id=p.pet_id) AS has_history,
            b.breed_name, s.name AS shelter_name
     FROM pets p
     LEFT JOIN breeds b ON b.breed_id = p.breed_id
     LEFT JOIN pet_categories c ON c.category_id=b.category_id
     LEFT JOIN shelters s ON s.shelter_id = p.shelter_id
     ORDER BY p.pet_id'
)->fetchAll();

$petManager = true;
$pageTitle = $action === 'edit' ? ($editing ? 'Edit pet' : 'Add pet') : 'Manage Pets';
require __DIR__ . '/../includes/header.php';
?>
<section class="pm">
<?php if ($action === 'edit'):
    $v = ($fields ?? []) + ($editing ?: []);
    $savedPhoto = $editing['photo_url'] ?? '';
    $link = is_pet_upload($savedPhoto) ? '' : $savedPhoto;
    // Keep typed links on validation errors only if the photo is still current.
    if (isset($photo) && !$remove && !$hasFile && ($originalPhoto ?? '') === $savedPhoto) {
        $link = $photo;
    }
?>
    <a class="pm-back" href="<?= e(app_url('admin/pets.php')) ?>">← Manage pets</a>
    <h1><?= $editing ? 'Edit ' . e($editing['nickname']) : 'Add a pet' ?></h1>
    <form method="post" enctype="multipart/form-data" class="pm-editor">
        <input type="hidden" name="original_photo" value="<?= e($savedPhoto) ?>">
        <aside class="pm-panel pm-photo">
            <h2>Profile photo</h2>
            <?php portrait($v + ['pet_id'=>0, 'nickname'=>'New pet', 'category_name'=>'']); ?>
            <label class="pm-drop">
                <input type="file" id="pet-photo" name="pet_photo" accept="image/jpeg,image/png,image/webp">
                <strong>↑ &nbsp; Choose photo</strong>
                <span>or drop a photo here</span>
                <small>JPG, PNG or WebP · Up to 10 MB</small>
            </label>
            <div id="photo-note" role="status"></div>
            <button type="button" id="photo-reset" hidden>Undo photo change</button>
            <label class="form-label" for="photo">Or use a photo link</label>
            <input class="form-control" id="photo" type="url" pattern="https://.+" maxlength="255" name="photo_url" placeholder="https://…" value="<?= e($link) ?>">
            <?php if ($savedPhoto): ?>
                <label class="mt-3"><input type="checkbox" name="remove_photo"> Use the default illustration</label>
            <?php endif; ?>
        </aside>
        <div class="pm-panel">
            <h2>Pet details</h2>
            <input type="hidden" name="listing_token" value="<?= e($_SESSION['listing_token']) ?>">
            <input type="hidden" name="save_pet" value="1">
            <?php if ($editing): ?><input type="hidden" name="pet_id" value="<?= (int)$editing['pet_id'] ?>"><?php endif; ?>
            <div class="row g-3">
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="nickname">Nickname *</label>
                    <input id="nickname" class="form-control" name="nickname" value="<?= e($v['nickname'] ?? '') ?>" required>
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="shelter_id">Shelter *</label>
                    <select id="shelter_id" class="form-select" name="shelter_id" required>
                        <?php foreach ($shelters as $s): ?>
                            <option value="<?= (int)$s['shelter_id'] ?>" <?= isset($v['shelter_id']) && (int)$v['shelter_id'] === (int)$s['shelter_id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="breed_id">Breed</label>
                    <select id="breed_id" class="form-select" name="breed_id">
                        <option value="">— None —</option>
                        <?php foreach ($breeds as $b): ?>
                            <option value="<?= (int)$b['breed_id'] ?>" <?= isset($v['breed_id']) && (int)$v['breed_id'] === (int)$b['breed_id'] ? 'selected' : '' ?>>
                                <?= e($b['category_name'] . ' / ' . $b['breed_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="birth-date">Birth date</label>
                    <input type="date" class="form-control" name="birth_date" id="birth-date" max="<?= e($today) ?>" value="<?= e($v['birth_date'] ?? '') ?>">
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="estimate">Est. age (months)</label>
                    <input type="number" class="form-control" name="age_months" id="estimate" min="0" max="599" placeholder="Only if birth date is unknown" value="<?= e($v['age_months'] ?? '') ?>">
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="gender">Gender</label>
                    <select id="gender" class="form-select" name="gender">
                        <?php foreach (['male','female','unknown'] as $g): ?>
                            <option value="<?= $g ?>" <?= ($v['gender'] ?? '') === $g ? 'selected' : '' ?>><?= ucfirst($g) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="color">Color</label>
                    <input id="color" class="form-control" name="color" value="<?= e($v['color'] ?? '') ?>">
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="weight_kg">Weight (kg)</label>
                    <input id="weight_kg" type="number" min="0.01" max="999.99" step="0.01" class="form-control" name="weight_kg" value="<?= e($v['weight_kg'] ?? '') ?>">
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="health_status">Health status</label>
                    <select id="health_status" class="form-select" name="health_status">
                        <?php foreach (['healthy','treatment','special_care'] as $h): ?>
                            <option value="<?= $h ?>" <?= ($v['health_status'] ?? '') === $h ? 'selected' : '' ?>><?= ucfirst(str_replace('_',' ',$h)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label">Status</label>
                    <output class="form-control bg-light"><?= e(($v['status'] ?? '') === 'removed' ? 'Archived' : ucfirst($v['status'] ?? 'available')) ?></output>
                </div>
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="intake_date">Intake date</label>
                    <input id="intake_date" type="date" class="form-control" name="intake_date" value="<?= e($v['intake_date'] ?? $today) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label" for="personality">Personality</label>
                    <input id="personality" class="form-control" name="personality" value="<?= e($v['personality'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label" for="description">Description</label>
                    <textarea id="description" class="form-control" name="description" rows="2"><?= e($v['description'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="pm-save">
                <button class="btn btn-brand"><?= $editing ? 'Save changes' : 'Create pet' ?></button>
                <a class="btn btn-outline-secondary" href="<?= e(app_url('admin/pets.php')) ?>">Cancel</a>
            </div>
        </div>
    </form>
<?php else:
    $counts = array_count_values(array_column($pets, 'status'));
    $labels = [''=>'All pets', 'available'=>'Available', 'pending'=>'Pending', 'adopted'=>'Adopted', 'removed'=>'Archived'];
?>
    <header class="pm-banner">
        <div>
            <h1>Manage pets</h1>
            <p>Update profiles, photos and adoption listings.</p>
        </div>
        <a class="btn btn-brand" href="<?= e(app_url('admin/pets.php?action=edit')) ?>">＋ Add pet</a>
    </header>
    <div class="pm-panel pm-list">
        <div class="pm-tools">
            <div class="pm-tabs" role="group" aria-label="Filter by status">
                <?php foreach ($labels as $key=>$label): ?>
                    <button type="button" data-status="<?= $key ?>" aria-pressed="<?= $key === '' ? 'true' : 'false' ?>">
                        <?= $label ?> <small><?= $key === '' ? count($pets) : ($counts[$key] ?? 0) ?></small>
                    </button>
                <?php endforeach; ?>
            </div>
            <input class="form-control" id="pm-search" type="search" aria-label="Search by name or breed" placeholder="Search name or breed">
            <select class="form-select" id="pm-shelter" aria-label="Filter by shelter">
                <option value="">All shelters</option>
                <?php foreach ($shelters as $s): ?>
                    <option value="<?= (int)$s['shelter_id'] ?>"><?= e($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <table>
        <thead><tr><th>Pet &amp; breed</th><th>Shelter</th><th>Gender</th><th>Age</th><th>Status</th><th>Intake</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($pets as $p):
            $edit = app_url('admin/pets.php?action=edit&id=' . $p['pet_id']);
        ?>
            <tr data-state="<?= e($p['status']) ?>" data-shelter="<?= (int)$p['shelter_id'] ?>">
                <td><a class="pm-pet" href="<?= e($edit) ?>">
                    <?php portrait($p); ?>
                    <span><strong><?= e($p['nickname']) ?></strong><small><?= e($p['breed_name'] ?? '—') ?> · #<?= (int)$p['pet_id'] ?></small></span>
                </a></td>
                <td><?= e($p['shelter_name'] ?? '—') ?></td>
                <td><?= e(ucfirst($p['gender'])) ?></td>
                <td><?= $p['age_months'] !== null ? (int)$p['age_months'] . ' mo' : '—' ?></td>
                <td><span class="badge-soft bg-<?= e($p['status']) ?>"><?= e($labels[$p['status']]) ?></span></td>
                <td><span class="pm-date">Intake </span><?= e($p['intake_date']) ?></td>
                <td>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e($edit) ?>">Edit</a>
                    <?php if ($p['status'] !== 'adopted'):
                        $op = $p['status'] === 'removed' ? 'restore' : ($p['has_history'] ? 'archive' : 'delete');
                        $prompt = match ($op) {
                            'archive' => 'Archive this pet? All pending applications will be closed with an explanation. History will be kept.',
                            'restore' => 'List this pet again? Previous applications will stay closed.',
                            'delete' => 'Permanently delete this pet? This cannot be undone.',
                        };
                    ?>
                        <form method="post" class="d-inline" data-confirm="<?= e($prompt) ?>" onsubmit="return confirm(this.dataset.confirm)">
                            <input type="hidden" name="pet_id" value="<?= (int)$p['pet_id'] ?>">
                            <input type="hidden" name="listing_token" value="<?= e($_SESSION['listing_token']) ?>">
                            <button class="btn btn-sm btn-outline-<?= $op === 'restore' ? 'success' : 'danger' ?>"
                                    name="listing_action" value="<?= $op ?>"><?= ucfirst($op) ?></button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
        <div id="pm-empty" class="text-center p-4" <?= $pets ? 'hidden' : '' ?>>No matching pets. <button type="button">Clear filters</button></div>
        <div class="pm-foot"><span aria-live="polite" id="pm-count"><?= count($pets) ?> pets</span> · Archiving hides a pet and closes pending applications. Its history is kept.</div>
    </div>
<?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
