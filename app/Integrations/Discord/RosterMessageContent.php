<?php

namespace App\Integrations\Discord;

use App\Enums\RosterState;
use App\Enums\StaffingMode;
use App\Models\Event;
use App\Models\EventSection;
use App\Models\User;
use App\Services\DisplayTime;
use App\Staffing\Roster;
use App\Staffing\RosterItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What an Event's Roster message says, as a Discord Components V2 card: its next upcoming date
 * that isn't cancelled, and who works which position then. Never more than the public Event
 * page shows, and nothing people typed is read as markdown or can ping anyone.
 */
class RosterMessageContent
{
    /** The card's own components besides its blocks: container, heading, last divider, button row and button. */
    private const int FRAME_COMPONENTS = 5;

    /**
     * @return array<string, mixed>
     */
    public static function for(Event $event): array
    {
        $url = route('events.show', $event);
        $heading = '## '.Discord::plain($event->name);
        $occurrence = $event->isCancelled() ? null : $event->occurrences()
            ->whereNull('cancelled_at')
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->first();

        if ($occurrence === null) {
            $status = $event->isCancelled() ? 'Event cancelled.' : 'No upcoming dates.';

            return self::message(Components::MUTED, ["{$heading}\n{$status}"], [], 'View event', $url);
        }

        $heading .= "\n🗓️ ".Components::timestamp($occurrence->starts_at, 'F').' · `'.(new DisplayTime)->range($occurrence->starts_at, $occurrence->ends_at).'`';
        $roster = Roster::of($occurrence);

        if ($roster->state() === RosterState::Unpublished) {
            return self::message(Components::ACCENT, [$heading], ['Roster not published yet.'], 'View event', $url);
        }

        if ($roster->items()->isEmpty()) {
            return self::message(Components::ACCENT, [$heading], ['No positions to staff yet.'], 'View event', $url);
        }

        if ($event->staffing_mode === StaffingMode::Shifts) {
            $heading .= "\n".self::openShifts($roster->items());
        }

        return self::message(
            Components::ACCENT,
            [$heading],
            self::sections($roster->items(), Components::MAX_TEXT - mb_strlen($heading)),
            $event->staffing_mode === StaffingMode::Shifts ? 'Book on the Hub' : 'See the roster',
            $url,
        );
    }

    /**
     * The card: the heading, the body's blocks below a divider, and the button. A block that
     * starts with a Section's label is set off by a gap; any other after the first, by a line.
     *
     * @param  int  $accent
     * @param  list<string>  $heading
     * @param  list<string>  $blocks
     * @param  string  $button
     * @param  string  $url
     * @return array<string, mixed>
     */
    private static function message(int $accent, array $heading, array $blocks, string $button, string $url): array
    {
        $components = [Components::text(implode("\n", $heading))];

        foreach ($blocks as $index => $block) {
            $components[] = $index === 0 ? Components::divider() : Components::divider(! str_starts_with($block, '### '));
            $components[] = Components::text($block);
        }

        $components[] = Components::divider();
        $components[] = Components::linkButton($button, $url);

        return [
            'flags' => Components::FLAG,
            // Clears what a Roster message posted as an embed showed, when it's edited into a card.
            'content' => null,
            'embeds' => [],
            'components' => [Components::container($accent, $components)],
            // Event and controller names are typed by people, so never let them ping anyone.
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /**
     * @param  Collection<int, RosterItem>  $items
     */
    private static function openShifts(Collection $items): string
    {
        $open = $items->filter(fn (RosterItem $item) => $item->controller() === null)->count();

        return $open === 0
            ? '✅ Fully booked'
            : "**{$open} of {$items->count()} ".Str::plural('shift', $items->count()).' open**';
    }

    /**
     * One block per Section, its label on top, holding its positions and their lines. Cut short
     * with a count of what's left once the text would pass Discord's limit, and the last blocks
     * are run together before there would be too many components.
     *
     * @param  Collection<int, RosterItem>  $items
     * @param  int  $maxLength  What's left of Discord's limit after the heading.
     * @return list<string>
     */
    private static function sections(Collection $items, int $maxLength): array
    {
        $byCallsign = $items->groupBy(fn (RosterItem $item) => $item->position->callsign);
        $total = $items->count();
        $shown = 0;
        $blocks = [];
        $text = null;
        $currentSection = null;
        $firstInBlock = true;

        foreach ($byCallsign as $callsign => $positionItems) {
            /** @var ?EventSection $section */
            $section = $positionItems->first()->section;

            if ($text === null || ($section !== null && $section->id !== $currentSection?->id)) {
                if ($text !== null) {
                    $blocks[] = rtrim($text);
                }

                $text = $section !== null
                    ? '### '.Discord::plain($section->label)."\n"
                    : '';
                $firstInBlock = true;
            }

            $currentSection = $section;
            $heading = ($firstInBlock ? '' : "\n").'**'.Discord::plain($callsign)."**\n";
            $firstInBlock = false;

            foreach ($positionItems->values() as $index => $item) {
                $addition = ($index === 0 ? $heading : '').self::line($item->startsAt, $item->endsAt, $item->controller())."\n";
                $more = '…and '.($total - $shown).' more on the Hub.';
                // Each block may yet be run into another, two line breaks apart.
                $used = array_sum(array_map(fn (string $block) => mb_strlen($block) + 2, $blocks));

                if ($used + mb_strlen($text.$addition."\n".$more) > $maxLength) {
                    $blocks[] = ltrim(rtrim($text)."\n\n".$more);

                    return self::fitComponents($blocks);
                }

                $text .= $addition;
                $shown++;
            }
        }

        $blocks[] = rtrim((string) $text);

        return self::fitComponents($blocks);
    }

    /**
     * Each block takes a divider and a text component, so blocks past what Discord allows are
     * run into the last one that fits.
     *
     * @param  list<string>  $blocks
     * @return list<string>
     */
    private static function fitComponents(array $blocks): array
    {
        $maxBlocks = intdiv(Components::MAX_COMPONENTS - self::FRAME_COMPONENTS, 2);

        if (count($blocks) <= $maxBlocks) {
            return $blocks;
        }

        return [...array_slice($blocks, 0, $maxBlocks - 1), implode("\n\n", array_slice($blocks, $maxBlocks - 1))];
    }

    private static function line(CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?User $controller): string
    {
        $span = (new DisplayTime)->range($startsAt, $endsAt);

        return $controller ? "`{$span}` ".Discord::plain($controller->displayName()).($controller->showsCidBesideName() ? " ({$controller->id})" : '') : "`{$span}` *open*";
    }
}
