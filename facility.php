<?php
require_once 'functions.php';

$f_id = (int) get('f');
$fac = one("SELECT * FROM tbl_facility WHERE f_id = ?", [$f_id]);
if ($fac === null) {
    http_response_code(404);
    $title = 'Not found';
    require 'header.php';
    echo '<div class="wrap"><div class="head"><h1>Not <em>found.</em></h1><p>That facility does not exist. <a class="linkish" href="' . link_to('browse.php') . '">All facilities</a></p></div></div>';
    require 'footer.php';
    exit();
}

$courts = all("SELECT c.c_id, c.c_name, c.rate, s.sp_name FROM tbl_court c JOIN tbl_sport s ON s.sp_id = c.sp_id
               WHERE c.f_id = ? AND c.active = 1 ORDER BY c.c_name", [$f_id]);
$matches = all("SELECT TOP 8 m.m_id, m.title, m.level, m.m_date, m.start_at, m.fee, m.slots,
                       (SELECT COALESCE(SUM(spots), 0) FROM tbl_match_player p WHERE p.m_id = m.m_id AND p.status = 'in') AS taken
                FROM tbl_match m
                WHERE m.f_id = ? AND m.status = 'open'
                  AND (m.m_date > CAST(GETDATE() AS DATE) OR (m.m_date = CAST(GETDATE() AS DATE) AND m.end_at > CAST(GETDATE() AS TIME)))
                ORDER BY m.m_date, m.start_at", [$f_id]);

$now = date('H:i:s');
$is_open = $now >= $fac['open_at'] && $now < $fac['close_at'];

$title = $fac['f_name'];
$here = 'browse.php';
require 'header.php';
?>

<div class="wrap">
    <p class="crumbs"><a href="<?= link_to('browse.php') ?>">Courts</a> / <?= h($fac['f_name']) ?></p>
    <div class="head head__row" style="margin-bottom: 0; border-bottom: 0;">
        <h1><?= h($fac['f_name']) ?><em>.</em></h1>
        <?php if (count($courts) > 0): ?><a class="btn btn--hot" href="<?= link_to('book.php?f=' . $f_id) ?>">Book courts</a><?php endif; ?>
    </div>

    <div class="fac-top">
        <img src="<?= h(pic($fac['photo'])) ?>" alt="<?= h($fac['f_name']) ?>">
        <div class="fac-top__info">
            <dl class="facts">
                <div><dt>Where</dt><dd><?= h($fac['street']) ?>, <?= h($fac['city']) ?></dd></div>
                <div><dt>Hours</dt><dd><?= hr($fac['open_at']) ?> - <?= hr($fac['close_at']) ?> daily &middot; <b class="<?= $is_open ? '' : 'hot' ?>"><?= $is_open ? 'Open now' : 'Closed now' ?></b></dd></div>
                <?php if ($fac['phone']): ?><div><dt>Phone</dt><dd><?= h($fac['phone']) ?></dd></div><?php endif; ?>
                <?php if ($fac['about']): ?><div><dt>About</dt><dd><?= nl2br(h($fac['about'])) ?></dd></div><?php endif; ?>
            </dl>
        </div>
    </div>

    <section class="sec" style="padding-top: 0;">
        <div class="sh"><h2>Courts</h2></div>
        <?php if (count($courts) === 0): ?>
            <div class="empty">No courts yet.</div>
        <?php else: ?>
            <table class="tbl">
                <thead><tr><th>Court</th><th>Sport</th><th class="num">Per hour</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($courts as $c): ?>
                        <tr><td class="big"><?= h($c['c_name']) ?></td><td><?= h($c['sp_name']) ?></td><td class="num big"><?= money($c['rate']) ?></td>
                            <td class="num"><a class="btn btn--xs" href="<?= link_to('book.php?f=' . $f_id) ?>">Book</a></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="sec">
        <div class="sh"><h2>Matches here</h2><a href="<?= link_to('matches.php?by=facility') ?>">All matches</a></div>
        <?php if (count($matches) === 0): ?>
            <div class="empty">No matches planned here yet.</div>
        <?php else: ?>
            <div class="rows">
                <?php foreach ($matches as $m):
                    $left = max(0, (int) $m['slots'] - (int) $m['taken']);
                ?>
                    <a class="row" href="<?= link_to('match.php?m=' . $m['m_id']) ?>">
                        <div class="row__when"><b><?= hr($m['start_at']) ?></b><small><?= h(day_name($m['m_date'])) ?></small></div>
                        <div><h3><?= h($m['title']) ?></h3><p><?= h(level_name($m['level'])) ?></p></div>
                        <span></span>
                        <span class="row__price"><?= money($m['fee']) ?></span>
                        <span class="row__end <?= $left <= 2 ? 'low' : '' ?>"><?= $left === 0 ? 'Full' : $left . ' left' ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require 'footer.php'; ?>
