<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The outcome of one key press, as sent back to the tablet.
 */
final readonly class ActionResult
{
    public function __construct(
        public bool $ok,
        public string $output,
        public int $durationMs,
        /** New toggle state, for toggle keys only. */
        public ?bool $state = null,
    ) {}

    public function withState(?bool $state): self
    {
        return new self($this->ok, $this->output, $this->durationMs, $state);
    }

    /** @return array{ok: bool, output: string, duration_ms: int, state?: bool} */
    public function toArray(): array
    {
        return array_filter([
            'ok' => $this->ok,
            'output' => $this->output,
            'duration_ms' => $this->durationMs,
            'state' => $this->state,
        ], fn ($value) => $value !== null);
    }
}
