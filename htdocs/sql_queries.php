<?php
require_once __DIR__ . '/includes/db.php';
require_admin();
header('Cache-Control: private, no-store');

/**
 * The 9 required SQL query categories.
 * Each entry: title, description, sql, type (single|join|agg|date|sub|corr|set|multi|div)
 */
$queries = [
    '1' => [
        'type'  => 'Single-table query',
        'title' => '1. Single-table query',
        'desc'  => 'List all female pets that are currently available for adoption.',
        'sql'   => "SELECT pet_id, nickname, gender, color, status
FROM pets
WHERE status = 'available' AND gender = 'female'
ORDER BY nickname",
    ],
    '2a' => [
        'type'  => 'Join query (INNER)',
        'title' => '2a. Join query — INNER JOIN',
        'desc'  => 'Available pets with their breed, category and shelter.',
        'sql'   => "SELECT p.pet_id, p.nickname, b.breed_name, c.category_name, s.name AS shelter
FROM pets p
INNER JOIN breeds b         ON b.breed_id = p.breed_id
INNER JOIN pet_categories c ON c.category_id = b.category_id
INNER JOIN shelters s       ON s.shelter_id = p.shelter_id
WHERE p.status = 'available'
ORDER BY p.pet_id",
    ],
    '2b' => [
        'type'  => 'Join query (OUTER)',
        'title' => '2b. Join query — LEFT OUTER JOIN',
        'desc'  => 'Every pet, with its adoption record if it has one (NULL if none).',
        'sql'   => "SELECT p.pet_id, p.nickname, r.record_id, r.adoption_date
FROM pets p
LEFT JOIN adoption_records r ON r.pet_id = p.pet_id
ORDER BY p.pet_id",
    ],
    '2c' => [
        'type'  => 'Join query (SELF)',
        'title' => '2c. Join query — SELF JOIN',
        'desc'  => 'Pairs of available pets that share the same breed.',
        'sql'   => "SELECT a.nickname AS pet_a, b.nickname AS pet_b, br.breed_name
FROM pets a
JOIN pets b   ON a.breed_id = b.breed_id AND a.pet_id < b.pet_id
JOIN breeds br ON br.breed_id = a.breed_id
WHERE a.status = 'available' AND b.status = 'available'
ORDER BY br.breed_name, a.nickname",
    ],
    '3' => [
        'type'  => 'Aggregate with GROUP BY / ORDER BY',
        'title' => '3. Aggregate functions with GROUP BY and ORDER BY',
        'desc'  => 'Pet counts and weight statistics per shelter.',
        'sql'   => "SELECT s.name AS shelter,
       COUNT(p.pet_id) AS total_pets,
       SUM(CASE WHEN p.status = 'available' THEN 1 ELSE 0 END) AS available,
       SUM(CASE WHEN p.status = 'adopted'   THEN 1 ELSE 0 END) AS adopted,
       MIN(p.weight_kg) AS min_weight,
       MAX(p.weight_kg) AS max_weight,
       ROUND(AVG(p.weight_kg), 2) AS avg_weight
FROM shelters s
LEFT JOIN pets p ON p.shelter_id = s.shelter_id
GROUP BY s.shelter_id, s.name
ORDER BY total_pets DESC, shelter",
    ],
    '4' => [
        'type'  => 'Date and time functions',
        'title' => '4. Date and time functions',
        'desc'  => 'Age in months and days spent in the shelter for each available pet.',
        'sql'   => "SELECT nickname, birth_date,
       TIMESTAMPDIFF(MONTH, birth_date, CURDATE()) AS age_months,
       intake_date,
       DATEDIFF(CURDATE(), intake_date) AS days_in_shelter,
       DATE_FORMAT(intake_date, '%Y-%m') AS intake_month,
       YEAR(birth_date) AS birth_year
FROM pets
WHERE status = 'available'
ORDER BY age_months DESC",
    ],
    '5' => [
        'type'  => 'Subquery',
        'title' => '5. Subquery (non-correlated)',
        'desc'  => 'Pets that have never received an adoption application.',
        'sql'   => "SELECT pet_id, nickname, status
FROM pets
WHERE pet_id NOT IN (SELECT DISTINCT pet_id FROM adoption_applications)
ORDER BY pet_id",
    ],
    '6' => [
        'type'  => 'Correlated subquery',
        'title' => '6. Correlated subquery',
        'desc'  => 'The longest-waiting pet in each shelter.',
        'sql'   => "SELECT p.nickname, p.intake_date, s.name AS shelter
FROM pets p
JOIN shelters s ON s.shelter_id = p.shelter_id
WHERE p.intake_date = (
    SELECT MIN(p2.intake_date) FROM pets p2 WHERE p2.shelter_id = p.shelter_id
)
ORDER BY s.name",
    ],
    '7a' => [
        'type'  => 'Set operations (UNION)',
        'title' => '7a. Set operation — UNION',
        'desc'  => 'Adopted pets and frozen users, combined into one result set.',
        'sql'   => "SELECT 'adopted pet' AS kind, p.nickname AS name, NULL AS extra
FROM pets p WHERE p.status = 'adopted'
UNION
SELECT 'frozen user' AS kind, u.username AS name, u.frozen_reason AS extra
FROM users u WHERE u.status = 'frozen'",
    ],
    '7b' => [
        'type'  => 'Set operations (INTERSECT)',
        'title' => '7b. Set operation — INTERSECT',
        'desc'  => 'Breeds that have BOTH an available pet and an adopted pet.',
        'sql'   => "SELECT b.breed_name FROM breeds b
JOIN pets p1 ON p1.breed_id = b.breed_id AND p1.status = 'available'
INTERSECT
SELECT b.breed_name FROM breeds b
JOIN pets p2 ON p2.breed_id = b.breed_id AND p2.status = 'adopted'",
    ],
    '7c' => [
        'type'  => 'Set operations (EXCEPT)',
        'title' => '7c. Set operation — EXCEPT',
        'desc'  => 'Breeds that have an available pet but never an adopted pet.',
        'sql'   => "SELECT b.breed_name FROM breeds b
JOIN pets p1 ON p1.breed_id = b.breed_id AND p1.status = 'available'
EXCEPT
SELECT b.breed_name FROM breeds b
JOIN pets p2 ON p2.breed_id = b.breed_id AND p2.status = 'adopted'",
    ],
    '8' => [
        'type'  => 'Multi-table join',
        'title' => '8. Multi-table join query (5 tables)',
        'desc'  => 'Complete application trace: applicant, pet, shelter, reviewer.',
        'sql'   => "SELECT a.application_id, u.username AS applicant, p.nickname AS pet,
       s.name AS shelter, a.status, a.submitted_at, r.username AS reviewed_by
FROM adoption_applications a
JOIN users u    ON u.user_id = a.user_id
JOIN pets p     ON p.pet_id = a.pet_id
JOIN shelters s ON s.shelter_id = p.shelter_id
LEFT JOIN users r ON r.user_id = a.reviewed_by
ORDER BY a.application_id",
    ],
    '9' => [
        'type'  => 'Division query',
        'title' => '9. Division query',
        'desc'  => 'Volunteers who have cared for EVERY pet in shelter 1 (relational division via double NOT EXISTS).',
        'sql'   => "SELECT v.full_name AS volunteer
FROM volunteers v
WHERE NOT EXISTS (
    SELECT p.pet_id FROM pets p
    WHERE p.shelter_id = 1
      AND NOT EXISTS (
          SELECT 1 FROM pet_volunteer_assignments a
          WHERE a.pet_id = p.pet_id AND a.volunteer_id = v.volunteer_id
      )
)
ORDER BY v.full_name",
    ],
];

// The menu selects a fixed example. Only the SQL defined above is executed.
$topics = [
    1 => 'Single table', 2 => 'Joins', 3 => 'Aggregation', 4 => 'Date & time',
    5 => 'Subqueries', 6 => 'Correlated subqueries', 7 => 'Set operations',
    8 => 'Multi-table joins', 9 => 'Relational division',
];
$variants = [
    2 => ['2a'=>'Inner join', '2b'=>'Left outer join', '2c'=>'Self join'],
    7 => ['7a'=>'Union', '7b'=>'Intersect', '7c'=>'Except'],
];
$ids = array_keys($queries);
$id = is_string($_GET['q'] ?? null) && isset($queries[$_GET['q']]) ? $_GET['q'] : '1';
$topic = (int)$id;
$position = array_search($id, array_map('strval', $ids), true);
$query = $queries[$id];
$error = false;
$rows = [];
try {
    $rows = get_pdo()->query($query['sql'])->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('PawHome query ' . $id . ': ' . $exception->getMessage());
    $error = true;
}
$count = count($rows);
$pages = max(1, (int)ceil($count / 30));
$page = min($pages, max(1, (int)($_GET['page'] ?? 1)));

// Highlight the vocabulary in these examples, escaping every token before output.
function sql_markup(string $sql): string
{
    $parts = preg_split("/('(?:''|[^'])*'|[a-zA-Z_][a-zA-Z_0-9]*|[0-9]+)/", $sql, -1, PREG_SPLIT_DELIM_CAPTURE);
    $output = '';
    foreach ($parts as $word) {
        $class = match (true) {
            str_starts_with($word, "'") => 'literal',
            ctype_digit($word) => 'number',
            in_array($word, ['SELECT','FROM','WHERE','AS','AND','ORDER','BY','GROUP','INNER','LEFT',
                'JOIN','ON','DESC','CASE','WHEN','THEN','ELSE','END','IN','DISTINCT','NOT','EXISTS',
                'UNION','INTERSECT','EXCEPT','NULL','MONTH'], true) => 'keyword',
            in_array($word, ['COUNT','SUM','MIN','MAX','ROUND','AVG','TIMESTAMPDIFF','CURDATE',
                'DATEDIFF','DATE_FORMAT','YEAR'], true) => 'function',
            default => '',
        };
        $output .= $class ? '<span class="' . $class . '">' . e($word) . '</span>' : e($word);
    }
    return $output;
}

$isSqlPage = true;
$pageTitle = 'SQL Queries';
require __DIR__ . '/includes/header.php';
?>
<div class="query-book">
    <header class="qb-heading">
        <div>
            <h1>SQL Queries</h1>
            <p><?= count($topics) ?> categories · <?= count($queries) ?> examples with live results</p>
        </div>
        <img src="<?= e(app_url('assets/art/peek-5.svg')) ?>" alt="">
    </header>
    <div class="qb-layout">
        <nav class="qb-nav" aria-label="SQL categories">
            <strong>Query categories</strong>
            <?php foreach ($topics as $n => $name):
                $first = isset($variants[$n]) ? array_key_first($variants[$n]) : $n; ?>
                <a href="?q=<?= $first ?>" <?= $topic === $n ? 'aria-current="page"' : '' ?>>
                    <span><?= sprintf('%02d',$n) ?></span><?= e($name) ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <form class="qb-picker" method="get">
            <select name="q" class="form-select" aria-label="Choose an example" onchange="this.form.requestSubmit()">
                <?php foreach ($queries as $key => $item): ?>
                    <option value="<?= $key ?>" <?= (string)$key === $id ? 'selected' : '' ?>><?= e($item['title']) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-brand">Show</button></noscript>
        </form>
        <section class="qb-example">
            <div class="qb-tools">
                <span>Example <?= $position+1 ?> of <?= count($ids) ?></span>
                <div>
                    <?php if ($position > 0): ?><a href="?q=<?= $ids[$position-1] ?>" rel="prev">← Previous</a><?php endif; ?>
                    <?php if ($position+1 < count($ids)): ?><a href="?q=<?= $ids[$position+1] ?>" rel="next">Next →</a><?php endif; ?>
                </div>
            </div>
            <h2><?= e($query['title']) ?></h2>
            <p><?= e($query['desc']) ?></p>
            <?php if (isset($variants[$topic])): ?>
                <nav class="qb-variants" aria-label="Examples in this category">
                    <?php foreach ($variants[$topic] as $key => $name): ?>
                        <a href="?q=<?= $key ?>" <?= $id === $key ? 'aria-current="page"' : '' ?>><?= e($name) ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <div class="qb-code">
                <div><span>SQL</span><button type="button" id="copy-query" aria-live="polite" hidden>Copy SQL</button></div>
                <pre><code id="statement"><?= sql_markup($query['sql']) ?></code></pre>
            </div>
            <?php if ($error): ?>
                <div class="alert alert-danger mt-3" role="alert">Could not run this example. Check the database and its supported SQL features.</div>
            <?php else: ?>
                <div class="qb-results">
                    <h3>Results <span><?= $count ?> <?= $count === 1 ? 'row' : 'rows' ?></span></h3>
                    <a href="?q=<?= $id ?>">↻ Refresh</a>
                </div>
                <?php if (!$rows): ?>
                    <p>No matching records in the current database.</p>
                <?php else: ?>
                    <div class="qb-table" tabindex="0" role="region" aria-label="Query results">
                        <table>
                            <thead><tr>
                                <?php foreach (array_keys($rows[0]) as $col): ?><th scope="col"><?= e($col) ?></th><?php endforeach; ?>
                            </tr></thead>
                            <tbody>
                            <?php foreach (array_slice($rows, ($page-1)*30, 30) as $row): ?>
                                <tr><?php foreach ($row as $value): ?>
                                    <td><?= $value === null ? '<em>NULL</em>' : e((string)$value) ?></td>
                                <?php endforeach; ?></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($pages > 1): ?>
                        <nav class="qb-pages" aria-label="Result pages">
                            <?php if ($page > 1): ?><a href="?q=<?= $id ?>&amp;page=<?= $page-1 ?>">← Previous</a><?php endif; ?>
                            Page <?= $page ?> of <?= $pages ?>
                            <?php if ($page < $pages): ?><a href="?q=<?= $id ?>&amp;page=<?= $page+1 ?>">Next →</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</div>
<script>
const copyQuery = document.getElementById('copy-query');
if (navigator.clipboard) {
    copyQuery.hidden = false;
    copyQuery.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(document.getElementById('statement').textContent);
            copyQuery.textContent = 'Copied ✓';
        } catch {
            copyQuery.textContent = 'Select SQL to copy manually';
        }
        setTimeout(() => copyQuery.textContent = 'Copy SQL', 2200);
    });
}
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
