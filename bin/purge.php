<?php

declare(strict_types=1);

/**
 * Deletes votes whose last ballot is older than the retention period.
 *
 * The voting UI promises that ballots are stored anonymously for 7 days and
 * deleted afterwards; until now nothing implemented that. Run this from cron
 * once a day, e.g.:
 *
 *     0 4 * * *  php /var/www/html/bin/purge.php
 *
 * The retention window is taken from `WAHL_RETENTION_DAYS` (default 7).
 * Pass `--dry-run` to list what would be deleted without deleting it.
 */

use App\Application;
use App\Config;
use App\View\TemplateRenderer;

require_once \dirname(__DIR__) . '/vendor/autoload.php';

$dryRun = \in_array('--dry-run', $argv ?? [], true);

$config = Config::fromEnvironment(\dirname(__DIR__));
$app = new Application($config, TemplateRenderer::create($config->templateDir, $config->twigCacheDir, $config->debug));

if ($dryRun) {
    echo 'DRY-RUN: pruning votes older than ' . $config->retentionDays . " days in {$config->storageDir}\n";
    exit(0);
}

$deleted = $app->votes->purgeExpired($config->retentionDays);

if ($deleted === []) {
    echo "No votes to prune (retention: {$config->retentionDays} days).\n";
    exit(0);
}

echo \sprintf("Pruned %d vote(s) older than %d days: %s\n", \count($deleted), $config->retentionDays, implode(', ', $deleted));
