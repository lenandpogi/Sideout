<?php
require_once 'functions.php';

need_role('player');
$u_id = me()['id'];

function cart_blocks($u_id)
{
    $rows = all("SELECT ca.c_id, ca.cart_date, ca.cart_hour, c.c_name, c.rate, c.f_id, c.active
                 FROM tbl_cart ca JOIN tbl_court c ON c.c_id = ca.c_id
                 WHERE ca.u_id = ? ORDER BY ca.cart_date, c.c_name, ca.cart_hour", [$u_id]);
    $blocks = [];
    foreach ($rows as $row) {
        $hour = (int) $row['cart_hour'];
        $last = count($blocks) - 1;
        if ($last >= 0 && $blocks[$last]['c_id'] === (int) $row['c_id'] && $blocks[$last]['date'] === $row['cart_date'] && $blocks[$last]['to'] === $hour) {
            $blocks[$last]['to']++;
            $blocks[$last]['price'] += (float) $row['rate'];
        } else {
            $blocks[] = ['c_id' => (int) $row['c_id'], 'c_name' => $row['c_name'], 'f_id' => (int) $row['f_id'], 'active' => (int) $row['active'],
                         'date' => $row['cart_date'], 'from' => $hour, 'to' => $hour + 1, 'rate' => (float) $row['rate'], 'price' => (float) $row['rate']];
        }
    }
    return $blocks;
}

$blocks = cart_blocks($u_id);
$f_id = count($blocks) > 0 ? $blocks[0]['f_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $act = post('act');

    if ($act === 'remove') {
        run("DELETE FROM tbl_cart WHERE u_id = ? AND c_id = ? AND cart_date = ? AND cart_hour >= ? AND cart_hour < ?",
            [$u_id, (int) post('c'), post('d'), (int) post('from'), (int) post('to')]);
        go('cart.php');
    }

    if ($act === 'clear') {
        run("DELETE FROM tbl_cart WHERE u_id = ?", [$u_id]);
        flash('ok', 'Your cart is empty.');
        go('cart.php');
    }

    if ($act === 'checkout') {
        if (count($blocks) === 0) {
            flash('bad', 'Your cart is empty.');
            go('cart.php');
        }
        $fac = one("SELECT f_id, f_name, open_at, close_at FROM tbl_facility WHERE f_id = ?", [$f_id]);

        $problems = [];
        $today = date('Y-m-d');
        foreach ($blocks as $b) {
            $start = sprintf('%02d:00:00', $b['from']);
            $end   = sprintf('%02d:00:00', $b['to']);
            $label = $b['c_name'] . ' ' . date('D M j', strtotime($b['date'])) . ' ' . date('g A', mktime($b['from'], 0));
            if ($b['active'] !== 1) { $problems[] = $label . ': court closed for booking'; }
            elseif ($b['date'] < $today || ($b['date'] === $today && $start <= date('H:i:s'))) { $problems[] = $label . ': already started'; }
            elseif ($b['date'] > date('Y-m-d', strtotime('+' . (BOOK_DAYS - 1) . ' days'))) { $problems[] = $label . ': too far ahead'; }
            elseif ($start < $fac['open_at'] || $end > $fac['close_at']) { $problems[] = $label . ': outside opening hours'; }
        }
        if (count($problems) > 0) {
            flash('bad', 'Please remove these first: ' . implode('; ', $problems) . '.');
            go('cart.php');
        }

        begin();
        $taken = [];
        foreach ($blocks as $b) {
            $why = court_taken($b['c_id'], $b['date'], sprintf('%02d:00:00', $b['from']), sprintf('%02d:00:00', $b['to']), true);
            if ($why !== '') {
                $taken[] = $b;
            }
        }
        if (count($taken) > 0) {
            rollback();
            $names = [];
            foreach ($taken as $b) {
                run("DELETE FROM tbl_cart WHERE u_id = ? AND c_id = ? AND cart_date = ? AND cart_hour >= ? AND cart_hour < ?", [$u_id, $b['c_id'], $b['date'], $b['from'], $b['to']]);
                $names[] = $b['c_name'] . ' ' . date('D M j', strtotime($b['date'])) . ' ' . date('g A', mktime($b['from'], 0)) . ' - ' . date('g A', mktime($b['to'], 0));
            }
            flash('bad', 'Sorry, someone just booked ' . implode(', ', $names) . '. We took those out of your cart. Nothing was booked; check out again.');
            go('cart.php');
        }

        $total = 0;
        foreach ($blocks as $b) {
            $total += $b['price'];
        }

        $r_id = 0;
        $ref = '';
        for ($try = 1; $try <= 3 && $r_id === 0; $try++) {
            $ref = make_ref('B');
            $res = try_run("INSERT INTO tbl_reserve (u_id, f_id, ref_code, total) VALUES (?, ?, ?, ?);
                            SELECT SCOPE_IDENTITY() AS new_id;", [$u_id, $f_id, $ref, $total]);
            if ($res !== false) {
                sqlsrv_next_result($res);
                $new = sqlsrv_fetch_array($res, SQLSRV_FETCH_ASSOC);
                $r_id = (int) $new['new_id'];
            } elseif (!was_duplicate() || $try === 3) {
                db_fail();
            }
        }
        foreach ($blocks as $b) {
            run("INSERT INTO tbl_reserve_item (r_id, c_id, res_date, start_at, end_at, price) VALUES (?, ?, ?, ?, ?, ?)",
                [$r_id, $b['c_id'], $b['date'], sprintf('%02d:00', $b['from']), sprintf('%02d:00', $b['to']), $b['price']]);
        }
        run("DELETE FROM tbl_cart WHERE u_id = ?", [$u_id]);
        commit();

        flash('ok', 'Booked! ' . count($blocks) . ' court booking' . (count($blocks) === 1 ? '' : 's') . ' on one ticket. Pay at the desk.');
        go('ticket.php?ref=' . $ref);
    }
}

$fac = $f_id > 0 ? one("SELECT f_id, f_name FROM tbl_facility WHERE f_id = ?", [$f_id]) : null;
$total = 0;
foreach ($blocks as $b) {
    $total += $b['price'];
}

$title = 'Cart';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Your <em>cart.</em></h1>
        <p><?= $fac ? 'Courts at ' . h($fac['f_name']) . '. One checkout, one ticket, pay at the desk.' : 'Nothing here yet.' ?></p></div>

    <?php if (count($blocks) === 0): ?>
        <div class="empty" style="margin-bottom: 50px;">Your cart is empty. <a class="linkish" href="<?= link_to('browse.php') ?>">Find a court</a></div>
    <?php else: ?>
    <div class="split" style="padding-bottom: 50px;">
        <div>
            <table class="tbl">
                <thead><tr><th>Court</th><th>Day</th><th>Time</th><th class="num">Hours</th><th class="num">Price</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($blocks as $b): ?>
                        <tr>
                            <td class="big"><?= h($b['c_name']) ?></td>
                            <td><?= h(day_name($b['date'])) ?></td>
                            <td><?= date('g A', mktime($b['from'], 0)) ?> - <?= date('g A', mktime($b['to'], 0)) ?></td>
                            <td class="num"><?= $b['to'] - $b['from'] ?> &times; <?= money($b['rate']) ?></td>
                            <td class="num big"><?= money($b['price']) ?></td>
                            <td class="num">
                                <form method="post"><?= csrf_input() ?><input type="hidden" name="act" value="remove">
                                    <input type="hidden" name="c" value="<?= $b['c_id'] ?>"><input type="hidden" name="d" value="<?= h($b['date']) ?>">
                                    <input type="hidden" name="from" value="<?= $b['from'] ?>"><input type="hidden" name="to" value="<?= $b['to'] ?>">
                                    <button class="linkish linkish--bad" type="submit">Remove</button></form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="btns" style="margin-top: 14px;">
                <a class="btn btn--sm" href="<?= link_to('book.php?f=' . $f_id . '&d=' . $blocks[0]['date']) ?>">Add more</a>
                <form method="post" data-ask="Empty your cart?"><?= csrf_input() ?><input type="hidden" name="act" value="clear"><button class="btn btn--sm" type="submit">Empty cart</button></form>
            </div>
        </div>

        <aside class="box">
            <h2>Checkout</h2>
            <div class="sum">
                <div class="total"><span>Total</span><span><?= money($total) ?></span></div>
            </div>
            <form method="post"><?= csrf_input() ?><input type="hidden" name="act" value="checkout">
                <button class="btn btn--hot btn--wide" type="submit">Book <?= count($blocks) ?> court booking<?= count($blocks) === 1 ? '' : 's' ?></button></form>
            <p class="f-help" style="margin-top: 8px;">You pay at the desk. You can cancel the whole ticket until <?= CANCEL_HOURS ?> hours before its first hour.</p>
        </aside>
    </div>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
