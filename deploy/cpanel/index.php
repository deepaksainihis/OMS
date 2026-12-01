<?php

/*
|--------------------------------------------------------------------------
| OMS front controller for shared hosting (cPanel)
|--------------------------------------------------------------------------
| Copied into the document root (~/oms.sdcreativetech.com) by
| deploy/scripts/cpanel-deploy.sh. The application itself lives OUTSIDE the
| web root in ~/oms/current (a symlink to the active release), so .env,
| storage and the source code can never be downloaded over HTTP.
|
| realpath() resolves the symlink, so every release has its own file paths
| and OPcache picks up new code immediately after a deploy.
*/

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$base = realpath(dirname(__DIR__).'/oms/current/backend');

if ($base === false) {
    http_response_code(503);
    exit('Service temporarily unavailable.');
}

// Maintenance mode (php artisan down)...
if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require_once $base.'/bootstrap/app.php';

// Public assets are served from this document root.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
