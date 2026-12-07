<?php

declare(strict_types=1);

// Router used by `php -S` for the end-to-end test: hand every request to the
// front controller and serve static assets directly.

/**
 * Like the built-in server, this router runs the project file that the
 * request path names, with is_file() keeping the mapping to existing project
 * files. It only ever runs under `php -S` (tests/e2e.sh, local development)
 * and never reaches production: tests/ is excluded from the deploy, and the
 * production web server does not route by request path.
 *
 * @psalm-taint-escape input
 */
function request_path(string $requestUri): string
{
    $path = parse_url($requestUri, PHP_URL_PATH);

    return \is_string($path) ? $path : '/';
}

$path = request_path($_SERVER['REQUEST_URI'] ?? '/');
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
