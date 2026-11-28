<?php
require_once 'functions.php';

need_login();
$ref = strtoupper(get('ref') !== '' ? get('ref') : post('ref'));
$me = me();

function not_found()
{
    http_response_code(404);
    $title = 'Ticket not found';
    require 'header.php';
    echo '<div class="wrap"><div class="head"><h1>Not <em>found.</em></h1><p>We could not find that ticket.</p></div></div>';
    require 'footer.php';
    exit();
}

if (substr($ref, 0, 5) === 'SO-M-') {
    $t = one("SELECT mp.*, m.title, m.level, m.m_date, m.start_at, m.end_at, m.status AS m_status, m.m_id,
                     f.f_name, f.street, f.city, f.owner_id, u.first_name, u.last_name, u.email
              FROM tbl_match_player mp
              JOIN tbl_match m    ON m.m_id = mp.m_id
              JOIN tbl_facility f ON f.f_id = m.f_id
              JOIN tbl_user u     ON u.u_id = mp.u_id
              WHERE mp.ref_code = ?", [$ref]);
    if ($t === null || ((int) $t['u_id'] !== $me['id'] && (int) $t['owner_id'] !== $me['id'])) {
        not_found();
    }
    $guests = all("SELECT g_name FROM tbl_match_guest WHERE mp_id = ? ORDER BY g_id", [$t['mp_id']]);
    $state = match_state($t['status'], $t['m_status'], $t['m_date'], $t['end_at']);
    $void = $state === 'Left' || $state === 'Cancelled';

    $title = 'Ticket ' . $ref;
    $here = $me['role'] === 'owner' ? 'owner_matches.php' : 'player_upcoming.php';
    require 'header.php';
    ?>
    <div class="wrap">
        <div class="head"><h1>Match <em>ticket.</em></h1></div>
        <div class="ticket <?= $void ? 'is-void' : '' ?>">
            <div class="ticket__main">
                <p class="ticket__brand">Side Out &middot; Match</p>
                <h2><?= h($t['title']) ?></h2>
                <p class="muted" style="margin-top: 8px;"><?= h($t['f_name']) ?>, <?= h($t['street']) ?>, <?= h($t['city']) ?></p>
                <table class="lines">
                    <tr><td>Day</td><td><?= date('l, F j, Y', strtotime($t['m_date'])) ?></td></tr>
                    <tr><td>Time</td><td><?= t12($t['start_at']) ?> - <?= t12($t['end_at']) ?></td></tr>
                    <tr><td>Level</td><td><?= h(level_name($t['level'])) ?></td></tr>
                    <tr><td>Player</td><td><?= h($t['first_name'] . ' ' . $t['last_name']) ?></td></tr>
                    <tr><td>Spots</td><td><?= (int) $t['spots'] ?><?= count($guests) > 0 ? ' (with ' . h(implode(', ', guest_names($guests))) . ')' : '' ?></td></tr>
                    <tr><td>At the desk</td><td><?= (int) $t['paid'] ? 'Paid' : 'Not paid yet' ?> &middot; <?= (int) $t['checked_in'] ? 'Checked in' : 'Not checked in' ?></td></tr>
                </table>
            </div>
            <div class="ticket__stub">
                <span class="tag <?= $void ? 'tag--off' : 'tag--hot' ?>"><?= h($state) ?></span>
                <small class="muted">Code</small><span class="ticket__code"><?= h($ref) ?></span>
                <small class="muted">Total</small><span class="ticket__total"><?= money($t['amount']) ?></span>
                <small class="muted"><?= $void ? 'Nothing to pay' : 'Pay at the desk' ?></small>
            </div>
        </div>
        <div class="btns no-print" style="justify-content: flex-end; margin-bottom: 50px;">
            <button class="btn btn--sm" type="button" data-print>Print</button>
            <a class="btn btn--ink btn--sm" href="<?= link_to('match.php?m=' . $t['m_id']) ?>">Open the match</a>
        </div>
    </div>
    <?php
    require 'footer.php';
    exit();
}

function guest_names($rows)
{
    $names = [];
    foreach ($rows as $row) {
        $names[] = $row['g_name'];
    }
    return $names;
}

$r = one("SELECT r.*, f.f_name, f.street, f.city, f.phone AS f_phone, f.owner_id, u.first_name, u.last_name, u.email
          FROM tbl_reserve r
          JOIN tbl_facility f ON f.f_id = r.f_id
          JOIN tbl_user u     ON u.u_id = r.u_id
          WHERE r.ref_code = ?", [$ref]);
if ($r === null || ((int) $r['u_id'] !== $me['id'] && (int) $r['owner_id'] !== $me['id'])) {
    not_found();
}
$is_mine = (int) $r['u_id'] === $me['id'];

$first = one("SELECT TOP 1 res_date, start_at FROM tbl_reserve_item WHERE r_id = ? ORDER BY res_date, start_at", [$r['r_id']]);
$hours_left = (strtotime($first['res_date'] . ' ' . $first['start_at']) - time()) / 3600;
$can_cancel = $is_mine && $r['status'] === 'booked' && $hours_left >= CANCEL_HOURS;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'cancel') {
    csrf_ok();
    if (!$can_cancel) {
        flash('bad', 'This ticket can\'t be cancelled any more. Please call the facility.');
        go('ticket.php?ref=' . $ref);
    }
    begin();
    run("UPDATE tbl_reserve SET status = 'cancelled' WHERE r_id = ? AND status = 'booked'", [$r['r_id']]);
    run("UPDATE tbl_reserve_item SET status = 'cancelled' WHERE r_id = ?", [$r['r_id']]);
    commit();
    flash('ok', 'Your ticket is cancelled. The courts are free again.');
    go('ticket.php?ref=' . $ref);
}

$items = all("SELECT ri.*, c.c_name, s.sp_name FROM tbl_reserve_item ri JOIN tbl_court c ON c.c_id = ri.c_id JOIN tbl_sport s ON s.sp_id = c.sp_id
              WHERE ri.r_id = ? ORDER BY ri.res_date, ri.start_at, c.c_name", [$r['r_id']]);
$void = $r['status'] === 'cancelled';
$last = $items[count($items) - 1];
$state = $void ? 'Cancelled' : res_state('booked', $last['res_date'], $last['end_at']);

$title = 'Ticket ' . $ref;
$here = $me['role'] === 'owner' ? 'owner_reservations.php' : 'player_upcoming.php';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Court <em>ticket.</em></h1></div>
    <div class="ticket <?= $void ? 'is-void' : '' ?>">
        <div class="ticket__main">
            <p class="ticket__brand">Side Out &middot; Courts</p>
            <h2><?= h($r['f_name']) ?></h2>
            <p class="muted" style="margin-top: 8px;"><?= h($r['street']) ?>, <?= h($r['city']) ?><?= $r['f_phone'] ? ' &middot; ' . h($r['f_phone']) : '' ?></p>
            <table class="lines">
                <?php foreach ($items as $it): ?>
                    <tr class="<?= $it['status'] === 'cancelled' ? 'is-off' : '' ?>">
                        <td><b><?= h($it['c_name']) ?></b> <span class="muted">(<?= h($it['sp_name']) ?>)</span><br><?= date('D, M j', strtotime($it['res_date'])) ?>, <?= hr($it['start_at']) ?> - <?= hr($it['end_at']) ?></td>
                        <td><?= money($it['price']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr><td>Booked by</td><td><?= h($r['first_name'] . ' ' . $r['last_name']) ?></td></tr>
                <tr><td>Booked on</td><td><?= date('M j, Y g:i A', strtotime($r['made_on'])) ?></td></tr>
            </table>
        </div>
        <div class="ticket__stub">
            <span class="tag <?= $void ? 'tag--off' : 'tag--hot' ?>"><?= h($state) ?></span>
            <small class="muted">Code</small><span class="ticket__code"><?= h($r['ref_code']) ?></span>
            <small class="muted">Total</small><span class="ticket__total"><?= money($r['total']) ?></span>
            <small class="muted"><?= $void ? 'Nothing to pay' : ((int) $r['paid'] ? 'Paid at the desk' : 'Pay at the desk') ?></small>
        </div>
    </div>
    <div class="btns no-print" style="justify-content: flex-end;">
        <button class="btn btn--sm" type="button" data-print>Print</button>
        <?php if ($can_cancel): ?>
            <form method="post" data-ask="Cancel this whole ticket (<?= count($items) ?> court booking<?= count($items) === 1 ? '' : 's' ?>)?">
                <?= csrf_input() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="ref" value="<?= h($ref) ?>">
                <button class="btn btn--sm" type="submit" style="color: var(--hot); border-color: var(--hot);">Cancel ticket</button>
            </form>
        <?php endif; ?>
    </div>
    <p class="f-help no-print" style="text-align: right; margin: 8px 0 50px;">
        <?php if ($can_cancel): ?>You can cancel until <?= CANCEL_HOURS ?> hours before the first hour.
        <?php elseif ($is_mine && $r['status'] === 'booked' && $state === 'Upcoming'): ?>Less than <?= CANCEL_HOURS ?> hours to go, so it can't be cancelled here. Please call the facility.<?php endif; ?>
    </p>
</div>

<?php require 'footer.php'; ?>
