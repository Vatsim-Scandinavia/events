<?php

namespace App\Services\Integrations\Discord;

use Carbon\CarbonImmutable;

/**
 * The pieces of a Discord Components V2 message the Hub's cards are made of: a coloured
 * container holding text, dividers and a link button.
 */
class Components
{
    /** Discord's flag for a message made of components. */
    public const int FLAG = 1 << 15;

    /** The most text Discord takes across all of a message's components. */
    public const int MAX_TEXT = 4000;

    /** The most components Discord takes in one message, nested ones included. */
    public const int MAX_COMPONENTS = 40;

    public const int ACCENT = 0x2B6CB0;

    /** For a card with nothing coming up. */
    public const int MUTED = 0x6B7280;

    /**
     * @param  int  $accent
     * @param  list<array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    public static function container(int $accent, array $components): array
    {
        return ['type' => 17, 'accent_color' => $accent, 'components' => $components];
    }

    /**
     * @return array{type: int, content: string}
     */
    public static function text(string $content): array
    {
        return ['type' => 10, 'content' => $content];
    }

    /**
     * A line across the card, or only a gap when it isn't visible.
     *
     * @param  bool  $visible
     * @return array{type: int, divider: bool, spacing: int}
     */
    public static function divider(bool $visible = true): array
    {
        return ['type' => 14, 'divider' => $visible, 'spacing' => $visible ? 2 : 1];
    }

    /**
     * A row with one button that opens the URL.
     *
     * @param  string  $label
     * @param  string  $url
     * @return array<string, mixed>
     */
    public static function linkButton(string $label, string $url): array
    {
        return ['type' => 1, 'components' => [['type' => 2, 'style' => 5, 'label' => $label, 'url' => $url]]];
    }

    /**
     * Shown in each reader's own time zone and format.
     */
    public static function timestamp(CarbonImmutable $moment, string $style): string
    {
        return "<t:{$moment->timestamp}:{$style}>";
    }
}
