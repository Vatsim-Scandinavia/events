<?php

namespace App\Integrations\Discord;

use App\Models\Event;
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
 * @property ?string $posted_webhook
 * @property ?string $message_id
 * @property ?string $rendered_hash
 * @property ?string $failure
 * @property ?CarbonImmutable $cleared_through Null until Clearing first watches the channel.
 * @property ?string $clearing_failure
 * @property ?CarbonImmutable $clearing_failed_at When Clearing was last turned down for good, not for an outage.
 */
class RosterMessage extends Model
{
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
}
