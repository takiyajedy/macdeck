<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActionLog;
use App\Models\Button;
use App\Models\DeckState;
use App\Support\ActionResult;
use App\Support\ProcessEnvironment;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/**
 * Runs one button's command on the Mac.
 *
 * The request only ever carries a button id; the command comes from the stored
 * row via CommandBuilder and is executed as an argv array, so nothing from the
 * client reaches a shell.
 */
class ActionRunner
{
    /** Seconds a single action may take before it is killed. */
    public const TIMEOUT = 15;

    public function __construct(
        private readonly CommandBuilder $commands,
        private readonly ProcessEnvironment $environment,
    ) {}

    public function run(Button $button): ActionResult
    {
        $command = $this->commands->build($button);

        $startedAt = hrtime(true);

        try {
            $process = Process::env($this->environment->toArray())
                ->timeout(self::TIMEOUT)
                ->run($command);
            $ok = $process->successful();
            $output = $this->output($process->output(), $process->errorOutput());
        } catch (ProcessTimedOutException) {
            $ok = false;
            $output = 'Timed out after '.self::TIMEOUT.'s.';
        }

        $result = new ActionResult(
            ok: $ok,
            output: $output,
            durationMs: (int) round((hrtime(true) - $startedAt) / 1_000_000),
        );

        if ($ok && $button->isToggle()) {
            $result = $result->withState(DeckState::toggle((string) $button->toggle_key));
        }

        ActionLog::record($button->id, $result->ok, $result->durationMs, $result->output);

        return $result;
    }

    private function output(string $stdout, string $stderr): string
    {
        $output = trim(implode("\n", array_filter([trim($stdout), trim($stderr)])));

        return $this->explainPermissionError($output);
    }

    /**
     * osascript reports a missing Automation grant as error -1743, which says
     * nothing useful on a tablet. Point at the fix instead.
     *
     * @see MAC_DECK_PLAN.md section 11
     */
    private function explainPermissionError(string $output): string
    {
        if (! str_contains($output, '-1743') && ! str_contains($output, 'Not authorized to send Apple events')) {
            return $output;
        }

        return 'macOS has not granted Automation access to the app that started the deck. '
            .'Grant it in System Settings > Privacy & Security, then restart the server.';
    }
}
