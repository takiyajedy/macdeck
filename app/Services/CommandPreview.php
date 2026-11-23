<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\InvalidActionException;
use App\Models\Button;

/**
 * The command string shown in the edit panel. Nothing is executed here: it
 * renders the very same argv array ActionRunner would run.
 */
class CommandPreview
{
    public function __construct(
        private readonly CommandBuilder $commands,
    ) {}

    public function for(Button $button): string
    {
        try {
            $command = $this->commands->build($button);
        } catch (InvalidActionException $e) {
            return '# '.$e->getMessage();
        }

        return '$ '.implode(' ', array_map($this->quote(...), $command));
    }

    /** Quote only what a shell would need quoted, so the preview stays readable. */
    private function quote(string $argument): string
    {
        if ($argument === '') {
            return "''";
        }

        if (preg_match('/^[A-Za-z0-9._\\-\\/:=]+$/', $argument) === 1) {
            return $argument;
        }

        return "'".str_replace("'", "'\\''", $argument)."'";
    }
}
