<?php

declare(strict_types=1);

use App\Http\Request;
use App\Pin;
use App\VoteResults;

require_once __DIR__ . '/bootstrap.php';

/** @var App\Application $app */

$app->handle(static function () use ($app): void {
    $pin = Pin::fromRequest(Request::query('pin'));
    $vote = $app->votes->get($pin);

    $app->render('results.html', [
        'votedata' => $vote->toArray(),
        'results' => VoteResults::fromVote($vote),
    ]);
});
