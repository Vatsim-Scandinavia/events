<?php

use App\Services\Integrations\ControlCenter\ControlCenter;
use App\Services\Integrations\Discord\Discord;

return [

    /*
    |--------------------------------------------------------------------------
    | Integrations
    |--------------------------------------------------------------------------
    |
    | The Integrations the Hub offers (classes extending
    | App\Services\Integrations\Integration). Administrators switch them on
    | and set them up on the Integrations admin page.
    |
    */

    'registered' => [
        ControlCenter::class,
        Discord::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings Set On The Server
    |--------------------------------------------------------------------------
    |
    | Setting an Integration's setting here locks it: the app shows it as set
    | by the server and Administrators can't change it. Keyed by the
    | Integration's key, then the setting's key, each read from the Setting's
    | environment variable.
    |
    */

    'settings' => [
        'control-center' => [
            'url' => env('CONTROL_CENTER_URL'),
            'token' => env('CONTROL_CENTER_TOKEN'),
            'areas' => env('CONTROL_CENTER_AREAS'),
        ],
        'discord' => [
            'events_webhook' => env('DISCORD_EVENTS_WEBHOOK'),
            'bot_token' => env('DISCORD_BOT_TOKEN'),
            'announcement_stale_days' => env('DISCORD_ANNOUNCEMENT_STALE_DAYS'),
            'reminder_lead_minutes' => env('DISCORD_REMINDER_LEAD_MINUTES'),
            'event_notification_role' => env('DISCORD_EVENT_NOTIFICATION_ROLE'),
        ],
    ],

];
