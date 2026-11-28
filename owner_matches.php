<?php
require_once 'functions.php';

$fac = my_facility();
$f_id = (int) $fac['f_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $act = post('act');

    if ($act === 'dup') {
        $src = one("SELECT * FROM tbl_match WHERE m_id = ? AND f_id = ?", [(int) post('m'), $f_id]);
        if ($src === null) {
            flash('bad', 'We could not find that match.');
            go('owner_matches.php');
        }
        $d = [
            'title' => $src['title'], 'sp_id' => (int) $src['sp_id'], 'level' => $src['level'], 'date' => date('Y-m-d', strtotime($src['m_date'] . ' +7 days')),
            'start' => $src['start_at'], 'end' => $src['end_at'], 'fee' => $src['fee'], 'slots' => $src['slots'], 'notes' => (string) $src['notes'], 'court_ids' => [],
        ];
        foreach (all("SELECT mc.c_id FROM tbl_match_court mc JOIN tbl_court c ON c.c_id = mc.c_id WHERE mc.m_id = ? AND c.active = 1", [$src['m_id']]) as $row) {
            $d['court_ids'][] = (int) $row['c_id'];
        }
        $problem = '';
        if (count($d['court_ids']) === 0) {
            $problem = 'Its courts are closed for booking now.';
        } elseif ($d['date'] < date('Y-m-d') || ($d['date'] === date('Y-m-d') && $d['start'] <= date('H:i:s'))) {
            $problem = 'One week later has already passed. Use the form instead.';
        } else {
            $new_id = 0;
            $problem = save_match($fac, $d, 0, $new_id);
        }
        if ($problem !== '') {
            flash('bad', 'Not duplicated. ' . $problem);
        } else {
            flash('ok', 'Copied "' . $d['title'] . '" to ' . date('D, M j', strtotime($d['date'])) . '. Change anything with Edit.');
        }
        go('owner_matches.php');
    }

    if ($act === 'cancel') {
        $m = one("SELECT m_id, title, m_date, start_at, status FROM tbl_match WHERE m_id = ? AND f_id = ?", [(int) post('m'), $f_id]);
        if ($m === null || $m['status'] !== 'open' || strtotime($m['m_date'] . ' ' . $m['start_at']) <= time()) {
            flash('bad', 'Only open matches that have not started can be cancelled.');
        } else {
            run("UPDATE tbl_match SET status = 'cancelled' WHERE m_id = ? AND status = 'open'", [$m['m_id']]);
            flash('ok', '"' . $m['title'] . '" is cancelled. Its courts are free again.');
        }
        go('owner_matches.php');
    }
}

$show = get('show');
if ($show !== 'past' && $show !== 'cancelled') {
    $show = 'upcoming';
}
$over = "(m.m_date < CAST(GETDATE() AS DATE) OR (m.m_date = CAST(GETDATE() AS DATE) AND m.end_at <= CAST(GETDATE() AS TIME)))";
$filter = ['upcoming' => "m.status = 'open' AND NOT $over", 'past' => "m.status = 'open' AND $over", 'cancelled' => "m.status = 'cancelled'"];
$matches = all("SELECT m.*, s.sp_name,
                       (SELECT STRING_AGG(c.c_name, ', ') FROM tbl_match_court mc JOIN tbl_court c ON c.c_id = mc.c_id WHERE mc.m_id = m.m_id) AS court_names,
                       (SELECT COALESCE(SUM(spots), 0) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in') AS taken,
                       (SELECT COUNT(*) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in' AND x.paid = 1) AS paid_n,
                       (SELECT COUNT(*) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in') AS players
                FROM tbl_match m JOIN tbl_sport s ON s.sp_id = m.sp_id
                WHERE m.f_id = ? AND " . $filter[$show] . "
                ORDER BY m.m_date " . ($show === 'upcoming' ? 'ASC' : 'DESC') . ", m.start_at", [$f_id]);

$title = 'Matches';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Your <em>matches.</em></h1><p><?= h($fac['f_name']) ?>. Make one, copy one to next week, or open its roster to tick paid and checked in.</p></div>

    <div style="padding-bottom: 50px;">
        <section>
            <nav class="btns" style="margin-bottom: 14px;">
                <a class="btn btn--hot btn--sm" href="<?= link_to('owner_match_edit.php') ?>">+ New match</a>
                <span style="flex: 1;"></span>
                <?php foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'cancelled' => 'Cancelled'] as $key => $text): ?>
                    <a class="btn btn--sm <?= $show === $key ? 'btn--ink' : '' ?>" href="<?= link_to('owner_matches.php?show=' . $key) ?>"><?= $text ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (count($matches) === 0): ?>
                <div class="empty">No <?= $show ?> matches.</div>
            <?php else: ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>When</th><th>Match</th><th class="num">Spots</th><th class="num">Paid</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($matches as $m):
                            $started = strtotime($m['m_date'] . ' ' . $m['start_at']) <= time();
                        ?>
                            <tr class="<?= $show === 'cancelled' ? 'is-off' : '' ?>">
                                <td><b><?= date('D, M j', strtotime($m['m_date'])) ?></b><br><span class="muted"><?= hr($m['start_at']) ?> - <?= hr($m['end_at']) ?></span></td>
                                <td><a class="big" href="<?= link_to('match.php?m=' . $m['m_id']) ?>"><?= h($m['title']) ?></a><br><span class="muted"><?= h($m['court_names'] ?? '') ?> &middot; <?= h(level_name($m['level'])) ?> &middot; <?= money($m['fee']) ?></span></td>
                                <td class="num big"><?= (int) $m['taken'] ?>/<?= (int) $m['slots'] ?></td>
                                <td class="num"><?= (int) $m['paid_n'] ?>/<?= (int) $m['players'] ?></td>
                                <td class="num" style="white-space: nowrap;">
                                    <a class="linkish" href="<?= link_to('match.php?m=' . $m['m_id']) ?>#roster">Roster</a>&nbsp;
                                    <?php if ($show === 'upcoming' && !$started): ?><a class="linkish" href="<?= link_to('owner_match_edit.php?m=' . $m['m_id']) ?>">Edit</a>&nbsp;<?php endif; ?>
                                    <form method="post"><?= csrf_input() ?><input type="hidden" name="act" value="dup"><input type="hidden" name="m" value="<?= (int) $m['m_id'] ?>"><button class="linkish" type="submit">+1 week</button></form>
                                    <?php if ($show === 'upcoming' && !$started): ?>
                                        &nbsp;<form method="post" data-ask="Cancel <?= h($m['title']) ?>? <?= (int) $m['players'] ?> player(s) will see it as cancelled."><?= csrf_input() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="m" value="<?= (int) $m['m_id'] ?>"><button class="linkish linkish--bad" type="submit">Cancel</button></form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php require 'footer.php'; ?>
