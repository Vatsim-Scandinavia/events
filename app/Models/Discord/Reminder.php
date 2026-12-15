<?php

namespace App\Models\Discord;

use App\Models\Concerns\DiscordMessage;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Services\Integrations\Discord\Discord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The Reminder for one Occurrence in the Events channel, from when it's first tried until the
 * Occurrence ends. One never posted, with a failure, gave up once its Occurrence started.
 * One deleted in Discord is kept as removed, so it isn't posted again.
 *
 * @property int $event_id
 * @property int $event_occurrence_id
 * @property ?CarbonImmutable $withdrawn_at
 */
class Reminder extends Model
{
    use DiscordMessage;

    protected $table = 'discord_reminders';

    /**
     * @var list<string>
     */
    protected $fillable = ['event_id', 'event_occurrence_id', 'posted_webhook', 'message_id', 'rendered_hash', 'failure', 'withdrawn_at'];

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
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    /**
     * The webhook that posted it, or the events webhook for a new one.
     */
    protected function webhookToPostThrough(): ?string
    {
        return $this->posted_webhook ?? app(Discord::class)->eventsWebhook();
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<EventOccurrence, $this>
     */
    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(EventOccurrence::class, 'event_occurrence_id');
    }
}
