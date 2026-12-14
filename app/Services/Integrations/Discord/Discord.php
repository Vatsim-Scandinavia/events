<?php

namespace App\Services\Integrations\Discord;

use App\Exceptions\ConnectionFailed;
use App\Exceptions\Discord\BotRefused;
use App\Exceptions\Discord\WebhookRefused;
use App\Services\Integrations\Configuration;
use App\Services\Integrations\Integration;
use App\Services\Integrations\Integrations;
use App\Services\Integrations\Setting;

/**
 * The vACC's Discord server, posted to through channel webhooks. A bot token is only used to
 * clear Roster channels, through Discord's REST API from the Hub's own jobs, with no bot
 * process to run (see docs/adr/0003). Discord shows what happens on the Hub; nothing is booked
 * from it. Webhooks must match WEBHOOK_PATTERN and are only called through Webhook, so they
 * only ever reach Discord.
 */
class Discord extends Integration
{
    /** What a channel webhook's URL looks like, on either of Discord's domains. */
    public const string WEBHOOK_PATTERN = '#^https://(?:(?:ptb|canary)\.)?discord(?:app)?\.com/api/webhooks/\d+/[\w-]+$#';

    /**
     * Text shown as typed, not as Discord markdown, so nothing staff or controllers write can
     * format the message or make a link.
     */
    public static function plain(?string $text): string
    {
        return (string) preg_replace('/([\\\\*_`~|>\[\]()#-])/', '\\\\$1', (string) $text);
    }

    public function key(): string
    {
        return 'discord';
    }

    public function name(): string
    {
        return 'Discord';
    }

    public function description(): string
    {
        return 'Your vACC’s Discord server: published events are announced in its events channel and reminded of before each date, each event’s roster is kept up to date in its own channel, and that channel can be cleared once a date has ended.';
    }

    public function settings(): array
    {
        return [
            new Setting(
                'events_webhook',
                'Events channel webhook',
                'DISCORD_EVENTS_WEBHOOK',
                ['string', 'max:255', 'regex:'.self::WEBHOOK_PATTERN],
                secret: true,
                required: false,
                description: 'A webhook on the channel events are announced and reminded of in (Server Settings → Integrations → Webhooks → Copy Webhook URL).',
            ),
            new Setting(
                'announcement_stale_days',
                'Announcement stale limit (days)',
                'DISCORD_ANNOUNCEMENT_STALE_DAYS',
                ['integer', 'between:1,365'],
                required: false,
                description: 'How long an announcement stays up before it’s deleted, even if the event has dates left. Leave empty for '.EventAnnouncements::DEFAULT_STALE_LIMIT_DAYS.' days.',
            ),
            new Setting(
                'reminder_lead_minutes',
                'Reminder lead time (minutes)',
                'DISCORD_REMINDER_LEAD_MINUTES',
                ['integer', 'between:1,10080'],
                required: false,
                description: 'How long before each date starts its reminder is posted. Leave empty for '.EventReminders::DEFAULT_LEAD_MINUTES.' minutes.',
            ),
            new Setting(
                'event_notification_role',
                'Event notification role ID',
                'DISCORD_EVENT_NOTIFICATION_ROLE',
                ['string', 'regex:/^\\d{17,20}$/'],
                required: false,
                description: 'The role reminders ping (Server Settings → Roles → right-click the role → Copy Role ID, with Developer Mode on). Leave empty to post reminders without a ping.',
            ),
            new Setting(
                'bot_token',
                'Bot token',
                'DISCORD_BOT_TOKEN',
                ['string', 'max:255'],
                secret: true,
                required: false,
                description: 'Only for clearing roster channels. A bot from the Discord Developer Portal (Bot → Reset Token), added to your server, that can view each roster channel, read its message history and manage its messages.',
            ),
        ];
    }

    public function features(): array
    {
        return [new EventAnnouncements, new EventReminders, new RosterMessages, new ClearRosterChannels];
    }

    public function testConnection(Configuration $configuration): void
    {
        if ($configuration->hasFeature('announcements') || $configuration->hasFeature('reminders')) {
            $this->checkWebhook($configuration->get('events_webhook'), 'events channel');
        }

        if ($configuration->hasFeature('clearing')) {
            $this->checkBot($configuration->get('bot_token'));
        }
    }

    /**
     * The webhook Announcements and Reminders are posted through, or null when none is set.
     */
    public function eventsWebhook(): ?string
    {
        $webhook = app(Integrations::class)->configuration($this)->get('events_webhook');

        return filled($webhook) ? (string) $webhook : null;
    }

    /**
     * Fetching a webhook needs no other credentials, and fails once it's been deleted.
     *
     * @throws ConnectionFailed
     */
    private function checkWebhook(mixed $webhook, string $channel): void
    {
        if (blank($webhook)) {
            throw new ConnectionFailed("Enter the {$channel} webhook first.");
        }

        try {
            (new Webhook((string) $webhook))->check();
        } catch (WebhookRefused) {
            throw new ConnectionFailed("Discord doesn’t know the {$channel} webhook. It may have been deleted; copy a new one.");
        }
    }

    /**
     * Only a token Discord accepts can read the bot's own user. Whether it may clear a
     * channel shows once it tries.
     *
     * @throws ConnectionFailed
     */
    private function checkBot(mixed $token): void
    {
        if (blank($token)) {
            throw new ConnectionFailed('Enter the bot token first.');
        }

        try {
            (new Bot((string) $token))->check();
        } catch (BotRefused $refused) {
            throw new ConnectionFailed($refused->getMessage());
        }
    }
}
