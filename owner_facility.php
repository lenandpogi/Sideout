<?php
require_once 'functions.php';

$fac = my_facility();
$f_id = (int) $fac['f_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'save') {
    csrf_ok();

    $f_name = post('f_name');
    $street = post('street');
    $city = post('city');
    $phone = post('phone');
    $about = post('about');
    $open = post('open_at');
    $close = post('close_at');
    if ($f_name === '' || mb_strlen($f_name) > 100) { $errors['f_name'] = 'Type the facility name.'; }
    if ($street === '' || mb_strlen($street) > 200) { $errors['street'] = 'Type the street.'; }
    if ($city === '' || mb_strlen($city) > 60) { $errors['city'] = 'Type the city.'; }
    if ($phone !== '' && !ok_phone($phone)) { $errors['phone'] = 'Digits, spaces and dashes only.'; }
    if (mb_strlen($about) > 1000) { $errors['about'] = 'Keep it under 1,000 characters.'; }
    if (!ok_time($open) || substr($open, 3) !== '00') { $errors['open_at'] = 'Choose an opening hour.'; }
    if (!ok_time($close) || substr($close, 3) !== '00') { $errors['close_at'] = 'Choose a closing hour.'; }
    elseif (!isset($errors['open_at']) && $close <= $open) { $errors['close_at'] = 'Closing must be after opening.'; }

    if (!isset($errors['open_at']) && !isset($errors['close_at'])) {
        $outside = one("SELECT COUNT(*) AS n FROM (
                            SELECT ri.start_at, ri.end_at FROM tbl_reserve_item ri JOIN tbl_court c ON c.c_id = ri.c_id
                            WHERE c.f_id = ? AND ri.status = 'booked' AND ri.res_date >= CAST(GETDATE() AS DATE)
                            UNION ALL SELECT m.start_at, m.end_at FROM tbl_match m WHERE m.f_id = ? AND m.status = 'open' AND m.m_date >= CAST(GETDATE() AS DATE)
                            UNION ALL SELECT cl.start_at, cl.end_at FROM tbl_closed cl JOIN tbl_court c ON c.c_id = cl.c_id WHERE c.f_id = ? AND cl.cl_date >= CAST(GETDATE() AS DATE)
                        ) AS planned WHERE start_at < ? OR end_at > ?", [$f_id, $f_id, $f_id, $open . ':00', $close . ':00']);
        if ((int) $outside['n'] > 0) {
            $errors['open_at'] = (int) $outside['n'] . ' booking(s), match(es) or closed hours coming up are outside these hours.';
        }
    }

    $photo = $fac['photo'];
    $new_pic = null;
    if (count($errors) === 0) {
        $up = save_pic('photo');
        if ($up['error'] !== '') {
            $errors['photo'] = $up['error'];
        } elseif ($up['path'] !== null) {
            $new_pic = $up['path'];
            $photo = $new_pic;
        } elseif (post('remove_photo') === '1') {
            $photo = null;
        }
    }
    if (count($errors) === 0) {
        run("UPDATE tbl_facility SET f_name = ?, street = ?, city = ?, phone = ?, about = ?, open_at = ?, close_at = ?, photo = ? WHERE f_id = ?",
            [$f_name, $street, $city, $phone === '' ? null : $phone, $about === '' ? null : $about, $open, $close, $photo, $f_id]);
        if ($photo !== $fac['photo']) {
            drop_pic($fac['photo']);
        }
        flash('ok', 'Your facility is saved.');
        go('owner_facility.php');
    }
}

$hours = [];
for ($hour = 0; $hour <= 23; $hour++) {
    $hours[sprintf('%02d:00', $hour)] = date('g A', mktime($hour, 0));
}

$title = 'Facility';
$here = 'me.php';
require 'header.php';
?>

<div class="wrap">
    <div class="head head__row"><div><h1>Your <em>facility.</em></h1><p>What players see on the facility page.</p></div>
        <a class="btn" href="<?= link_to('facility.php?f=' . $f_id) ?>">See it</a></div>
    <form class="split" method="post" enctype="multipart/form-data" style="grid-template-columns: 340px minmax(0, 1fr);">
        <?= csrf_input() ?><input type="hidden" name="act" value="save">
        <div class="box">
            <h2>Photo</h2>
            <img src="<?= h(pic($fac['photo'])) ?>" alt="" style="width: 100%; aspect-ratio: 1; object-fit: cover; border: var(--rule); filter: grayscale(1); margin-bottom: 14px;">
            <div class="f"><label for="photo">New photo</label><input class="in" style="height: auto; padding: 10px;" type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp"><?= err($errors, 'photo') ?></div>
            <?php if ($fac['photo']): ?><label class="check"><input type="checkbox" name="remove_photo" value="1"><span>Remove photo</span></label><?php endif; ?>
        </div>
        <div class="box">
            <h2>Details</h2>
            <div class="f"><label for="f_name">Name</label><input class="in" id="f_name" name="f_name" maxlength="100" value="<?= val('f_name', $fac['f_name']) ?>"><?= err($errors, 'f_name') ?></div>
            <div class="f-row">
                <div class="f"><label for="street">Street</label><input class="in" id="street" name="street" maxlength="200" value="<?= val('street', $fac['street']) ?>"><?= err($errors, 'street') ?></div>
                <div class="f"><label for="city">City</label><input class="in" id="city" name="city" maxlength="60" value="<?= val('city', $fac['city']) ?>"><?= err($errors, 'city') ?></div>
            </div>
            <div class="f-row">
                <div class="f"><label for="open_at">Opens</label><select class="in" id="open_at" name="open_at"><?php foreach ($hours as $v => $t): ?><option value="<?= $v ?>" <?= (post('open_at') !== '' ? post('open_at') : substr($fac['open_at'], 0, 5)) === $v ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select><?= err($errors, 'open_at') ?></div>
                <div class="f"><label for="close_at">Closes</label><select class="in" id="close_at" name="close_at"><?php foreach ($hours as $v => $t): ?><option value="<?= $v ?>" <?= (post('close_at') !== '' ? post('close_at') : substr($fac['close_at'], 0, 5)) === $v ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select><?= err($errors, 'close_at') ?></div>
            </div>
            <div class="f"><label for="phone">Phone</label><input class="in" id="phone" name="phone" maxlength="20" value="<?= val('phone', $fac['phone']) ?>"><?= err($errors, 'phone') ?></div>
            <div class="f"><label for="about">About</label><textarea class="in" id="about" name="about" maxlength="1000"><?= val('about', $fac['about']) ?></textarea><?= err($errors, 'about') ?></div>
            <button class="btn btn--hot" type="submit">Save facility</button>
        </div>
    </form>
</div>

<?php require 'footer.php'; ?>
