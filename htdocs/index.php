<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/pet-filters.php';
$filters = pet_filters($_GET);

$q = $filters['q'] ?? '';
$categoryId = $filters['category'] ?? null;
$status = $filters['status'] ?? 'available';

$categories = get_pdo()->query('SELECT * FROM pet_categories ORDER BY category_id')->fetchAll();

$sql = 'SELECT p.pet_id, p.nickname, p.gender, p.color, p.personality, p.status,
               COALESCE(fn_age_months(p.birth_date), p.age_months) AS age_months, p.photo_url,
               b.breed_name, c.category_id, c.category_name, s.name AS shelter_name
        FROM pets p
        LEFT JOIN breeds b          ON b.breed_id = p.breed_id
        LEFT JOIN pet_categories c  ON c.category_id = b.category_id
        LEFT JOIN shelters s        ON s.shelter_id = p.shelter_id
        WHERE p.status <> \'removed\'';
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

$isHome = true;
$pageTitle = 'Find Your New Best Friend';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/portrait.php';
?>
<section class="welcome">
    <div>
        <h1>Find your new<br><em>best friend.</em></h1>
        <p>Meet <?= (int)$stats['available'] ?> pets looking for a home across <?= (int)$stats['shelters'] ?> local shelters.</p>
        <a href="#pets" class="btn btn-brand">Meet the pets <span aria-hidden="true">↓</span></a>
    </div>
</section>

<section id="pets">
<div class="browse-top">
    <h2>Browse pets <small><?= count($pets) ?></small></h2>
    <form class="filters" action="index.php#pets" method="get">
        <input type="hidden" name="category" value="<?= $categoryId ?? '' ?>">
        <label class="keyword">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="M15 15L22 22"/></svg>
            <input type="search" class="form-control" name="q" value="<?= e($q) ?>" placeholder="Name, breed or personality" aria-label="Search pets">
        </label>
        <select class="form-select" name="status" aria-label="Adoption status">
            <?php foreach (['available','pending','adopted','all'] as $value): ?>
                <option value="<?= $value ?>" <?= $status === $value ? 'selected' : '' ?>><?= $value === 'all' ? 'All statuses' : ucfirst($value) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-brand">Search</button>
    </form>
</div>
<nav class="species" aria-label="Filter pets by type">
    <?php
    $labels = ['Dog'=>'Dogs', 'Cat'=>'Cats', 'Rabbit'=>'Rabbits', 'Bird'=>'Birds', 'Turtle'=>'Turtles'];
    array_unshift($categories, ['category_id'=>null, 'category_name'=>'All pets']);
    foreach ($categories as $category):
        $id = $category['category_id'] === null ? null : (int)$category['category_id'];
        $name = $category['category_name'];
        $icon = isset($labels[$name]) ? 'type-' . strtolower($name) : 'paw';
        $url = 'index.php?' . http_build_query(['category'=>$id, 'q'=>$q, 'status'=>$status]) . '#pets';
    ?>
        <a href="<?= e($url) ?>" <?= $id === $categoryId ? 'aria-current="true"' : '' ?>>
            <img src="<?= e(app_url('assets/art/' . $icon . '.svg')) ?>" alt=""><?= e($labels[$name] ?? $name) ?>
        </a>
    <?php endforeach; ?>
    <?php if ($q !== '' || $categoryId !== null || $status !== 'available'): ?>
        <a class="clear" href="index.php#pets">Reset filters</a>
    <?php endif; ?>
</nav>
<?php if (!$pets): ?>
    <div class="text-center py-5"><h3>No matching pets</h3>Try another breed or <a href="index.php#pets">clear your filters</a>.</div>
<?php endif; ?>
<div class="row g-4">
    <?php foreach ($pets as $pet): ?>
    <div class="col-sm-6 col-lg-3">
        <a class="listing" href="<?= e(app_url('pet_detail.php?' . http_build_query(['id'=>$pet['pet_id']] + $filters))) ?>">
            <?php portrait($pet); ?>
            <span class="badge-soft bg-<?= e($pet['status']) ?>"><?= e(ucfirst($pet['status'])) ?></span>
            <div class="bio">
                <h3><?= e($pet['nickname']) ?><span aria-hidden="true">↗</span></h3>
                <div><?= e($pet['breed_name'] ?? 'Unknown breed') ?></div>
                <div class="traits">
                    <span><?= e(ucfirst($pet['gender'])) ?></span>
                    <?php if ($pet['age_months'] !== null): ?><span><?= (int)$pet['age_months'] ?> mo</span><?php endif; ?>
                    <span><?= e($pet['color']) ?></span>
                </div>
                <p><?= e($pet['personality']) ?></p>
                <small><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10Q20 15 12 22Q4 15 4 10A8 8 0 1 1 20 10Z"/><circle cx="12" cy="10" r="2.5"/></svg> <?= e($pet['shelter_name']) ?></small>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>
</section>
<div class="totals">
    <?php foreach (['available'=>'Available pets','adopted'=>'Adopted','applications'=>'Applications','shelters'=>'Shelters'] as $key=>$label): ?>
        <div><strong><?= (int)$stats[$key] ?></strong><?= $label ?></div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
