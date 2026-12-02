<?php

declare(strict_types=1);

use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Pin;
use App\VoteResults;

require_once __DIR__ . '/bootstrap.php';

/** @var App\Application $app */

$app->handle(static function () use ($app): void {
    $pin = Pin::fromRequest(Request::query('pin'));
    $vote = $app->votes->get($pin);
    $sessionId = (string) session_id();

    if ($app->votes->hasVoted($pin, $sessionId)) {
        $app->templates->renderError(409, 'Schon gewählt', 'Du hast bereits für diese Wahl eine Stimme abgegeben.');
    }

    if (Request::isPost()) {
        Csrf::assertValid(Request::post('csrf'));

        $app->votes->castBallot($pin, Request::post('votedata'), $sessionId, Request::clientAddress());

        Response::redirect('/results.php?pin=' . $pin->value);
    }

    $app->render('vote.html', [
        'votedata' => $vote->toArray(),
        'results' => VoteResults::fromVote($vote),
        'csrf' => Csrf::token(),
        'retentionDays' => $app->config->retentionDays,
    ]);
});
