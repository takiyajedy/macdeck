<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Button;

class UpdateButtonRequest extends ButtonRequest
{
    /** @return array<string, mixed> */
    protected function identityRules(): array
    {
        /** @var Button $button */
        $button = $this->route('button');

        return [
            'position' => ['sometimes', ...$this->positionRule($button->page, $button)],
        ];
    }
}
