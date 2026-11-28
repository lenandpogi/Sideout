<?php
require_once 'functions.php';

$f_id = (int) get('f');
if ($f_id === 0) {
    $f_id = (int) post('f');
}
$fac = one("SELECT * FROM tbl_facility WHERE f_id = ?", [$f_id]);
if ($fac === null) {
    flash('bad', 'Choose a facility first.');
    go('browse.php');
}
$courts = all("SELECT c.c_id, c.c_name, c.rate, s.sp_name FROM tbl_court c JOIN tbl_sport s ON s.sp_id = c.sp_id
               WHERE c.f_id = ? AND c.active = 1 ORDER BY c.c_name", [$f_id]);

$today = date('Y-m-d');
$last_day = date('Y-m-d', strtotime('+' . (BOOK_DAYS - 1) . ' days'));
$day = get('d') !== '' ? get('d') : post('d');
if (!ok_date($day) || $day < $today || $day > $last_day) {
    $day = $today;
}
$open_h  = (int) substr($fac['open_at'], 0, 2);
$close_h = (int) substr($fac['close_at'], 0, 2);
$back = 'book.php?f=' . $f_id . '&d=' . $day;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'toggle') {
    csrf_ok();
    if (me() === null) {
        $_SESSION['after_signin'] = $back;
        flash('bad', 'Sign in with a player account to book.');
        go('signin.php');
    }
    need_role('player');
    $u_id = me()['id'];

    $cell = explode(':', post('cell'));
    $c_id = (int) ($cell[0] ?? 0);
    $hour = (int) ($cell[1] ?? -1);

    $court = null;
    foreach ($courts as $c) {
        if ((int) $c['c_id'] === $c_id) {
            $court = $c;
        }
    }
    $in_cart = one("SELECT cart_id FROM tbl_cart WHERE u_id = ? AND c_id = ? AND cart_date = ? AND cart_hour = ?", [$u_id, $c_id, $day, $hour]);

    if ($in_cart) {
        run("DELETE FROM tbl_cart WHERE cart_id = ?", [$in_cart['cart_id']]);
        go($back);
    }

    $start = sprintf('%02d:00:00', $hour);
    $end   = sprintf('%02d:00:00', $hour + 1);
    $other = one("SELECT TOP 1 f.f_name FROM tbl_cart ca JOIN tbl_court c ON c.c_id = ca.c_id JOIN tbl_facility f ON f.f_id = c.f_id
                  WHERE ca.u_id = ? AND f.f_id <> ?", [$u_id, $f_id]);
    $count = one("SELECT COUNT(*) AS n FROM tbl_cart WHERE u_id = ?", [$u_id]);
    $problem = '';
    if ($court === null) {
        $problem = 'That court is not open for booking.';
    } elseif ($hour < $open_h || $hour >= $close_h) {
        $problem = 'That hour is outside opening hours.';
    } elseif ($day === $today && $start <= date('H:i:s')) {
        $problem = 'That hour has already started.';
    } elseif ($other) {
        $problem = 'Your cart has courts from ' . $other['f_name'] . '. Check out or clear it first (one facility per cart).';
    } elseif ((int) $count['n'] >= CART_MAX) {
        $problem = 'Your cart is full (' . CART_MAX . ' court-hours). Check out first.';
    } else {
        $taken = court_taken($c_id, $day, $start, $end, false);
        if ($taken !== '') {
            $problem = 'Sorry, ' . $court['c_name'] . ' is ' . $taken . '.';
        }
    }
    if ($problem !== '') {
        flash('bad', $problem);
        go($back);
    }
    if (try_run("INSERT INTO tbl_cart (u_id, c_id, cart_date, cart_hour) VALUES (?, ?, ?, ?)", [$u_id, $c_id, $day, $hour]) === false && !was_duplicate()) {
        db_fail();
    }
    go($back);
}

$week_no = (int) floor((strtotime($day) - strtotime($today)) / 86400 / 7);
$week_start = date('Y-m-d', strtotime($today . ' +' . ($week_no * 7) . ' days'));
$hours_per_day = max(0, $close_h - $open_h) * count($courts);
$week = [];
for ($i = 0; $i < 7; $i++) {
    $d = date('Y-m-d', strtotime($week_start . ' +' . $i . ' days'));
    if ($d > $last_day) {
        break;
    }
    $busy = day_busy($f_id, $d);
    $taken = 0;
    foreach ($busy as $c_id => $hours) {
        $taken += count($hours);
    }
    $week[$d] = max(0, $hours_per_day - $taken);
}

$busy = day_busy($f_id, $day);
$mine = [];
$cart_rows = [];
$cart_total = 0;
if (me() !== null && me()['role'] === 'player') {
    $cart_rows = all("SELECT ca.c_id, ca.cart_date, ca.cart_hour, c.c_name, c.rate, c.f_id
                      FROM tbl_cart ca JOIN tbl_court c ON c.c_id = ca.c_id
                      WHERE ca.u_id = ? ORDER BY ca.cart_date, c.c_name, ca.cart_hour", [me()['id']]);
    foreach ($cart_rows as $row) {
        $cart_total += (float) $row['rate'];
        if ($row['cart_date'] === $day) {
            $mine[$row['c_id']][(int) $row['cart_hour']] = true;
        }
    }
}
$now_h = (int) date('G');

$title = 'Book at ' . $fac['f_name'];
$here = 'browse.php';
require 'header.php';
?>

<div class="wrap">
    <p class="crumbs"><a href="<?= link_to('browse.php') ?>">Courts</a> / <a href="<?= link_to('facility.php?f=' . $f_id) ?>"><?= h($fac['f_name']) ?></a> / Book</p>
    <div class="head" style="padding-top: 20px;"><h1>Book <em><?= h($fac['f_name']) ?>.</em></h1>
        <p>Click free cells to add court-hours to your cart, on any day and court here. Check out once. Open <?= hr($fac['open_at']) ?> - <?= hr($fac['close_at']) ?>.</p></div>

    <?php if (count($courts) === 0): ?>
        <div class="empty" style="margin-bottom: 50px;">This facility has no courts yet.</div>
    <?php else: ?>

    <div class="week-nav" data-keep-scroll>
        <?php if ($week_no > 0): ?><a class="linkish" href="<?= link_to('book.php?f=' . $f_id . '&d=' . date('Y-m-d', strtotime($week_start . ' -7 days'))) ?>">&larr; Earlier week</a><?php else: ?><span></span><?php endif; ?>
        <span><?= date('M j', strtotime($week_start)) ?> - <?= date('M j', strtotime(array_key_last($week))) ?></span>
        <?php if (date('Y-m-d', strtotime($week_start . ' +7 days')) <= $last_day): ?><a class="linkish" href="<?= link_to('book.php?f=' . $f_id . '&d=' . date('Y-m-d', strtotime($week_start . ' +7 days'))) ?>">Next week &rarr;</a><?php else: ?><span></span><?php endif; ?>
    </div>
    <nav class="week" aria-label="Day" data-keep-scroll>
        <?php foreach ($week as $d => $free): ?>
            <a class="<?= $d === $day ? 'on' : '' ?> <?= $free === 0 ? 'full' : '' ?>" href="<?= link_to('book.php?f=' . $f_id . '&d=' . $d) ?>">
                <small><?= $d === $today ? 'Today' : date('D', strtotime($d)) ?></small>
                <b><?= date('j', strtotime($d)) ?></b>
                <small><?= $free === 0 ? 'Full' : $free . ' free' ?></small>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="book">
        <div>
            <h2 style="font-size: 28px; letter-spacing: -.03em; margin-bottom: 12px;"><?= date('l, F j', strtotime($day)) ?></h2>
            <form method="post" class="grid-wrap" data-keep-scroll>
                <?= csrf_input() ?>
                <input type="hidden" name="act" value="toggle">
                <input type="hidden" name="f" value="<?= $f_id ?>">
                <input type="hidden" name="d" value="<?= h($day) ?>">
                <table class="grid">
                    <thead><tr><th></th>
                        <?php foreach ($courts as $c): ?><th><?= h($c['c_name']) ?><small><?= h($c['sp_name']) ?> &middot; <?= money($c['rate']) ?></small></th><?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                        <?php for ($hour = $open_h; $hour < $close_h; $hour++): ?>
                            <tr>
                                <th><?= date('g A', mktime($hour, 0)) ?></th>
                                <?php foreach ($courts as $c):
                                    $c_id = (int) $c['c_id'];
                                    $is_past = $day === $today && $hour <= $now_h;
                                ?>
                                    <td>
                                        <?php if (isset($mine[$c_id][$hour])): ?>
                                            <button class="cell cell--mine" name="cell" value="<?= $c_id . ':' . $hour ?>" title="In your cart. Click to take out">In cart</button>
                                        <?php elseif ($is_past): ?>
                                            <span class="cell cell--past" title="Already started"></span>
                                        <?php elseif (isset($busy[$c_id][$hour])): ?>
                                            <span class="cell cell--<?= h($busy[$c_id][$hour]['kind']) ?>" title="<?= h($busy[$c_id][$hour]['label']) ?>"><?= $busy[$c_id][$hour]['kind'] === 'booked' ? 'Booked' : ($busy[$c_id][$hour]['kind'] === 'closed' ? 'Closed' : 'Match') ?></span>
                                        <?php else: ?>
                                            <button class="cell cell--free" name="cell" value="<?= $c_id . ':' . $hour ?>" title="<?= h($c['c_name']) ?>, <?= date('g A', mktime($hour, 0)) ?>: add to cart"><span>+ Add</span></button>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </form>
            <div class="legend">
                <span><i style="background: var(--paper);"></i>Free</span><span><i style="background: var(--hot);"></i>In your cart</span>
                <span><i style="background: var(--ink);"></i>Booked</span><span><i style="background: var(--soft);"></i>Match</span><span><i style="background: var(--hot-soft);"></i>Closed</span>
            </div>
        </div>

        <aside class="box side">
            <h2>Your cart</h2>
            <?php if (me() === null): ?>
                <p class="muted" style="margin-bottom: 14px;">Sign in to add courts.</p>
                <a class="btn btn--hot btn--wide" href="<?= link_to('signin.php') ?>">Sign in</a>
            <?php elseif (me()['role'] !== 'player'): ?>
                <p class="muted">Owner accounts can look but not book.</p>
            <?php elseif (count($cart_rows) === 0): ?>
                <p class="muted">Empty. Click a free cell.</p>
            <?php else: ?>
                <ul class="cart-list">
                    <?php foreach ($cart_rows as $row): ?>
                        <li><span><b><?= h($row['c_name']) ?></b> <?= date('D j', strtotime($row['cart_date'])) ?>, <?= date('g A', mktime((int) $row['cart_hour'], 0)) ?></span><span><?= money($row['rate']) ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <div class="sum"><div class="total"><span>Total</span><span><?= money($cart_total) ?></span></div></div>
                <a class="btn btn--hot btn--wide" href="<?= link_to('cart.php') ?>">Check out (<?= count($cart_rows) ?> hour<?= count($cart_rows) === 1 ? '' : 's' ?>)</a>
                <p class="f-help" style="margin-top: 8px;">Nothing is booked until you check out.</p>
            <?php endif; ?>
        </aside>
    </div>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
