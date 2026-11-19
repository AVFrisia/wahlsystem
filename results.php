<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/util.php';

$pin = $_GET['pin'] ?? null;
if (empty($pin) || !preg_match('/^[0-9]+$/', $pin)) {
    http_response_code(400);
    echo "Invalid PIN format";
    exit();
}

try {
    $votedata = get_vote($pin);
} catch (Exception $e) {
    $votedata = null;
}

$loader = new \Twig\Loader\FilesystemLoader(__DIR__ . '/templates');
$twig = new \Twig\Environment($loader, [
    'cache' => sys_get_temp_dir() . '/wahlsystem/twig',
    'strict_variables' => true,
    'autoescape' => 'html',
]);

if ($votedata === null) {
    http_response_code(404);
    echo $twig->render('error.html', [
        'title' => "Wahl existiert nicht",
        'message' => 'Eine Wahl mit der gegebenen PIN konnte nicht gefunden werden.',
    ]);
    exit();
}

echo $twig->render('results.html', ['votedata' => $votedata]);