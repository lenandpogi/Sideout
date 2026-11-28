<?php
require_once 'functions.php';

$fac = my_facility();
$f_id = (int) $fac['f_id'];
$courts = all("SELECT c.c_id, c.c_name, c.sp_id, s.sp_name FROM tbl_court c JOIN tbl_sport s ON s.sp_id = c.sp_id
               WHERE c.f_id = ? AND c.active = 1 ORDER BY c.c_name", [$f_id]);
$courts_by_id = [];
foreach ($courts as $c) {
    $courts_by_id[(int) $c['c_id']] = $c;
}
$key = 'closed';

$p = pick_get($key);
$day = get('d');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $day === '') {
    $p = ['d' => date('Y-m-d', strtotime('+1 day')), 'courts' => [], 'from' => 0, 'to' => 0, 'form' => ['note' => '']];
    $day = $p['d'];
}
if (!ok_date($day) || $day < date('Y-m-d') || $day > date('Y-m-d', strtotime('+' . OWNER_DAYS . ' days'))) {
    $day = date('Y-m-d');
}
$p['form'] += ['note' => ''];
$still = [];
foreach ($p['courts'] as $c_id) {
    if (isset($courts_by_id[$c_id])) {
        $still[] = $c_id;
    }
}
$p['courts'] = $still;

$errors = [];
$form_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();

    if (post('act') === 'remove') {
        $res = run("DELETE cl FROM tbl_closed cl JOIN tbl_court c ON c.c_id = cl.c_id WHERE cl.cl_id = ? AND c.f_id = ?", [(int) post('cl'), $f_id]);
        flash(sqlsrv_rows_affected($res) > 0 ? 'ok' : 'bad', sqlsrv_rows_affected($res) > 0 ? 'Those hours are open again.' : 'We could not find those hours.');
        go('owner_closed_hours.php?d=' . $day);
    }

    $p['form']['note'] = post('note');
    $result = pick_buttons($p, $day, $fac, $courts_by_id, false, 0);
    if ($result !== null) {
        pick_put($key, $result[0]);
        go('owner_closed_hours.php?d=' . $result[1]);
    }

    if (post('act') === 'add') {
        $note = post('note');
        $start = sprintf('%02d:00:00', $p['from']);
        $end = sprintf('%02d:00:00', $p['to']);
        if (count($p['courts']) === 0) {
            $errors['pick'] = 'Pick the courts and hours on the grid first.';
        } elseif ($p['d'] < date('Y-m-d') || ($p['d'] === date('Y-m-d') && $start <= date('H:i:s'))) {
            $errors['pick'] = 'That time has already started. Pick a later hour.';
        }
        if (mb_strlen($note) < 2 || mb_strlen($note) > 100) { $errors['note'] = 'Type a short reason.'; }

        if (count($errors) === 0) {
            begin();
            $clashes = [];
            foreach ($p['courts'] as $c_id) {
                $why = court_taken($c_id, $p['d'], $start, $end, true);
                if ($why !== '') {
                    $clashes[] = $courts_by_id[$c_id]['c_name'] . ' is ' . $why;
                }
            }
            if (count($clashes) > 0) {
                rollback();
                $form_error = 'Nothing was closed: ' . implode('; ', $clashes) . '.';
            } else {
                $names = [];
                foreach ($p['courts'] as $c_id) {
                    run("INSERT INTO tbl_closed (c_id, cl_date, start_at, end_at, note, made_by) VALUES (?, ?, ?, ?, ?, ?)", [$c_id, $p['d'], $start, $end, $note, me()['id']]);
                    $names[] = $courts_by_id[$c_id]['c_name'];
                }
                run("DELETE ca FROM tbl_cart ca WHERE ca.cart_date = ? AND ca.cart_hour >= ? AND ca.cart_hour < ? AND ca.c_id IN (SELECT c_id FROM tbl_court WHERE f_id = ?)",
                    [$p['d'], $p['from'], $p['to'], $f_id]);
                commit();
                pick_drop($key);
                flash('ok', implode(', ', $names) . ' closed on ' . date('D, M j', strtotime($p['d'])) . ', ' . hr($start) . ' - ' . hr($end) . '.');
                go('owner_closed_hours.php?d=' . $p['d']);
            }
        }
    }
}
pick_put($key, $p);

$busy = day_busy($f_id, $day);
$closed = all("SELECT cl.cl_id, cl.cl_date, cl.start_at, cl.end_at, cl.note, c.c_name, u.first_name
               FROM tbl_closed cl JOIN tbl_court c ON c.c_id = cl.c_id JOIN tbl_user u ON u.u_id = cl.made_by
               WHERE c.f_id = ? AND cl.cl_date >= CAST(GETDATE() AS DATE) ORDER BY cl.cl_date, cl.start_at, c.c_name", [$f_id]);

$title = 'Closed hours';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Closed <em>hours.</em></h1><p>Close courts so nobody can book them, like booking: pick the day, click courts and hours, give a reason. Bookings and matches already there stay; cancel them first.</p></div>

    <?php if (count($courts) === 0): ?>
        <div class="empty" style="margin-bottom: 30px;">Add a court first on the <a class="linkish" href="<?= link_to('owner_courts.php') ?>">Courts</a> page.</div>
    <?php else: ?>
    <form class="book" method="post" action="<?= link_to('owner_closed_hours.php?d=' . $day) ?>" data-keep-scroll>
        <?= csrf_input() ?>
        <button class="visually-hidden" type="submit" name="act" value="add" tabindex="-1" aria-hidden="true">Close</button>

        <div><?php pick_board($fac, $courts, $day, $busy, $p, 'Closing'); ?></div>

        <aside class="box side">
            <h2>Close hours</h2>
            <?php pick_summary($p, $day, $courts_by_id); ?>
            <?= err($errors, 'pick') ?>
            <?php if ($form_error !== ''): ?><p class="note note--bad" style="margin-bottom: 14px;"><?= h($form_error) ?></p><?php endif; ?>
            <div class="f"><label for="note">Reason</label><input class="in <?= isset($errors['note']) ? 'bad' : '' ?>" id="note" name="note" maxlength="100" value="<?= h($p['form']['note']) ?>" placeholder="Net repair"><?= err($errors, 'note') ?></div>
            <button class="btn btn--hot btn--wide" type="submit" name="act" value="add">Close these hours</button>
            <p class="f-help" style="margin-top: 8px;">Players can't book them, and they are taken out of any cart.</p>
        </aside>
    </form>
    <?php endif; ?>

    <section class="sec" style="padding-top: 10px;">
        <div class="sh"><h2>Coming up</h2></div>
        <?php if (count($closed) === 0): ?>
            <div class="empty">No closed hours coming up.</div>
        <?php else: ?>
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>Day</th><th>Time</th><th>Court</th><th>Reason</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($closed as $cl): ?>
                        <tr><td class="big"><a href="<?= link_to('owner_closed_hours.php?d=' . $cl['cl_date']) ?>"><?= date('D, M j', strtotime($cl['cl_date'])) ?></a></td><td><?= hr($cl['start_at']) ?> - <?= hr($cl['end_at']) ?></td>
                            <td><?= h($cl['c_name']) ?></td><td><?= h($cl['note']) ?><br><small class="muted">by <?= h($cl['first_name']) ?></small></td>
                            <td class="num"><form method="post" action="<?= link_to('owner_closed_hours.php?d=' . $day) ?>"><?= csrf_input() ?><input type="hidden" name="act" value="remove"><input type="hidden" name="cl" value="<?= (int) $cl['cl_id'] ?>"><button class="linkish" type="submit">Open again</button></form></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>
</div>

<?php require 'footer.php'; ?>
