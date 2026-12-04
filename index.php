<?php
require __DIR__ . '/lib.php';
require __DIR__ . '/views.php';
require __DIR__ . '/admin.php';
require __DIR__ . '/customer.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
start_session();
db();
$p = isset($_GET['p']) && is_string($_GET['p']) ? $_GET['p'] : 'home';
$u = user();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($isPost) {
    if (!$_POST && !empty($_SERVER['CONTENT_LENGTH'])) { flash('الملف أكبر من الحد المسموح في الاستضافة.', 'err'); go($u ? 'home' : 'login'); }
    if (!hash_equals($_SESSION['csrf'], post('csrf'))) { flash('انتهت صلاحية الصفحة، أعد المحاولة.', 'err'); go($u ? 'home' : 'login'); }
}

if ($p === 'login') {
    if ($u) go('home');
    $err = '';
    if ($isPost) {
        $name = post('username');
        $key = ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . strtolower($name);
        q('DELETE FROM attempts WHERE at < ?', [time() - 900]);
        if (q('SELECT COUNT(*) FROM attempts WHERE k=?', [$key])->fetchColumn() >= 8) {
            $err = 'محاولات كثيرة. انتظر ربع ساعة.';
        } else {
            $row = q('SELECT * FROM users WHERE username=? AND active=1', [$name])->fetch();
            if ($row && password_verify($_POST['password'] ?? '', $row['pass'])) {
                session_regenerate_id(true);
                $_SESSION['uid'] = $row['id']; $_SESSION['ph'] = sha1($row['pass']);
                q('DELETE FROM attempts WHERE k=?', [$key]);
                go('home');
            }
            q('INSERT INTO attempts VALUES(?,?)', [$key, time()]);
            $err = 'اسم المستخدم أو كلمة السر غير صحيحة.';
        }
    }
    view_login($err); exit;
}
if (!$u) go('login');

if ($p === 'logout' && $isPost) { $_SESSION = []; session_destroy(); header('Location: ' . url('login')); exit; }

if ($p === 'img') {
    $f = basename((string)($_GET['f'] ?? ''));
    if ($u['role'] !== 'admin' && !customer_can_see_image((int)$u['id'], $f)) { http_response_code(404); exit; }
    $path = IMG_DIR . '/' . $f;
    if (!preg_match('/^[a-f0-9]{24}\.(jpg|png|webp)$/', $f) || !is_file($path)) { http_response_code(404); exit; }
    header('Content-Type: ' . (substr($f, -3) === 'jpg' ? 'image/jpeg' : 'image/' . substr($f, strrpos($f, '.') + 1)));
    header('Content-Length: ' . filesize($path));
    header_remove('Pragma'); header_remove('Expires');
    header('Cache-Control: private, max-age=86400');
    readfile($path); exit;
}

// تغيير كلمة السر (إجباري للمدير في أول دخول)
if ($p === 'password' || ($u['role'] === 'admin' && $u['must_change'])) {
    $err = '';
    if ($isPost && $p === 'password') {
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify((string)($_POST['old'] ?? ''), $u['pass'])) $err = 'كلمة السر الحالية غير صحيحة.';
        elseif (strlen($new) < 8) $err = 'كلمة السر الجديدة: 8 أحرف على الأقل.';
        elseif ($new !== (string)($_POST['again'] ?? '')) $err = 'كلمتا السر غير متطابقتين.';
        elseif ($new === (string)$_POST['old']) $err = 'اختر كلمة سر مختلفة.';
        else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            q('UPDATE users SET pass=?, must_change=0 WHERE id=?', [$hash, $u['id']]);
            $_SESSION['ph'] = sha1($hash);
            flash('تم تغيير كلمة السر.'); go('home');
        }
    }
    view_password($u, $err); exit;
}

if ($u['role'] === 'admin') admin_route($u, $p, $isPost);
else customer_route($u, $p);
