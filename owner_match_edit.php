<?php
require_once 'functions.php';

$fac = my_facility();
$f_id = (int) $fac['f_id'];

$m_id = (int) (get('m') !== '' ? get('m') : post('m'));
$m = null;
if ($m_id > 0) {
    $m = one("SELECT * FROM tbl_match WHERE m_id = ? AND f_id = ?", [$m_id, $f_id]);
    if ($m === null || $m['status'] !== 'open' || strtotime($m['m_date'] . ' ' . $m['start_at']) <= time()) {
        flash('bad', 'Only your open matches that have not started can be changed.');
        go('owner_matches.php');
    }
}
$courts = all("SELECT c.c_id, c.c_name, c.sp_id, s.sp_name FROM tbl_court c JOIN tbl_sport s ON s.sp_id = c.sp_id
               WHERE c.f_id = ? AND c.active = 1 ORDER BY c.c_name", [$f_id]);
$courts_by_id = [];
foreach ($courts as $c) {
    $courts_by_id[(int) $c['c_id']] = $c;
}
$key = 'match' . $m_id;
$self = 'owner_match_edit.php?' . ($m_id > 0 ? 'm=' . $m_id . '&' : '');

$p = pick_get($key);
$day = get('d');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $day === '') {
    if ($m) {
        $p = ['d' => $m['m_date'], 'courts' => [], 'from' => (int) substr($m['start_at'], 0, 2), 'to' => (int) substr($m['end_at'], 0, 2),
              'form' => ['title' => $m['title'], 'level' => $m['level'], 'fee' => number_format((float) $m['fee'], 2, '.', ''),
                         'slots' => (string) $m['slots'], 'notes' => (string) $m['notes']]];
        foreach (all("SELECT c_id FROM tbl_match_court WHERE m_id = ?", [$m_id]) as $row) {
            $p['courts'][] = (int) $row['c_id'];
        }
    } else {
        $p = ['d' => date('Y-m-d', strtotime('+1 day')), 'courts' => [], 'from' => 0, 'to' => 0, 'form' => []];
    }
    $day = $p['d'];
}
if (!ok_date($day) || $day < date('Y-m-d') || $day > date('Y-m-d', strtotime('+' . OWNER_DAYS . ' days'))) {
    $day = date('Y-m-d');
}
$p['form'] += ['title' => '', 'level' => 'open', 'fee' => '200', 'slots' => '8', 'notes' => ''];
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
    foreach (['title', 'level', 'fee', 'slots', 'notes'] as $field) {
        $p['form'][$field] = post($field);
    }

    $result = pick_buttons($p, $day, $fac, $courts_by_id, true, $m_id);
    if ($result !== null) {
        pick_put($key, $result[0]);
        go($self . 'd=' . $result[1]);
    }

    if (post('act') === 'save') {
        list($errors, $d) = read_match_form($fac, $courts_by_id, $p);
        if (count($errors) === 0) {
            $saved_id = 0;
            $form_error = save_match($fac, $d, $m_id, $saved_id);
            if ($form_error === '') {
                pick_drop($key);
                flash('ok', '"' . $d['title'] . '" is ' . ($m_id > 0 ? 'saved' : 'on') . ' for ' . date('D, M j', strtotime($d['date'])) . ', ' . hr($d['start']) . ' - ' . hr($d['end']) . '.');
                go('owner_matches.php');
            }
        }
    }
}
pick_put($key, $p);

$busy = day_busy($f_id, $day, $m_id);
$taken = $m ? one("SELECT COALESCE(SUM(spots), 0) AS n FROM tbl_match_player WHERE m_id = ? AND status = 'in'", [$m_id]) : null;

$title = $m ? 'Edit ' . $m['title'] : 'New match';
$here = 'owner_matches.php';
require 'header.php';
?>

<div class="wrap">
    <p class="crumbs"><a href="<?= link_to('owner_matches.php') ?>">Matches</a> / <?= $m ? 'Edit' : 'New' ?></p>
    <div class="head" style="padding-top: 18px;">
        <h1><?= $m ? 'Edit <em>' . h($m['title']) . '.</em>' : 'New <em>match.</em>' ?></h1>
        <p><?= $m ? (int) $taken['n'] . ' spot' . ((int) $taken['n'] === 1 ? ' is' : 's are') . ' taken. ' : '' ?>Pick the day, then click courts and hours on the grid, like booking. Open <?= hr($fac['open_at']) ?> - <?= hr($fac['close_at']) ?>.</p>
    </div>

    <?php if (count($courts) === 0): ?>
        <div class="empty" style="margin-bottom: 50px;">Add a court first on the <a class="linkish" href="<?= link_to('owner_courts.php') ?>">Courts</a> page.</div>
    <?php else: ?>
    <form class="book" method="post" action="<?= link_to($self . 'd=' . $day) ?>" data-keep-scroll>
        <?= csrf_input() ?>
        <input type="hidden" name="m" value="<?= $m_id ?>">
        <button class="visually-hidden" type="submit" name="act" value="save" tabindex="-1" aria-hidden="true">Save</button>

        <div><?php pick_board($fac, $courts, $day, $busy, $p, 'Picked'); ?></div>

        <aside class="box side">
            <h2><?= $m ? 'Change the match' : 'Your match' ?></h2>
            <?php pick_summary($p, $day, $courts_by_id); ?>
            <?= err($errors, 'pick') ?>
            <?php if ($form_error !== ''): ?><p class="note note--bad" style="margin-bottom: 14px;"><?= h($form_error) ?></p><?php endif; ?>
            <?php match_fields($p['form'], $errors); ?>
            <button class="btn btn--hot btn--wide" type="submit" name="act" value="save"><?= $m ? 'Save changes' : 'Create match' ?></button>
            <p class="f-help" style="margin-top: 8px;">Players see it on Matches straight away<?= $m ? '. Those who joined keep the price they joined with' : '' ?>.</p>
        </aside>
    </form>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
