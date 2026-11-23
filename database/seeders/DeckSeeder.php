<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Models\Button;
use App\Models\DeckState;
use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * The starting layout: four pages of a 5x3 grid, matching the approved design.
 * Positions left out are empty slots.
 */
class DeckSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('deck.states') as $key) {
            DeckState::query()->firstOrCreate(['key' => $key], ['value' => false]);
        }

        foreach ($this->pages() as $sortOrder => $page) {
            $model = Page::query()->updateOrCreate(
                ['name' => $page['name']],
                ['sort_order' => $sortOrder],
            );

            foreach ($page['buttons'] as $position => $button) {
                if ($button === null) {
                    continue;
                }

                Button::query()->updateOrCreate(
                    ['page_id' => $model->id, 'position' => $position],
                    $this->attributes($button),
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $button
     * @return array<string, mixed>
     */
    private function attributes(array $button): array
    {
        $type = $button['type'];

        return [
            'label' => $button['label'],
            'action_type' => $type,
            'payload' => $button['payload'],
            'icon' => $button['icon'] ?? null,
            // App keys get their real icon extracted from the .app bundle; the
            // line icon above is only the placeholder until that happens.
            'icon_source' => $type === ActionType::App ? IconSource::Auto : IconSource::Line,
            'toggle_key' => $button['toggle'] ?? null,
            'on_label' => $button['on_label'] ?? null,
            'on_icon' => $button['on_icon'] ?? null,
        ];
    }

    /** @return list<array{name: string, buttons: list<array<string, mixed>|null>}> */
    private function pages(): array
    {
        return [
            [
                'name' => 'Dev',
                'buttons' => [
                    ['label' => 'VS Code', 'type' => ActionType::App, 'payload' => ['app' => 'Visual Studio Code'], 'icon' => 'code'],
                    ['label' => 'Terminal', 'type' => ActionType::App, 'payload' => ['app' => 'Terminal'], 'icon' => 'terminal'],
                    ['label' => 'Chrome', 'type' => ActionType::App, 'payload' => ['app' => 'Google Chrome'], 'icon' => 'globe'],
                    ['label' => 'Herd', 'type' => ActionType::App, 'payload' => ['app' => 'Herd'], 'icon' => 'server'],
                    ['label' => 'Safari', 'type' => ActionType::App, 'payload' => ['app' => 'Safari'], 'icon' => 'compass'],
                    ['label' => 'artisan serve', 'type' => ActionType::Script, 'payload' => ['path' => 'serve.sh'], 'icon' => 'play'],
                    ['label' => 'git pull', 'type' => ActionType::Script, 'payload' => ['path' => 'git-pull.sh'], 'icon' => 'git-branch'],
                    ['label' => 'cache clear', 'type' => ActionType::Script, 'payload' => ['path' => 'clear.sh'], 'icon' => 'eraser'],
                    ['label' => 'tinker', 'type' => ActionType::Script, 'payload' => ['path' => 'tinker.sh'], 'icon' => 'braces'],
                    ['label' => 'Screenshot', 'type' => ActionType::Keystroke, 'payload' => ['key' => '4', 'modifiers' => ['command', 'shift']], 'icon' => 'crop'],
                    ['label' => 'macdeck.test', 'type' => ActionType::Url, 'payload' => ['url' => 'http://macdeck.test'], 'icon' => 'external-link'],
                    ['label' => 'Deck', 'type' => ActionType::Url, 'payload' => ['url' => 'http://localhost:8000'], 'icon' => 'layout-grid'],
                    ['label' => 'Mic', 'type' => ActionType::Shortcut, 'payload' => ['name' => 'Toggle Mic Mute'], 'icon' => 'mic', 'toggle' => 'mic_muted', 'on_label' => 'Mic Off', 'on_icon' => 'mic-off'],
                    ['label' => 'Focus', 'type' => ActionType::Shortcut, 'payload' => ['name' => 'Toggle Do Not Disturb'], 'icon' => 'bell', 'toggle' => 'dnd', 'on_label' => 'DND On', 'on_icon' => 'bell-off'],
                    null,
                ],
            ],
            [
                'name' => 'Media',
                'buttons' => [
                    ['label' => 'Play / Pause', 'type' => ActionType::Media, 'payload' => ['command' => 'playpause'], 'icon' => 'play'],
                    ['label' => 'Previous', 'type' => ActionType::Media, 'payload' => ['command' => 'previous'], 'icon' => 'skip-back'],
                    ['label' => 'Next', 'type' => ActionType::Media, 'payload' => ['command' => 'next'], 'icon' => 'skip-forward'],
                    ['label' => 'Volume −', 'type' => ActionType::Media, 'payload' => ['command' => 'volume_down'], 'icon' => 'volume-1'],
                    ['label' => 'Volume +', 'type' => ActionType::Media, 'payload' => ['command' => 'volume_up'], 'icon' => 'volume-2'],
                    ['label' => 'Mute', 'type' => ActionType::Media, 'payload' => ['command' => 'mute'], 'icon' => 'volume-2', 'toggle' => 'output_muted', 'on_label' => 'Muted', 'on_icon' => 'volume-x'],
                    ['label' => 'Spotify', 'type' => ActionType::App, 'payload' => ['app' => 'Spotify'], 'icon' => 'music'],
                    ['label' => 'Music', 'type' => ActionType::App, 'payload' => ['app' => 'Music'], 'icon' => 'disc-3'],
                    ['label' => 'QuickTime', 'type' => ActionType::App, 'payload' => ['app' => 'QuickTime Player'], 'icon' => 'film'],
                    ['label' => 'YouTube', 'type' => ActionType::Url, 'payload' => ['url' => 'https://youtube.com'], 'icon' => 'youtube'],
                    null, null, null, null, null,
                ],
            ],
            [
                'name' => 'Meeting',
                'buttons' => [
                    ['label' => 'Zoom', 'type' => ActionType::App, 'payload' => ['app' => 'zoom.us'], 'icon' => 'video'],
                    ['label' => 'Mic', 'type' => ActionType::Shortcut, 'payload' => ['name' => 'Toggle Mic Mute'], 'icon' => 'mic', 'toggle' => 'mic_muted', 'on_label' => 'Mic Off', 'on_icon' => 'mic-off'],
                    ['label' => 'Zoom Audio', 'type' => ActionType::Keystroke, 'payload' => ['key' => 'a', 'modifiers' => ['command', 'shift']], 'icon' => 'audio-lines'],
                    ['label' => 'Zoom Video', 'type' => ActionType::Keystroke, 'payload' => ['key' => 'v', 'modifiers' => ['command', 'shift']], 'icon' => 'video-off'],
                    ['label' => 'Share Screen', 'type' => ActionType::Keystroke, 'payload' => ['key' => 's', 'modifiers' => ['command', 'shift']], 'icon' => 'monitor-up'],
                    ['label' => 'Focus', 'type' => ActionType::Shortcut, 'payload' => ['name' => 'Toggle Focus'], 'icon' => 'moon', 'toggle' => 'focus', 'on_label' => 'Focus On', 'on_icon' => 'moon-star'],
                    ['label' => 'Google Meet', 'type' => ActionType::Url, 'payload' => ['url' => 'https://meet.google.com'], 'icon' => 'users'],
                    ['label' => 'Slack', 'type' => ActionType::App, 'payload' => ['app' => 'Slack'], 'icon' => 'message-square'],
                    ['label' => 'Leave', 'type' => ActionType::Keystroke, 'payload' => ['key' => 'w', 'modifiers' => ['command']], 'icon' => 'log-out'],
                    null, null, null, null, null, null,
                ],
            ],
            [
                'name' => 'Apps',
                'buttons' => [
                    ['label' => 'Finder', 'type' => ActionType::App, 'payload' => ['app' => 'Finder'], 'icon' => 'folder'],
                    ['label' => 'Safari', 'type' => ActionType::App, 'payload' => ['app' => 'Safari'], 'icon' => 'compass'],
                    ['label' => 'Mail', 'type' => ActionType::App, 'payload' => ['app' => 'Mail'], 'icon' => 'mail'],
                    ['label' => 'Calendar', 'type' => ActionType::App, 'payload' => ['app' => 'Calendar'], 'icon' => 'calendar'],
                    ['label' => 'Notes', 'type' => ActionType::App, 'payload' => ['app' => 'Notes'], 'icon' => 'notebook-pen'],
                    ['label' => 'Messages', 'type' => ActionType::App, 'payload' => ['app' => 'Messages'], 'icon' => 'message-circle'],
                    ['label' => 'Photos', 'type' => ActionType::App, 'payload' => ['app' => 'Photos'], 'icon' => 'image'],
                    ['label' => 'Reminders', 'type' => ActionType::App, 'payload' => ['app' => 'Reminders'], 'icon' => 'list-checks'],
                    ['label' => 'Settings', 'type' => ActionType::App, 'payload' => ['app' => 'System Settings'], 'icon' => 'settings'],
                    ['label' => 'Activity', 'type' => ActionType::App, 'payload' => ['app' => 'Activity Monitor'], 'icon' => 'activity'],
                    ['label' => 'Preview', 'type' => ActionType::App, 'payload' => ['app' => 'Preview'], 'icon' => 'file-image'],
                    ['label' => 'Lock Screen', 'type' => ActionType::Keystroke, 'payload' => ['key' => 'q', 'modifiers' => ['command', 'control']], 'icon' => 'lock'],
                    null, null, null,
                ],
            ],
        ];
    }
}
