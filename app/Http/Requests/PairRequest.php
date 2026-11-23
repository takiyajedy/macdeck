<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PairRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pin' => ['required', 'string', 'digits:4'],
            'remember' => ['sometimes', 'boolean'],
            'name' => ['sometimes', 'nullable', 'string', 'max:60'],
        ];
    }

    public function deviceName(): string
    {
        $given = trim((string) $this->input('name', ''));

        return $given !== '' ? $given : 'Tablet';
    }
}
