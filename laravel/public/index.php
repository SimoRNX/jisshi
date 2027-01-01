<?php
define('LARAVEL_START', microtime(true));
$maintenance = dirname(__DIR__, 2).'/jisshi-storage/laravel/framework/maintenance.php';
if (file_exists($maintenance)) require $maintenance;
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->handleRequest(Illuminate\Http\Request::capture());
