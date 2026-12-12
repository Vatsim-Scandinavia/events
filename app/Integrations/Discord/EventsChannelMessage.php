<?php

namespace App\Integrations\Discord;

use App\Integrations\ConnectionFailed;
use App\Integrations\Integrations;

/**
 * A message the Hub keeps in the Events channel (an Announcement or a Reminder): posted through
 * the events webhook, then edited and Withdrawn through the webhook that posted it.
 *
 * @property ?string $posted_webhook
 * @property ?string $message_id
 * @property ?string $rendered_hash
 * @property ?string $failure
 */
trait EventsChannelMessage
{
    /**
     * Posts the message, or edits it when what it shows has changed. One deleted in Discord is
     * taken as Withdrawn by staff, and never posted again.
     *
     * @param  array<string, mixed>  $content
     * @return bool false when there was nothing to post through, or it was deleted in Discord
     *
     * @throws ConnectionFailed
     * @throws WebhookRefused
     */
    public function show(array $content): bool
    {
        $hash = hash('sha256', (string) json_encode($content));

        if ($this->message_id !== null && $this->rendered_hash === $hash && $this->failure === null) {
            return true;
        }

        if ($this->message_id !== null) {
            if (! (new Webhook((string) $this->posted_webhook))->edit($this->message_id, $content)) {
                $this->fill(['posted_webhook' => null, 'message_id' => null, 'rendered_hash' => null, 'failure' => null, 'withdrawn_at' => now()])->save();

                return false;
            }

            $this->fill(['rendered_hash' => $hash, 'failure' => null])->save();

            return true;
        }

        $webhook = self::eventsWebhook();

        if ($webhook === null) {
            return false;
        }

        $posted = (new Webhook($webhook))->post($content);
        $this->fill(['posted_webhook' => $webhook, 'message_id' => $posted['id'], 'rendered_hash' => $hash, 'failure' => null])->save();

        return true;
    }

    /**
     * Deletes the message through the webhook that posted it. One Discord no longer knows, or
     * won't let delete, leaves nothing more to try.
     *
     * @throws ConnectionFailed
     */
    public function withdraw(): void
    {
        if ($this->message_id !== null) {
            try {
                (new Webhook((string) $this->posted_webhook))->delete($this->message_id);
            } catch (WebhookRefused) {
                //
            }
        }

        $this->fill(['posted_webhook' => null, 'message_id' => null, 'rendered_hash' => null, 'failure' => null, 'withdrawn_at' => now()])->save();
    }

    private static function eventsWebhook(): ?string
    {
        $webhook = app(Integrations::class)->configuration(app(Discord::class))->get('events_webhook');

        return filled($webhook) ? (string) $webhook : null;
    }
}
