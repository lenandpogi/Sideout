<?php
require_once 'functions.php';

$m_id = (int) (get('m') !== '' ? get('m') : post('m'));
$me = me();

function load_match($m_id)
{
    return one("SELECT m.*, f.f_name, f.street, f.city, f.owner_id, s.sp_name,
                       (SELECT STRING_AGG(c.c_name, ', ') FROM tbl_match_court mc JOIN tbl_court c ON c.c_id = mc.c_id WHERE mc.m_id = m.m_id) AS court_names,
                       (SELECT COALESCE(SUM(spots), 0) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in') AS taken
                FROM tbl_match m JOIN tbl_facility f ON f.f_id = m.f_id JOIN tbl_sport s ON s.sp_id = m.sp_id
                WHERE m.m_id = ?", [$m_id]);
}

$m = load_match($m_id);
if ($m === null) {
    http_response_code(404);
    $title = 'Not found';
    require 'header.php';
    echo '<div class="wrap"><div class="head"><h1>Not <em>found.</em></h1><p>That match does not exist. <a class="linkish" href="' . link_to('matches.php') . '">All matches</a></p></div></div>';
    require 'footer.php';
    exit();
}
$back = 'match.php?m=' . $m_id;
$is_owner = $me !== null && (int) $m['owner_id'] === $me['id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $act = post('act');

    if ($act === 'join') {
        need_role('player');
        $u_id = $me['id'];

        $spots = (int) post('spots');
        $guests = [];
        if ($spots < 1 || $spots > MAX_SPOTS) {
            $errors['spots'] = 'Choose 1 to ' . MAX_SPOTS . ' spots.';
        } else {
            for ($g = 1; $g < $spots; $g++) {
                $name = post('g' . $g);
                if ($name === '' || mb_strlen($name) > 100) {
                    $errors['g' . $g] = 'Type friend ' . $g . '\'s name.';
                }
                $guests[] = $name;
            }
        }

        if (count($errors) === 0) {
            begin();
            $locked = one("SELECT m_id, m_date, start_at, fee, slots, status FROM tbl_match WITH (UPDLOCK, ROWLOCK) WHERE m_id = ?", [$m_id]);
            $taken = one("SELECT COALESCE(SUM(spots), 0) AS n FROM tbl_match_player WHERE m_id = ? AND status = 'in'", [$m_id]);
            $old = one("SELECT mp_id, status, ref_code FROM tbl_match_player WHERE m_id = ? AND u_id = ?", [$m_id, $u_id]);
            $left = (int) $locked['slots'] - (int) $taken['n'];

            $problem = '';
            if ($locked['status'] !== 'open') {
                $problem = 'This match was cancelled.';
            } elseif (strtotime($locked['m_date'] . ' ' . $locked['start_at']) <= time()) {
                $problem = 'This match has already started.';
            } elseif ($old && $old['status'] === 'in') {
                $problem = 'You are already in this match.';
            } elseif ($left <= 0) {
                $problem = 'Sorry, the match just filled up.';
            } elseif ($spots > $left) {
                $problem = 'Only ' . $left . ' spot' . ($left === 1 ? ' is' : 's are') . ' left.';
            }
            if ($problem !== '') {
                rollback();
                flash('bad', $problem);
                go($back);
            }

            $amount = $spots * (float) $locked['fee'];
            if ($old) {
                $mp_id = (int) $old['mp_id'];
                $ref = $old['ref_code'];
                run("UPDATE tbl_match_player SET spots = ?, amount = ?, status = 'in', paid = 0, checked_in = 0, joined_on = SYSDATETIME() WHERE mp_id = ?", [$spots, $amount, $mp_id]);
                run("DELETE FROM tbl_match_guest WHERE mp_id = ?", [$mp_id]);
            } else {
                $mp_id = 0;
                for ($try = 1; $try <= 3 && $mp_id === 0; $try++) {
                    $ref = make_ref('M');
                    $res = try_run("INSERT INTO tbl_match_player (m_id, u_id, spots, amount, ref_code) VALUES (?, ?, ?, ?, ?); SELECT SCOPE_IDENTITY() AS new_id;",
                                   [$m_id, $u_id, $spots, $amount, $ref]);
                    if ($res !== false) {
                        sqlsrv_next_result($res);
                        $new = sqlsrv_fetch_array($res, SQLSRV_FETCH_ASSOC);
                        $mp_id = (int) $new['new_id'];
                    } elseif (!was_duplicate() || $try === 3) {
                        db_fail();
                    }
                }
            }
            foreach ($guests as $name) {
                run("INSERT INTO tbl_match_guest (mp_id, g_name) VALUES (?, ?)", [$mp_id, $name]);
            }
            commit();
            flash('ok', 'You are in! Show your ticket at the desk.');
            go('ticket.php?ref=' . $ref);
        }
    }

    if ($act === 'leave') {
        need_role('player');
        $row = one("SELECT mp_id FROM tbl_match_player WHERE m_id = ? AND u_id = ? AND status = 'in'", [$m_id, $me['id']]);
        $hours_left = (strtotime($m['m_date'] . ' ' . $m['start_at']) - time()) / 3600;
        if ($row === null) {
            flash('bad', 'You are not in this match.');
        } elseif ($hours_left < LEAVE_HOURS) {
            flash('bad', 'You can leave until ' . LEAVE_HOURS . ' hours before the start. Please tell the facility.');
        } else {
            run("UPDATE tbl_match_player SET status = 'out' WHERE mp_id = ? AND status = 'in'", [$row['mp_id']]);
            flash('ok', 'You left the match. Your spots are free for others.');
        }
        go($back);
    }

    if ($act === 'flag') {
        if (!$is_owner) {
            http_response_code(403);
            die('Only this facility\'s owner can do that.');
        }
        $column = post('what') === 'checked_in' ? 'checked_in' : 'paid';
        run("UPDATE tbl_match_player SET $column = CASE WHEN $column = 1 THEN 0 ELSE 1 END WHERE mp_id = ? AND m_id = ?", [(int) post('mp'), $m_id]);
        go($back . '#roster');
    }
}

$players = all("SELECT mp.mp_id, mp.u_id, mp.spots, mp.paid, mp.checked_in, mp.ref_code, u.first_name, u.last_name, u.level
                FROM tbl_match_player mp JOIN tbl_user u ON u.u_id = mp.u_id
                WHERE mp.m_id = ? AND mp.status = 'in' ORDER BY mp.joined_on, mp.mp_id", [$m_id]);
$guests_of = [];
foreach (all("SELECT g.mp_id, g.g_name FROM tbl_match_guest g JOIN tbl_match_player mp ON mp.mp_id = g.mp_id
              WHERE mp.m_id = ? AND mp.status = 'in' ORDER BY g.g_id", [$m_id]) as $g) {
    $guests_of[$g['mp_id']][] = $g['g_name'];
}
$mine = null;
foreach ($players as $pl) {
    if ($me !== null && (int) $pl['u_id'] === $me['id']) {
        $mine = $pl;
    }
}
$left = max(0, (int) $m['slots'] - (int) $m['taken']);
$start_stamp = strtotime($m['m_date'] . ' ' . $m['start_at']);
$ended = strtotime($m['m_date'] . ' ' . $m['end_at']) <= time();
$started = $start_stamp <= time();
$can_leave = $mine && $m['status'] === 'open' && ($start_stamp - time()) / 3600 >= LEAVE_HOURS;
$most = min(MAX_SPOTS, $left);
$want = (int) post('spots') > 0 ? (int) post('spots') : 1;

$title = $m['title'];
$here = $is_owner ? 'owner_matches.php' : 'matches.php';
require 'header.php';
?>

<div class="wrap">
    <p class="crumbs"><a href="<?= link_to($is_owner ? 'owner_matches.php' : 'matches.php') ?>">Matches</a> / <?= h($m['title']) ?></p>
    <div class="head" style="padding-top: 18px;">
        <h1><?= h($m['title']) ?><em>.</em></h1>
        <p><?= h($m['sp_name']) ?> &middot; <?= h(level_name($m['level'])) ?> &middot; <?= h($m['f_name']) ?>, <?= h($m['city']) ?>
            <?php if ($m['status'] === 'cancelled'): ?> &middot; <span class="tag tag--hot">Cancelled</span><?php elseif ($ended): ?> &middot; <span class="tag tag--off">Over</span><?php endif; ?></p>
    </div>

    <div class="match">
        <div>
            <div class="match__big">
                <div><small>When</small><b><?= h(day_name($m['m_date'])) ?></b><br><?= t12($m['start_at']) ?> - <?= t12($m['end_at']) ?></div>
                <div><small>Price</small><b><?= money($m['fee']) ?></b><br>per spot, at the desk</div>
                <div><small>Spots</small><b><?= (int) $m['taken'] ?> / <?= (int) $m['slots'] ?></b><br><?= $left === 0 ? 'Full' : $left . ' left' ?></div>
            </div>
            <div class="slots" aria-hidden="true"><?php for ($s = 1; $s <= (int) $m['slots']; $s++): ?><i class="<?= $s <= (int) $m['taken'] ? 'taken' : '' ?>"></i><?php endfor; ?></div>
            <dl class="facts" style="margin: 26px 0 34px;">
                <div><dt>Courts</dt><dd><?= h($m['court_names'] ?? '-') ?></dd></div>
                <div><dt>Address</dt><dd><a class="linkish" href="<?= link_to('facility.php?f=' . $m['f_id']) ?>"><?= h($m['f_name']) ?></a>, <?= h($m['street']) ?>, <?= h($m['city']) ?></dd></div>
                <?php if ($m['notes']): ?><div><dt>Notes</dt><dd><?= nl2br(h($m['notes'])) ?></dd></div><?php endif; ?>
            </dl>

            <div class="sh" id="roster"><h2>Roster</h2><span class="muted"><?= (int) $m['taken'] ?> player<?= (int) $m['taken'] === 1 ? '' : 's' ?></span></div>
            <?php if (count($players) === 0): ?>
                <div class="empty">Nobody yet. Be number 01.</div>
            <?php else: ?>
                <ol class="roster">
                    <?php foreach ($players as $pl): ?>
                        <li>
                            <div><b><?= h($me === null ? $pl['first_name'] . ' ' . mb_substr($pl['last_name'], 0, 1) . '.' : $pl['first_name'] . ' ' . $pl['last_name']) ?></b>
                                <?= $mine && $mine['mp_id'] === $pl['mp_id'] ? '<span class="tag tag--ok">You</span>' : '' ?>
                                <br><small><?= $pl['level'] ? h(ucfirst($pl['level'])) : '' ?><?= (int) $pl['spots'] > 1 ? ' &middot; ' . (int) $pl['spots'] . ' spots' : '' ?></small></div>
                            <div class="flags">
                                <?php if ($is_owner): ?>
                                    <form method="post" class="toggle-form"><?= csrf_input() ?><input type="hidden" name="act" value="flag"><input type="hidden" name="m" value="<?= $m_id ?>"><input type="hidden" name="mp" value="<?= (int) $pl['mp_id'] ?>"><input type="hidden" name="what" value="paid">
                                        <button class="flag <?= (int) $pl['paid'] ? 'yes' : '' ?>" type="submit"><?= (int) $pl['paid'] ? '&#10003; Paid' : 'Mark paid' ?></button></form>
                                    <form method="post" class="toggle-form"><?= csrf_input() ?><input type="hidden" name="act" value="flag"><input type="hidden" name="m" value="<?= $m_id ?>"><input type="hidden" name="mp" value="<?= (int) $pl['mp_id'] ?>"><input type="hidden" name="what" value="checked_in">
                                        <button class="flag <?= (int) $pl['checked_in'] ? 'yes' : '' ?>" type="submit"><?= (int) $pl['checked_in'] ? '&#10003; Here' : 'Check in' ?></button></form>
                                <?php else: ?>
                                    <?= (int) $pl['checked_in'] ? '<span class="tag tag--ok">Here</span>' : '' ?>
                                <?php endif; ?>
                            </div>
                        </li>
                        <?php foreach ($guests_of[$pl['mp_id']] ?? [] as $g_name): ?>
                            <li class="guest"><div><?= h($g_name) ?><br><small>friend of <?= h($pl['first_name']) ?></small></div><span></span></li>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>

        <aside class="box side" id="join">
            <?php if ($mine && $m['status'] === 'open' && !$ended): ?>
                <h2>You're in</h2>
                <p><?= (int) $mine['spots'] ?> spot<?= (int) $mine['spots'] === 1 ? '' : 's' ?> &middot; code <b><?= h($mine['ref_code']) ?></b></p>
                <div class="btns" style="margin-top: 14px;">
                    <a class="btn btn--ink btn--sm" href="<?= link_to('ticket.php?ref=' . $mine['ref_code']) ?>">Ticket</a>
                    <?php if ($can_leave): ?>
                        <form method="post" data-ask="Leave this match?"><?= csrf_input() ?><input type="hidden" name="act" value="leave"><input type="hidden" name="m" value="<?= $m_id ?>"><button class="btn btn--sm" type="submit">Leave</button></form>
                    <?php endif; ?>
                </div>
                <?php if (!$can_leave): ?><p class="f-help" style="margin-top: 10px;">Less than <?= LEAVE_HOURS ?> hours to go: tell the facility if you can't come.</p><?php endif; ?>
            <?php elseif ($m['status'] === 'cancelled'): ?>
                <h2>Cancelled</h2><p class="muted">The facility cancelled this match.</p>
            <?php elseif ($started): ?>
                <h2><?= $ended ? 'Over' : 'Playing now' ?></h2><p class="muted">Joining is closed.</p>
            <?php elseif ($is_owner): ?>
                <h2>Your match</h2><p class="muted" style="margin-bottom: 14px;">Tick paid and checked in on the roster.</p>
                <a class="btn btn--ink btn--sm" href="<?= link_to('owner_match_edit.php?m=' . $m_id) ?>">Edit match</a>
            <?php elseif ($me !== null && $me['role'] === 'owner'): ?>
                <h2>Players join here</h2><p class="muted">Owner accounts can't join matches.</p>
            <?php elseif ($left === 0): ?>
                <h2>Full</h2><p class="muted">All <?= (int) $m['slots'] ?> spots are taken. Check back: spots free up when someone leaves.</p>
            <?php elseif ($me === null): ?>
                <h2>Join</h2><p class="muted" style="margin-bottom: 14px;"><?= money($m['fee']) ?> per spot. Sign in with a player account.</p>
                <a class="btn btn--hot btn--wide" href="<?= link_to('signin.php') ?>">Sign in to join</a>
            <?php else: ?>
                <h2>Join</h2>
                <form method="post" data-fee="<?= (float) $m['fee'] ?>">
                    <?= csrf_input() ?><input type="hidden" name="act" value="join"><input type="hidden" name="m" value="<?= $m_id ?>">
                    <div class="f"><label for="spots">Spots</label>
                        <select class="in" id="spots" name="spots">
                            <?php for ($s = 1; $s <= $most; $s++): ?><option value="<?= $s ?>" <?= $s === $want ? 'selected' : '' ?>><?= $s === 1 ? '1 (me)' : $s . ' (me + ' . ($s - 1) . ')' ?></option><?php endfor; ?>
                        </select><?= err($errors, 'spots') ?></div>
                    <?php for ($g = 1; $g < $most; $g++): ?>
                        <div class="f" data-guest="<?= $g ?>"><label for="g<?= $g ?>">Friend <?= $g ?></label><input class="in" id="g<?= $g ?>" name="g<?= $g ?>" maxlength="100" value="<?= val('g' . $g) ?>"><?= err($errors, 'g' . $g) ?></div>
                    <?php endfor; ?>
                    <p class="ticket__total" style="font-size: 26px; margin: 4px 0 14px;" data-total><?= money($m['fee'] * $want) ?> to pay at the desk</p>
                    <button class="btn btn--hot btn--wide" type="submit">Join match</button>
                    <p class="f-help" style="margin-top: 8px;">You can leave until <?= LEAVE_HOURS ?> hours before.</p>
                </form>
            <?php endif; ?>
        </aside>
    </div>
</div>

<?php require 'footer.php'; ?>
