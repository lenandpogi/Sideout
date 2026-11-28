<?php
require_once 'functions.php';

$upcoming = "m.status = 'open' AND (m.m_date > CAST(GETDATE() AS DATE)
             OR (m.m_date = CAST(GETDATE() AS DATE) AND m.end_at > CAST(GETDATE() AS TIME)))";
$matches = all("SELECT TOP 6 m.m_id, m.title, m.level, m.m_date, m.start_at, m.end_at, m.fee, m.slots, f.f_name,
                       (SELECT COALESCE(SUM(spots), 0) FROM tbl_match_player p WHERE p.m_id = m.m_id AND p.status = 'in') AS taken
                FROM tbl_match m JOIN tbl_facility f ON f.f_id = m.f_id
                WHERE $upcoming
                ORDER BY m.m_date, m.start_at");

$nums = one("SELECT
               (SELECT COUNT(*) FROM tbl_match m WHERE $upcoming AND m.m_date < DATEADD(DAY, 7, CAST(GETDATE() AS DATE))) AS week_matches,
               (SELECT COUNT(*) FROM tbl_court WHERE active = 1) AS courts,
               (SELECT COUNT(*) FROM tbl_facility) AS facilities");

$facs = all("SELECT f.f_id, f.f_name, f.city, f.photo, COUNT(c.c_id) AS courts, MIN(c.rate) AS low
             FROM tbl_facility f LEFT JOIN tbl_court c ON c.f_id = f.f_id AND c.active = 1
             GROUP BY f.f_id, f.f_name, f.city, f.photo
             ORDER BY f.f_name");

$title = 'Book a court. Join a match.';
require 'header.php';
?>

<section class="hero">
    <div class="wrap hero__grid">
        <div class="hero__copy">
            <h1>Book a court. <em>Join a match.</em></h1>
            <div>
                <p>Put several courts and hours in one cart and check out once, or grab a spot in an open match. Pay at the desk.</p>
                <div class="btns">
                    <a class="btn btn--hot" href="<?= link_to('browse.php') ?>">Find a court</a>
                    <a class="btn" href="<?= link_to('matches.php') ?>">Browse matches</a>
                </div>
            </div>
            <div class="numbers">
                <div><b><?= (int) $nums['week_matches'] ?></b><span class="muted">matches this week</span></div>
                <div><b><?= (int) $nums['courts'] ?></b><span class="muted">courts</span></div>
                <div><b><?= (int) $nums['facilities'] ?></b><span class="muted">facilities</span></div>
            </div>
        </div>
        <div class="hero__img"><img src="<?= link_to('images/hero.jpg') ?>" alt="A player holding a pickleball through the net"></div>
    </div>
</section>

<section class="sec">
    <div class="wrap">
        <div class="sh"><h2>Next matches</h2><a href="<?= link_to('matches.php') ?>">All matches</a></div>
        <?php if (count($matches) === 0): ?>
            <div class="empty">No matches planned yet. Book a court instead.</div>
        <?php else: ?>
            <div class="rows">
                <?php foreach ($matches as $m):
                    $left = max(0, (int) $m['slots'] - (int) $m['taken']);
                ?>
                    <a class="row" href="<?= link_to('match.php?m=' . $m['m_id']) ?>">
                        <div class="row__when"><b><?= hr($m['start_at']) ?></b><small><?= h(day_name($m['m_date'])) ?></small></div>
                        <div><h3><?= h($m['title']) ?></h3><p><?= h(level_name($m['level'])) ?></p></div>
                        <span class="muted"><?= h($m['f_name']) ?></span>
                        <span class="row__price"><?= money($m['fee']) ?></span>
                        <span class="row__end <?= $left <= 2 ? 'low' : '' ?>"><?= $left === 0 ? 'Full' : $left . ' left' ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="sec">
    <div class="wrap">
        <div class="sh"><h2>Facilities</h2><a href="<?= link_to('browse.php') ?>">Compare all</a></div>
        <div class="cards">
            <?php foreach ($facs as $f): ?>
                <a class="card" href="<?= link_to('facility.php?f=' . $f['f_id']) ?>">
                    <img src="<?= h(pic($f['photo'])) ?>" alt="<?= h($f['f_name']) ?>" loading="lazy">
                    <div>
                        <h3><?= h($f['f_name']) ?></h3>
                        <p><?= h($f['city']) ?>. <?= (int) $f['courts'] ?> court<?= (int) $f['courts'] === 1 ? '' : 's' ?></p>
                        <?php if ($f['low'] !== null): ?><b>from <?= money($f['low']) ?>/hr</b><?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php require 'footer.php'; ?>
