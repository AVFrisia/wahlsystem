<?php

declare(strict_types=1);

namespace App;

/**
 * Version stamp for the footer: date and short hash of the deployed commit.
 *
 * The deployed tree carries no .git directory (deploy.yml excludes it), so
 * the stamp is written to a `version` file in the project root at deploy or
 * image build time. Without one — a development checkout — git is asked
 * directly; if that fails too, the version is unknown.
 */
final class Version
{
    private const STAMP_FILE = 'version';

    public static function resolve(string $rootDir): string
    {
        $file = $rootDir . '/' . self::STAMP_FILE;

        if (is_file($file) && is_readable($file)) {
            $stamp = file_get_contents($file);

            if (is_string($stamp) && trim($stamp) !== '') {
                return trim($stamp);
            }
        }

        // Development fallback; fails quietly when git is unavailable. The
        // command is a fixed literal, never built from request input.
        /** @psalm-suppress ForbiddenCode */
        $git = shell_exec("git log -1 --date=format:'%d.%m.%Y' --format='%cd (%h)' 2>/dev/null");

        if (is_string($git) && trim($git) !== '') {
            return trim($git);
        }

        return 'unbekannt';
    }
}
