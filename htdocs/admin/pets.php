<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();

$editing = null;
$action = $_GET['action'] ?? 'list';

// ---------- CREATE / UPDATE ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_pet'])) {
    $fields = [
        'shelter_id'   => (int)($_POST['shelter_id'] ?? 0),
        'breed_id'     => $_POST['breed_id'] !== '' ? (int)$_POST['breed_id'] : null,
        'nickname'     => trim($_POST['nickname'] ?? ''),
        'birth_date'   => $_POST['birth_date'] ?: null,
        'age_months'   => $_POST['age_months'] !== '' ? (int)$_POST['age_months'] : null,
        'gender'       => $_POST['gender'] ?? 'unknown',
        'photo_url'    => trim($_POST['photo_url'] ?? '') ?: null,
        'color'        => trim($_POST['color'] ?? ''),
        'personality'  => trim($_POST['personality'] ?? ''),
        'weight_kg'    => $_POST['weight_kg'] !== '' ? (float)$_POST['weight_kg'] : null,
        'health_status'=> $_POST['health_status'] ?? 'healthy',
        'status'       => $_POST['status'] ?? 'available',
        'intake_date'  => $_POST['intake_date'] ?: date('Y-m-d'),
        'description'  => trim($_POST['description'] ?? ''),
    ];
    $petId = isset($_POST['pet_id']) ? (int)$_POST['pet_id'] : 0;
    $photo = $fields['photo_url'];
    if ($photo && (strlen($photo) > 255 || !filter_var($photo, FILTER_VALIDATE_URL) || parse_url($photo, PHP_URL_SCHEME) !== 'https')) {
        flash('Use an HTTPS photo URL up to 255 characters.', 'danger');
    } elseif ($fields['nickname'] === '' || $fields['shelter_id'] <= 0) {
        flash('Nickname and shelter are required.', 'danger');
    } else {
        if ($petId > 0) {
            $sql = 'UPDATE pets SET shelter_id=?, breed_id=?, nickname=?, birth_date=?, age_months=?, gender=?,
                    color=?, personality=?, weight_kg=?, health_status=?, status=?, intake_date=?, description=?, photo_url=?
                    WHERE pet_id=?';
            get_pdo()->prepare($sql)->execute([
                $fields['shelter_id'], $fields['breed_id'], $fields['nickname'], $fields['birth_date'],
                $fields['age_months'], $fields['gender'], $fields['color'], $fields['personality'],
                $fields['weight_kg'], $fields['health_status'], $fields['status'], $fields['intake_date'],
                $fields['description'], $fields['photo_url'], $petId,
            ]);
            audit('update_pet', 'pets', $petId, 'Updated pet ' . $fields['nickname']);
            flash('Pet updated.');
        } else {
            $sql = 'INSERT INTO pets (shelter_id, breed_id, nickname, birth_date, age_months, gender, color,
                    personality, weight_kg, health_status, status, intake_date, description, photo_url)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
            get_pdo()->prepare($sql)->execute([
                $fields['shelter_id'], $fields['breed_id'], $fields['nickname'], $fields['birth_date'],
                $fields['age_months'], $fields['gender'], $fields['color'], $fields['personality'],
                $fields['weight_kg'], $fields['health_status'], $fields['status'], $fields['intake_date'],
                $fields['description'], $fields['photo_url'],
            ]);
            $newId = (int)get_pdo()->lastInsertId();
            audit('create_pet', 'pets', $newId, 'Created pet ' . $fields['nickname']);
            flash('Pet created.');
        }
        redirect('admin/pets.php');
    }
}

// ---------- DELETE ----------
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    try {
        get_pdo()->prepare('DELETE FROM pets WHERE pet_id = ?')->execute([$id]);
        audit('delete_pet', 'pets', $id, 'Deleted pet #' . $id);
        flash('Pet deleted.');
    } catch (PDOException $ex) {
        flash('Cannot delete this pet: ' . $ex->getMessage(), 'danger');
    }
    redirect('admin/pets.php');
}

// ---------- READ ----------
if ($action === 'edit' && isset($_GET['id'])) {
    $stmt = get_pdo()->prepare('SELECT * FROM pets WHERE pet_id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $editing = $stmt->fetch();
}

$shelters = get_pdo()->query('SELECT shelter_id, name FROM shelters ORDER BY name')->fetchAll();
$breeds   = get_pdo()->query('SELECT b.breed_id, b.breed_name, c.category_name FROM breeds b JOIN pet_categories c ON c.category_id=b.category_id ORDER BY c.category_name, b.breed_name')->fetchAll();
$pets = get_pdo()->query(
    'SELECT p.pet_id, p.nickname, p.gender, p.status, p.intake_date, p.age_months,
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

<?php if ($action === 'edit'): $v = $editing ?: []; ?>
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
                    <input type="date" class="form-control" name="birth_date" value="<?= e($v['birth_date'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Age (months)</label>
                    <input type="number" class="form-control" name="age_months" min="0" value="<?= e($v['age_months'] ?? '') ?>">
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
                    <input type="number" step="0.01" class="form-control" name="weight_kg" value="<?= e($v['weight_kg'] ?? '') ?>">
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
                    <select class="form-select" name="status">
                        <?php foreach (['available','pending','adopted','removed'] as $st): ?>
                            <option value="<?= $st ?>" <?= ($v['status'] ?? '') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Intake date</label>
                    <input type="date" class="form-control" name="intake_date" value="<?= e($v['intake_date'] ?? date('Y-m-d')) ?>">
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
                <td><?= $p['age_months'] ? (int)$p['age_months'] . ' mo' : '—' ?></td>
                <td><span class="badge-soft bg-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span></td>
                <td><?= e($p['intake_date']) ?></td>
                <td>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('admin/pets.php?action=edit&id=' . $p['pet_id'])) ?>">Edit</a>
                    <a class="btn btn-sm btn-outline-danger" href="<?= e(app_url('admin/pets.php?delete=' . $p['pet_id'])) ?>"
                       onclick="return confirm('Delete pet <?= e($p['nickname']) ?>?');">Delete</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
