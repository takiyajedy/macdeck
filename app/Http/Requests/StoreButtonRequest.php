<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Page;

class StoreButtonRequest extends ButtonRequest
{
    /** @return array<string, mixed> */
    protected function identityRules(): array
    {
        $page = Page::query()->find((int) $this->input('page_id'));

        return [
            'page_id' => ['required', 'integer', 'exists:pages,id'],
            'position' => $this->positionRule($page),
        ];
    }
}
