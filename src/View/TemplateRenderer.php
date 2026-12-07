<?php

declare(strict_types=1);

namespace App\View;

use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Builds the Twig environment.
 *
 * The template cache is configured here, as an actual Twig option — the old
 * `index.php` mistakenly passed it as a template variable, so every page but
 * the home page cached compiled templates and the home page did not.
 */
final class TemplateRenderer
{
    public function __construct(
        private readonly Environment $twig,
    ) {
    }

    public static function create(
        string $templateDir,
        string $cacheDir,
        bool $debug,
        string $version,
    ): self {
        $options = ['cache' => $cacheDir];

        if ($debug) {
            $options['debug'] = true;
            $options['strict_variables'] = true;
            $options['auto_reload'] = true;
        }

        $twig = new Environment(new FilesystemLoader($templateDir), $options);

        // Site-wide stamp for the footer; every page gets it, error pages
        // included, without each controller passing it along.
        $twig->addGlobal('version', $version);

        return new self($twig);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = []): string
    {
        return $this->twig->render($template, $context);
    }

    /**
     * Renders the shared error page with an HTTP status code.
     *
     * @return never
     */
    public function renderError(int $status, string $title, string $message): never
    {
        http_response_code($status);

        echo $this->render('error.html', ['title' => $title, 'message' => $message]);
        exit;
    }
}
