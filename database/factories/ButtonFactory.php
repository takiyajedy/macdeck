<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Models\Button;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Button> */
class ButtonFactory extends Factory
{
    protected $model = Button::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'page_id' => Page::factory(),
            'position' => 0,
            'label' => 'VS Code',
            'action_type' => ActionType::App,
            'payload' => ['app' => 'Visual Studio Code'],
            'icon' => 'code',
            'icon_source' => IconSource::Auto,
        ];
    }

    public function toggle(string $key = 'mic_muted'): static
    {
        return $this->state(fn () => [
            'label' => 'Mic',
            'action_type' => ActionType::Shortcut,
            'payload' => ['name' => 'Toggle Mic Mute'],
            'icon_source' => IconSource::Line,
            'icon' => 'mic',
            'toggle_key' => $key,
            'on_label' => 'Mic Off',
            'on_icon' => 'mic-off',
        ]);
    }
}
