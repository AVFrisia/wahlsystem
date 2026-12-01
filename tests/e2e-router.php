<?php

declare(strict_types=1);

// Router used by `php -S` for the end-to-end test: hand every request to the
// front controller and serve static assets directly.
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH);
$path = \is_string($path) ? $path : '/';
$documentRoot = __DIR__ . '/..';
$target = $documentRoot . $path;

if ($path !== '/' && is_file($target)) {
    return false;
}

if ($path === '/') {
    require $documentRoot . '/index.php';

    return true;
}

$script = $documentRoot . $path;

if (str_ends_with($script, '.php') && is_file($script)) {
    require $script;

    return true;
}

http_response_code(404);
echo 'Not found';
