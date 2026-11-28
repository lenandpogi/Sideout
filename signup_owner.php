<?php
require_once 'functions.php';

if (me() !== null) {
    go(home_of(me()['role']));
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'owner') {
    csrf_ok();

    $first = post('first');
    $last  = post('last');
    $email = strtolower(post('email'));
    $phone = post('phone');
    $pass  = $_POST['pass'] ?? '';
    $pass2 = $_POST['pass2'] ?? '';
    $f_name = post('f_name');
    $street = post('street');
    $city   = post('city');
    $open   = post('open_at');
    $close  = post('close_at');
    $about  = post('about');

    if ($first === '' || mb_strlen($first) > 50) { $errors['first'] = 'Type your first name.'; }
    if ($last === '' || mb_strlen($last) > 50) { $errors['last'] = 'Type your last name.'; }
    if (!ok_email($email)) { $errors['email'] = 'Type a real email address.'; }
    if ($phone === '' || !ok_phone($phone)) { $errors['phone'] = 'Players call this number. Digits, spaces and dashes.'; }
    if (!is_string($pass) || strlen($pass) < 8) { $errors['pass'] = 'At least 8 characters.'; }
    elseif ($pass !== $pass2) { $errors['pass2'] = 'The two passwords are different.'; }
    if ($f_name === '' || mb_strlen($f_name) > 100) { $errors['f_name'] = 'Type the facility name.'; }
    if ($street === '' || mb_strlen($street) > 200) { $errors['street'] = 'Type the street.'; }
    if ($city === '' || mb_strlen($city) > 60) { $errors['city'] = 'Type the city, e.g. Kawit, Cavite.'; }
    if (!ok_time($open) || substr($open, 3) !== '00') { $errors['open_at'] = 'Choose an opening hour.'; }
    if (!ok_time($close) || substr($close, 3) !== '00') { $errors['close_at'] = 'Choose a closing hour.'; }
    elseif (!isset($errors['open_at']) && $close <= $open) { $errors['close_at'] = 'Closing must be after opening.'; }
    if (mb_strlen($about) > 1000) { $errors['about'] = 'Keep it under 1,000 characters.'; }

    $photo = null;
    if (count($errors) === 0) {
        $up = save_pic('photo');
        $photo = $up['path'];
        if ($up['error'] !== '') { $errors['photo'] = $up['error']; }
    }

    if (count($errors) === 0) {
        begin();
        $res = try_run("INSERT INTO tbl_user (first_name, last_name, email, pass_hash, phone, role)
                        VALUES (?, ?, ?, ?, ?, 'owner'); SELECT SCOPE_IDENTITY() AS new_id;",
                       [$first, $last, $email, password_hash($pass, PASSWORD_DEFAULT), $phone]);
        if ($res === false) {
            $dup = was_duplicate();
            rollback();
            drop_pic($photo);
            if (!$dup) { db_fail(); }
            $errors['email'] = 'There is already an account with this email.';
        } else {
            sqlsrv_next_result($res);
            $new = sqlsrv_fetch_array($res, SQLSRV_FETCH_ASSOC);
            $u_id = (int) $new['new_id'];
            run("INSERT INTO tbl_facility (owner_id, f_name, street, city, about, phone, photo, open_at, close_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$u_id, $f_name, $street, $city, $about === '' ? null : $about, $phone, $photo, $open, $close]);
            commit();
            sign_in(one("SELECT u_id, first_name, last_name, email, role, photo FROM tbl_user WHERE u_id = ?", [$u_id]));
            flash('ok', $f_name . ' is on Side Out. Add your courts next.');
            go('owner_courts.php');
        }
    }
}

$hours = [];
for ($hour = 0; $hour <= 23; $hour++) {
    $hours[sprintf('%02d:00', $hour)] = date('g A', mktime($hour, 0));
}

$title = 'Sign up as an owner';
require 'header.php';
?>

<div class="wrap">
    <div class="head"><h1>List your <em>facility.</em></h1><p>Your owner account and your facility in one go. You add courts right after.</p></div>
    <form class="box" method="post" enctype="multipart/form-data" style="margin-bottom: 50px; max-width: 820px;">
        <?= csrf_input() ?>
        <input type="hidden" name="act" value="owner">
        <h2>You</h2>
        <div class="f-row">
            <div class="f"><label for="first">First name</label><input class="in <?= isset($errors['first']) ? 'bad' : '' ?>" id="first" name="first" maxlength="50" value="<?= val('first') ?>"><?= err($errors, 'first') ?></div>
            <div class="f"><label for="last">Last name</label><input class="in <?= isset($errors['last']) ? 'bad' : '' ?>" id="last" name="last" maxlength="50" value="<?= val('last') ?>"><?= err($errors, 'last') ?></div>
        </div>
        <div class="f-row">
            <div class="f"><label for="email">Email</label><input class="in <?= isset($errors['email']) ? 'bad' : '' ?>" type="email" id="email" name="email" value="<?= val('email') ?>"><?= err($errors, 'email') ?></div>
            <div class="f"><label for="phone">Facility phone</label><input class="in <?= isset($errors['phone']) ? 'bad' : '' ?>" id="phone" name="phone" maxlength="20" value="<?= val('phone') ?>"><?= err($errors, 'phone') ?></div>
        </div>
        <div class="f-row">
            <div class="f"><label for="pass">Password</label><input class="in <?= isset($errors['pass']) ? 'bad' : '' ?>" type="password" id="pass" name="pass" autocomplete="new-password"><?= err($errors, 'pass') ?></div>
            <div class="f"><label for="pass2">Password again</label><input class="in <?= isset($errors['pass2']) ? 'bad' : '' ?>" type="password" id="pass2" name="pass2" autocomplete="new-password"><?= err($errors, 'pass2') ?></div>
        </div>
        <h2 style="margin-top: 20px;">Your facility</h2>
        <div class="f"><label for="f_name">Facility name</label><input class="in <?= isset($errors['f_name']) ? 'bad' : '' ?>" id="f_name" name="f_name" maxlength="100" value="<?= val('f_name') ?>"><?= err($errors, 'f_name') ?></div>
        <div class="f-row">
            <div class="f"><label for="street">Street</label><input class="in <?= isset($errors['street']) ? 'bad' : '' ?>" id="street" name="street" maxlength="200" value="<?= val('street') ?>"><?= err($errors, 'street') ?></div>
            <div class="f"><label for="city">City</label><input class="in <?= isset($errors['city']) ? 'bad' : '' ?>" id="city" name="city" maxlength="60" placeholder="Kawit, Cavite" value="<?= val('city') ?>"><?= err($errors, 'city') ?></div>
        </div>
        <div class="f-row">
            <div class="f"><label for="open_at">Opens</label>
                <select class="in <?= isset($errors['open_at']) ? 'bad' : '' ?>" id="open_at" name="open_at">
                    <?php foreach ($hours as $value => $text): ?><option value="<?= $value ?>" <?= post('open_at') === $value || (post('open_at') === '' && $value === '06:00') ? 'selected' : '' ?>><?= $text ?></option><?php endforeach; ?>
                </select><?= err($errors, 'open_at') ?></div>
            <div class="f"><label for="close_at">Closes</label>
                <select class="in <?= isset($errors['close_at']) ? 'bad' : '' ?>" id="close_at" name="close_at">
                    <?php foreach ($hours as $value => $text): ?><option value="<?= $value ?>" <?= post('close_at') === $value || (post('close_at') === '' && $value === '22:00') ? 'selected' : '' ?>><?= $text ?></option><?php endforeach; ?>
                </select><?= err($errors, 'close_at') ?></div>
        </div>
        <div class="f"><label for="about">About <span class="muted">(optional)</span></label><textarea class="in" id="about" name="about" maxlength="1000"><?= val('about') ?></textarea><?= err($errors, 'about') ?></div>
        <div class="f"><label for="photo">Photo <span class="muted">(optional, JPG / PNG / WebP, 5 MB)</span></label><input class="in" style="height: auto; padding: 10px;" type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp"><?= err($errors, 'photo') ?></div>
        <div class="btns"><button class="btn btn--hot" type="submit">Create my facility</button></div>
    </form>
</div>

<?php require 'footer.php'; ?>
