<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Capture MySQL DDL through a connection that does not need a live server.
config(['database.default' => 'mysql', 'app.generating_install_sql' => true]);
$pdo = new class extends PDO {
    public function __construct() {}
};

$connection = new Illuminate\Database\MySqlConnection($pdo, 'mackbear', '', [
    'driver' => 'mysql',
    'database' => 'mackbear',
    'name' => 'mysql',
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'prefix' => '',
]);
$connection->setQueryGrammar(new Illuminate\Database\Query\Grammars\MySqlGrammar($connection));

// Use Laravel's MySQL schema grammar.
$grammar = new Illuminate\Database\Schema\Grammars\MySqlGrammar($connection);
$connection->setSchemaGrammar($grammar);

DB::extend('mysql', fn () => $connection);
DB::purge('mysql');
DB::setDefaultConnection('mysql');
Illuminate\Support\Facades\Schema::clearResolvedInstance('db.schema');

$statements = [];
$connection->beforeExecuting(function () {});

$queries = $connection->pretend(function () {
    $files = glob(dirname(__DIR__).'/database/migrations/*.php');
    sort($files);
    foreach ($files as $file) {
        (require $file)->up();
    }
});

foreach ($queries as $q) {
    $sql = $q['query'];
    foreach ($q['bindings'] as $binding) {
        $value = is_bool($binding) ? (int) $binding : (is_numeric($binding) ? $binding : "'".str_replace("'", "''", $binding)."'");
        $pos = strpos($sql, '?');
        if ($pos !== false) {
            $sql = substr_replace($sql, (string) $value, $pos, 1);
        }
    }
    $statements[] = $sql.';';
}

$out = "-- Mackbear Loyalty: ilk kurulum. Yalnızca boş bir veritabanına aktarın.\n";
$out .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
$out .= implode("\n\n", $statements)."\n\n";
$out .= "CREATE TABLE `migrations` (\n  `id` int unsigned NOT NULL AUTO_INCREMENT,\n  `migration` varchar(255) NOT NULL,\n  `batch` int NOT NULL,\n  PRIMARY KEY (`id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n\n";

$files = glob($root.'/database/migrations/*.php');
sort($files);
foreach ($files as $file) {
    $out .= "INSERT INTO `migrations` (`migration`, `batch`) VALUES ('".basename($file, '.php')."', 1);\n";
}

$now = date('Y-m-d H:i:s');
$out .= "\nINSERT INTO `loyalty_settings` (`id`, `stamp_goal`, `reward_name`, `request_ttl_minutes`, `cooldown_seconds`, `created_at`, `updated_at`) VALUES (1, 10, '1 ücretsiz içecek', 5, 60, '$now', '$now');\n";

$branches = [
    ['Serdivan', 'serdivan', 'Kemalpaşa, Bağlar Cd. 96/1, Serdivan / Sakarya', '+90 554 744 11 45', 'NULL'],
    ['Çark', 'cark', 'Cumhuriyet, Hüseyinrahmi Sok. No:8, Adapazarı / Sakarya', '+90 545 879 06 71', "'Her gün 07:00 – 23:30'"],
];
foreach ($branches as [$name, $slug, $address, $phone, $hours]) {
    $token = bin2hex(random_bytes(16));
    $out .= "INSERT INTO `branches` (`name`, `slug`, `address`, `phone`, `instagram`, `working_hours`, `website`, `qr_token`, `is_active`, `created_at`, `updated_at`) VALUES ('$name', '$slug', '$address', '$phone', 'mackbearcoffee', $hours, 'https://www.mackbearcoffee.com/', '$token', 1, '$now', '$now');\n";
}
$out .= "\nSET FOREIGN_KEY_CHECKS=1;\n";

file_put_contents($root.'/database/mackbear-install.sql', $out);
echo "SQL generated: ".count($statements)." statements\n";
