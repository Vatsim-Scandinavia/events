<?php

namespace App\Integrations\Discord;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Services\EventBanners;
use Carbon\CarbonImmutable;

/**
 * What Announcements and Reminders say, as Discord Components V2 messages: a card with the
 * banner, the Event's name, its facts and a link to it. Never more than the public Event page
 * shows, and nothing staff typed is read as markdown or can ping anyone.
 */
class EventsChannelContent
{
    /** Discord's flag for a message made of components. */
    private const int IS_COMPONENTS_V2 = 1 << 15;

    private const int ACCENT = 0x2B6CB0;

    private const array DIVIDER = ['type' => 14, 'divider' => true, 'spacing' => 2];

    /**
     * @return array<string, mixed>
     */
    public static function announcement(Event $event, EventOccurrence $next): array
    {
        $heading = '## '.Discord::plain($event->name).($event->summary !== null ? "\n\n".Discord::plain($event->summary) : '');

        return [
            'flags' => self::IS_COMPONENTS_V2,
            'components' => [self::card($event, $heading, [
                '🗓️ '.self::timestamp($next->starts_at, 'F').' – '.self::timestamp($next->ends_at, 't'),
                self::repeats($event),
                self::fir($event),
            ])],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /**
     * Pings the Event notification role, when there is one, from above the card: only that
     * role, never anything staff typed.
     *
     * @return array<string, mixed>
     */
    public static function reminder(Event $event, EventOccurrence $occurrence, ?string $roleId): array
    {
        $card = self::card($event, '## ⏰ '.Discord::plain($event->name)."\nStarts ".self::timestamp($occurrence->starts_at, 'R'), [
            '🗓️ '.self::timestamp($occurrence->starts_at, 't').' – '.self::timestamp($occurrence->ends_at, 't'),
            self::fir($event),
        ]);

        return [
            'flags' => self::IS_COMPONENTS_V2,
            'components' => $roleId !== null ? [self::text("<@&{$roleId}>"), $card] : [$card],
            'allowed_mentions' => $roleId !== null
                ? ['parse' => [], 'roles' => [$roleId]]
                : ['parse' => []],
        ];
    }

    /**
     * @param  Event  $event
     * @param  string  $heading
     * @param  list<?string>  $facts
     * @return array<string, mixed>
     */
    private static function card(Event $event, string $heading, array $facts): array
    {
        $banner = app(EventBanners::class)->url($event->banner_path);

        return [
            'type' => 17,
            'accent_color' => self::ACCENT,
            'components' => array_values(array_filter([
                $banner !== null ? ['type' => 12, 'items' => [['media' => ['url' => $banner]]]] : null,
                self::text($heading),
                self::DIVIDER,
                self::text(implode("\n\n", array_filter($facts))),
                self::DIVIDER,
                ['type' => 1, 'components' => [['type' => 2, 'style' => 5, 'label' => 'View event', 'url' => route('events.show', $event)]]],
            ])),
        ];
    }

    /**
     * How the series repeats, in the Event's own time zone, and when it ends if it does.
     */
    private static function repeats(Event $event): ?string
    {
        $rule = $event->repeats->describe($event->starts_at->setTimezone($event->timezone));

        if ($rule === null) {
            return null;
        }

        $until = self::lastDay($event);

        return $until !== null
            ? "🔁 {$rule}, until {$until->format('j F Y')}"
            : "🔁 {$rule}";
    }

    /**
     * The last day of a series that ends: the one staff picked, or the last of its dates.
     * Null for one that repeats indefinitely.
     */
    private static function lastDay(Event $event): ?CarbonImmutable
    {
        if ($event->repeat_until !== null) {
            return $event->repeat_until;
        }

        if ($event->repeat_count === null) {
            return null;
        }

        return $event->occurrences()->reorder('starts_at', 'desc')->first()?->starts_at->setTimezone($event->timezone);
    }

    private static function fir(Event $event): ?string
    {
        return $event->fir ? '📍 '.Discord::plain($event->fir->name)." ({$event->fir->icao})" : null;
    }

    /**
     * Shown in each reader's own time zone and format.
     */
    private static function timestamp(CarbonImmutable $moment, string $style): string
    {
        return "<t:{$moment->timestamp}:{$style}>";
    }

    /**
     * @return array{type: int, content: string}
     */
    private static function text(string $content): array
    {
        return ['type' => 10, 'content' => $content];
    }
}
