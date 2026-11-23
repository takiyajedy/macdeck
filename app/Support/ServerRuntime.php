<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Which server is handling this request.
 *
 * macOS grants Accessibility / Automation permission to the app that launched
 * the PHP process. Started from Terminal, `deck:serve` inherits Terminal's
 * grant; Herd's php-fpm has no app to grant it to, so System Events calls fail
 * silently there. Resolved from the container so tests can swap it.
 *
 * @see MAC_DECK_PLAN.md section 16
 */
class ServerRuntime
{
    public function sapi(): string
    {
        return PHP_SAPI;
    }

    public function servedByPhpFpm(): bool
    {
        return str_contains($this->sapi(), 'fpm');
    }

    public function canSendSystemEvents(): bool
    {
        return ! $this->servedByPhpFpm();
    }

    /** Where the user should run the action instead. */
    public function deckUrl(): string
    {
        return 'localhost:'.config('deck.port');
    }
}
