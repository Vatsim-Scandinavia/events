<?php

namespace App\Integrations\Discord;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Event's Announcement in the Events channel. Made when the Event is published, so Events
 * published before Announcements were kept have none. Once Withdrawn it is never posted again.
 *
 * @property int $event_id
 * @property ?CarbonImmutable $announced_at When it was first posted, which the stale limit counts from.
 * @property ?CarbonImmutable $withdrawn_at
 */
class Announcement extends Model
{
    use EventsChannelMessage;

    protected $table = 'discord_announcements';

    /**
     * @var list<string>
     */
    protected $fillable = ['event_id', 'posted_webhook', 'message_id', 'rendered_hash', 'failure', 'announced_at', 'withdrawn_at'];

    /**
     * The webhook is a secret, so it's never serialized.
     *
     * @var list<string>
     */
    protected $hidden = ['posted_webhook'];

    /**
     * Anyone holding a webhook can post to its channel, so it's encrypted at rest.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'posted_webhook' => 'encrypted',
            'announced_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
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
