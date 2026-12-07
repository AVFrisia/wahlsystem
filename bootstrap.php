<?php

declare(strict_types=1);

use App\Application;
use App\Config;
use App\Http\Response;
use App\Version;
use App\View\TemplateRenderer;

require_once __DIR__ . '/vendor/autoload.php';

// Never leak stack traces or paths to voters.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$config = Config::fromEnvironment(__DIR__);

if (PHP_SAPI !== 'cli') {
    $https = $_SERVER['HTTPS'] ?? '';

    // WAHL_SECURE_COOKIES=1 documents that the app is served over HTTPS (even
    // when PHP cannot see it, e.g. behind a TLS-terminating proxy).
    Response::securityHeaders($config->secureCookies || $https === 'on' || $https === '1');
}

// Strict mode refuses session ids the server did not generate itself.
ini_set('session.use_strict_mode', '1');
// Cache-Control is set globally in Response::securityHeaders(); PHP's own
// session cache directives would only duplicate it.
ini_set('session.cache_limiter', '');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'secure' => $config->secureCookies,
    'samesite' => 'Lax',
]);
session_start();

$templates = TemplateRenderer::create(
    $config->templateDir,
    $config->twigCacheDir,
    $config->debug,
    Version::resolve(__DIR__),
);

$app = new Application($config, $templates);
