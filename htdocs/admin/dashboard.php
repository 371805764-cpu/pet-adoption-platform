<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();
require_once __DIR__ . '/../includes/portrait.php';

$db = get_pdo();
$shelters = $db->query('SELECT shelter_id, shelter_name, total_pets, available_pets,
    adopted_pets FROM v_adoption_statistics
    ORDER BY total_pets DESC, shelter_name')->fetchAll(PDO::FETCH_UNIQUE);
$scope = (int)($_GET['shelter'] ?? 0);
if (!isset($shelters[$scope])) $scope = 0;

// Every scoped query joins pets as p. Bind the selected shelter once per event stream.
$where = $scope ? 'WHERE p.shelter_id = ?' : '';
$rows = static function (string $sql) use ($db, $scope): array {
    $stmt = $db->prepare($sql);
    $stmt->execute($scope ? array_fill(0, substr_count($sql, '?'), $scope) : []);
    return $stmt->fetchAll();
};
$types = $rows("SELECT COALESCE(c.category_name,'Other') AS species, COUNT(*) AS n
    FROM pets p LEFT JOIN breeds b ON b.breed_id=p.breed_id
    LEFT JOIN pet_categories c ON c.category_id=b.category_id
    $where GROUP BY species ORDER BY n DESC, species");
$total = array_sum(array_column($types, 'n'));
$selected = $scope ? [$shelters[$scope]] : $shelters;
$available = array_sum(array_column($selected, 'available_pets'));
$adopted = array_sum(array_column($selected, 'adopted_pets'));
$pendingFrom = "FROM adoption_applications a JOIN pets p ON p.pet_id=a.pet_id
    WHERE a.status='pending'" . ($scope ? ' AND p.shelter_id=?' : '');
$backlog = $rows("SELECT COUNT(*) AS n, COUNT(DISTINCT p.pet_id) AS pets $pendingFrom")[0];
$pending = (int)$backlog['n'];
$queue = $rows("SELECT a.application_id, a.submitted_at, u.full_name, p.pet_id, p.nickname,
    p.photo_url, c.category_name FROM adoption_applications a
    JOIN users u ON u.user_id=a.user_id JOIN pets p ON p.pet_id=a.pet_id
    LEFT JOIN breeds b ON b.breed_id=p.breed_id
    LEFT JOIN pet_categories c ON c.category_id=b.category_id
    WHERE a.status='pending'" . ($scope ? ' AND p.shelter_id=?' : '') . "
    ORDER BY a.submitted_at, a.application_id LIMIT 5");

// Count each event on its own date without multiplying intakes by application count.
$events = $rows("SELECT YEAR(event_date) AS yr, MONTH(event_date) AS mo,
    SUM(kind=1) AS intakes, SUM(kind=2) AS requests, SUM(kind=3) AS adoptions
    FROM (
        SELECT p.intake_date AS event_date, 1 AS kind FROM pets p $where
        UNION ALL
        SELECT a.submitted_at, 2 FROM adoption_applications a JOIN pets p ON p.pet_id=a.pet_id $where
        UNION ALL
        SELECT r.adoption_date, 3 FROM adoption_records r JOIN pets p ON p.pet_id=r.pet_id $where
    ) events GROUP BY yr, mo ORDER BY yr DESC, mo");
$years = [date('Y') => 0];
$activity = [];
foreach ($events as $event) {
    $y = $event['yr'];
    $years[$y] = ($years[$y] ?? 0) + $event['intakes'] + $event['requests'] + $event['adoptions'];
    $activity[$y][$event['mo']] = $event;
}
krsort($years);
$year = (int)($_GET['year'] ?? 0);
if (!isset($years[$year])) $year = array_search(max($years), $years, true);
$series = ['intakes'=>'Intakes', 'requests'=>'Applications', 'adoptions'=>'Adoptions'];
$months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$peak = 1;
foreach ($activity[$year] ?? [] as $point) {
    foreach ($series as $key => $label) $peak = max($peak, (int)$point[$key]);
}
$step = (int)ceil($peak / 4);
$palette = ['#287762','#ed895e','#efbc47','#9688c7','#75b9cb','#da8096'];
$stops = [];
$offset = 0;
foreach ($types as $i => $type) {
    $color = $palette[$i % count($palette)];
    $end = $offset + 100 * $type['n'] / $total;
    $stops[] = "$color $offset% $end%";
    $offset = $end;
}
$metrics = [
    ['Pets on file', $total, 1],
    ['Available pets', $available, 5],
    ['Pending reviews', $pending, 6],
    ['Adopted pets', $adopted, 10],
];
$pageTitle = 'Shelter dashboard';
$isDashboard = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="dash">
    <div class="dash-head">
        <h1>Shelter dashboard</h1>
        <form method="get" class="d-flex gap-2">
            <?php if (isset($_GET['year'])): ?><input type="hidden" name="year" value="<?= $year ?>"><?php endif; ?>
            <select aria-label="Shelter" class="form-select" name="shelter" onchange="this.form.requestSubmit()">
                <option value="0">All shelters</option>
                <?php foreach ($shelters as $id => $s): ?>
                    <option value="<?= (int)$id ?>" <?= $scope === (int)$id ? 'selected' : '' ?>><?= e($s['shelter_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-brand">Apply</button></noscript>
        </form>
    </div>
    <section class="dash-metrics" aria-label="Current overview">
        <?php foreach ($metrics as [$label, $value, $art]): ?>
            <div class="metric">
                <span><?= $label ?></span>
                <strong><?= $value ?></strong>
                <img alt="" src="<?= e(app_url("assets/art/peek-$art.svg")) ?>">
            </div>
        <?php endforeach; ?>
    </section>

    <div class="dash-grid">
        <section class="panel activity" id="activity">
            <div class="panel-top">
                <h2>Monthly activity</h2>
                <form method="get">
                    <input type="hidden" name="shelter" value="<?= $scope ?>">
                    <select class="form-select" name="year" aria-label="Activity year" onchange="this.form.requestSubmit()">
                        <?php foreach ($years as $y => $count): ?>
                            <option <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button class="btn btn-brand">Apply</button></noscript>
                </form>
            </div>
            <div class="chart-key">
                <?php foreach ($series as $key => $label): ?>
                    <span><i class="<?= $key ?>"></i><?= $label ?> <b><?= array_sum(array_column($activity[$year] ?? [], $key)) ?></b></span>
                <?php endforeach; ?>
            </div>
            <?php if ($years[$year]): ?>
            <div class="plot">
                <?php for ($n=0; $n<=4; $n++): ?>
                    <div class="grid-line" style="bottom:<?= $n*25 ?>%"><span><?= $n*$step ?></span></div>
                <?php endfor; ?>
                <?php foreach ($months as $i => $month):
                    $point = $activity[$year][$i+1] ?? [];
                    $hint = [];
                    foreach ($series as $key => $label) $hint[] = $label . ' ' . (int)($point[$key] ?? 0);
                ?>
                    <div class="month" tabindex="0" role="img" aria-label="<?= $month . ' ' . $year . ', ' . implode(', ', $hint) ?>">
                        <?php foreach ($series as $key => $label): ?>
                            <b class="<?= $key ?>" style="height:<?= 25*($point[$key] ?? 0)/$step ?>%"></b>
                        <?php endforeach; ?>
                        <span><?= $month ?></span>
                        <div class="values" aria-hidden="true">
                            <strong><?= $month . ' ' . $year ?></strong>
                            <?php foreach ($series as $key => $label): ?>
                                <div><?= $label ?><b><?= (int)($point[$key] ?? 0) ?></b></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
                <p class="empty">No recorded activity in <?= $year ?>.</p>
            <?php endif; ?>
        </section>
        <section class="panel">
            <h2>Pets by type</h2>
            <div class="mix">
                <div class="ring" style="background:<?= $stops ? 'conic-gradient('.implode(',',$stops).')' : '#ebeee9' ?>">
                    <div><strong><?= $total ?></strong>Total pets</div>
                </div>
                <ul>
                    <?php foreach ($types as $i=>$type): ?>
                        <li><i style="background:<?= $palette[$i%count($palette)] ?>"></i><?= e($type['species']) ?><b><?= (int)$type['n'] ?></b><small><?= round(100*$type['n']/$total, 1) ?>%</small></li>
                    <?php endforeach; ?>
                    <?php if (!$types): ?><li>No pets on file</li><?php endif; ?>
                </ul>
            </div>
        </section>

        <section class="panel">
            <div class="panel-top">
                <h2>Review queue</h2>
                <a href="applications.php">All reviews →</a>
            </div>
            <p><?= $pending ?> pending <?= $pending === 1 ? 'application' : 'applications' ?> for <?= (int)$backlog['pets'] ?> <?= (int)$backlog['pets'] === 1 ? 'pet' : 'pets' ?> · Oldest first</p>
            <?php if (!$queue): ?><p class="empty">All caught up. No pending applications.</p><?php endif; ?>
            <?php foreach ($queue as $pet): ?>
                <a class="queue-row" href="applications.php#application-<?= (int)$pet['application_id'] ?>">
                    <?php portrait($pet); ?>
                    <strong><?= e($pet['nickname']) ?></strong>
                    <span><?= e($pet['full_name']) ?></span>
                    <time><?= date('M j, Y', strtotime($pet['submitted_at'])) ?></time>
                    <span class="review">Review →</span>
                </a>
            <?php endforeach; ?>
        </section>
        <section class="panel">
            <div class="panel-top">
                <h2>Shelter comparison</h2>
                <?php if ($scope): ?><a href="dashboard.php">Reset</a><?php endif; ?>
            </div>
            <p>Available pets out of all pets at each shelter</p>
            <?php foreach ($shelters as $id => $s):
                $fraction = 100 * $s['available_pets'] / max(1, $s['total_pets']);
            ?>
                <a href="?shelter=<?= (int)$id ?><?= isset($_GET['year']) ? '&amp;year=' . $year : '' ?>" class="shelter" <?= $scope === (int)$id ? 'aria-current="true"' : '' ?>>
                    <span><?= e($s['shelter_name']) ?></span>
                    <b><?= (int)$s['available_pets'] ?> / <?= (int)$s['total_pets'] ?></b>
                    <div><div style="width:<?= $fraction ?>%"></div></div>
                </a>
            <?php endforeach; ?>
            <?php if (!$shelters): ?><p class="empty">No shelters on file.</p><?php endif; ?>
        </section>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
