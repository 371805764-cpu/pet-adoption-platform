<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();

$editing = null;
$action = $_GET['action'] ?? 'list';

// Only the adoption workflow can mark a pet adopted. Listing controls are separate
// from edits so a previously opened form cannot overwrite an approval.
$db = get_pdo();
$today = $db->query('SELECT CURDATE()')->fetchColumn();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_pet'])) {
    $petId = (int)($_POST['pet_id'] ?? 0);
    $birth = $_POST['birth_date'] ?: null;
    $age = $birth ? '' : trim($_POST['age_months'] ?? '');
    $weight = trim($_POST['weight_kg'] ?? '');
    $fields = [
        'shelter_id' => (int)($_POST['shelter_id'] ?? 0),
        'breed_id' => ($_POST['breed_id'] ?? '') !== '' ? (int)$_POST['breed_id'] : null,
        'nickname' => trim($_POST['nickname'] ?? ''),
        'birth_date' => $birth,
        'age_months' => $age === '' ? null : $age,
        'gender' => $_POST['gender'] ?? 'unknown',
        'photo_url' => trim($_POST['photo_url'] ?? '') ?: null,
        'color' => trim($_POST['color'] ?? ''),
        'personality' => trim($_POST['personality'] ?? ''),
        'weight_kg' => $weight === '' ? null : $weight,
        'health_status' => $_POST['health_status'] ?? 'healthy',
        'intake_date' => $_POST['intake_date'] ?: $today,
        'description' => trim($_POST['description'] ?? ''),
    ];
    $photo = $fields['photo_url'];
    if ($fields['nickname'] === '' || $fields['shelter_id'] <= 0) {
        flash('Nickname and shelter are required.', 'danger');
    } elseif ($weight !== '' && (!preg_match('/^(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/D', $weight)
        || (float)$weight < 0.01 || (float)$weight > 999.99)) {
        flash('Enter a weight from 0.01 to 999.99 kg with up to two decimal places, or leave it blank.', 'danger');
    } elseif ($age !== '' && (!ctype_digit($age) || (int)$age >= 600)) {
        flash('Estimated age must be between 0 and 599 months.', 'danger');
    } elseif ($birth && ($birth > $today || $birth > $fields['intake_date'])) {
        flash('Birth date cannot be later than today or the intake date.', 'danger');
    } elseif ($photo && (strlen($photo) > 255 || !filter_var($photo, FILTER_VALIDATE_URL) || parse_url($photo, PHP_URL_SCHEME) !== 'https')) {
        flash('Use an HTTPS photo URL up to 255 characters.', 'danger');
    } else {
        try {
            // Columns come exclusively from the fixed list above. New pets default to available.
            $columns = array_keys($fields);
            if ($petId > 0) {
                $assignments = implode('=?, ', $columns) . '=?';
                $db->prepare("UPDATE pets SET $assignments WHERE pet_id=?")
                   ->execute([...array_values($fields), $petId]);
                audit('update_pet', 'pets', $petId, 'Updated pet ' . $fields['nickname']);
                flash('Pet updated.');
            } else {
                $names = implode(', ', $columns);
                $slots = implode(', ', array_fill(0, count($columns), '?'));
                $db->prepare("INSERT INTO pets ($names) VALUES ($slots)")->execute(array_values($fields));
                audit('create_pet', 'pets', (int)$db->lastInsertId(), 'Created pet ' . $fields['nickname']);
                flash('Pet created.');
            }
            redirect('admin/pets.php');
        } catch (PDOException $ex) {
            flash('Could not save this pet. Check the dates, field lengths and selected shelter.', 'danger');
        }
    }
}

$_SESSION['listing_token'] ??= bin2hex(random_bytes(32));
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
        $lock = $db->prepare('SELECT status FROM pets WHERE pet_id=? FOR UPDATE');
        $lock->execute([$id]);
        $status = $lock->fetchColumn();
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
    $stmt = get_pdo()->prepare('SELECT * FROM pets WHERE pet_id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash('This pet no longer exists.', 'warning');
        redirect('admin/pets.php');
    }
}

$shelters = get_pdo()->query('SELECT shelter_id, name FROM shelters ORDER BY name')->fetchAll();
$breeds   = get_pdo()->query('SELECT b.breed_id, b.breed_name, c.category_name FROM breeds b JOIN pet_categories c ON c.category_id=b.category_id ORDER BY c.category_name, b.breed_name')->fetchAll();
$pets = get_pdo()->query(
    'SELECT p.pet_id, p.nickname, p.gender, p.status, p.intake_date, COALESCE(fn_age_months(p.birth_date), p.age_months) AS age_months,
            EXISTS(SELECT 1 FROM adoption_applications a WHERE a.pet_id=p.pet_id)
                OR EXISTS(SELECT 1 FROM pet_volunteer_assignments v WHERE v.pet_id=p.pet_id) AS has_history,
            b.breed_name, s.name AS shelter_name
     FROM pets p
     LEFT JOIN breeds b ON b.breed_id = p.breed_id
     LEFT JOIN shelters s ON s.shelter_id = p.shelter_id
     ORDER BY p.pet_id'
)->fetchAll();

$pageTitle = 'Manage Pets';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Manage Pets</h2>
    <a class="btn btn-brand" href="<?= e(app_url('admin/pets.php?action=edit')) ?>">+ Add pet</a>
</div>

<?php if ($action === 'edit'): $v = ($fields ?? []) + ($editing ?: []); ?>
    <div class="card p-4 mb-4 border-0 shadow-sm">
        <h5><?= $editing ? 'Edit pet #' . (int)$editing['pet_id'] : 'New pet' ?></h5>
        <form method="post">
            <input type="hidden" name="save_pet" value="1">
            <?php if ($editing): ?><input type="hidden" name="pet_id" value="<?= (int)$editing['pet_id'] ?>"><?php endif; ?>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Nickname *</label>
                    <input class="form-control" name="nickname" value="<?= e($v['nickname'] ?? '') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Shelter *</label>
                    <select class="form-select" name="shelter_id" required>
                        <?php foreach ($shelters as $s): ?>
                            <option value="<?= (int)$s['shelter_id'] ?>" <?= isset($v['shelter_id']) && (int)$v['shelter_id'] === (int)$s['shelter_id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Breed</label>
                    <select class="form-select" name="breed_id">
                        <option value="">— None —</option>
                        <?php foreach ($breeds as $b): ?>
                            <option value="<?= (int)$b['breed_id'] ?>" <?= isset($v['breed_id']) && (int)$v['breed_id'] === (int)$b['breed_id'] ? 'selected' : '' ?>>
                                <?= e($b['category_name'] . ' / ' . $b['breed_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Birth date</label>
                    <input type="date" class="form-control" name="birth_date" id="birth-date" max="<?= e($today) ?>" value="<?= e($v['birth_date'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Estimated age (months)</label>
                    <input type="number" class="form-control" name="age_months" id="estimate" min="0" max="599" placeholder="Only if birth date is unknown" value="<?= e($v['age_months'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Gender</label>
                    <select class="form-select" name="gender">
                        <?php foreach (['male','female','unknown'] as $g): ?>
                            <option value="<?= $g ?>" <?= ($v['gender'] ?? '') === $g ? 'selected' : '' ?>><?= ucfirst($g) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Color</label>
                    <input class="form-control" name="color" value="<?= e($v['color'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Weight (kg)</label>
                    <input type="number" min="0.01" max="999.99" step="0.01" class="form-control" name="weight_kg" value="<?= e($v['weight_kg'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Health status</label>
                    <select class="form-select" name="health_status">
                        <?php foreach (['healthy','treatment','special_care'] as $h): ?>
                            <option value="<?= $h ?>" <?= ($v['health_status'] ?? '') === $h ? 'selected' : '' ?>><?= ucfirst(str_replace('_',' ',$h)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <output class="form-control bg-light"><?= e(ucfirst($v['status'] ?? 'available')) ?></output>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Intake date</label>
                    <input type="date" class="form-control" name="intake_date" value="<?= e($v['intake_date'] ?? $today) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Personality</label>
                    <input class="form-control" name="personality" value="<?= e($v['personality'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label" for="photo">Photo URL (optional)</label>
                    <input class="form-control mb-3" id="photo" type="url" pattern="https://.+" maxlength="255" name="photo_url" placeholder="https://…" value="<?= e($v['photo_url'] ?? '') ?>">
                    <label class="form-label">Description</label>
                    <textarea class="form-control" name="description" rows="2"><?= e($v['description'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="mt-3">
                <button class="btn btn-brand"><?= $editing ? 'Save changes' : 'Create pet' ?></button>
                <a class="btn btn-outline-secondary" href="<?= e(app_url('admin/pets.php')) ?>">Cancel</a>
            </div>
        </form>
        <script>
        const birth = document.getElementById('birth-date');
        const estimate = document.getElementById('estimate');
        function syncAge() {
            estimate.disabled = !!birth.value;
            estimate.placeholder = birth.value ? 'Calculated from birth date' : 'Optional estimate';
            if (birth.value) estimate.value = '';
        }
        birth.addEventListener('input', syncAge);
        syncAge();
        </script>
    </div>
<?php endif; ?>

<div class="table-responsive">
    <table class="table bg-white align-middle">
        <thead><tr><th>#</th><th>Nickname</th><th>Breed</th><th>Shelter</th><th>Gender</th><th>Age</th><th>Status</th><th>Intake</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($pets as $p): ?>
            <tr>
                <td><?= (int)$p['pet_id'] ?></td>
                <td><?= e($p['nickname']) ?></td>
                <td><?= e($p['breed_name'] ?? '—') ?></td>
                <td><?= e($p['shelter_name'] ?? '—') ?></td>
                <td><?= e(ucfirst($p['gender'])) ?></td>
                <td><?= $p['age_months'] !== null ? (int)$p['age_months'] . ' mo' : '—' ?></td>
                <td><span class="badge-soft bg-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span></td>
                <td><?= e($p['intake_date']) ?></td>
                <td>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('admin/pets.php?action=edit&id=' . $p['pet_id'])) ?>">Edit</a>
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
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
