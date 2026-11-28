<?php
require_once 'functions.php';

$fac = my_facility();
$f_id = (int) $fac['f_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $act = post('act');

    if ($act === 'save') {
        $c_id = (int) post('c');
        $name = post('c_name');
        $sp_id = (int) post('sp');
        $rate = post('rate');
        $old = $c_id > 0 ? one("SELECT c_id, sp_id FROM tbl_court WHERE c_id = ? AND f_id = ?", [$c_id, $f_id]) : null;
        if ($c_id > 0 && $old === null) {
            flash('bad', 'We could not find that court.');
            go('owner_courts.php');
        }
        if ($name === '' || mb_strlen($name) > 50) { $errors['c_name'] = 'Type a name (up to 50 characters).'; }
        if (one("SELECT sp_id FROM tbl_sport WHERE sp_id = ?", [$sp_id]) === null) { $errors['sp'] = 'Choose a sport.'; }
        if (!is_numeric($rate) || (float) $rate < 0 || (float) $rate > 100000) { $errors['rate'] = 'A price from 0 to 100,000.'; }
        if (!isset($errors['sp']) && $old && (int) $old['sp_id'] !== $sp_id) {
            $busy = one("SELECT COUNT(*) AS n FROM tbl_match_court mc JOIN tbl_match m ON m.m_id = mc.m_id WHERE mc.c_id = ? AND m.status = 'open' AND m.m_date >= CAST(GETDATE() AS DATE)", [$c_id]);
            if ((int) $busy['n'] > 0) { $errors['sp'] = 'This court has matches coming up, so its sport can\'t change now.'; }
        }
        if (count($errors) === 0) {
            if ($c_id > 0) {
                $res = try_run("UPDATE tbl_court SET c_name = ?, sp_id = ?, rate = ? WHERE c_id = ? AND f_id = ?", [$name, $sp_id, (float) $rate, $c_id, $f_id]);
            } else {
                $res = try_run("INSERT INTO tbl_court (f_id, sp_id, c_name, rate) VALUES (?, ?, ?, ?)", [$f_id, $sp_id, $name, (float) $rate]);
            }
            if ($res === false) {
                if (!was_duplicate()) { db_fail(); }
                $errors['c_name'] = 'You already have a court with this name.';
            } else {
                flash('ok', $c_id > 0 ? $name . ' is saved.' : $name . ' is added. Players can book it now.');
                go('owner_courts.php');
            }
        }
    }

    if ($act === 'toggle') {
        $court = one("SELECT c_id, c_name, active FROM tbl_court WHERE c_id = ? AND f_id = ?", [(int) post('c'), $f_id]);
        if ($court === null) {
            flash('bad', 'We could not find that court.');
        } elseif ((int) $court['active'] === 0) {
            run("UPDATE tbl_court SET active = 1 WHERE c_id = ?", [$court['c_id']]);
            flash('ok', $court['c_name'] . ' is open for booking again.');
        } else {
            $coming = one("SELECT
                (SELECT COUNT(*) FROM tbl_reserve_item WHERE c_id = ? AND status = 'booked' AND (res_date > CAST(GETDATE() AS DATE) OR (res_date = CAST(GETDATE() AS DATE) AND end_at > CAST(GETDATE() AS TIME)))) AS b,
                (SELECT COUNT(*) FROM tbl_match_court mc JOIN tbl_match m ON m.m_id = mc.m_id WHERE mc.c_id = ? AND m.status = 'open' AND (m.m_date > CAST(GETDATE() AS DATE) OR (m.m_date = CAST(GETDATE() AS DATE) AND m.end_at > CAST(GETDATE() AS TIME)))) AS m",
                [$court['c_id'], $court['c_id']]);
            if ((int) $coming['b'] > 0 || (int) $coming['m'] > 0) {
                flash('bad', $court['c_name'] . ' has ' . (int) $coming['b'] . ' booking(s) and ' . (int) $coming['m'] . ' match(es) coming. Cancel them first, or close just some hours.');
            } else {
                run("UPDATE tbl_court SET active = 0 WHERE c_id = ?", [$court['c_id']]);
                run("DELETE FROM tbl_cart WHERE c_id = ?", [$court['c_id']]);
                flash('ok', $court['c_name'] . ' is closed for booking.');
            }
        }
        go('owner_courts.php');
    }
}

$courts = all("SELECT c.*, s.sp_name,
                      (SELECT COUNT(*) FROM tbl_reserve_item ri WHERE ri.c_id = c.c_id AND ri.status = 'booked' AND ri.res_date >= CAST(GETDATE() AS DATE)) AS coming
               FROM tbl_court c JOIN tbl_sport s ON s.sp_id = c.sp_id WHERE c.f_id = ? ORDER BY c.active DESC, c.c_name", [$f_id]);
$sports = all("SELECT sp_id, sp_name FROM tbl_sport ORDER BY sp_name");
$edit = null;
foreach ($courts as $c) {
    if ((int) $c['c_id'] === (int) get('edit')) {
        $edit = $c;
    }
}
if ($edit === null && (int) post('c') > 0) {
    foreach ($courts as $c) {
        if ((int) $c['c_id'] === (int) post('c')) {
            $edit = $c;
        }
    }
}

$title = 'Courts';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Your <em>courts.</em></h1><p><?= h($fac['f_name']) ?>. A closed court is hidden from players; its old tickets stay.</p></div>
    <div class="split">
        <div class="tbl-wrap">
            <?php if (count($courts) === 0): ?>
                <div class="empty">No courts yet. Add your first one.</div>
            <?php else: ?>
                <table class="tbl">
                    <thead><tr><th>Court</th><th>Sport</th><th class="num">Per hour</th><th class="num">Booked ahead</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($courts as $c): ?>
                            <tr class="<?= (int) $c['active'] ? '' : 'is-off' ?>">
                                <td class="big"><?= h($c['c_name']) ?><?= (int) $c['active'] ? '' : ' <span class="tag tag--off">Closed</span>' ?></td>
                                <td><?= h($c['sp_name']) ?></td>
                                <td class="num big"><?= money($c['rate']) ?></td>
                                <td class="num"><?= (int) $c['coming'] ?></td>
                                <td class="num" style="white-space: nowrap;">
                                    <a class="linkish" href="<?= link_to('owner_courts.php?edit=' . $c['c_id']) ?>">Change</a>&nbsp;
                                    <form method="post"><?= csrf_input() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="c" value="<?= (int) $c['c_id'] ?>">
                                        <button class="linkish <?= (int) $c['active'] ? 'linkish--bad' : '' ?>" type="submit"><?= (int) $c['active'] ? 'Close' : 'Open again' ?></button></form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <form class="box" method="post">
            <?= csrf_input() ?><input type="hidden" name="act" value="save"><input type="hidden" name="c" value="<?= $edit ? (int) $edit['c_id'] : 0 ?>">
            <h2><?= $edit ? 'Change ' . h($edit['c_name']) : 'Add a court' ?></h2>
            <div class="f"><label for="c_name">Name</label><input class="in <?= isset($errors['c_name']) ? 'bad' : '' ?>" id="c_name" name="c_name" maxlength="50" value="<?= val('c_name', $edit['c_name'] ?? '') ?>" placeholder="Court 4"><?= err($errors, 'c_name') ?></div>
            <div class="f"><label for="sp">Sport</label><select class="in <?= isset($errors['sp']) ? 'bad' : '' ?>" id="sp" name="sp">
                <?php foreach ($sports as $s): $chosen = post('sp') !== '' ? (int) post('sp') : (int) ($edit['sp_id'] ?? 0); ?><option value="<?= (int) $s['sp_id'] ?>" <?= $chosen === (int) $s['sp_id'] ? 'selected' : '' ?>><?= h($s['sp_name']) ?></option><?php endforeach; ?>
            </select><?= err($errors, 'sp') ?></div>
            <div class="f"><label for="rate">Price per hour (₱)</label><input class="in <?= isset($errors['rate']) ? 'bad' : '' ?>" id="rate" name="rate" inputmode="decimal" value="<?= val('rate', $edit ? number_format((float) $edit['rate'], 2, '.', '') : '') ?>"><p class="f-help">New prices count for new checkouts only.</p><?= err($errors, 'rate') ?></div>
            <div class="btns"><button class="btn btn--hot" type="submit"><?= $edit ? 'Save' : 'Add court' ?></button><?php if ($edit): ?><a class="btn" href="<?= link_to('owner_courts.php') ?>">Cancel</a><?php endif; ?></div>
        </form>
    </div>
</div>

<?php require 'footer.php'; ?>
