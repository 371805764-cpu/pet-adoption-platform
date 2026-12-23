<?php
require_once __DIR__ . '/includes/db.php';

$q          = trim($_GET['q'] ?? '');
$categoryId = isset($_GET['category']) && $_GET['category'] !== '' ? (int)$_GET['category'] : null;
$status     = $_GET['status'] ?? 'available';

$categories = get_pdo()->query('SELECT * FROM pet_categories ORDER BY category_name')->fetchAll();

$sql = 'SELECT p.pet_id, p.nickname, p.gender, p.color, p.personality, p.status,
               p.age_months, p.photo_url,
               b.breed_name, c.category_id, c.category_name, s.name AS shelter_name
        FROM pets p
        LEFT JOIN breeds b          ON b.breed_id = p.breed_id
        LEFT JOIN pet_categories c  ON c.category_id = b.category_id
        LEFT JOIN shelters s        ON s.shelter_id = p.shelter_id
        WHERE 1=1';
$params = [];

if ($status !== 'all') {
    $sql .= ' AND p.status = ?';
    $params[] = $status;
}
if ($categoryId !== null) {
    $sql .= ' AND c.category_id = ?';
    $params[] = $categoryId;
}
if ($q !== '') {
    $sql .= ' AND (p.nickname LIKE ? OR b.breed_name LIKE ? OR p.personality LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$sql .= ' ORDER BY p.created_at DESC, p.pet_id ASC';

$stmt = get_pdo()->prepare($sql);
$stmt->execute($params);
$pets = $stmt->fetchAll();

// Headline statistics
$stats = get_pdo()->query(
    "SELECT
        (SELECT COUNT(*) FROM pets WHERE status='available') AS available,
        (SELECT COUNT(*) FROM pets WHERE status='adopted')   AS adopted,
        (SELECT COUNT(*) FROM adoption_applications)          AS applications,
        (SELECT COUNT(*) FROM shelters)                       AS shelters"
)->fetch();

$pageTitle = 'Find Your New Best Friend';
require __DIR__ . '/includes/header.php';
?>
<div class="hero mb-4">
    <h1 class="display-6">Find Your New Best Friend</h1>
    <p class="lead mb-0">Browse adoptable pets from local shelters and give them a loving home.</p>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="stat-card"><div class="num"><?= (int)$stats['available'] ?></div><div class="small text-muted">Available pets</div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="num"><?= (int)$stats['adopted'] ?></div><div class="small text-muted">Adopted</div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="num"><?= (int)$stats['applications'] ?></div><div class="small text-muted">Applications</div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="num"><?= (int)$stats['shelters'] ?></div><div class="small text-muted">Shelters</div></div></div>
</div>

<form class="card p-3 mb-4 border-0 shadow-sm" method="get">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small mb-1">Keyword</label>
            <input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Name, breed or personality">
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-1">Category</label>
            <select class="form-select" name="category">
                <option value="">All categories</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['category_id'] ?>" <?= $categoryId === (int)$c['category_id'] ? 'selected' : '' ?>>
                        <?= e($c['category_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-1">Status</label>
            <select class="form-select" name="status">
                <option value="available" <?= $status === 'available' ? 'selected' : '' ?>>Available</option>
                <option value="pending"   <?= $status === 'pending'   ? 'selected' : '' ?>>Pending</option>
                <option value="adopted"   <?= $status === 'adopted'   ? 'selected' : '' ?>>Adopted</option>
                <option value="all"       <?= $status === 'all'       ? 'selected' : '' ?>>All</option>
            </select>
        </div>
        <div class="col-md-2 d-grid">
            <button class="btn btn-brand">Search</button>
        </div>
    </div>
</form>

<?php if (!$pets): ?>
    <div class="alert alert-info">No pets match your search. Try different keywords.</div>
<?php else: ?>
<div class="row g-4">
    <?php foreach ($pets as $pet):
        $cls = strtolower($pet['category_name'] ?? 'other');
        if (!in_array($cls, ['dog','cat','rabbit','bird','turtle'], true)) $cls = 'other';
    ?>
    <div class="col-sm-6 col-md-4 col-lg-3">
        <div class="card card-pet">
            <div class="pet-avatar <?= $cls ?>"></div>
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <h5 class="card-title mb-1"><?= e($pet['nickname']) ?></h5>
                    <span class="badge-soft bg-<?= e($pet['status']) ?>"><?= e(ucfirst($pet['status'])) ?></span>
                </div>
                <p class="small text-muted mb-2">
                    <?= e($pet['breed_name'] ?? 'Unknown breed') ?> &middot; <?= e($pet['category_name'] ?? 'Other') ?>
                </p>
                <p class="small mb-3" style="min-height:2.4em">
                    <?= e(mb_strimwidth($pet['personality'] ?? '', 0, 70, '…')) ?>
                </p>
                <a class="btn btn-outline-secondary btn-sm w-100" href="<?= e(app_url('pet_detail.php?id=' . $pet['pet_id'])) ?>">View details</a>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
