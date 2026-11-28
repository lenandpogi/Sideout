<?php
require_once 'functions.php';

$fac = my_facility();
$f_id = (int) $fac['f_id'];
$day = get('d');
if (!ok_date($day)) {
    $day = date('Y-m-d');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'paid') {
    csrf_ok();
    run("UPDATE tbl_reserve SET paid = CASE WHEN paid = 1 THEN 0 ELSE 1 END WHERE r_id = ? AND f_id = ? AND status = 'booked'", [(int) post('r'), $f_id]);
    go('owner_home.php?d=' . $day);
}

$rows = all("SELECT 'court' AS kind, ri.start_at, ri.end_at, c.c_name AS what, u.first_name + N' ' + u.last_name AS who,
                    ri.price AS amount, r.paid, r.r_id AS id, r.ref_code AS ref, 0 AS taken, 0 AS slots, 0 AS here_n
             FROM tbl_reserve_item ri JOIN tbl_reserve r ON r.r_id = ri.r_id JOIN tbl_court c ON c.c_id = ri.c_id JOIN tbl_user u ON u.u_id = r.u_id
             WHERE r.f_id = ? AND ri.res_date = ? AND ri.status = 'booked'
             UNION ALL
             SELECT 'match', m.start_at, m.end_at, m.title,
                    (SELECT STRING_AGG(c.c_name, ', ') FROM tbl_match_court mc JOIN tbl_court c ON c.c_id = mc.c_id WHERE mc.m_id = m.m_id),
                    (SELECT COALESCE(SUM(amount), 0) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in'),
                    0, m.m_id, '',
                    (SELECT COALESCE(SUM(spots), 0) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in'), m.slots,
                    (SELECT COUNT(*) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in' AND x.checked_in = 1)
             FROM tbl_match m WHERE m.f_id = ? AND m.m_date = ? AND m.status = 'open'
             ORDER BY start_at, kind", [$f_id, $day, $f_id, $day]);

$bookings = 0;
$match_n = 0;
$players = 0;
$to_collect = 0;
foreach ($rows as $row) {
    if ($row['kind'] === 'court') {
        $bookings++;
        if (!(int) $row['paid']) {
            $to_collect += (float) $row['amount'];
        }
    } else {
        $match_n++;
        $players += (int) $row['taken'];
    }
}
$unpaid_m = one("SELECT COALESCE(SUM(x.amount), 0) AS n FROM tbl_match_player x JOIN tbl_match m ON m.m_id = x.m_id
                 WHERE m.f_id = ? AND m.m_date = ? AND m.status = 'open' AND x.status = 'in' AND x.paid = 0", [$f_id, $day]);
$to_collect += (float) $unpaid_m['n'];

$title = 'Desk';
require 'header.php';
?>

<div class="wrap">
    <div class="head head__row">
        <div><h1><?= h(day_name($day, 'l, M j')) ?> <em>at the desk.</em></h1><p><?= h($fac['f_name']) ?> &middot; open <?= hr($fac['open_at']) ?> - <?= hr($fac['close_at']) ?></p></div>
        <form class="filters" method="get" data-auto style="margin: 0;">
            <a class="btn btn--sm" href="<?= link_to('owner_home.php?d=' . date('Y-m-d', strtotime($day . ' -1 day'))) ?>">&larr;</a>
            <div class="f"><label for="d" class="sr">Day</label><input class="in" type="date" id="d" name="d" value="<?= h($day) ?>"></div>
            <a class="btn btn--sm" href="<?= link_to('owner_home.php?d=' . date('Y-m-d', strtotime($day . ' +1 day'))) ?>">&rarr;</a>
            <noscript><button class="btn btn--sm" type="submit">Go</button></noscript>
        </form>
    </div>

    <div class="tiles">
        <div><small>Court bookings</small><b><?= $bookings ?></b></div>
        <div><small>Matches</small><b><?= $match_n ?></b></div>
        <div><small>Match players</small><b><?= $players ?></b></div>
        <div><small>Still to collect</small><b><?= money($to_collect) ?></b></div>
    </div>

    <?php if (count($rows) === 0): ?>
        <div class="empty" style="margin-bottom: 50px;">Nothing booked on this day. <a class="linkish" href="<?= link_to('owner_match_edit.php') ?>">Plan a match</a></div>
    <?php else: ?>
        <div class="tbl-wrap" style="margin-bottom: 50px;"><table class="tbl">
            <thead><tr><th>Time</th><th>What</th><th>Who / courts</th><th class="num">Amount</th><th class="num">At the desk</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td class="big"><?= hr($row['start_at']) ?> - <?= hr($row['end_at']) ?></td>
                        <?php if ($row['kind'] === 'court'): ?>
                            <td><span class="tag">Court</span> <b><?= h($row['what']) ?></b></td>
                            <td><?= h($row['who']) ?><br><a class="muted" href="<?= link_to('ticket.php?ref=' . $row['ref']) ?>"><?= h($row['ref']) ?></a></td>
                            <td class="num"><?= money($row['amount']) ?></td>
                            <td class="num"><form method="post"><?= csrf_input() ?><input type="hidden" name="act" value="paid"><input type="hidden" name="r" value="<?= (int) $row['id'] ?>">
                                <button class="flag <?= (int) $row['paid'] ? 'yes' : '' ?>" type="submit"><?= (int) $row['paid'] ? '&#10003; Paid' : 'Mark paid' ?></button></form></td>
                        <?php else: ?>
                            <td><span class="tag tag--hot">Match</span> <a class="big" href="<?= link_to('match.php?m=' . $row['id']) ?>"><?= h($row['what']) ?></a></td>
                            <td><?= h($row['who']) ?><br><span class="muted"><?= (int) $row['taken'] ?>/<?= (int) $row['slots'] ?> spots &middot; <?= (int) $row['here_n'] ?> checked in</span></td>
                            <td class="num"><?= money($row['amount']) ?></td>
                            <td class="num"><a class="btn btn--xs btn--ink" href="<?= link_to('match.php?m=' . $row['id']) ?>#roster">Roster</a></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
