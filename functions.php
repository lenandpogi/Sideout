<?php

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

const BOOK_DAYS    = 28;
const CART_MAX     = 12;
const CANCEL_HOURS = 3;
const MAX_SPOTS    = 4;
const LEAVE_HOURS  = 3;
const OWNER_DAYS   = 120;

function run($q, $p = [])
{
    global $db;
    $res = sqlsrv_query($db, $q, $p);
    if ($res === false) {
        db_fail();
    }
    return $res;
}

function one($q, $p = [])
{
    $res = run($q, $p);
    $row = sqlsrv_fetch_array($res, SQLSRV_FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    return $row;
}

function all($q, $p = [])
{
    $res = run($q, $p);
    $rows = [];
    while ($row = sqlsrv_fetch_array($res, SQLSRV_FETCH_ASSOC)) {
        $rows[] = $row;
    }
    return $rows;
}

function add_row($q, $p = [])
{
    $res = run($q . "; SELECT SCOPE_IDENTITY() AS new_id;", $p);
    sqlsrv_next_result($res);
    $row = sqlsrv_fetch_array($res, SQLSRV_FETCH_ASSOC);
    return (int) $row['new_id'];
}

function try_run($q, $p = [])
{
    global $db;
    return sqlsrv_query($db, $q, $p);
}

function was_duplicate()
{
    $errors = sqlsrv_errors();
    return ($errors[0]['SQLSTATE'] ?? '') === '23000';
}

function begin()
{
    global $db;
    if (sqlsrv_begin_transaction($db) === false) {
        db_fail();
    }
    $GLOBALS['in_transaction'] = true;
}
function commit()
{
    global $db;
    if (sqlsrv_commit($db) === false) {
        db_fail();
    }
    $GLOBALS['in_transaction'] = false;
}
function rollback()
{
    global $db;
    sqlsrv_rollback($db);
    $GLOBALS['in_transaction'] = false;
}

function db_fail()
{
    if (!empty($GLOBALS['in_transaction'])) {
        rollback();
    }
    error_log('Side Out database error: ' . print_r(sqlsrv_errors(), true));
    http_response_code(500);
    die('Something went wrong on our side. Please try again.');
}

function h($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function base_path()
{
    $root = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $here = str_replace('\\', '/', __DIR__);
    if ($root !== '' && stripos($here, $root) === 0) {
        return rtrim(substr($here, strlen($root)), '/') . '/';
    }
    return '/';
}

function link_to($path)
{
    return base_path() . ltrim($path, '/');
}

function go($path)
{
    header('Location: ' . link_to($path));
    exit();
}

function money($amount)
{
    $amount = (float) $amount;
    if ($amount == floor($amount)) {
        return '₱' . number_format($amount);
    }
    return '₱' . number_format($amount, 2);
}

function t12($time)
{
    return date('g:i A', strtotime($time));
}

function hr($time)
{
    $stamp = strtotime($time);
    return date('i', $stamp) === '00' ? date('g A', $stamp) : date('g:i A', $stamp);
}

function day_name($date, $format = 'D, M j')
{
    if ($date === date('Y-m-d')) {
        return 'Today';
    }
    if ($date === date('Y-m-d', strtotime('+1 day'))) {
        return 'Tomorrow';
    }
    return date($format, strtotime($date));
}

function level_name($level)
{
    if ($level === 'open' || $level === null || $level === '') {
        return 'Open to all';
    }
    return ucfirst($level);
}

function pic($path)
{
    return link_to($path ? $path : 'images/court-default.jpg');
}

function flash($kind, $text)
{
    $_SESSION['flash'][] = ['kind' => $kind, 'text' => $text];
}

function take_flash()
{
    $list = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $list;
}

function post($key)
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function get($key)
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function csrf_input()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}

function csrf_ok()
{
    $sent = $_POST['csrf'] ?? '';
    if (empty($_SESSION['csrf']) || !is_string($sent) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        die('This form has expired. Please go back, reload the page and try again.');
    }
}

function val($key, $default = '')
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$key]) && is_string($_POST[$key])) {
        return h($_POST[$key]);
    }
    return h($default);
}

function err($errors, $key)
{
    return isset($errors[$key]) ? '<p class="f-err">' . h($errors[$key]) . '</p>' : '';
}

function ok_date($text)
{
    if (!is_string($text) || strlen($text) !== 10 || $text[4] !== '-' || $text[7] !== '-') {
        return false;
    }
    $y = substr($text, 0, 4);
    $m = substr($text, 5, 2);
    $d = substr($text, 8, 2);
    return ctype_digit($y) && ctype_digit($m) && ctype_digit($d) && checkdate((int) $m, (int) $d, (int) $y);
}

function ok_time($text)
{
    return is_string($text) && strlen($text) === 5 && $text[2] === ':' && ctype_digit(substr($text, 0, 2))
        && ctype_digit(substr($text, 3, 2)) && (int) substr($text, 0, 2) <= 23 && (int) substr($text, 3, 2) <= 59;
}

function ok_email($text)
{
    return filter_var($text, FILTER_VALIDATE_EMAIL) !== false && strlen($text) <= 150;
}

function ok_phone($text)
{
    if (strlen($text) < 7 || strlen($text) > 20) {
        return false;
    }
    for ($i = 0; $i < strlen($text); $i++) {
        $c = $text[$i];
        if (!ctype_digit($c) && $c !== ' ' && $c !== '-' && !($c === '+' && $i === 0)) {
            return false;
        }
    }
    return true;
}

function me()
{
    return $_SESSION['me'] ?? null;
}

function sign_in($user)
{
    session_regenerate_id(true);
    $_SESSION['me'] = [
        'id'    => (int) $user['u_id'],
        'first' => $user['first_name'],
        'name'  => $user['first_name'] . ' ' . $user['last_name'],
        'email' => $user['email'],
        'role'  => $user['role'],
        'photo' => $user['photo'],
    ];
}

function sign_out()
{
    $_SESSION = [];
    session_regenerate_id(true);
}

function home_of($role)
{
    return $role === 'owner' ? 'owner_home.php' : 'player_upcoming.php';
}

function need_login()
{
    if (me() === null) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $query = $_SERVER['QUERY_STRING'] ?? '';
            $_SESSION['after_signin'] = basename($_SERVER['SCRIPT_NAME']) . ($query !== '' ? '?' . $query : '');
        }
        flash('bad', 'Please sign in first.');
        go('signin.php');
    }
}

function need_role($role)
{
    need_login();
    if (me()['role'] !== $role) {
        flash('bad', 'That page is not for your account.');
        go(home_of(me()['role']));
    }
}

function my_facility()
{
    need_role('owner');
    $fac = one("SELECT TOP 1 * FROM tbl_facility WHERE owner_id = ? ORDER BY f_id", [me()['id']]);
    if ($fac === null) {
        die('This owner account has no facility.');
    }
    return $fac;
}

function save_pic($field)
{
    $file = $_FILES[$field] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['path' => null, 'error' => ''];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['path' => null, 'error' => 'The upload did not work. Try again.'];
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        return ['path' => null, 'error' => 'The photo must be 5 MB or smaller.'];
    }
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $real = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($types[$real]) || @getimagesize($file['tmp_name']) === false) {
        return ['path' => null, 'error' => 'Choose a JPG, PNG or WebP photo.'];
    }
    $path = 'uploads/' . bin2hex(random_bytes(12)) . '.' . $types[$real];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $path)) {
        return ['path' => null, 'error' => 'The photo could not be saved.'];
    }
    return ['path' => $path, 'error' => ''];
}

function drop_pic($path)
{
    if ($path && substr($path, 0, 8) === 'uploads/' && is_file(__DIR__ . '/' . $path)) {
        unlink(__DIR__ . '/' . $path);
    }
}

function day_busy($f_id, $date, $skip_m = 0)
{
    $q = "SELECT ri.c_id, ri.start_at, ri.end_at, 'booked' AS kind, CAST(N'Booked' AS NVARCHAR(120)) AS label
          FROM tbl_reserve_item ri JOIN tbl_court c ON c.c_id = ri.c_id
          WHERE c.f_id = ? AND ri.res_date = ? AND ri.status = 'booked'
          UNION ALL
          SELECT cl.c_id, cl.start_at, cl.end_at, 'closed', N'Closed: ' + cl.note
          FROM tbl_closed cl JOIN tbl_court c ON c.c_id = cl.c_id
          WHERE c.f_id = ? AND cl.cl_date = ?
          UNION ALL
          SELECT mc.c_id, m.start_at, m.end_at, 'match', N'Match: ' + m.title
          FROM tbl_match m JOIN tbl_match_court mc ON mc.m_id = m.m_id
          WHERE m.f_id = ? AND m.m_date = ? AND m.status = 'open' AND m.m_id <> ?";
    $busy = [];
    foreach (all($q, [$f_id, $date, $f_id, $date, $f_id, $date, $skip_m]) as $row) {
        $from = (int) substr($row['start_at'], 0, 2);
        $to   = (int) substr($row['end_at'], 0, 2);
        if (substr($row['end_at'], 3, 2) !== '00') {
            $to++;
        }
        for ($hour = $from; $hour < $to; $hour++) {
            $busy[$row['c_id']][$hour] = ['kind' => $row['kind'], 'label' => $row['label']];
        }
    }
    return $busy;
}

function court_taken($c_id, $date, $start, $end, $lock, $skip_m = 0)
{
    $hint = $lock ? 'WITH (UPDLOCK, HOLDLOCK)' : '';
    $row = one("SELECT TOP 1 start_at, end_at FROM tbl_reserve_item $hint
                WHERE c_id = ? AND res_date = ? AND status = 'booked' AND start_at < ? AND end_at > ?", [$c_id, $date, $end, $start]);
    if ($row) {
        return 'booked ' . hr($row['start_at']) . ' - ' . hr($row['end_at']);
    }
    $row = one("SELECT TOP 1 start_at, end_at, note FROM tbl_closed $hint
                WHERE c_id = ? AND cl_date = ? AND start_at < ? AND end_at > ?", [$c_id, $date, $end, $start]);
    if ($row) {
        return 'closed (' . $row['note'] . ') ' . hr($row['start_at']) . ' - ' . hr($row['end_at']);
    }
    $row = one("SELECT TOP 1 m.start_at, m.end_at, m.title FROM tbl_match m $hint
                JOIN tbl_match_court mc $hint ON mc.m_id = m.m_id
                WHERE mc.c_id = ? AND m.m_date = ? AND m.status = 'open' AND m.m_id <> ? AND m.start_at < ? AND m.end_at > ?",
               [$c_id, $date, $skip_m, $end, $start]);
    if ($row) {
        return 'match "' . $row['title'] . '" ' . hr($row['start_at']) . ' - ' . hr($row['end_at']);
    }
    return '';
}

function make_ref($letter)
{
    return 'SO-' . $letter . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function res_state($status, $date, $end)
{
    if ($status === 'cancelled') {
        return 'Cancelled';
    }
    return ($date . ' ' . $end <= date('Y-m-d H:i:s')) ? 'Played' : 'Upcoming';
}

function match_state($player_status, $match_status, $date, $end)
{
    if ($player_status === 'out') {
        return 'Left';
    }
    if ($match_status === 'cancelled') {
        return 'Cancelled';
    }
    return ($date . ' ' . $end <= date('Y-m-d H:i:s')) ? 'Played' : 'Going';
}

function read_match_form($fac, $courts_by_id, $p)
{
    $errors = [];
    $d = [
        'title' => post('title'), 'level' => post('level'), 'fee' => post('fee'), 'slots' => post('slots'), 'notes' => post('notes'),
        'sp_id' => 0, 'date' => $p['d'], 'start' => sprintf('%02d:00:00', $p['from']), 'end' => sprintf('%02d:00:00', $p['to']),
        'court_ids' => $p['courts'],
    ];
    if (mb_strlen($d['title']) < 3 || mb_strlen($d['title']) > 100) { $errors['title'] = 'Give it a title (3 to 100 characters).'; }
    if (!in_array($d['level'], ['open', 'beginner', 'intermediate', 'advanced'])) { $errors['level'] = 'Choose a level.'; }
    if (!is_numeric($d['fee']) || (float) $d['fee'] < 0 || (float) $d['fee'] > 10000) { $errors['fee'] = 'A price from 0 to 10,000.'; }
    if (!ctype_digit($d['slots']) || (int) $d['slots'] < 1 || (int) $d['slots'] > 100) { $errors['slots'] = '1 to 100 spots.'; }
    if (mb_strlen($d['notes']) > 1000) { $errors['notes'] = 'Keep it under 1,000 characters.'; }

    if (count($p['courts']) === 0) {
        $errors['pick'] = 'Pick the courts and hours on the grid first.';
    } else {
        foreach ($p['courts'] as $c_id) {
            if (!isset($courts_by_id[$c_id])) {
                $errors['pick'] = 'One of the picked courts is closed for booking now. Pick again.';
            } elseif ($d['sp_id'] === 0) {
                $d['sp_id'] = (int) $courts_by_id[$c_id]['sp_id'];
            } elseif ($d['sp_id'] !== (int) $courts_by_id[$c_id]['sp_id']) {
                $errors['pick'] = 'A match uses courts of one sport.';
            }
        }
        if ($p['d'] < date('Y-m-d') || ($p['d'] === date('Y-m-d') && $d['start'] <= date('H:i:s'))) {
            $errors['pick'] = 'That time has already started. Pick a later hour.';
        }
    }
    return [$errors, $d];
}

function save_match($fac, $d, $m_id, &$saved_id)
{
    begin();
    if ($m_id > 0) {
        $old = one("SELECT m_date, start_at, status FROM tbl_match WITH (UPDLOCK, ROWLOCK) WHERE m_id = ? AND f_id = ?", [$m_id, $fac['f_id']]);
        if ($old === null || $old['status'] !== 'open' || strtotime($old['m_date'] . ' ' . $old['start_at']) <= time()) {
            rollback();
            return 'Only open matches that have not started can be changed.';
        }
        $taken = one("SELECT COALESCE(SUM(spots), 0) AS n FROM tbl_match_player WHERE m_id = ? AND status = 'in'", [$m_id]);
        if ((int) $d['slots'] < (int) $taken['n']) {
            rollback();
            return (int) $taken['n'] . ' spots are already taken, so the match needs at least that many.';
        }
    }
    $clashes = [];
    foreach ($d['court_ids'] as $c_id) {
        $why = court_taken($c_id, $d['date'], $d['start'], $d['end'], true, $m_id);
        if ($why !== '') {
            $name = one("SELECT c_name FROM tbl_court WHERE c_id = ?", [$c_id]);
            $clashes[] = $name['c_name'] . ' is ' . $why;
        }
    }
    if (count($clashes) > 0) {
        rollback();
        return 'Not saved: ' . implode('; ', $clashes) . '.';
    }
    $notes = $d['notes'] === '' ? null : $d['notes'];
    if ($m_id > 0) {
        run("UPDATE tbl_match SET sp_id = ?, title = ?, notes = ?, level = ?, m_date = ?, start_at = ?, end_at = ?, fee = ?, slots = ? WHERE m_id = ?",
            [$d['sp_id'], $d['title'], $notes, $d['level'], $d['date'], $d['start'], $d['end'], (float) $d['fee'], (int) $d['slots'], $m_id]);
        run("DELETE FROM tbl_match_court WHERE m_id = ?", [$m_id]);
    } else {
        $m_id = add_row("INSERT INTO tbl_match (f_id, sp_id, title, notes, level, m_date, start_at, end_at, fee, slots) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        [$fac['f_id'], $d['sp_id'], $d['title'], $notes, $d['level'], $d['date'], $d['start'], $d['end'], (float) $d['fee'], (int) $d['slots']]);
    }
    foreach ($d['court_ids'] as $c_id) {
        run("INSERT INTO tbl_match_court (m_id, c_id) VALUES (?, ?)", [$m_id, $c_id]);
    }
    commit();
    $saved_id = $m_id;
    return '';
}

function match_fields($v, $errors)
{
    ?>
    <div class="f"><label for="title">Title</label><input class="in <?= isset($errors['title']) ? 'bad' : '' ?>" id="title" name="title" maxlength="100" value="<?= h($v['title']) ?>" placeholder="Friday Night Rally"><?= err($errors, 'title') ?></div>
    <div class="f"><label for="level">Level</label><select class="in <?= isset($errors['level']) ? 'bad' : '' ?>" id="level" name="level"><?php foreach (['open', 'beginner', 'intermediate', 'advanced'] as $lv): ?><option value="<?= $lv ?>" <?= $v['level'] === $lv ? 'selected' : '' ?>><?= level_name($lv) ?></option><?php endforeach; ?></select><?= err($errors, 'level') ?></div>
    <div class="f-row">
        <div class="f"><label for="fee">Price per spot (₱)</label><input class="in <?= isset($errors['fee']) ? 'bad' : '' ?>" id="fee" name="fee" inputmode="decimal" value="<?= h($v['fee']) ?>"><?= err($errors, 'fee') ?></div>
        <div class="f"><label for="slots">Spots</label><input class="in <?= isset($errors['slots']) ? 'bad' : '' ?>" type="number" min="1" max="100" id="slots" name="slots" value="<?= h($v['slots']) ?>"><?= err($errors, 'slots') ?></div>
    </div>
    <div class="f"><label for="notes">Notes <span class="muted">(optional)</span></label><textarea class="in" id="notes" name="notes" maxlength="1000"><?= h($v['notes']) ?></textarea><?= err($errors, 'notes') ?></div>
    <?php
}

function pick_get($key)
{
    if (isset($_SESSION['pick'][$key])) {
        return $_SESSION['pick'][$key];
    }
    return ['d' => '', 'courts' => [], 'from' => 0, 'to' => 0, 'form' => []];
}

function pick_put($key, $p)
{
    $_SESSION['pick'][$key] = $p;
}

function pick_drop($key)
{
    unset($_SESSION['pick'][$key]);
}

function pick_problem($p, $courts_by_id, $skip_m)
{
    if (count($p['courts']) === 0) {
        return '';
    }
    $start = sprintf('%02d:00:00', $p['from']);
    if ($p['d'] < date('Y-m-d') || ($p['d'] === date('Y-m-d') && $start <= date('H:i:s'))) {
        return 'that time has already started';
    }
    foreach ($p['courts'] as $c_id) {
        $why = court_taken($c_id, $p['d'], $start, sprintf('%02d:00:00', $p['to']), false, $skip_m);
        if ($why !== '') {
            return $courts_by_id[$c_id]['c_name'] . ' is ' . $why;
        }
    }
    return '';
}

function pick_click($p, $c_id, $hour, $fac, $courts_by_id, $one_sport, $skip_m)
{
    if (!isset($courts_by_id[$c_id])) {
        return [$p, 'That court is not open.'];
    }
    if ($hour < (int) substr($fac['open_at'], 0, 2) || $hour >= (int) substr($fac['close_at'], 0, 2)) {
        return [$p, 'That hour is outside opening hours.'];
    }
    $new = $p;
    $picked = in_array($c_id, $p['courts']);

    if (count($p['courts']) === 0) {
        $new['courts'] = [$c_id];
        $new['from'] = $hour;
        $new['to'] = $hour + 1;
    }
    elseif ($picked && $hour >= $p['from'] && $hour < $p['to']) {
        if ($p['to'] - $p['from'] === 1) {
            $new['courts'] = [];
            foreach ($p['courts'] as $id) {
                if ($id !== $c_id) {
                    $new['courts'][] = $id;
                }
            }
        } elseif ($hour === $p['from']) {
            $new['from']++;
        } elseif ($hour === $p['to'] - 1) {
            $new['to']--;
        } else {
            $new['to'] = $hour + 1;
        }
        return [$new, ''];
    }
    elseif (!$picked) {
        $first = $courts_by_id[$p['courts'][0]];
        if ($one_sport && (int) $first['sp_id'] !== (int) $courts_by_id[$c_id]['sp_id']) {
            return [$p, 'A match uses courts of one sport (' . $first['sp_name'] . ' here).'];
        }
        $new['courts'][] = $c_id;
    }
    else {
        $new['from'] = min($p['from'], $hour);
        $new['to'] = max($p['to'], $hour + 1);
    }

    $why = pick_problem($new, $courts_by_id, $skip_m);
    if ($why !== '') {
        return [$p, 'Can\'t pick that: ' . $why . '.'];
    }
    return [$new, ''];
}

function pick_buttons($p, $day, $fac, $courts_by_id, $one_sport, $skip_m)
{
    $first = date('Y-m-d');
    $last = date('Y-m-d', strtotime('+' . OWNER_DAYS . ' days'));

    $to_day = post('go');
    if ($to_day === '' && post('act') === 'jump') {
        $to_day = post('jump');
    }
    if ($to_day !== '') {
        if (!ok_date($to_day) || $to_day < $first || $to_day > $last) {
            flash('bad', 'Choose a day from today to ' . date('M j', strtotime($last)) . '.');
            return [$p, $day];
        }
        $moved = $p;
        $moved['d'] = $to_day;
        $why = pick_problem($moved, $courts_by_id, $skip_m);
        if ($why !== '') {
            $moved['courts'] = [];
            flash('bad', 'Your pick did not fit on ' . date('D, M j', strtotime($to_day)) . ' (' . $why . '). Pick again.');
        }
        return [$moved, $to_day];
    }

    if (post('cell') !== '') {
        $cell = explode(':', post('cell'));
        if ($p['d'] !== $day) {
            $p['courts'] = [];
            $p['d'] = $day;
        }
        $result = pick_click($p, (int) ($cell[0] ?? 0), (int) ($cell[1] ?? -1), $fac, $courts_by_id, $one_sport, $skip_m);
        if ($result[1] !== '') {
            flash('bad', $result[1]);
        }
        return [$result[0], $day];
    }

    if (post('unpick') !== '') {
        $keep = [];
        foreach ($p['courts'] as $id) {
            if ($id !== (int) post('unpick')) {
                $keep[] = $id;
            }
        }
        $p['courts'] = $keep;
        return [$p, $day];
    }

    if (post('act') === 'clear') {
        $p['courts'] = [];
        return [$p, $day];
    }
    return null;
}

function pick_board($fac, $courts, $day, $busy, $p, $word)
{
    $today = date('Y-m-d');
    $last_day = date('Y-m-d', strtotime('+' . OWNER_DAYS . ' days'));
    $open_h = (int) substr($fac['open_at'], 0, 2);
    $close_h = (int) substr($fac['close_at'], 0, 2);

    $week_no = (int) floor((strtotime($day) - strtotime($today)) / 86400 / 7);
    $week_start = date('Y-m-d', strtotime($today . ' +' . ($week_no * 7) . ' days'));
    $week = [];
    for ($i = 0; $i < 7; $i++) {
        $d = date('Y-m-d', strtotime($week_start . ' +' . $i . ' days'));
        if ($d > $last_day) {
            break;
        }
        $taken = 0;
        foreach (day_busy($fac['f_id'], $d) as $hours) {
            $taken += count($hours);
        }
        $week[$d] = max(0, ($close_h - $open_h) * count($courts) - $taken);
    }
    $now_h = (int) date('G');
    $is_mine = $p['d'] === $day;
    ?>
    <div class="week-nav">
        <?php if ($week_no > 0): ?><button class="linkish" type="submit" name="go" value="<?= date('Y-m-d', strtotime($week_start . ' -7 days')) ?>">&larr; Earlier week</button><?php else: ?><span></span><?php endif; ?>
        <span class="week-nav__jump">
            <label class="visually-hidden" for="jump">Go to a day</label>
            <input class="in in--sm" type="date" id="jump" name="jump" value="<?= h($day) ?>" min="<?= $today ?>" max="<?= $last_day ?>">
            <button class="btn btn--sm" type="submit" name="act" value="jump">Go</button>
        </span>
        <?php if (date('Y-m-d', strtotime($week_start . ' +7 days')) <= $last_day): ?><button class="linkish" type="submit" name="go" value="<?= date('Y-m-d', strtotime($week_start . ' +7 days')) ?>">Next week &rarr;</button><?php else: ?><span></span><?php endif; ?>
    </div>
    <div class="week" role="group" aria-label="Day">
        <?php foreach ($week as $d => $free): ?>
            <button type="submit" name="go" value="<?= $d ?>" class="<?= $d === $day ? 'on' : '' ?> <?= $free === 0 ? 'full' : '' ?>">
                <small><?= $d === $today ? 'Today' : date('D', strtotime($d)) ?></small>
                <b><?= date('j', strtotime($d)) ?></b>
                <small><?= $free === 0 ? 'Full' : $free . ' free' ?></small>
            </button>
        <?php endforeach; ?>
    </div>

    <h2 style="font-size: 28px; letter-spacing: -.03em; margin-bottom: 12px;"><?= date('l, F j', strtotime($day)) ?></h2>
    <div class="grid-wrap">
        <table class="grid">
            <thead><tr><th></th>
                <?php foreach ($courts as $c): ?><th><?= h($c['c_name']) ?><small><?= h($c['sp_name']) ?></small></th><?php endforeach; ?>
            </tr></thead>
            <tbody>
                <?php for ($hour = $open_h; $hour < $close_h; $hour++): ?>
                    <tr>
                        <th><?= date('g A', mktime($hour, 0)) ?></th>
                        <?php foreach ($courts as $c):
                            $c_id = (int) $c['c_id'];
                            $label = h($c['c_name']) . ', ' . date('g A', mktime($hour, 0));
                        ?>
                            <td>
                                <?php if ($is_mine && in_array($c_id, $p['courts']) && $hour >= $p['from'] && $hour < $p['to']): ?>
                                    <button class="cell cell--mine" name="cell" value="<?= $c_id . ':' . $hour ?>" title="<?= $label ?>: picked. Click to make the block smaller"><?= h($word) ?></button>
                                <?php elseif ($day === $today && $hour <= $now_h): ?>
                                    <span class="cell cell--past" title="Already started"></span>
                                <?php elseif (isset($busy[$c_id][$hour])): ?>
                                    <span class="cell cell--<?= h($busy[$c_id][$hour]['kind']) ?>" title="<?= h($busy[$c_id][$hour]['label']) ?>"><?= $busy[$c_id][$hour]['kind'] === 'booked' ? 'Booked' : ($busy[$c_id][$hour]['kind'] === 'closed' ? 'Closed' : 'Match') ?></span>
                                <?php else: ?>
                                    <button class="cell cell--free" name="cell" value="<?= $c_id . ':' . $hour ?>" title="<?= $label ?>: pick"><span>+ Pick</span></button>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
    <div class="legend">
        <span><i style="background: var(--paper);"></i>Free</span><span><i style="background: var(--hot);"></i><?= h($word) ?></span>
        <span><i style="background: var(--ink);"></i>Booked</span><span><i style="background: var(--soft);"></i>Match</span><span><i style="background: var(--hot-soft);"></i>Closed</span>
    </div>
    <?php
}

function pick_summary($p, $day, $courts_by_id)
{
    if ($p['d'] !== $day || count($p['courts']) === 0) {
        echo '<p class="muted pick-help">Click a free cell to pick a court and hour. Click more hours of that court to stretch the time, and a picked hour to make it shorter. Click any cell of another court to add that court with the same hours.</p>';
        return;
    }
    $hours = $p['to'] - $p['from'];
    ?>
    <p class="pick-when"><b><?= date('D, M j', strtotime($p['d'])) ?></b>, <?= date('g A', mktime($p['from'], 0)) ?> - <?= date('g A', mktime($p['to'], 0)) ?> <span class="muted">(<?= $hours ?> hour<?= $hours === 1 ? '' : 's' ?>)</span></p>
    <ul class="cart-list">
        <?php foreach ($p['courts'] as $c_id): ?>
            <li><span><b><?= h($courts_by_id[$c_id]['c_name']) ?></b> <span class="muted"><?= h($courts_by_id[$c_id]['sp_name']) ?></span></span>
                <button class="linkish linkish--bad" type="submit" name="unpick" value="<?= $c_id ?>">Remove</button></li>
        <?php endforeach; ?>
    </ul>
    <p style="margin: -4px 0 16px;"><button class="linkish" type="submit" name="act" value="clear">Start again</button></p>
    <?php
}
