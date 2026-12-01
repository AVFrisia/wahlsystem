<?php

declare(strict_types=1);

use App\Application;
use App\Config;
use App\Http\Response;
use App\View\TemplateRenderer;

require_once __DIR__ . '/vendor/autoload.php';

// Never leak stack traces or paths to voters.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$config = Config::fromEnvironment(__DIR__);

if (PHP_SAPI !== 'cli') {
    $https = $_SERVER['HTTPS'] ?? '';

    Response::securityHeaders($https === 'on' || $https === '1');
}

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$templates = TemplateRenderer::create($config->templateDir, $config->twigCacheDir, $config->debug);

$app = new Application($config, $templates);
