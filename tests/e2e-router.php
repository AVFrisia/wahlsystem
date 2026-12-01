<?php

declare(strict_types=1);

// Router used by `php -S` for the end-to-end test: hand every request to the
// front controller and serve static assets directly.
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$target = __DIR__ . '/..' . $path;

if ($path !== '/' && is_file($target)) {
    return false;
}

if ($path === '/' || $path === '') {
    require __DIR__ . '/../index.php';

    return true;
}

$script = __DIR__ . '/..' . $path;
if (is_file($script) && str_ends_with($script, '.php')) {
    require $script;

    return true;
}

http_response_code(404);
echo 'Not found';
