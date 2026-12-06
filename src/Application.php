<?php

declare(strict_types=1);

namespace App;

use App\Exception\InvalidInputException;
use App\Exception\VoteNotFoundException;
use App\View\TemplateRenderer;

/**
 * Composition root passed to the entry-point scripts.
 *
 * Entry points stay tiny: read the request, call the service, render or
 * redirect. Shared error handling lives here instead of being copy-pasted.
 */
final class Application
{
    public readonly VotingService $votes;

    public readonly Hasher $hasher;

    public function __construct(
        public readonly Config $config,
        public readonly TemplateRenderer $templates,
    ) {
        $this->hasher = Hasher::fromStorage($config->storageDir, $config->hashKey);
        $this->votes = new VotingService(new VoteStore($config->storageDir), $this->hasher);
    }

    /**
     * Runs a controller and turns expected failures into proper error pages.
     *
     * Anything unexpected (storage failures, encoding errors, ...) becomes a
     * 500 page instead of a blank one; PHP writes the details to the error
     * log, where they cannot leak to voters.
     *
     * @param callable(): (never|void) $controller
     */
    public function handle(callable $controller): void
    {
        try {
            $controller();
        } catch (VoteNotFoundException $e) {
            $this->templates->renderError(404, 'Wahl nicht gefunden', $e->getMessage());
        } catch (InvalidInputException $e) {
            $this->templates->renderError(400, 'Ungültige Eingabe', $e->getMessage());
        } catch (\Throwable $e) {
            error_log('wahlsystem: ' . (string) $e);
            $this->templates->renderError(
                500,
                'Interner Fehler',
                $this->config->debug
                    ? $e->getMessage()
                    : 'Es ist ein unerwarteter Fehler aufgetreten.',
            );
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = []): void
    {
        echo $this->templates->render($template, $context);
    }
}
