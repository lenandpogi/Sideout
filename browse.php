<?php
require_once 'functions.php';

$q_text = get('q');
$city   = get('city');
$sp_id  = (int) get('sp');
$sort   = get('sort');
$dir    = get('dir') === 'desc' ? 'desc' : 'asc';

$sort_sql = [
    'name'    => 'f.f_name',
    'city'    => 'f.city',
    'courts'  => 'courts',
    'rate'    => 'CASE WHEN MIN(c.rate) IS NULL THEN 1 ELSE 0 END, MIN(c.rate)',
    'matches' => 'matches',
    'opens'   => 'f.open_at',
];
if (!isset($sort_sql[$sort])) {
    $sort = 'name';
}
$order = $sort_sql[$sort] . ' ' . strtoupper($dir) . ', f.f_id';

$where = [];
$p = [];
if ($q_text !== '') {
    $like = '%' . str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $q_text) . '%';
    $where[] = '(f.f_name LIKE ? OR f.street LIKE ? OR f.city LIKE ?)';
    $p[] = $like;
    $p[] = $like;
    $p[] = $like;
}
if ($city !== '') {
    $where[] = 'f.city = ?';
    $p[] = $city;
}
if ($sp_id > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM tbl_court x WHERE x.f_id = f.f_id AND x.active = 1 AND x.sp_id = ?)';
    $p[] = $sp_id;
}
$where_sql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

$rows = all("SELECT f.f_id, f.f_name, f.street, f.city, f.photo, f.open_at, f.close_at,
                    COUNT(c.c_id) AS courts, MIN(c.rate) AS low,
                    (SELECT STRING_AGG(s.sp_name, ', ') FROM
                        (SELECT DISTINCT sp.sp_name FROM tbl_court c2 JOIN tbl_sport sp ON sp.sp_id = c2.sp_id
                         WHERE c2.f_id = f.f_id AND c2.active = 1) s) AS sports,
                    (SELECT COUNT(*) FROM tbl_match m WHERE m.f_id = f.f_id AND m.status = 'open'
                       AND (m.m_date > CAST(GETDATE() AS DATE) OR (m.m_date = CAST(GETDATE() AS DATE) AND m.end_at > CAST(GETDATE() AS TIME)))) AS matches
             FROM tbl_facility f
             LEFT JOIN tbl_court c ON c.f_id = f.f_id AND c.active = 1
             $where_sql
             GROUP BY f.f_id, f.f_name, f.street, f.city, f.photo, f.open_at, f.close_at
             ORDER BY $order", $p);

$cities = all("SELECT DISTINCT city FROM tbl_facility ORDER BY city");
$sports = all("SELECT sp_id, sp_name FROM tbl_sport ORDER BY sp_name");

function sort_head($key, $text)
{
    global $sort, $dir, $q_text, $city, $sp_id;
    $next = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
    $url = 'browse.php?sort=' . $key . '&dir=' . $next . '&q=' . urlencode($q_text) . '&city=' . urlencode($city) . '&sp=' . $sp_id;
    $class = $sort === $key ? 'on' . ($dir === 'asc' ? ' up' : '') : '';
    return '<a class="' . $class . '" href="' . h(link_to($url)) . '">' . h($text) . '</a>';
}

$title = 'Find a court';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Find a <em>court.</em></h1><p>Every facility side by side. Click a column to sort, then book a few courts and hours in one cart.</p></div>

    <form class="filters" method="get" data-auto>
        <input type="hidden" name="sort" value="<?= h($sort) ?>"><input type="hidden" name="dir" value="<?= h($dir) ?>">
        <div class="f"><label for="q">Search</label><input class="in" id="q" name="q" value="<?= h($q_text) ?>" placeholder="Name, street or city" style="min-width: 260px;"></div>
        <div class="f"><label for="city">City</label>
            <select class="in" id="city" name="city"><option value="">All cities</option>
                <?php foreach ($cities as $row): ?><option <?= $row['city'] === $city ? 'selected' : '' ?>><?= h($row['city']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="f"><label for="sp">Sport</label>
            <select class="in" id="sp" name="sp"><option value="0">All sports</option>
                <?php foreach ($sports as $row): ?><option value="<?= (int) $row['sp_id'] ?>" <?= (int) $row['sp_id'] === $sp_id ? 'selected' : '' ?>><?= h($row['sp_name']) ?></option><?php endforeach; ?>
            </select></div>
        <button class="btn btn--ink btn--sm" type="submit">Search</button>
        <?php if ($q_text !== '' || $city !== '' || $sp_id > 0): ?><a class="linkish" href="<?= link_to('browse.php') ?>">Clear</a><?php endif; ?>
    </form>

    <?php if (count($rows) === 0): ?>
        <div class="empty" style="margin-bottom: 50px;">No facility matches. <a class="linkish" href="<?= link_to('browse.php') ?>">Show all</a></div>
    <?php else: ?>
        <div class="tbl-wrap" style="margin-bottom: 50px;">
            <table class="tbl">
                <thead><tr>
                    <th></th>
                    <th><?= sort_head('name', 'Facility') ?></th>
                    <th><?= sort_head('city', 'City') ?></th>
                    <th>Sports</th>
                    <th class="num"><?= sort_head('courts', 'Courts') ?></th>
                    <th><?= sort_head('opens', 'Hours') ?></th>
                    <th class="num"><?= sort_head('matches', 'Matches') ?></th>
                    <th class="num"><?= sort_head('rate', 'From / hr') ?></th>
                    <th></th>
                </tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><img src="<?= h(pic($row['photo'])) ?>" alt=""></td>
                            <td><a class="big" href="<?= link_to('facility.php?f=' . $row['f_id']) ?>"><?= h($row['f_name']) ?></a><br><span class="muted"><?= h($row['street']) ?></span></td>
                            <td><?= h($row['city']) ?></td>
                            <td><?= h($row['sports'] ?? '-') ?></td>
                            <td class="num"><?= (int) $row['courts'] ?></td>
                            <td><?= hr($row['open_at']) ?> - <?= hr($row['close_at']) ?></td>
                            <td class="num"><?= (int) $row['matches'] ?></td>
                            <td class="num big"><?= $row['low'] === null ? '-' : money($row['low']) ?></td>
                            <td class="num"><?php if ((int) $row['courts'] > 0): ?><a class="btn btn--hot btn--xs" href="<?= link_to('book.php?f=' . $row['f_id']) ?>">Book</a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
