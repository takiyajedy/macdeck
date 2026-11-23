<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Exceptions\InvalidActionException;
use App\Models\Button;
use App\Models\Page;
use App\Services\CommandBuilder;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared validation for creating and updating a key.
 *
 * The shape rules below give a readable message per field; the final check
 * runs the real CommandBuilder, so nothing can be saved that the runner would
 * then refuse. Validation and execution cannot drift apart.
 */
abstract class ButtonRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->identityRules(),

            'label' => ['required', 'string', 'max:60'],
            'action_type' => ['required', Rule::enum(ActionType::class)],

            'payload' => ['required', 'array'],
            'payload.app' => ['required_if:action_type,app', 'nullable', 'string', 'max:255'],
            'payload.url' => ['required_if:action_type,url', 'nullable', 'string', 'max:2000'],
            'payload.name' => ['required_if:action_type,shortcut', 'nullable', 'string', 'max:255'],
            'payload.path' => ['required_if:action_type,script', 'nullable', 'string', 'max:255'],
            'payload.key' => ['required_if:action_type,keystroke', 'nullable', 'string', 'max:20'],
            'payload.modifiers' => ['sometimes', 'nullable', 'array'],
            'payload.modifiers.*' => [Rule::in(CommandBuilder::MODIFIERS)],
            'payload.script' => ['required_if:action_type,osascript', 'nullable', 'string', 'max:4000'],
            'payload.command' => ['required_if:action_type,media', 'nullable', Rule::in(CommandBuilder::MEDIA_COMMANDS)],

            'icon' => ['nullable', 'string', 'max:40'],
            'icon_source' => ['required', Rule::enum(IconSource::class)],

            'toggle_key' => ['nullable', Rule::in((array) config('deck.states'))],
            'on_label' => ['nullable', 'string', 'max:60'],
            'on_icon' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, mixed> */
    abstract protected function identityRules(): array;

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                try {
                    app(CommandBuilder::class)->build($this->draft());
                } catch (InvalidActionException $e) {
                    $validator->errors()->add('payload', $e->getMessage());
                }
            },
        ];
    }

    /** The key as it would be saved, for the CommandBuilder check. */
    private function draft(): Button
    {
        return new Button([
            'label' => $this->input('label'),
            'action_type' => $this->input('action_type'),
            'payload' => (array) $this->input('payload', []),
        ]);
    }

    /** @return array<string, mixed> */
    public function attributesForSave(): array
    {
        $validated = $this->validated();

        // Only the keys this action type uses, so a type change does not leave
        // the old target behind in the payload.
        $validated['payload'] = array_filter(
            $validated['payload'] ?? [],
            fn ($value) => $value !== null && $value !== [],
        );

        return $validated;
    }

    /** @return array<int, mixed> */
    protected function positionRule(?Page $page, ?Button $ignore = null): array
    {
        $slots = Page::slotCount();

        return [
            'required',
            'integer',
            'min:0',
            'max:'.($slots - 1),
            Rule::unique('buttons', 'position')
                ->where('page_id', $page?->id)
                ->ignore($ignore?->id),
        ];
    }
}
