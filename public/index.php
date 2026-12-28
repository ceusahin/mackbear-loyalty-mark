<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$root = dirname(__DIR__);
if (! is_file($root.'/artisan') && is_file(dirname(__DIR__).'/mackbear/artisan')) {
    $root = dirname(__DIR__).'/mackbear';
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $root.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $root.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $root.'/bootstrap/app.php';

if ($root !== dirname(__DIR__)) {
    $app->usePublicPath(__DIR__);
}

$app->handleRequest(Request::capture());
