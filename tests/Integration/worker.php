<?php

declare(strict_types=1);

/**
 * One voter process for VoteStoreConcurrencyTest: appends a single ballot
 * through the real store, exactly like a concurrent web request would.
 *
 * Invoked by the test via proc_open() with argv:
 *   worker.php <project-root> <storage-dir> <session-id>
 */

$args = $argv ?? [];

if (\count($args) < 4) {
    fwrite(STDERR, "usage: worker.php <project-root> <storage-dir> <session-id>\n");
    exit(1);
}

require $args[1] . '/vendor/autoload.php';

$store = new \App\VoteStore($args[2]);
$pin = \App\Pin::fromRequest('0123');
$sessionId = $args[3];

$store->update($pin, static fn (\App\Vote $vote): \App\Vote => $vote->withBallot(
    new \App\Ballot(time(), 'worker', $sessionId, 1),
));

exit(0);
