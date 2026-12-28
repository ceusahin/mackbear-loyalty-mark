<?php

$root = dirname(__DIR__);
$dist = $root.'/dist';
if (! is_dir($dist)) {
    mkdir($dist, 0755, true);
}

$key = bin2hex(random_bytes(16));
$zipPath = $dist.'/mackbear-cpanel.zip';
if (is_file($zipPath)) {
    unlink($zipPath);
}

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    throw new RuntimeException('ZIP oluşturulamadı.');
}

$directories = ['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'storage', 'vendor'];
$count = 0;

foreach ($directories as $directory) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

        if (preg_match('#^database/.*\.(sqlite|sqlite-.*)$#', $relative)
            || str_starts_with($relative, 'database/factories/')
            || str_starts_with($relative, 'bootstrap/cache/')
            || str_starts_with($relative, 'vendor/bin/')
            || str_starts_with($relative, 'public/hot')) {
            continue;
        }
        if (str_starts_with($relative, 'storage/')) {
            $keep = str_ends_with($relative, '/.gitignore');
            if (! $keep) {
                continue;
            }
        }

        $zip->addFile($file->getPathname(), $relative);
        $count++;
    }
}

foreach (['artisan', 'composer.json', 'composer.lock'] as $file) {
    $zip->addFile($root.'/'.$file, $file);
}

foreach ([
    'bootstrap/cache/', 'storage/app/', 'storage/framework/', 'storage/framework/cache/',
    'storage/framework/cache/data/', 'storage/framework/sessions/', 'storage/framework/views/',
    'storage/logs/',
] as $directory) {
    $zip->addEmptyDir($directory);
}
$zip->addFromString('storage/install-key.txt', $key);
$zip->addFromString('.htaccess', "Require all denied\n");
$zip->addFromString('KURULUM.md', file_get_contents($root.'/README.md'));
$zip->close();

file_put_contents($dist.'/mackbear-kurulum-anahtari.txt', $key.PHP_EOL);
echo "Paket hazır: $zipPath ($count dosya, ".round(filesize($zipPath) / 1048576, 1)." MB)\n";
