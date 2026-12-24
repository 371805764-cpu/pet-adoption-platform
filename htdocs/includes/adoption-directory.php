<?php
require_once __DIR__ . '/portrait.php';

function adoption_directory(): array
{
    return get_pdo()->query(
        'SELECT r.record_id, r.adoption_date, r.notes, p.nickname, p.pet_id, p.photo_url,
                c.category_name, b.breed_name, u.full_name AS adopter_name,
                COALESCE(v.visit_count, 0) AS visit_count, v.last_visit
         FROM adoption_records r
         JOIN pets p ON p.pet_id = r.pet_id
         JOIN users u ON u.user_id = r.adopter_id
         LEFT JOIN breeds b ON b.breed_id = p.breed_id
         LEFT JOIN pet_categories c ON c.category_id = b.category_id
         LEFT JOIN (SELECT record_id, COUNT(*) AS visit_count, MAX(visit_date) AS last_visit
                    FROM follow_up_visits GROUP BY record_id) v ON v.record_id = r.record_id
         ORDER BY r.adoption_date DESC, r.record_id DESC'
    )->fetchAll();
}

function care_date(string $date): string
{
    return date('M j, Y', strtotime($date));
}

function care_banner(bool $visits): void
{
    ?>
    <header class="care-banner <?= $visits ? 'care-mint' : '' ?>">
        <h1><?= $visits ? 'Follow-up visits' : 'Adoption records' ?></h1>
        <p><?= $visits ? 'See how each pet is settling in and log the latest visit.' : 'Every approved adoption starts a new story.' ?></p>
        <a href="<?= e(app_url($visits ? 'admin/records.php' : 'admin/followups.php')) ?>">
            <?= $visits ? '← Adoption records' : 'Follow-up visits →' ?>
        </a>
    </header>
    <?php
}

function care_directory(array $records, bool $visits): void
{
    $total = count($records);
    $waiting = count(array_filter($records, fn($r) => !$r['visit_count']));
    if (!$total): ?>
        <div class="care-panel care-empty"><h2>No adoptions yet</h2>
            <a href="<?= e(app_url('admin/applications.php')) ?>">Review applications →</a>
        </div>
    <?php return; endif; ?>
    <div class="care-tools">
        <div role="group" aria-label="Visit history filter">
            <?php foreach (['all'=>['All', $total], 'new'=>['No visits', $waiting], 'seen'=>['Visited', $total - $waiting]] as $key=>[$label,$count]): ?>
                <button type="button" data-filter="<?= $key ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>"><?= $label ?> <small><?= $count ?></small></button>
            <?php endforeach; ?>
        </div>
        <input class="form-control" type="search" aria-label="Search pet or adopter" placeholder="Search pet or adopter">
    </div>
    <div class="care-directory <?= $visits ? 'care-picker' : '' ?>">
        <?php foreach ($records as $r):
            $id = (int)$r['record_id'];
            $count = (int)$r['visit_count'];
            $url = app_url('admin/followups.php?record=' . $id);
        ?>
            <article class="care-panel care-entry" data-state="<?= $count ? 'seen' : 'new' ?>">
                <a class="care-pet" href="<?= e($visits ? $url : app_url('pet_detail.php?id=' . $r['pet_id'])) ?>">
                    <?php portrait($r); ?>
                    <div>
                        <small>Record #<?= $id ?></small>
                        <h2><?= e($r['nickname']) ?></h2>
                        <?= e($r['breed_name'] ?: $r['category_name']) ?>
                    </div>
                </a>
                <div class="care-family">
                    <small>Adopted by</small>
                    <strong><?= e($r['adopter_name']) ?></strong>
                    <?= care_date($r['adoption_date']) ?>
                </div>
                <div class="care-last">
                    <span class="badge-soft <?= $count ? 'bg-approved' : 'bg-pending' ?>">
                        <?= $count ? $count . ($count === 1 ? ' visit' : ' visits') : 'No visits yet' ?>
                    </span>
                    <small><?= $count ? 'Last visit · ' . care_date($r['last_visit']) : 'First visit pending' ?></small>
                </div>
                <a class="btn btn-brand" href="<?= e($url) ?>"><?= $count ? 'View visits' : 'Log first visit' ?> →</a>
                <?php if (!$visits && trim($r['notes'] ?? '') !== ''): ?>
                    <div class="care-notes"><strong>Adoption notes</strong> <?= e($r['notes']) ?></div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
    <div class="care-panel care-empty" hidden>No matching records. <button type="button">Clear filters</button></div>
    <script>
    const tools = document.querySelector('.care-tools');
    const search = tools.querySelector('input');
    const empty = document.querySelector('.care-empty');
    const filters = tools.querySelectorAll('[data-filter]');
    const entries = document.querySelectorAll('.care-entry');
    let current = 'all';
    function showRecords() {
        const term = search.value.trim().toLowerCase();
        let matches = 0;
        for (const entry of entries) {
            const pet = entry.querySelector('h2').textContent;
            const adopter = entry.querySelector('.care-family strong').textContent;
            entry.hidden = (current !== 'all' && entry.dataset.state !== current)
                || !(pet + ' ' + adopter).toLowerCase().includes(term);
            if (!entry.hidden) matches++;
        }
        for (const button of filters) button.setAttribute('aria-pressed', button.dataset.filter === current);
        empty.hidden = matches !== 0;
    }
    for (const button of filters) button.onclick = () => {
        current = button.dataset.filter;
        showRecords();
    };
    search.oninput = showRecords;
    empty.querySelector('button').onclick = () => {
        search.value = '';
        current = 'all';
        showRecords();
    };
    showRecords();
    </script>
    <?php
}
