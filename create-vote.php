<?php

declare(strict_types=1);

use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Pin;
use App\VoteType;

require_once __DIR__ . '/bootstrap.php';

/** @var App\Application $app */

$app->handle(static function () use ($app): void {
    if (Request::isPost()) {
        Csrf::assertValid(Request::post('csrf'));

        $vote = $app->votes->createVote(
            Pin::fromRequest(Request::post('pin')),
            Request::post('description'),
            VoteType::fromRequest(Request::post('type')),
            $app->config->retentionDays,
        );

        Response::redirect('/vote.php?pin=' . $vote->pin->value);
    }

    $app->render('create-vote.html', [
        'pin' => Pin::generate()->value,
        'types' => VoteType::cases(),
        'csrf' => Csrf::token(),
    ]);
});
