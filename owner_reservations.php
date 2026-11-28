<?php
require_once 'functions.php';

$fac = my_facility();
$f_id = (int) $fac['f_id'];

$from = ok_date(get('from')) ? get('from') : date('Y-m-d');
$to   = ok_date(get('to')) ? get('to') : date('Y-m-d', strtotime('+' . BOOK_DAYS . ' days'));
$c_id = (int) get('court');
$status = in_array(get('status'), ['booked', 'cancelled', 'all']) ? get('status') : 'booked';
$paid = in_array(get('paid'), ['yes', 'no']) ? get('paid') : '';
$self = 'owner_reservations.php?from=' . $from . '&to=' . $to . '&court=' . $c_id . '&status=' . $status . '&paid=' . $paid;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $r = one("SELECT r_id, ref_code, status FROM tbl_reserve WHERE r_id = ? AND f_id = ?", [(int) post('r'), $f_id]);
    if ($r === null) {
        flash('bad', 'We could not find that ticket.');
        go($self);
    }
    if (post('act') === 'paid' && $r['status'] === 'booked') {
        run("UPDATE tbl_reserve SET paid = CASE WHEN paid = 1 THEN 0 ELSE 1 END WHERE r_id = ?", [$r['r_id']]);
    }
    if (post('act') === 'cancel') {
        $first = one("SELECT MIN(CAST(res_date AS DATETIME) + CAST(start_at AS DATETIME)) AS first_start FROM tbl_reserve_item WHERE r_id = ?", [$r['r_id']]);
        if ($r['status'] !== 'booked' || strtotime($first['first_start']) <= time()) {
            flash('bad', 'Only booked tickets that have not started can be cancelled.');
        } else {
            begin();
            run("UPDATE tbl_reserve SET status = 'cancelled' WHERE r_id = ? AND status = 'booked'", [$r['r_id']]);
            run("UPDATE tbl_reserve_item SET status = 'cancelled' WHERE r_id = ?", [$r['r_id']]);
            commit();
            flash('ok', 'Ticket ' . $r['ref_code'] . ' is cancelled. Please let the player know.');
        }
    }
    go($self);
}

$where = "r.f_id = ? AND EXISTS (SELECT 1 FROM tbl_reserve_item x WHERE x.r_id = r.r_id AND x.res_date BETWEEN ? AND ?" . ($c_id > 0 ? " AND x.c_id = ?" : "") . ")";
$p = [$f_id, $from, $to];
if ($c_id > 0) {
    $p[] = $c_id;
}
if ($status !== 'all') {
    $where .= " AND r.status = ?";
    $p[] = $status;
}
if ($paid !== '') {
    $where .= " AND r.paid = ?";
    $p[] = $paid === 'yes' ? 1 : 0;
}
$tickets = all("SELECT r.r_id, r.ref_code, r.total, r.status, r.paid, u.first_name, u.last_name, u.phone,
                       (SELECT MIN(CAST(x.res_date AS DATETIME) + CAST(x.start_at AS DATETIME)) FROM tbl_reserve_item x WHERE x.r_id = r.r_id) AS first_start,
                       (SELECT STRING_AGG(c.c_name + N' ' + FORMAT(CAST(x.res_date AS DATETIME), 'MMM d') + N' ' + FORMAT(CAST(x.start_at AS DATETIME), 'h tt') + N'-' + FORMAT(CAST(x.end_at AS DATETIME), 'h tt'), '; ')
                          FROM tbl_reserve_item x JOIN tbl_court c ON c.c_id = x.c_id WHERE x.r_id = r.r_id) AS items
                FROM tbl_reserve r JOIN tbl_user u ON u.u_id = r.u_id
                WHERE $where
                ORDER BY first_start", $p);
$courts = all("SELECT c_id, c_name FROM tbl_court WHERE f_id = ? ORDER BY c_name", [$f_id]);

$sum = 0;
$unpaid = 0;
foreach ($tickets as $t) {
    if ($t['status'] === 'booked') {
        $sum += (float) $t['total'];
        if (!(int) $t['paid']) {
            $unpaid += (float) $t['total'];
        }
    }
}

$title = 'Reservations';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Court <em>tickets.</em></h1><p><?= count($tickets) ?> ticket<?= count($tickets) === 1 ? '' : 's' ?> &middot; <?= money($sum) ?> booked &middot; <?= money($unpaid) ?> not paid yet</p></div>

    <form class="filters" method="get" data-auto>
        <div class="f"><label for="from">From</label><input class="in" type="date" id="from" name="from" value="<?= h($from) ?>"></div>
        <div class="f"><label for="to">To</label><input class="in" type="date" id="to" name="to" value="<?= h($to) ?>"></div>
        <div class="f"><label for="court">Court</label><select class="in" id="court" name="court"><option value="0">All</option>
            <?php foreach ($courts as $c): ?><option value="<?= (int) $c['c_id'] ?>" <?= (int) $c['c_id'] === $c_id ? 'selected' : '' ?>><?= h($c['c_name']) ?></option><?php endforeach; ?></select></div>
        <div class="f"><label for="status">Status</label><select class="in" id="status" name="status">
            <?php foreach (['booked' => 'Booked', 'cancelled' => 'Cancelled', 'all' => 'All'] as $k => $text): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $text ?></option><?php endforeach; ?></select></div>
        <div class="f"><label for="paid">Paid</label><select class="in" id="paid" name="paid">
            <?php foreach (['' => 'Any', 'yes' => 'Paid', 'no' => 'Not paid'] as $k => $text): ?><option value="<?= $k ?>" <?= $paid === $k ? 'selected' : '' ?>><?= $text ?></option><?php endforeach; ?></select></div>
        <noscript><button class="btn btn--sm" type="submit">Filter</button></noscript>
    </form>

    <?php if (count($tickets) === 0): ?>
        <div class="empty" style="margin-bottom: 50px;">No tickets match.</div>
    <?php else: ?>
        <div class="tbl-wrap" style="margin-bottom: 50px;"><table class="tbl">
            <thead><tr><th>First hour</th><th>Player</th><th>Courts</th><th>Ticket</th><th class="num">Total</th><th class="num">Paid</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($tickets as $t):
                    $off = $t['status'] === 'cancelled';
                    $started = strtotime($t['first_start']) <= time();
                ?>
                    <tr class="<?= $off ? 'is-off' : '' ?>">
                        <td><b><?= date('D, M j', strtotime($t['first_start'])) ?></b><br><span class="muted"><?= date('g A', strtotime($t['first_start'])) ?></span></td>
                        <td><b><?= h($t['first_name'] . ' ' . $t['last_name']) ?></b><br><span class="muted"><?= h($t['phone'] ?? '') ?></span></td>
                        <td><?= h($t['items']) ?></td>
                        <td><a class="linkish" href="<?= link_to('ticket.php?ref=' . $t['ref_code']) ?>"><?= h($t['ref_code']) ?></a><?= $off ? ' <span class="tag tag--off">Cancelled</span>' : '' ?></td>
                        <td class="num big"><?= money($t['total']) ?></td>
                        <td class="num"><?php if (!$off): ?><form method="post"><?= csrf_input() ?><input type="hidden" name="act" value="paid"><input type="hidden" name="r" value="<?= (int) $t['r_id'] ?>">
                            <button class="flag <?= (int) $t['paid'] ? 'yes' : '' ?>" type="submit"><?= (int) $t['paid'] ? '&#10003; Paid' : 'Mark paid' ?></button></form><?php endif; ?></td>
                        <td class="num"><?php if (!$off && !$started): ?><form method="post" data-ask="Cancel ticket <?= h($t['ref_code']) ?> for <?= h($t['first_name']) ?>?"><?= csrf_input() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="r" value="<?= (int) $t['r_id'] ?>">
                            <button class="linkish linkish--bad" type="submit">Cancel</button></form><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
