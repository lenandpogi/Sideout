<?php
require_once 'functions.php';

need_role('player');
$u_id = me()['id'];
$not_over_ri = "(ri.res_date > CAST(GETDATE() AS DATE) OR (ri.res_date = CAST(GETDATE() AS DATE) AND ri.end_at > CAST(GETDATE() AS TIME)))";
$not_over_m  = "(m.m_date > CAST(GETDATE() AS DATE) OR (m.m_date = CAST(GETDATE() AS DATE) AND m.end_at > CAST(GETDATE() AS TIME)))";

$courts = all("SELECT ri.res_date, ri.start_at, ri.end_at, ri.price, c.c_name, f.f_name, r.ref_code, r.paid
               FROM tbl_reserve_item ri
               JOIN tbl_reserve r  ON r.r_id = ri.r_id
               JOIN tbl_court c    ON c.c_id = ri.c_id
               JOIN tbl_facility f ON f.f_id = r.f_id
               WHERE r.u_id = ? AND ri.status = 'booked' AND $not_over_ri
               ORDER BY ri.res_date, ri.start_at", [$u_id]);

$games = all("SELECT m.m_id, m.title, m.m_date, m.start_at, m.end_at, m.status AS m_status, mp.spots, mp.amount, mp.ref_code, mp.paid, f.f_name
              FROM tbl_match_player mp
              JOIN tbl_match m    ON m.m_id = mp.m_id
              JOIN tbl_facility f ON f.f_id = m.f_id
              WHERE mp.u_id = ? AND mp.status = 'in' AND $not_over_m
              ORDER BY m.m_date, m.start_at", [$u_id]);

$to_pay = 0;
$hours = 0;
foreach ($courts as $c) {
    $hours += (int) substr($c['end_at'], 0, 2) - (int) substr($c['start_at'], 0, 2);
    if (!(int) $c['paid']) {
        $to_pay += (float) $c['price'];
    }
}
$open_games = 0;
foreach ($games as $g) {
    if ($g['m_status'] === 'open') {
        $open_games++;
        if (!(int) $g['paid']) {
            $to_pay += (float) $g['amount'];
        }
    }
}
$next = null;
if (count($courts) > 0) {
    $next = ['when' => $courts[0]['res_date'] . ' ' . $courts[0]['start_at'], 'text' => $courts[0]['c_name'] . ' at ' . $courts[0]['f_name'], 'date' => $courts[0]['res_date'], 'time' => $courts[0]['start_at']];
}
foreach ($games as $g) {
    if ($g['m_status'] === 'open' && ($next === null || $g['m_date'] . ' ' . $g['start_at'] < $next['when'])) {
        $next = ['when' => $g['m_date'] . ' ' . $g['start_at'], 'text' => $g['title'] . ' at ' . $g['f_name'], 'date' => $g['m_date'], 'time' => $g['start_at']];
    }
    break;
}

$recent = all("SELECT TOP 4 * FROM (
                   SELECT 'Court' AS kind, ri.res_date AS d, ri.start_at AS t, c.c_name + N', ' + f.f_name AS what, r.ref_code AS ref
                   FROM tbl_reserve_item ri JOIN tbl_reserve r ON r.r_id = ri.r_id JOIN tbl_court c ON c.c_id = ri.c_id JOIN tbl_facility f ON f.f_id = r.f_id
                   WHERE r.u_id = ? AND ri.status = 'booked' AND NOT $not_over_ri
                   UNION ALL
                   SELECT 'Match', m.m_date, m.start_at, m.title + N', ' + f.f_name, mp.ref_code
                   FROM tbl_match_player mp JOIN tbl_match m ON m.m_id = mp.m_id JOIN tbl_facility f ON f.f_id = m.f_id
                   WHERE mp.u_id = ? AND mp.status = 'in' AND m.status = 'open' AND NOT $not_over_m
               ) AS played ORDER BY d DESC, t DESC", [$u_id, $u_id]);

$title = 'My games';
require 'header.php';
?>

<div class="wrap">
    <div class="head head__row">
        <div><h1>My <em>games.</em></h1>
            <p><?= $next ? 'Next: <b>' . h($next['text']) . '</b>, ' . h(day_name($next['date'])) . ' at ' . t12($next['time']) . '.' : 'Nothing booked yet.' ?></p></div>
        <div class="btns"><a class="btn btn--hot" href="<?= link_to('browse.php') ?>">Book a court</a><a class="btn" href="<?= link_to('matches.php') ?>">Find a match</a></div>
    </div>

    <div class="tiles">
        <div><small>Court bookings</small><b><?= count($courts) ?></b></div>
        <div><small>Court hours</small><b><?= $hours ?></b></div>
        <div><small>Matches</small><b><?= $open_games ?></b></div>
        <div><small>To pay at desks</small><b><?= money($to_pay) ?></b></div>
    </div>

    <div class="boards">
        <section class="board">
            <h2>Courts <span><?= count($courts) ?></span></h2>
            <?php if (count($courts) === 0): ?>
                <div class="empty">No courts booked. <a class="linkish" href="<?= link_to('browse.php') ?>">Book one</a></div>
            <?php endif; ?>
            <?php foreach ($courts as $c): ?>
                <a class="bitem" href="<?= link_to('ticket.php?ref=' . $c['ref_code']) ?>">
                    <span class="bitem__date"><small><?= date('D', strtotime($c['res_date'])) ?></small><b><?= date('j', strtotime($c['res_date'])) ?></b><small><?= date('M', strtotime($c['res_date'])) ?></small></span>
                    <div><b><?= h($c['c_name']) ?></b> <span class="muted">at <?= h($c['f_name']) ?></span><p><?= hr($c['start_at']) ?> - <?= hr($c['end_at']) ?> &middot; <?= h($c['ref_code']) ?></p></div>
                    <span><b><?= money($c['price']) ?></b><?= (int) $c['paid'] ? '<br><span class="tag tag--ok">Paid</span>' : '' ?></span>
                </a>
            <?php endforeach; ?>
        </section>

        <section class="board">
            <h2>Matches <span><?= count($games) ?></span></h2>
            <?php if (count($games) === 0): ?>
                <div class="empty">No matches joined. <a class="linkish" href="<?= link_to('matches.php') ?>">Find one</a></div>
            <?php endif; ?>
            <?php foreach ($games as $g): ?>
                <a class="bitem" href="<?= link_to('match.php?m=' . $g['m_id']) ?>">
                    <span class="bitem__date"><small><?= date('D', strtotime($g['m_date'])) ?></small><b><?= date('j', strtotime($g['m_date'])) ?></b><small><?= date('M', strtotime($g['m_date'])) ?></small></span>
                    <div><b style="<?= $g['m_status'] === 'cancelled' ? 'text-decoration: line-through;' : '' ?>"><?= h($g['title']) ?></b> <span class="muted">at <?= h($g['f_name']) ?></span>
                        <p><?= hr($g['start_at']) ?> - <?= hr($g['end_at']) ?> &middot; <?= (int) $g['spots'] ?> spot<?= (int) $g['spots'] === 1 ? '' : 's' ?></p></div>
                    <span><?= $g['m_status'] === 'cancelled' ? '<span class="tag tag--hot">Cancelled</span>' : '<b>' . money($g['amount']) . '</b>' ?></span>
                </a>
            <?php endforeach; ?>
        </section>
    </div>

    <section class="sec" style="padding-top: 10px;">
        <div class="sh"><h2>Played lately</h2><a href="<?= link_to('player_past.php') ?>">All history</a></div>
        <?php if (count($recent) === 0): ?>
            <div class="empty">Nothing played yet.</div>
        <?php else: ?>
            <div class="rows">
                <?php foreach ($recent as $x): ?>
                    <a class="row" href="<?= link_to('ticket.php?ref=' . $x['ref']) ?>" style="grid-template-columns: 150px minmax(0, 1fr) 120px;">
                        <div class="row__when"><b><?= date('M j', strtotime($x['d'])) ?></b><small><?= hr($x['t']) ?></small></div>
                        <div><h3><?= h($x['what']) ?></h3><p><?= h($x['kind']) ?></p></div>
                        <span class="row__end">Ticket &rarr;</span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require 'footer.php'; ?>
