<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Before the description editor understood Markdown links, typing or pasting [text](url) saved it
 * escaped, as \[text\](url), or as \[text\]([url](url)) when the address was linked as well. Both
 * showed the brackets on the event page, and the editor keeps them that way, so they become links.
 */
return new class extends Migration
{
    private const ESCAPED_LINK = '/(?<!\\\\)\\\\\[((?:[^\\\\\[\]\n]|\\\\[^\[\]\n])+)\\\\\]\((?:\[(?:[^\]\n]|\\\\.)*\]\(((?:https?|mailto):[^\s()]+)\)|((?:https?|mailto):[^\s()]+))\)/i';

    public function up(): void
    {
        DB::table('events')->where('description', 'like', '%](%')->lazyById()->each(function (object $event) {
            $repaired = preg_replace_callback(
                self::ESCAPED_LINK,
                fn (array $match) => '['.$match[1].']('.($match[2] !== '' ? $match[2] : $match[3]).')',
                $event->description,
            );

            if ($repaired !== $event->description) {
                DB::table('events')->where('id', $event->id)->update(['description' => $repaired]);
            }
        });
    }

    /**
     * The escaped links were a fault, so they aren't put back.
     */
    public function down(): void
    {
        //
    }
};
