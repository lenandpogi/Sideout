<?php
?>
</main>
<footer class="foot">
    <div class="wrap foot__in">
        <div>
            <span class="logo"><i></i>Side Out</span>
            <p>Courts by the hour and open matches. Pickleball and badminton in Cavite.</p>
        </div>
        <nav>
            <a href="<?= link_to('matches.php') ?>">Matches</a>
            <a href="<?= link_to('browse.php') ?>">Courts</a>
            <a href="<?= link_to('signup_owner.php') ?>">Own a facility?</a>
        </nav>
    </div>
    <p class="wrap foot__small">&copy; <?= date('Y') ?> Side Out</p>
</footer>
<script src="<?= link_to('script.js') ?>?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
</body>
</html>
