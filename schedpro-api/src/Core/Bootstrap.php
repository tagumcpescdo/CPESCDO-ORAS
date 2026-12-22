<?php
declare(strict_types=1);

namespace App\Core;

final class Bootstrap
{
    /** Boots the application and converts startup failures to generic JSON. */
    public static function run(): void
    {
        ini_set('display_errors', '0');
        error_reporting(E_ALL);
        (new \App\Middleware\SecurityHeadersMiddleware())->apply();
        try {
            $config = Config::fromEnvironment();
            $logPath = $config->getOr('APP_LOG_FILE', 'C:/xampp/schedpro.log');
            ini_set('error_log', $logPath);
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
            if ($origin !== '' && hash_equals($config->get('APP_ALLOWED_ORIGIN'), $origin)) {
                header('Access-Control-Allow-Origin: ' . $origin);
                header('Access-Control-Allow-Credentials: true');
                header('Vary: Origin');
            }
            $request = Request::fromGlobals();
            if ($request->method() === 'OPTIONS') {
                (new \App\Middleware\CorsMiddleware($config))->apply($request);
                Response::noContent()->send();
                return;
            }
            Application::create($config)->handle();
        } catch (\Throwable $error) {
            (new ErrorHandler(isset($config) ? $config : null))->handle($error);
        }
    }
}
