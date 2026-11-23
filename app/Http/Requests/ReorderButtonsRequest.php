<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Page;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class ReorderButtonsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'buttons' => ['required', 'array'],
            'buttons.*.id' => ['required', 'integer'],
            'buttons.*.position' => ['required', 'integer', 'min:0', 'max:'.(Page::slotCount() - 1)],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Page $page */
                $page = $this->route('page');

                $rows = (array) $this->input('buttons', []);

                $ids = array_map(fn ($row) => (int) ($row['id'] ?? 0), $rows);
                $positions = array_map(fn ($row) => (int) ($row['position'] ?? -1), $rows);

                sort($ids);

                // The whole page is reordered at once: a partial list would
                // leave keys parked on the temporary offset positions.
                if ($ids !== $page->buttons->pluck('id')->sort()->values()->all()) {
                    $validator->errors()->add('buttons', 'Send every key on the page, exactly once.');
                }

                if (count($positions) !== count(array_unique($positions))) {
                    $validator->errors()->add('buttons', 'Two keys cannot share a slot.');
                }
            },
        ];
    }

    /** @return array<int, array{id: int, position: int}> */
    public function order(): array
    {
        return array_map(
            fn (array $row) => ['id' => (int) $row['id'], 'position' => (int) $row['position']],
            $this->validated('buttons'),
        );
    }
}
