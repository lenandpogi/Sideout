<?php
require_once 'functions.php';

$by    = get('by') === 'facility' ? 'facility' : 'date';
$sp_id = (int) get('sp');
$lv    = get('lv');
if (!in_array($lv, ['beginner', 'intermediate', 'advanced'])) {
    $lv = '';
}
$q_text = get('q');
$only_open = get('open') === '1';

$where = "m.status = 'open' AND m.m_date <= DATEADD(DAY, 30, CAST(GETDATE() AS DATE))
          AND (m.m_date > CAST(GETDATE() AS DATE) OR (m.m_date = CAST(GETDATE() AS DATE) AND m.end_at > CAST(GETDATE() AS TIME)))";
$p = [];
if ($sp_id > 0) {
    $where .= " AND m.sp_id = ?";
    $p[] = $sp_id;
}
if ($lv !== '') {
    $where .= " AND (m.level = ? OR m.level = 'open')";
    $p[] = $lv;
}
if ($q_text !== '') {
    $like = '%' . str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $q_text) . '%';
    $where .= " AND (m.title LIKE ? OR f.f_name LIKE ? OR f.city LIKE ?)";
    $p[] = $like;
    $p[] = $like;
    $p[] = $like;
}
$order = $by === 'facility' ? 'f.f_name, m.m_date, m.start_at' : 'm.m_date, m.start_at, f.f_name';
$matches = all("SELECT m.m_id, m.title, m.level, m.m_date, m.start_at, m.end_at, m.fee, m.slots, f.f_id, f.f_name, f.city, s.sp_name,
                       (SELECT COALESCE(SUM(spots), 0) FROM tbl_match_player x WHERE x.m_id = m.m_id AND x.status = 'in') AS taken
                FROM tbl_match m
                JOIN tbl_facility f ON f.f_id = m.f_id
                JOIN tbl_sport s    ON s.sp_id = m.sp_id
                WHERE $where
                ORDER BY $order", $p);

$mine = [];
if (me() !== null && me()['role'] === 'player') {
    foreach (all("SELECT m_id FROM tbl_match_player WHERE u_id = ? AND status = 'in'", [me()['id']]) as $row) {
        $mine[$row['m_id']] = true;
    }
}
$shown = [];
foreach ($matches as $m) {
    $m['left'] = max(0, (int) $m['slots'] - (int) $m['taken']);
    if ($only_open && $m['left'] === 0) {
        continue;
    }
    $shown[] = $m;
}
$sports = all("SELECT sp_id, sp_name FROM tbl_sport ORDER BY sp_name");

$title = 'Matches';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Open <em>matches.</em></h1><p>Join on your own or bring up to 3 friends. Pay at the desk.</p></div>

    <form class="filters" method="get" data-auto>
        <div class="f"><label for="q">Search</label><input class="in" id="q" name="q" value="<?= h($q_text) ?>" placeholder="Match, facility or city"></div>
        <div class="f"><label for="sp">Sport</label><select class="in" id="sp" name="sp"><option value="0">All</option>
            <?php foreach ($sports as $s): ?><option value="<?= (int) $s['sp_id'] ?>" <?= (int) $s['sp_id'] === $sp_id ? 'selected' : '' ?>><?= h($s['sp_name']) ?></option><?php endforeach; ?></select></div>
        <div class="f"><label for="lv">Level</label><select class="in" id="lv" name="lv"><option value="">Any</option>
            <?php foreach (['beginner', 'intermediate', 'advanced'] as $x): ?><option value="<?= $x ?>" <?= $lv === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
        <div class="f"><label for="by">Group by</label><select class="in" id="by" name="by">
            <option value="date" <?= $by === 'date' ? 'selected' : '' ?>>Day</option><option value="facility" <?= $by === 'facility' ? 'selected' : '' ?>>Facility</option></select></div>
        <label class="check"><input type="checkbox" name="open" value="1" <?= $only_open ? 'checked' : '' ?>><span>Has spots</span></label>
        <button class="btn btn--ink btn--sm" type="submit">Go</button>
    </form>

    <?php if (count($shown) === 0): ?>
        <div class="empty" style="margin-bottom: 50px;">No matches found. Try other filters.</div>
    <?php else: ?>
        <div style="margin-bottom: 50px;">
            <?php foreach ($shown as $i => $m):
                $group = $by === 'facility' ? $m['f_name'] . ', ' . $m['city'] : day_name($m['m_date'], 'l, F j');
                $prev_group = $i === 0 ? '' : ($by === 'facility' ? $shown[$i - 1]['f_name'] . ', ' . $shown[$i - 1]['city'] : day_name($shown[$i - 1]['m_date'], 'l, F j'));
            ?>
                <?php if ($group !== $prev_group): ?><p class="daybar"><?= h($group) ?></p><div class="rows" style="border-top: 0;"><?php endif; ?>
                <a class="row" href="<?= link_to('match.php?m=' . $m['m_id']) ?>">
                    <div class="row__when"><b><?= hr($m['start_at']) ?></b><small><?= $by === 'facility' ? h(day_name($m['m_date'])) : 'until ' . hr($m['end_at']) ?></small></div>
                    <div><h3><?= h($m['title']) ?></h3><p><?= h($m['sp_name']) ?> &middot; <?= h(level_name($m['level'])) ?></p></div>
                    <span class="muted"><?= $by === 'facility' ? 'until ' . hr($m['end_at']) : h($m['f_name']) ?></span>
                    <span class="row__price"><?= money($m['fee']) ?></span>
                    <span class="row__end <?= $m['left'] <= 2 ? 'low' : '' ?>"><?= isset($mine[$m['m_id']]) ? '<span class="tag tag--ok">You\'re in</span>' : ($m['left'] === 0 ? 'Full' : $m['left'] . ' left') ?></span>
                </a>
                <?php $next_group = isset($shown[$i + 1]) ? ($by === 'facility' ? $shown[$i + 1]['f_name'] . ', ' . $shown[$i + 1]['city'] : day_name($shown[$i + 1]['m_date'], 'l, F j')) : ''; ?>
                <?php if ($next_group !== $group): ?></div><?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
