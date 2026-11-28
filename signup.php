<?php
require_once 'functions.php';

if (me() !== null) {
    go(home_of(me()['role']));
}
$sports = all("SELECT sp_id, sp_name FROM tbl_sport ORDER BY sp_name");

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'signup') {
    csrf_ok();

    $first = post('first');
    $last  = post('last');
    $email = strtolower(post('email'));
    $phone = post('phone');
    $pass  = $_POST['pass'] ?? '';
    $pass2 = $_POST['pass2'] ?? '';
    $level = post('level');
    $picked = [];
    if (isset($_POST['sp']) && is_array($_POST['sp'])) {
        foreach ($_POST['sp'] as $sp) {
            if (is_string($sp) && ctype_digit($sp)) {
                $picked[] = (int) $sp;
            }
        }
    }

    if ($first === '' || mb_strlen($first) > 50) { $errors['first'] = 'Type your first name.'; }
    if ($last === '' || mb_strlen($last) > 50) { $errors['last'] = 'Type your last name.'; }
    if (!ok_email($email)) { $errors['email'] = 'Type a real email address.'; }
    if ($phone !== '' && !ok_phone($phone)) { $errors['phone'] = 'Digits, spaces and dashes only.'; }
    if (!is_string($pass) || strlen($pass) < 8) { $errors['pass'] = 'At least 8 characters.'; }
    elseif ($pass !== $pass2) { $errors['pass2'] = 'The two passwords are different.'; }
    if (!in_array($level, ['beginner', 'intermediate', 'advanced'])) { $errors['level'] = 'Choose your level.'; }

    if (count($errors) === 0) {
        begin();
        $res = try_run("INSERT INTO tbl_user (first_name, last_name, email, pass_hash, phone, role, level)
                        VALUES (?, ?, ?, ?, ?, 'player', ?); SELECT SCOPE_IDENTITY() AS new_id;",
                       [$first, $last, $email, password_hash($pass, PASSWORD_DEFAULT), $phone === '' ? null : $phone, $level]);
        if ($res === false) {
            $dup = was_duplicate();
            rollback();
            if (!$dup) { db_fail(); }
            $errors['email'] = 'There is already an account with this email. Sign in instead.';
        } else {
            sqlsrv_next_result($res);
            $new = sqlsrv_fetch_array($res, SQLSRV_FETCH_ASSOC);
            $u_id = (int) $new['new_id'];
            foreach ($picked as $sp_id) {
                run("INSERT INTO tbl_user_sport (u_id, sp_id) SELECT ?, sp_id FROM tbl_sport WHERE sp_id = ?", [$u_id, $sp_id]);
            }
            commit();
            sign_in(one("SELECT u_id, first_name, last_name, email, role, photo FROM tbl_user WHERE u_id = ?", [$u_id]));
            flash('ok', 'Welcome to Side Out, ' . $first . '! Book a court or join a match.');
            go('player_upcoming.php');
        }
    }
}

$title = 'Sign up';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>Sign <em>up.</em></h1><p>A free player account. Running a facility? <a class="linkish" href="<?= link_to('signup_owner.php') ?>">Sign up as an owner</a>.</p></div>
    <form class="box form-narrow" method="post" style="margin-bottom: 50px;">
        <?= csrf_input() ?>
        <input type="hidden" name="act" value="signup">
        <div class="f-row">
            <div class="f"><label for="first">First name</label><input class="in <?= isset($errors['first']) ? 'bad' : '' ?>" id="first" name="first" maxlength="50" value="<?= val('first') ?>"><?= err($errors, 'first') ?></div>
            <div class="f"><label for="last">Last name</label><input class="in <?= isset($errors['last']) ? 'bad' : '' ?>" id="last" name="last" maxlength="50" value="<?= val('last') ?>"><?= err($errors, 'last') ?></div>
        </div>
        <div class="f"><label for="email">Email</label><input class="in <?= isset($errors['email']) ? 'bad' : '' ?>" type="email" id="email" name="email" value="<?= val('email') ?>"><?= err($errors, 'email') ?></div>
        <div class="f"><label for="phone">Mobile <span class="muted">(optional)</span></label><input class="in <?= isset($errors['phone']) ? 'bad' : '' ?>" id="phone" name="phone" maxlength="20" value="<?= val('phone') ?>"><?= err($errors, 'phone') ?></div>
        <div class="f-row">
            <div class="f"><label for="pass">Password</label><input class="in <?= isset($errors['pass']) ? 'bad' : '' ?>" type="password" id="pass" name="pass" autocomplete="new-password"><?= err($errors, 'pass') ?></div>
            <div class="f"><label for="pass2">Password again</label><input class="in <?= isset($errors['pass2']) ? 'bad' : '' ?>" type="password" id="pass2" name="pass2" autocomplete="new-password"><?= err($errors, 'pass2') ?></div>
        </div>
        <div class="f">
            <span class="lab">Your level</span>
            <div class="checks">
                <?php foreach (['beginner', 'intermediate', 'advanced'] as $lv): ?>
                    <label class="check"><input type="radio" name="level" value="<?= $lv ?>" <?= post('level') === $lv ? 'checked' : '' ?>><span><?= ucfirst($lv) ?></span></label>
                <?php endforeach; ?>
            </div>
            <?= err($errors, 'level') ?>
        </div>
        <div class="f">
            <span class="lab">You play</span>
            <div class="checks">
                <?php foreach ($sports as $sp): ?>
                    <label class="check"><input type="checkbox" name="sp[]" value="<?= (int) $sp['sp_id'] ?>" <?= isset($_POST['sp']) && is_array($_POST['sp']) && in_array((string) $sp['sp_id'], $_POST['sp'], true) ? 'checked' : '' ?>><span><?= h($sp['sp_name']) ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="btns"><button class="btn btn--hot" type="submit">Make my account</button><a class="linkish" href="<?= link_to('signin.php') ?>">I have an account</a></div>
    </form>
</div>

<?php require 'footer.php'; ?>
