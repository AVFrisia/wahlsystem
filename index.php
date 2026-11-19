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

echo $twig->render('index.html');

?>