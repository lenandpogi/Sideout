<?php
require_once 'functions.php';

$fac = my_facility();
$f_id = (int) $fac['f_id'];
$days = (int) get('days');
if (!in_array($days, [7, 30, 90])) {
    $days = 30;
}
$to = date('Y-m-d');
$from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

$items = all("SELECT ri.c_id, ri.res_date, ri.start_at, ri.end_at, ri.price, r.paid, c.c_name
              FROM tbl_reserve_item ri JOIN tbl_reserve r ON r.r_id = ri.r_id JOIN tbl_court c ON c.c_id = ri.c_id
              WHERE r.f_id = ? AND ri.status = 'booked' AND ri.res_date BETWEEN ? AND ?", [$f_id, $from, $to]);

$match_money = one("SELECT COALESCE(SUM(x.amount), 0) AS total, COALESCE(SUM(CASE WHEN x.paid = 1 THEN x.amount ELSE 0 END), 0) AS paid,
                           COUNT(DISTINCT m.m_id) AS matches, COALESCE(SUM(x.spots), 0) AS spots
                    FROM tbl_match m JOIN tbl_match_player x ON x.m_id = m.m_id AND x.status = 'in'
                    WHERE m.f_id = ? AND m.status = 'open' AND m.m_date BETWEEN ? AND ?", [$f_id, $from, $to]);

$court_total = 0;
$court_paid = 0;
$hours_booked = 0;
$by_hour = [];
$by_day = ['Mon' => 0, 'Tue' => 0, 'Wed' => 0, 'Thu' => 0, 'Fri' => 0, 'Sat' => 0, 'Sun' => 0];
$by_court = [];
foreach ($items as $it) {
    $court_total += (float) $it['price'];
    if ((int) $it['paid']) {
        $court_paid += (float) $it['price'];
    }
    $from_h = (int) substr($it['start_at'], 0, 2);
    $to_h = (int) substr($it['end_at'], 0, 2);
    for ($hour = $from_h; $hour < $to_h; $hour++) {
        $by_hour[$hour] = ($by_hour[$hour] ?? 0) + 1;
        $hours_booked++;
    }
    $by_day[date('D', strtotime($it['res_date']))] += $to_h - $from_h;
    if (!isset($by_court[$it['c_name']])) {
        $by_court[$it['c_name']] = ['hours' => 0, 'money' => 0];
    }
    $by_court[$it['c_name']]['hours'] += $to_h - $from_h;
    $by_court[$it['c_name']]['money'] += (float) $it['price'];
}
ksort($by_hour);
ksort($by_court);

$court_n = one("SELECT COUNT(*) AS n FROM tbl_court WHERE f_id = ? AND active = 1", [$f_id]);
$open_hours = (int) substr($fac['close_at'], 0, 2) - (int) substr($fac['open_at'], 0, 2);
$possible = max(1, (int) $court_n['n'] * $open_hours * $days);
$full_pct = round($hours_booked / $possible * 100, 1);

$top = all("SELECT TOP 5 m.m_id, m.title, m.m_date, m.slots,
                   (SELECT COALESCE(SUM(spots), 0) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in') AS taken
            FROM tbl_match m WHERE m.f_id = ? AND m.status = 'open' AND m.m_date BETWEEN ? AND ?
            ORDER BY CAST((SELECT COALESCE(SUM(spots), 0) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in') AS FLOAT) / m.slots DESC, m.m_date DESC",
           [$f_id, $from, date('Y-m-d', strtotime('+' . BOOK_DAYS . ' days'))]);

$most_hour = 1;
foreach ($by_hour as $n) { $most_hour = max($most_hour, $n); }
$most_day = 1;
foreach ($by_day as $n) { $most_day = max($most_day, $n); }
$most_court = 1;
foreach ($by_court as $c) { $most_court = max($most_court, $c['hours']); }

$title = 'Stats';
require 'header.php';
?>

<div class="wrap">
    <div class="head head__row">
        <div><h1>The <em>numbers.</em></h1><p><?= h($fac['f_name']) ?> &middot; <?= date('M j', strtotime($from)) ?> - <?= date('M j, Y', strtotime($to)) ?> (bookings and matches dated in these days)</p></div>
        <nav class="btns"><?php foreach ([7, 30, 90] as $n): ?><a class="btn btn--sm <?= $days === $n ? 'btn--ink' : '' ?>" href="<?= link_to('owner_stats.php?days=' . $n) ?>"><?= $n ?> days</a><?php endforeach; ?></nav>
    </div>

    <div class="tiles">
        <div><small>Revenue</small><b><?= money($court_total + (float) $match_money['total']) ?></b><br><span class="muted">courts <?= money($court_total) ?> + matches <?= money($match_money['total']) ?></span></div>
        <div><small>Collected</small><b><?= money($court_paid + (float) $match_money['paid']) ?></b><br><span class="muted"><?= money(($court_total - $court_paid) + ((float) $match_money['total'] - (float) $match_money['paid'])) ?> not paid yet</span></div>
        <div><small>Court-hours booked</small><b><?= $hours_booked ?></b><br><span class="muted"><?= $full_pct ?>% of all open court-hours</span></div>
        <div><small>Match spots</small><b><?= (int) $match_money['spots'] ?></b><br><span class="muted">in <?= (int) $match_money['matches'] ?> match<?= (int) $match_money['matches'] === 1 ? '' : 'es' ?></span></div>
    </div>

    <div class="split split--even">
        <section class="box">
            <h2>Busiest hours</h2>
            <?php if (count($by_hour) === 0): ?><p class="muted">No court bookings in these days.</p><?php endif; ?>
            <div class="bars">
                <?php foreach ($by_hour as $hour => $n): ?>
                    <div><b class="muted"><?= date('g A', mktime($hour, 0)) ?></b><span class="<?= $n === $most_hour ? 'hot' : '' ?>" style="width: <?= round($n / $most_hour * 100) ?>%;"></span><em><?= $n ?> h</em></div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="box">
            <h2>Busiest days</h2>
            <div class="bars">
                <?php foreach ($by_day as $day_name => $n): ?>
                    <div><b class="muted"><?= $day_name ?></b><span class="<?= $n === $most_day && $n > 0 ? 'hot' : '' ?>" style="width: <?= round($n / $most_day * 100) ?>%;"></span><em><?= $n ?> h</em></div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="box">
            <h2>Courts</h2>
            <?php if (count($by_court) === 0): ?><p class="muted">No court bookings in these days.</p><?php endif; ?>
            <div class="bars">
                <?php foreach ($by_court as $name => $c): ?>
                    <div><b class="muted"><?= h($name) ?></b><span style="width: <?= round($c['hours'] / $most_court * 100) ?>%;"></span><em><?= money($c['money']) ?></em></div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="box">
            <h2>Fullest matches</h2>
            <?php if (count($top) === 0): ?><p class="muted">No matches in these days.</p><?php endif; ?>
            <div class="bars">
                <?php foreach ($top as $m): $pct = round((int) $m['taken'] / max(1, (int) $m['slots']) * 100); ?>
                    <div style="grid-template-columns: 150px minmax(0, 1fr) 70px;"><a class="muted" href="<?= link_to('match.php?m=' . $m['m_id']) ?>" title="<?= date('M j', strtotime($m['m_date'])) ?>"><?= h($m['title']) ?></a><span class="<?= $pct >= 100 ? 'hot' : '' ?>" style="width: <?= $pct ?>%;"></span><em><?= (int) $m['taken'] ?>/<?= (int) $m['slots'] ?></em></div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</div>

<?php require 'footer.php'; ?>
