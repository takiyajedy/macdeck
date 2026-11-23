<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Connection mode
    |--------------------------------------------------------------------------
    |
    | usb = adb reverse over USB-C (bind 127.0.0.1, no PIN)
    | lan = same Wi-Fi (bind 0.0.0.0, PIN pairing required)
    |
    */

    'mode' => env('DECK_MODE', 'usb'),

    'port' => (int) env('DECK_PORT', 8000),
    'reverb_port' => (int) env('REVERB_PORT', 8080),

    /*
    | Host headers accepted in USB mode (DNS-rebinding guard).
    | macdeck.test = Herd's auto site, for editing from the Mac's own browser.
    */

    'usb_allowed_hosts' => ['localhost', '127.0.0.1', 'macdeck.test'],

    /*
    | Only scripts inside this directory can be run by a `script` key. Paths are
    | resolved with realpath() and anything outside is rejected.
    */

    'scripts_path' => env('DECK_SCRIPTS_PATH') ?: base_path('deck-scripts'),

    /*
    | Where to look for adb when it is not on PATH (USB mode).
    */

    'adb_paths' => ['/opt/homebrew/bin/adb', '/usr/local/bin/adb'],

    'pin_ttl_minutes' => 10,

    'grid' => ['cols' => 5, 'rows' => 3],

    /*
    | How many action_logs rows to keep.
    */

    'log_limit' => (int) env('DECK_LOG_LIMIT', 200),

    /*
    | Toggle states a key can bind to via `buttons.toggle_key`.
    */

    'states' => ['mic_muted', 'dnd', 'focus', 'output_muted'],

];
