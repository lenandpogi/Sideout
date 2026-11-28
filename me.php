<?php
require_once 'functions.php';

need_login();
$u_id = me()['id'];
$errors = [];
$act = post('act');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $user = one("SELECT * FROM tbl_user WHERE u_id = ?", [$u_id]);

    if ($act === 'photo') {
        if (post('remove') === '1') {
            run("UPDATE tbl_user SET photo = NULL WHERE u_id = ?", [$u_id]);
            drop_pic($user['photo']);
            $_SESSION['me']['photo'] = null;
            flash('ok', 'Your photo is removed.');
            go('me.php');
        }
        $up = save_pic('photo');
        if ($up['error'] !== '') {
            $errors['photo'] = $up['error'];
        } elseif ($up['path'] === null) {
            $errors['photo'] = 'Choose a photo first.';
        } else {
            run("UPDATE tbl_user SET photo = ? WHERE u_id = ?", [$up['path'], $u_id]);
            drop_pic($user['photo']);
            $_SESSION['me']['photo'] = $up['path'];
            flash('ok', 'Your photo is saved.');
            go('me.php');
        }
    }

    if ($act === 'details') {
        $first = post('first');
        $last  = post('last');
        $email = strtolower(post('email'));
        $phone = post('phone');
        if ($first === '' || mb_strlen($first) > 50) { $errors['first'] = 'Type your first name.'; }
        if ($last === '' || mb_strlen($last) > 50) { $errors['last'] = 'Type your last name.'; }
        if (!ok_email($email)) { $errors['email'] = 'Type a real email address.'; }
        if ($phone !== '' && !ok_phone($phone)) { $errors['phone'] = 'Digits, spaces and dashes only.'; }
        if (count($errors) === 0) {
            $res = try_run("UPDATE tbl_user SET first_name = ?, last_name = ?, email = ?, phone = ? WHERE u_id = ?",
                           [$first, $last, $email, $phone === '' ? null : $phone, $u_id]);
            if ($res === false) {
                if (!was_duplicate()) { db_fail(); }
                $errors['email'] = 'Another account uses this email.';
            } else {
                $_SESSION['me']['first'] = $first;
                $_SESSION['me']['name']  = $first . ' ' . $last;
                $_SESSION['me']['email'] = $email;
                flash('ok', 'Your details are saved.');
                go('me.php');
            }
        }
    }

    if ($act === 'play' && me()['role'] === 'player') {
        $level = post('level');
        if (!in_array($level, ['beginner', 'intermediate', 'advanced'])) {
            $errors['level'] = 'Choose your level.';
        } else {
            begin();
            run("UPDATE tbl_user SET level = ? WHERE u_id = ?", [$level, $u_id]);
            run("DELETE FROM tbl_user_sport WHERE u_id = ?", [$u_id]);
            if (isset($_POST['sp']) && is_array($_POST['sp'])) {
                foreach ($_POST['sp'] as $sp) {
                    if (is_string($sp) && ctype_digit($sp)) {
                        run("INSERT INTO tbl_user_sport (u_id, sp_id) SELECT ?, sp_id FROM tbl_sport WHERE sp_id = ?", [$u_id, (int) $sp]);
                    }
                }
            }
            commit();
            flash('ok', 'Your play style is saved.');
            go('me.php');
        }
    }

    if ($act === 'password') {
        $now  = $_POST['now'] ?? '';
        $new  = $_POST['new'] ?? '';
        $new2 = $_POST['new2'] ?? '';
        if (!is_string($now) || !password_verify($now, $user['pass_hash'])) { $errors['now'] = 'That is not your current password.'; }
        elseif (!is_string($new) || strlen($new) < 8) { $errors['new'] = 'At least 8 characters.'; }
        elseif ($new !== $new2) { $errors['new2'] = 'The two passwords are different.'; }
        else {
            run("UPDATE tbl_user SET pass_hash = ? WHERE u_id = ?", [password_hash($new, PASSWORD_DEFAULT), $u_id]);
            session_regenerate_id(true);
            flash('ok', 'Your password is changed.');
            go('me.php');
        }
    }
}

$user = one("SELECT * FROM tbl_user WHERE u_id = ?", [$u_id]);
$sports = all("SELECT s.sp_id, s.sp_name, CASE WHEN us.u_id IS NULL THEN 0 ELSE 1 END AS mine
               FROM tbl_sport s LEFT JOIN tbl_user_sport us ON us.sp_id = s.sp_id AND us.u_id = ?
               ORDER BY s.sp_name", [$u_id]);
$fac = null;
if ($user['role'] === 'owner') {
    $fac = one("SELECT TOP 1 f_id, f_name FROM tbl_facility WHERE owner_id = ? ORDER BY f_id", [$u_id]);
}

function keep($form, $key, $saved)
{
    global $act;
    return $act === $form ? val($key) : h($saved);
}

$title = 'My account';
require 'header.php';
?>

<div class="wrap">
    <div class="head head__row">
        <div><h1><?= h($user['first_name']) ?> <em><?= h($user['last_name']) ?>.</em></h1>
            <p><?= $user['role'] === 'owner' ? 'Owner of ' . h($fac['f_name'] ?? '') : 'Player' . ($user['level'] ? ', ' . h(ucfirst($user['level'])) : '') ?> &middot; since <?= date('M Y', strtotime($user['made_on'])) ?></p></div>
        <?php if ($fac): ?><a class="btn" href="<?= link_to('owner_facility.php') ?>">Edit facility</a><?php endif; ?>
    </div>

    <div class="split split--even">
        <div>
            <form class="box" method="post" enctype="multipart/form-data">
                <?= csrf_input() ?><input type="hidden" name="act" value="photo">
                <h2>Photo</h2>
                <div style="display: flex; gap: 18px; align-items: center; margin-bottom: 14px;">
                    <?php if ($user['photo']): ?>
                        <img src="<?= link_to($user['photo']) ?>" alt="" style="width: 96px; height: 96px; object-fit: cover; border: var(--rule);">
                    <?php else: ?>
                        <span style="width: 96px; height: 96px; display: grid; place-items: center; border: var(--rule); font-size: 40px; font-weight: 700;"><?= h(mb_substr($user['first_name'], 0, 1)) ?></span>
                    <?php endif; ?>
                    <input class="in" style="height: auto; padding: 10px;" type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                </div>
                <?= err($errors, 'photo') ?>
                <div class="btns"><button class="btn btn--ink btn--sm" type="submit">Upload</button>
                    <?php if ($user['photo']): ?><button class="btn btn--sm" type="submit" name="remove" value="1">Remove photo</button><?php endif; ?></div>
            </form>

            <form class="box" method="post">
                <?= csrf_input() ?><input type="hidden" name="act" value="details">
                <h2>Details</h2>
                <div class="f-row">
                    <div class="f"><label for="first">First name</label><input class="in" id="first" name="first" maxlength="50" value="<?= keep('details', 'first', $user['first_name']) ?>"><?= err($errors, 'first') ?></div>
                    <div class="f"><label for="last">Last name</label><input class="in" id="last" name="last" maxlength="50" value="<?= keep('details', 'last', $user['last_name']) ?>"><?= err($errors, 'last') ?></div>
                </div>
                <div class="f"><label for="email">Email</label><input class="in" type="email" id="email" name="email" value="<?= keep('details', 'email', $user['email']) ?>"><?= err($errors, 'email') ?></div>
                <div class="f"><label for="phone">Mobile</label><input class="in" id="phone" name="phone" maxlength="20" value="<?= keep('details', 'phone', $user['phone']) ?>"><?= err($errors, 'phone') ?></div>
                <button class="btn btn--ink btn--sm" type="submit">Save details</button>
            </form>
        </div>
        <div>
            <?php if ($user['role'] === 'player'): ?>
                <form class="box" method="post">
                    <?= csrf_input() ?><input type="hidden" name="act" value="play">
                    <h2>How you play</h2>
                    <div class="f"><span class="lab">Level</span>
                        <div class="checks">
                            <?php foreach (['beginner', 'intermediate', 'advanced'] as $lv): ?>
                                <label class="check"><input type="radio" name="level" value="<?= $lv ?>" <?= $user['level'] === $lv ? 'checked' : '' ?>><span><?= ucfirst($lv) ?></span></label>
                            <?php endforeach; ?>
                        </div><?= err($errors, 'level') ?></div>
                    <div class="f"><span class="lab">Sports</span>
                        <div class="checks">
                            <?php foreach ($sports as $sp): ?>
                                <label class="check"><input type="checkbox" name="sp[]" value="<?= (int) $sp['sp_id'] ?>" <?= (int) $sp['mine'] === 1 ? 'checked' : '' ?>><span><?= h($sp['sp_name']) ?></span></label>
                            <?php endforeach; ?>
                        </div></div>
                    <button class="btn btn--ink btn--sm" type="submit">Save</button>
                </form>
            <?php endif; ?>

            <form class="box" method="post">
                <?= csrf_input() ?><input type="hidden" name="act" value="password">
                <h2>Password</h2>
                <div class="f"><label for="now">Current password</label><input class="in" type="password" id="now" name="now" autocomplete="current-password"><?= err($errors, 'now') ?></div>
                <div class="f-row">
                    <div class="f"><label for="new">New password</label><input class="in" type="password" id="new" name="new" autocomplete="new-password"><?= err($errors, 'new') ?></div>
                    <div class="f"><label for="new2">Again</label><input class="in" type="password" id="new2" name="new2" autocomplete="new-password"><?= err($errors, 'new2') ?></div>
                </div>
                <button class="btn btn--ink btn--sm" type="submit">Change password</button>
            </form>
        </div>
    </div>
</div>

<?php require 'footer.php'; ?>
