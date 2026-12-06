<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/** @var App\Application $app */

$pin = App\Http\Request::query('pin');
$message = 'Bitte einen PIN eingeben.';

if (\is_string($pin) && $pin !== '') {
    try {
        App\Http\Response::redirect('/vote.php?pin=' . (string) App\Pin::fromRequest($pin));
    } catch (App\Exception\InvalidInputException) {
        $message = 'Der PIN muss aus vier Ziffern bestehen.';
    }
}

$app->templates->renderError(400, 'Ungültige Eingabe', $message);
