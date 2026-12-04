<?php
// الأساس: قاعدة البيانات، الجلسات، الحماية، الصور
const DATA_DIR = __DIR__ . '/data';
const IMG_DIR  = DATA_DIR . '/images';
const ADMIN_USER = 'admin';
const ADMIN_FIRST_PASS = 'Ktlg-7fq2-Mx9d';

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(IMG_DIR) && !@mkdir(IMG_DIR, 0755, true)) exit('تعذر الكتابة في مجلد data — أعطه صلاحية الكتابة.');
    // اسم عشوائي لقاعدة البيانات حتى لا يمكن تخمينه وتنزيله
    $cfg = DATA_DIR . '/config.php';
    if (!is_file($cfg)) {
        $h = @fopen($cfg, 'x');
        if ($h) { fwrite($h, "<?php return 'db_" . bin2hex(random_bytes(12)) . ".sqlite';\n"); fclose($h); }
    }
    $pdo = new PDO('sqlite:' . DATA_DIR . '/' . (require $cfg), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000');
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, username TEXT NOT NULL UNIQUE COLLATE NOCASE,
        pass TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'customer', active INTEGER NOT NULL DEFAULT 1, must_change INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS brands(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, image TEXT);
    CREATE TABLE IF NOT EXISTS categories(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, image TEXT);
    CREATE TABLE IF NOT EXISTS products(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, image TEXT, carton_qty INTEGER NOT NULL,
        brand_id INTEGER NOT NULL REFERENCES brands(id));
    CREATE TABLE IF NOT EXISTS product_category(product_id INTEGER REFERENCES products(id) ON DELETE CASCADE,
        category_id INTEGER REFERENCES categories(id) ON DELETE CASCADE, PRIMARY KEY(product_id, category_id));
    CREATE TABLE IF NOT EXISTS user_product(user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
        product_id INTEGER REFERENCES products(id) ON DELETE CASCADE, PRIMARY KEY(user_id, product_id));
    CREATE TABLE IF NOT EXISTS attempts(k TEXT NOT NULL, at INTEGER NOT NULL);
    ");
    if (!$pdo->query("SELECT 1 FROM users WHERE role='admin'")->fetch()) {
        $pdo->prepare("INSERT INTO users(name,username,pass,role,must_change) VALUES('المدير',?,?,'admin',1)")
            ->execute([ADMIN_USER, password_hash(ADMIN_FIRST_PASS, PASSWORD_DEFAULT)]);
    }
    return $pdo;
}
function q(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function url(string $p, array $x = []): string { return 'index.php?' . http_build_query(['p' => $p] + $x); }
function go(string $p, array $x = []): void { header('Location: ' . url($p, $x)); exit; }
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'] = [$msg, $type]; }
function post(string $k): string { return isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : ''; }
function ids(string $k): array {
    $v = isset($_POST[$k]) && is_array($_POST[$k]) ? $_POST[$k] : [];
    return array_values(array_unique(array_filter(array_map('intval', $v))));
}
function csrf(): string { return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">'; }

function start_session(): void {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('catalog');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https, 'path' => '/']);
    ini_set('session.use_strict_mode', '1');
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
function user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $u = q('SELECT * FROM users WHERE id=? AND active=1', [$_SESSION['uid']])->fetch();
    // تغيير كلمة السر يُنهي الجلسات القديمة
    if (!$u || ($_SESSION['ph'] ?? '') !== sha1($u['pass'])) { unset($_SESSION['uid']); return null; }
    return $u;
}

/** يحفظ الصورة المرفوعة بعد تصغيرها. يرجع اسم الملف، أو null إن لم تُرفع صورة. */
function save_image(string $field): ?string {
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10 * 1024 * 1024) throw new RuntimeException('تعذر رفع الصورة. تأكد أن حجمها صغير.');
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('الصورة يجب أن تكون JPG أو PNG أو WEBP.');
    if ($info[0] * $info[1] > 30000000) throw new RuntimeException('أبعاد الصورة كبيرة جدا، صغّرها ثم أعد رفعها.');
    $name = bin2hex(random_bytes(12));
    if (function_exists('imagecreatefromstring') && ($src = @imagecreatefromstring(file_get_contents($f['tmp_name'])))) {
        // صور الهاتف قد تأتي مقلوبة
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (@exif_read_data($f['tmp_name']))['Orientation'] ?? 1;
            $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($deg) $src = imagerotate($src, $deg, 0);
        }
        $w = imagesx($src); $h = imagesy($src);
        $r = min(1, 900 / max($w, $h));
        $nw = max(1, (int)round($w * $r)); $nh = max(1, (int)round($h * $r));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // خلفية بيضاء للصور الشفافة
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $name .= '.jpg';
        if (!imagejpeg($dst, IMG_DIR . '/' . $name, 85)) throw new RuntimeException('تعذر حفظ الصورة.');
    } else {
        $name .= '.' . $types[$info[2]];
        if (!move_uploaded_file($f['tmp_name'], IMG_DIR . '/' . $name)) throw new RuntimeException('تعذر حفظ الصورة.');
    }
    return $name;
}
function delete_image(?string $name): void {
    if ($name && is_file(IMG_DIR . '/' . basename($name))) unlink(IMG_DIR . '/' . basename($name));
}
function img_tag(?string $name, string $alt): string {
    if (!$name) return '<span class="noimg">' . e(mb_substr($alt, 0, 1)) . '</span>';
    return '<img loading="lazy" src="' . e(url('img', ['f' => $name])) . '" alt="' . e($alt) . '">';
}
