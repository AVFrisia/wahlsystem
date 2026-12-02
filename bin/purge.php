<?php

declare(strict_types=1);

/**
 * Deletes votes that have not been touched for longer than the retention
 * period. The voting UI promises that ballots are stored anonymously for
 * WAHL_RETENTION_DAYS (default 7) days and deleted afterwards. Run this from
 * cron once a day, e.g.:
 *
 *     0 4 * * *  php /var/www/html/bin/purge.php
 *
 * Pass `--dry-run` to list the votes that would be deleted, without
 * deleting them.
 */

use App\Config;
use App\VoteStore;

require_once \dirname(__DIR__) . '/vendor/autoload.php';

$dryRun = \in_array('--dry-run', $argv ?? [], true);

$config = Config::fromEnvironment(\dirname(__DIR__));

// A plain maintenance job: templates and the keyed hasher are not needed and
// creating them would generate a hash key even before the first vote exists.
$store = new VoteStore($config->storageDir);

if ($dryRun) {
    $pins = $store->listPurgeable($config->retentionDays);

    echo "DRY-RUN: votes older than {$config->retentionDays} days in {$config->storageDir}\n";

    if ($pins !== []) {
        echo \sprintf("Would prune %d vote(s): %s\n", \count($pins), implode(', ', $pins));
    } else {
        echo "No votes to prune.\n";
    }

    exit(0);
}

$deleted = $store->purgeOlderThan($config->retentionDays);

if ($deleted === []) {
    echo "No votes to prune (retention: {$config->retentionDays} days).\n";
    exit(0);
}

echo \sprintf("Pruned %d vote(s) older than %d days: %s\n", \count($deleted), $config->retentionDays, implode(', ', $deleted));
