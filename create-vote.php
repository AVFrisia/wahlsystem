<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/util.php';

$loader = new \Twig\Loader\FilesystemLoader(__DIR__ . '/templates');
$twig = new \Twig\Environment($loader, [
    'cache' => sys_get_temp_dir() . '/wahlsystem/twig',
    'strict_variables' => true,
    'autoescape' => 'html',
]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF validation
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!validate_csrf($csrf_token)) {
        http_response_code(403);
        echo $twig->render('error.html', [
            'title' => 'CSRF-Verifikation fehlgeschlagen',
            'message' => 'Die Anfrage wurde abgebrochen. Bitte versuchen Sie es erneut.',
        ]);
        exit();
    }

    try {
        $pin = $_POST['pin'] ?? '';
        $description = $_POST['description'] ?? '';
        $type = $_POST['type'] ?? '';

        if (empty($pin) || !preg_match('/^[0-9]+$/', $pin)) {
            throw new InvalidArgumentException('Ungültige PIN');
        }
        if (empty($description) || mb_strlen($description) > 255) {
            throw new InvalidArgumentException('Beschreibung fehlt oder ist zu lang');
        }
        if (!in_array($type, ['grade', 'binary', 'text'], true)) {
            throw new InvalidArgumentException('Ungültiger Wähltyp');
        }

        initialize_vote($pin, trim($description), $type);
        http_response_code(302);
        header('Location: /vote.php?pin=' . $pin);
        exit();
    } catch (Exception $e) {
        $error_message = $e->getMessage();
        if (str_contains($error_message, 'already exists')) {
            $error_title = 'Wahl existiert bereits';
            $error_message = 'Eine Wahl mit dieser PIN existiert bereits. Bitte wählen Sie eine andere PIN.';
        } else {
            $error_title = 'Ungültige Eingabe';
            $error_message = 'Ungültiger Wert für die Stimme oder ungültiges Format.';
        }

        http_response_code(400);
        echo $twig->render('error.html', [
            'title' => $error_title,
            'message' => $error_message,
        ]);
        exit();
    }
}

// GET request - display create vote form
try {
    echo $twig->render('create-vote.html', ['pin' => pin(), 'csrf_token' => csrf_token()]);
} catch (Exception $e) {
    http_response_code(500);
    echo $twig->render('error.html', [
        'title' => 'Interner Fehler',
        'message' => 'Ein unerwarteter Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.',
    ]);
    exit();
}