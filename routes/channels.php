<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Broadcast channels
|--------------------------------------------------------------------------
|
| The deck broadcasts on one public channel, `deck`. There are no user
| accounts to authorise against: what keeps the stream private is that a
| client needs REVERB_APP_KEY to connect at all, and that key is only served
| in the page, which LAN mode puts behind PIN pairing.
|
| In USB mode the websocket is on 127.0.0.1 and reachable only through
| `adb reverse`, so nothing on the network can see it.
|
*/
