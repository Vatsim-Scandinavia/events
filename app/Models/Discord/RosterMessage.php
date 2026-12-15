<?php

namespace App\Models\Discord;

use App\Jobs\Discord\UpdateRosterMessage;
use App\Models\Concerns\DiscordMessage;
use App\Models\Event;
use App\Services\Integrations\Discord\Discord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Event's Roster channel webhook, and the Roster message the Hub posted.
 *
 * The event form only ever writes the webhook wanted (null once removed) and its channel;
 * UpdateRosterMessage alone writes the message: which webhook posted it and its id. So a
 * replaced webhook's message stays known until it's deleted in Discord, and a form save
 * can't race the job over the same columns.
 *
 * @property int $event_id
 * @property ?string $webhook
 * @property ?string $channel_id Null until Discord confirms it.
 * @property ?string $webhook_name
 * @property ?CarbonImmutable $cleared_through Null until Clearing first watches the channel.
 * @property ?string $clearing_failure
 * @property ?CarbonImmutable $clearing_failed_at When Clearing was last turned down for good, not for an outage.
 */
class RosterMessage extends Model
{
    use DiscordMessage;

    protected $table = 'discord_roster_messages';

    /**
     * @var list<string>
     */
    protected $fillable = ['event_id', 'webhook', 'channel_id', 'webhook_name', 'posted_webhook', 'message_id', 'rendered_hash', 'failure', 'cleared_through', 'clearing_failure', 'clearing_failed_at'];

    /**
     * Webhooks are secrets, so they're never serialized.
     *
     * @var list<string>
     */
    protected $hidden = ['webhook', 'posted_webhook'];

    /**
     * Anyone holding a webhook can post to its channel, so they're encrypted at rest.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'webhook' => 'encrypted',
            'posted_webhook' => 'encrypted',
            'cleared_through' => 'immutable_datetime',
            'clearing_failed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * The webhook wanted on the Event. One posted through a webhook since replaced is deleted,
     * then posted again through the new one.
     */
    protected function webhookToPostThrough(): ?string
    {
        return $this->webhook;
    }

    /**
     * A Roster stays up while its Event has one: deleted in Discord, it's posted again.
     */
    protected function repostsWhenDeletedInDiscord(): bool
    {
        return true;
    }

    /**
     * A webhook saved while Discord was down learns its channel from its first post. Written
     * apart from the model, so a form save of a new webhook meanwhile isn't overwritten.
     *
     * @param  array{id: string, channel_id: ?string, name: ?string}  $reply
     * @return void
     */
    protected function posted(array $reply): void
    {
        self::query()
            ->whereKey($this->id)
            ->whereNull('channel_id')
            ->update(['channel_id' => $reply['channel_id'], 'webhook_name' => $reply['name']]);
    }
}
