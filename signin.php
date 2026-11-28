<?php
require_once 'functions.php';

if (me() !== null) {
    go(home_of(me()['role']));
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'signin') {
    csrf_ok();

    $email = strtolower(post('email'));
    $pass  = $_POST['pass'] ?? '';

    $user = one("SELECT u_id, first_name, last_name, email, pass_hash, role, photo FROM tbl_user WHERE email = ?", [$email]);
    if ($user === null || !is_string($pass) || !password_verify($pass, $user['pass_hash'])) {
        $errors['form'] = 'That email and password do not match.';
    } else {
        sign_in($user);
        flash('ok', 'Welcome back, ' . $user['first_name'] . '.');
        $back = $_SESSION['after_signin'] ?? '';
        unset($_SESSION['after_signin']);
        if ($back !== '' && strpos($back, '/') === false && strpos($back, '\\') === false && strpos($back, ':') === false) {
            go($back);
        }
        go(home_of($user['role']));
    }
}

$title = 'Sign in';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Sign <em>in.</em></h1><p>Book courts, join matches, check your tickets.</p></div>
    <form class="box form-narrow" method="post" style="margin-bottom: 50px;">
        <?= csrf_input() ?>
        <input type="hidden" name="act" value="signin">
        <?= err($errors, 'form') ?>
        <div class="f">
            <label for="email">Email</label>
            <input class="in" type="email" id="email" name="email" value="<?= val('email') ?>" required autocomplete="email">
        </div>
        <div class="f">
            <label for="pass">Password</label>
            <input class="in" type="password" id="pass" name="pass" required autocomplete="current-password">
        </div>
        <div class="btns">
            <button class="btn btn--hot" type="submit">Sign in</button>
            <a class="linkish" href="<?= link_to('signup.php') ?>">New here? Sign up</a>
        </div>
    </form>
</div>

<?php require 'footer.php'; ?>
