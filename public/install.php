<?php

declare(strict_types=1);
use App\Support\InitialStaffAccounts;

$root = dirname(__DIR__);
if (! is_file($root.'/artisan') && is_file(dirname(__DIR__).'/mackbear/artisan')) {
    $root = dirname(__DIR__).'/mackbear';
}

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$keyFile = $root.'/storage/install-key.txt';
if (! is_file($keyFile) || is_file($root.'/.env.production')) {
    http_response_code(404);
    exit('Kurulum kapalı.');
}

session_name('mackbear_install');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => ! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function inputValue(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? $value : $default;
}

function envQuote(string $value): string
{
    if (str_contains($value, "\n") || str_contains($value, "\r")) {
        throw new RuntimeException('Ayarlarda geçersiz satır sonu var.');
    }

    return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
}

$error = '';
$done = false;
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$defaultUrl = ($https ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? 'localhost').$base;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lock = null;
    try {
        if (! hash_equals($_SESSION['csrf'], inputValue('csrf'))) {
            throw new RuntimeException('Formun süresi doldu. Sayfayı yenileyip tekrar deneyin.');
        }
        if (($_SESSION['attempts'] ?? 0) >= 10) {
            throw new RuntimeException('Çok fazla deneme yapıldı. Lütfen daha sonra tekrar deneyin.');
        }
        $expected = trim((string) file_get_contents($keyFile));
        if ($expected === '' || ! hash_equals($expected, trim(inputValue('install_key')))) {
            $_SESSION['attempts'] = ($_SESSION['attempts'] ?? 0) + 1;
            throw new RuntimeException('Kurulum anahtarı hatalı.');
        }

        $lock = fopen($root.'/storage/install.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Başka bir kurulum işlemi devam ediyor.');
        }
        if (! is_file($keyFile)) {
            throw new RuntimeException('Kurulum daha önce tamamlandı.');
        }
        if (PHP_VERSION_ID < 80300) {
            throw new RuntimeException('cPanel üzerinden PHP 8.3 veya daha yeni bir sürüm seçin.');
        }
        if (is_file($root.'/.env')) {
            throw new RuntimeException('Sunucuda zaten bir .env dosyası var. Mevcut kurulumu korumak için işlem durduruldu.');
        }

        $url = rtrim(trim(inputValue('url')), '/');
        $parsed = parse_url($url);
        $local = in_array($parsed['host'] ?? '', ['localhost', '127.0.0.1'], true);
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! isset($parsed['host'])
            || (($parsed['scheme'] ?? '') !== 'https' && ! $local)
            || isset($parsed['query']) || isset($parsed['fragment']) || isset($parsed['user'])) {
            throw new RuntimeException('Geçerli bir HTTPS site adresi girin.');
        }

        $host = trim(inputValue('db_host', 'localhost'));
        $port = (int) inputValue('db_port', '3306');
        $database = trim(inputValue('db_name'));
        $dbUser = trim(inputValue('db_user'));
        $dbPass = inputValue('db_pass');
        if ($host === '' || ! preg_match('/^[A-Za-z0-9.\-:]+$/', $host) || $port < 1 || $port > 65535 || $database === '' || $dbUser === '') {
            throw new RuntimeException('Veritabanı bağlantı bilgilerini kontrol edin.');
        }

        $username = strtolower(trim(inputValue('username')));
        $first = trim(inputValue('first_name'));
        $last = trim(inputValue('last_name'));
        $password = inputValue('password');
        if (! preg_match('/^[a-z][a-z0-9_.]{2,29}$/', $username)) {
            throw new RuntimeException('Yönetici kullanıcı adı harfle başlamalı ve 3–30 karakter olmalıdır. Küçük harf, rakam, nokta ve alt çizgi kullanabilirsiniz.');
        }
        if ($first === '' || $last === '' || mb_strlen($first) > 80 || mb_strlen($last) > 80) {
            throw new RuntimeException('Yöneticinin adını ve soyadını girin.');
        }
        if (strlen($password) < 10 || strlen($password) > 72 || $password !== inputValue('password_confirmation')) {
            throw new RuntimeException('Yönetici şifresi 10–72 karakter olmalı ve iki şifre eşleşmelidir.');
        }

        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4", $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $existingMainAdmin = null;
        if (count($tables) > 0) {
            foreach (['users', 'branches', 'loyalty_settings', 'loyalty_requests', 'loyalty_transactions', 'sessions', 'migrations'] as $required) {
                if (! in_array($required, $tables, true)) {
                    throw new RuntimeException('Seçilen veritabanında farklı tablolar bulunuyor. Mackbear için boş bir veritabanı kullanın.');
                }
            }

            if ((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0) {
                $stmt = $pdo->prepare("SELECT id, password FROM users WHERE username = ? AND role = 'admin' AND branch_id IS NULL AND is_active = 1");
                $stmt->execute([$username]);
                $existingMainAdmin = $stmt->fetch();
                if (! $existingMainAdmin || ! password_verify($password, $existingMainAdmin['password'])) {
                    throw new RuntimeException('Bu veritabanında zaten bir yönetici hesabı var. Bağlantıyı kaydetmek için mevcut ana yönetici bilgilerini girin.');
                }
            }
        }

        $deferMigrations = count($tables) === 0 || (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
        if ($deferMigrations) {
            require_once $root.'/vendor/autoload.php';
            if ($username !== InitialStaffAccounts::ADMIN_USERNAME
                || ! password_verify($password, InitialStaffAccounts::ADMIN_PASSWORD_HASH)) {
                throw new RuntimeException('İlk kurulum için migration ile oluşturulan ana yönetici hesabının bilgilerini girin.');
            }
        }

        $env = [
            'APP_NAME' => 'Mackbear',
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => $url,
            'APP_LOCALE' => 'tr',
            'APP_FALLBACK_LOCALE' => 'tr',
            'APP_FAKER_LOCALE' => 'tr_TR',
            'LOG_CHANNEL' => 'stack',
            'LOG_STACK' => 'daily',
            'LOG_LEVEL' => 'error',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $host,
            'DB_PORT' => (string) $port,
            'DB_DATABASE' => $database,
            'DB_USERNAME' => $dbUser,
            'DB_PASSWORD' => $dbPass,
            'SESSION_DRIVER' => 'database',
            'SESSION_LIFETIME' => '120',
            'SESSION_ENCRYPT' => 'false',
            'SESSION_PATH' => '/',
            'SESSION_SECURE_COOKIE' => $local ? 'false' : 'true',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'sync',
            'BROADCAST_CONNECTION' => 'log',
            'FILESYSTEM_DISK' => 'local',
            'MAIL_MAILER' => 'log',
        ];
        $content = '';
        foreach ($env as $key => $value) {
            $content .= $key.'='.envQuote($value).PHP_EOL;
        }

        if ($deferMigrations) {
            $initialAdminFile = $root.'/storage/initial-admin.json';
            try {
                $initialAdmin = json_encode([
                    'username' => $username,
                    'first_name' => $first,
                    'last_name' => $last,
                    'password_hash' => password_hash($password, PASSWORD_BCRYPT),
                ], JSON_THROW_ON_ERROR);

                if (file_put_contents($initialAdminFile, $initialAdmin, LOCK_EX) === false) {
                    throw new RuntimeException('Yönetici bilgileri kaydedilemedi. storage klasörünün yazma izinlerini kontrol edin.');
                }
                @chmod($initialAdminFile, 0600);

                if (file_put_contents($root.'/.env', $content, LOCK_EX) === false) {
                    throw new RuntimeException('.env dosyası yazılamadı. Uygulama klasörünün yazma izinlerini kontrol edin.');
                }
                @chmod($root.'/.env', 0600);
            } catch (Throwable $ex) {
                if (is_file($initialAdminFile)) {
                    @unlink($initialAdminFile);
                }
                throw $ex;
            }

            unlink($keyFile);
            $done = true;
        } else {
            $pdo->beginTransaction();
            try {
                if (! $existingMainAdmin) {
                    $now = (new DateTime('now', new DateTimeZone('Europe/Istanbul')))->format('Y-m-d H:i:s');
                    $stmt = $pdo->prepare('INSERT INTO users (name, first_name, last_name, username, password, role, branch_id, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NULL, 1, ?, ?)');
                    $stmt->execute([$first.' '.$last, $first, $last, $username, password_hash($password, PASSWORD_BCRYPT), 'admin', $now, $now]);
                }

                if (file_put_contents($root.'/.env', $content, LOCK_EX) === false) {
                    throw new RuntimeException('.env dosyası yazılamadı. Uygulama klasörünün yazma izinlerini kontrol edin.');
                }
                @chmod($root.'/.env', 0600);
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (is_file($root.'/.env')) {
                    @unlink($root.'/.env');
                }
                throw $ex;
            }

            unlink($keyFile);
            $done = true;
        }
    } catch (PDOException $ex) {
        error_log('Mackbear installation database error: '.$ex->getMessage());
        $error = 'Veritabanı işlemi başarısız oldu. Bağlantı bilgilerini ve veritabanı kullanıcısının yetkilerini kontrol edin.';
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    } finally {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

function field(string $name, string $label, string $default = '', string $type = 'text', bool $required = true): void
{
    $value = $type === 'password' ? '' : inputValue($name, $default);
    echo '<label>'.e($label).'<input type="'.e($type).'" name="'.e($name).'" value="'.e($value).'"'.($required ? ' required' : '').' autocomplete="off"></label>';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kurulum | Mackbear</title>
<link rel="stylesheet" href="<?= e($base) ?>/assets/css/fonts.css">
<link rel="stylesheet" href="<?= e($base) ?>/assets/css/app.css?v=21">
<style>
.install-page{max-width:720px;margin:40px auto;padding:0 18px 40px}
.install-page>img{width:145px;display:block;margin:0 auto 30px}
.install-page fieldset{border:0;padding:0;margin:0 0 28px}
.install-page legend{font-size:18px;font-weight:700;margin-bottom:16px}
.install-page .field-grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}
.install-page label{display:flex;flex-direction:column;gap:6px;font-size:12px;font-weight:700}
.install-page .wide{grid-column:1/-1}
@media(max-width:560px){.install-page .field-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<main class="install-page">
<img src="<?= e($base) ?>/assets/brand/mackbear-logo.png?v=2" alt="Mackbear Coffee Co.">
<section class="surface panel-card">
<?php if ($done) { ?>
    <h1><?= ! empty($deferMigrations) ? 'Bağlantı ayarları kaydedildi.' : 'Kurulum tamamlandı.' ?></h1>
    <p class="muted"><?= ! empty($deferMigrations)
        ? 'Genel yönetici hesabınızla giriş yapın ve Database Migration menüsünden veritabanı tablolarını oluşturun.'
        : 'Mackbear sadakat sistemi kullanıma hazır. Ana yönetici hesabınızla giriş yaparak şube yöneticilerini ve kasiyerleri oluşturabilirsiniz.' ?></p>
    <a class="btn primary" href="<?= e($base) ?>/panel/giris">Yönetim paneline giriş yap</a>
<?php } else { ?>
    <h1>Mackbear kurulumu</h1>
    <p class="muted">cPanel'de oluşturduğunuz veritabanını bağlayın ve ilk yönetici hesabını oluşturun.</p>
    <?php if ($error) { ?><div class="alert error mt"><?= e($error) ?></div><?php } ?>
    <form method="post" class="mt">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <fieldset>
            <legend>Site bilgileri</legend>
            <div class="field-grid">
                <div class="wide"><?php field('install_key', 'Kurulum anahtarı', '', 'password'); ?></div>
                <div class="wide"><?php field('url', 'Site adresi', $defaultUrl, 'url'); ?></div>
            </div>
        </fieldset>
        <fieldset>
            <legend>MySQL veritabanı</legend>
            <div class="field-grid">
                <?php
                field('db_host', 'Sunucu', 'localhost');
    field('db_port', 'Port', '3306', 'number');
    field('db_name', 'Veritabanı adı');
    field('db_user', 'Veritabanı kullanıcısı');
    ?>
                <div class="wide"><?php field('db_pass', 'Veritabanı şifresi', '', 'password', false); ?></div>
            </div>
        </fieldset>
        <fieldset>
            <legend>Yönetici hesabı</legend>
            <div class="field-grid">
                <?php
    field('first_name', 'Ad', 'Mackbear');
    field('last_name', 'Soyad', 'Yönetici');
    ?>
                <div class="wide"><?php field('username', 'Kullanıcı adı', 'baesdigital'); ?></div>
                <?php
    field('password', 'Şifre (en az 10 karakter)', '', 'password');
    field('password_confirmation', 'Şifre tekrar', '', 'password');
    ?>
            </div>
        </fieldset>
        <button class="btn primary full large" type="submit">Kurulumu tamamla</button>
    </form>
<?php } ?>
</section>
</main>
</body>
</html>
