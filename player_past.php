<?php
require_once 'functions.php';

need_role('player');
$u_id = me()['id'];
$type = get('type');
if ($type !== 'courts' && $type !== 'matches') {
    $type = 'all';
}

$court_part = "SELECT 'Court' AS kind, ri.res_date AS d, ri.start_at AS t1, ri.end_at AS t2, c.c_name AS what, f.f_name AS place,
                      ri.price AS amount, ri.status AS st, CAST('open' AS VARCHAR(10)) AS m_st, r.ref_code AS ref
               FROM tbl_reserve_item ri JOIN tbl_reserve r ON r.r_id = ri.r_id JOIN tbl_court c ON c.c_id = ri.c_id JOIN tbl_facility f ON f.f_id = r.f_id
               WHERE r.u_id = ? AND (ri.status = 'cancelled' OR ri.res_date < CAST(GETDATE() AS DATE)
                     OR (ri.res_date = CAST(GETDATE() AS DATE) AND ri.end_at <= CAST(GETDATE() AS TIME)))";
$match_part = "SELECT 'Match' AS kind, m.m_date AS d, m.start_at AS t1, m.end_at AS t2, m.title AS what, f.f_name AS place,
                      mp.amount AS amount, mp.status AS st, m.status AS m_st, mp.ref_code AS ref
               FROM tbl_match_player mp JOIN tbl_match m ON m.m_id = mp.m_id JOIN tbl_facility f ON f.f_id = m.f_id
               WHERE mp.u_id = ? AND (mp.status = 'out' OR m.status = 'cancelled' OR m.m_date < CAST(GETDATE() AS DATE)
                     OR (m.m_date = CAST(GETDATE() AS DATE) AND m.end_at <= CAST(GETDATE() AS TIME)))";
if ($type === 'courts') {
    $rows = all($court_part . " ORDER BY d DESC, t1 DESC", [$u_id]);
} elseif ($type === 'matches') {
    $rows = all($match_part . " ORDER BY d DESC, t1 DESC", [$u_id]);
} else {
    $rows = all($court_part . " UNION ALL " . $match_part . " ORDER BY d DESC, t1 DESC", [$u_id, $u_id]);
}

$played = 0;
$spent = 0;
foreach ($rows as $i => $row) {
    if ($row['kind'] === 'Court') {
        $rows[$i]['state'] = res_state($row['st'], $row['d'], $row['t2']);
    } else {
        $rows[$i]['state'] = match_state($row['st'], $row['m_st'], $row['d'], $row['t2']);
    }
    if ($rows[$i]['state'] === 'Played') {
        $played++;
        $spent += (float) $row['amount'];
    }
}

$title = 'History';
$here = 'player_upcoming.php';
require 'header.php';
?>

<div class="wrap">
    <div class="head head__row">
        <div><h1>My <em>history.</em></h1><p><?= $played ?> played &middot; <?= money($spent) ?> spent at desks</p></div>
        <nav class="btns">
            <?php foreach (['all' => 'All', 'courts' => 'Courts', 'matches' => 'Matches'] as $key => $text): ?>
                <a class="btn btn--sm <?= $type === $key ? 'btn--ink' : '' ?>" href="<?= link_to('player_past.php?type=' . $key) ?>"><?= $text ?></a>
            <?php endforeach; ?>
        </nav>
    </div>

    <?php if (count($rows) === 0): ?>
        <div class="empty" style="margin-bottom: 50px;">Nothing here yet. Bookings and matches show up after they end.</div>
    <?php else: ?>
        <div class="tbl-wrap" style="margin-bottom: 50px;">
            <table class="tbl">
                <thead><tr><th>Day</th><th>Time</th><th>What</th><th>Where</th><th>Kind</th><th>Status</th><th class="num">Amount</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row):
                        $off = $row['state'] === 'Cancelled' || $row['state'] === 'Left';
                    ?>
                        <tr class="<?= $off ? 'is-off' : '' ?>">
                            <td><?= date('D, M j, Y', strtotime($row['d'])) ?></td>
                            <td><?= hr($row['t1']) ?> - <?= hr($row['t2']) ?></td>
                            <td class="big"><?= h($row['what']) ?></td>
                            <td><?= h($row['place']) ?></td>
                            <td><?= h($row['kind']) ?></td>
                            <td><span class="tag <?= $off ? 'tag--off' : 'tag--ok' ?>"><?= h($row['state']) ?></span></td>
                            <td class="num" style="<?= $off ? 'text-decoration: line-through;' : '' ?>"><?= money($row['amount']) ?></td>
                            <td class="num"><a class="linkish" href="<?= link_to('ticket.php?ref=' . $row['ref']) ?>">Ticket</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
