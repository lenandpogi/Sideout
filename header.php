<?php
$me = me();
$here = $here ?? basename($_SERVER['SCRIPT_NAME']);

if ($me === null) {
    $menu = ['matches.php' => 'Matches', 'browse.php' => 'Courts'];
} elseif ($me['role'] === 'owner') {
    $menu = [
        'owner_home.php'         => 'Desk',
        'owner_matches.php'      => 'Matches',
        'owner_reservations.php' => 'Reservations',
        'owner_courts.php'       => 'Courts',
        'owner_closed_hours.php' => 'Closed hours',
        'owner_stats.php'        => 'Stats',
    ];
} else {
    $cart_count = one("SELECT COUNT(*) AS n FROM tbl_cart WHERE u_id = ?", [$me['id']]);
    $menu = [
        'matches.php'         => 'Matches',
        'browse.php'          => 'Courts',
        'player_upcoming.php' => 'My games',
        'cart.php'            => 'Cart (' . (int) $cart_count['n'] . ')',
    ];
}
?>
<!DOCTYPE html>
<html lang="en" class="no-js">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title ?? 'Book a court. Join a match.') ?> | Side Out</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= link_to('style.css') ?>?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<header class="bar">
    <div class="wrap bar__in">
        <a class="logo" href="<?= link_to($me ? home_of($me['role']) : 'index.php') ?>"><i></i>Side Out</a>
        <nav class="bar__menu" id="menu">
            <?php foreach ($menu as $file => $text): ?>
                <a href="<?= link_to($file) ?>" class="<?= $here === $file ? 'on' : '' ?>"><?= h($text) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="bar__me">
            <?php if ($me === null): ?>
                <a href="<?= link_to('signin.php') ?>">Sign in</a>
                <a class="btn btn--hot btn--sm" href="<?= link_to('signup.php') ?>">Sign up</a>
            <?php else: ?>
                <a href="<?= link_to('me.php') ?>" class="<?= $here === 'me.php' ? 'on' : '' ?>"><?= h($me['name']) ?></a>
                <form method="post" action="<?= link_to('signout.php') ?>"><?= csrf_input() ?><button class="btn btn--sm" type="submit">Sign out</button></form>
            <?php endif; ?>
        </div>
        <button class="bar__toggle" type="button" data-toggle="menu" hidden>Menu</button>
    </div>
</header>

<?php $messages = take_flash(); ?>
<?php if (count($messages) > 0): ?>
    <div class="wrap notes">
        <?php foreach ($messages as $message): ?>
            <p class="note note--<?= h($message['kind']) ?>" role="alert"><?= h($message['text']) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<main>
