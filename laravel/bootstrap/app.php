<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
// Configurazione protetta esistente: nessuna duplicazione in .env web.
$jisshiConfigFile = dirname(__DIR__, 2).'/jisshi-config.php';
if (is_file($jisshiConfigFile)) {
    $jisshiConfig = require $jisshiConfigFile;
    if (is_array($jisshiConfig)) {
        $map = [
            'DB_HOST' => $jisshiConfig['db_host'] ?? '127.0.0.1',
            'DB_PORT' => $jisshiConfig['db_port'] ?? 3306,
            'DB_DATABASE' => $jisshiConfig['db_name'] ?? 'jisshi',
            'DB_USERNAME' => $jisshiConfig['db_user'] ?? 'jisshi',
            'DB_PASSWORD' => $jisshiConfig['db_pass'] ?? '',
            'DB_PREFIX' => $jisshiConfig['db_prefix'] ?? 'jisshi_',
        ];
        foreach ($map as $key => $value) { $_ENV[$key] = $_SERVER[$key] = (string)$value; putenv($key.'='.(string)$value); }
        if (!empty($jisshiConfig['app_key'])) {
            $appKey = 'base64:'.base64_encode(hash('sha256', (string)$jisshiConfig['app_key'], true));
            $_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = $appKey; putenv('APP_KEY='.$appKey);
        }
    }
}
$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        // Sessione e CSRF applicativi esistenti restano autorevoli per
        // equivalenza; Laravel non deve avviare una seconda sessione.
        $middleware->web(remove: [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        ]);
        $middleware->api(remove: [\Illuminate\Routing\Middleware\ThrottleRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson());
    })->create();
$storage = getenv('JISSHI_STORAGE_PATH') ?: dirname(__DIR__, 2).'/jisshi-storage/laravel';
if (is_dir(dirname($storage))) {
    foreach (['framework/cache/data','framework/sessions','framework/views','logs','app/private','app/public'] as $sub) {
        if (!is_dir($storage.'/'.$sub)) @mkdir($storage.'/'.$sub,0770,true);
    }
    $app->useStoragePath($storage);
}
return $app;
