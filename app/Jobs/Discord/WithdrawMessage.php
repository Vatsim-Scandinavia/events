<?php

namespace App\Jobs\Discord;

use App\Exceptions\ConnectionFailed;
use App\Exceptions\Discord\WebhookRefused;
use App\Services\Integrations\Discord\Discord;
use App\Services\Integrations\Discord\Webhook;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Removes a Discord Message through the webhook it was posted with, once its feature is switched
 * off and nothing keeps it up to date. Encrypted on the queue, as it carries the webhook.
 */
class WithdrawMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Discord is down or rate-limiting: wait longer each time, then every 15 minutes. */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public string $webhook, public string $messageId) {}

    /**
     * Nothing else remembers the message, so it keeps trying for as long as an outage could last.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addWeek();
    }

    /**
     * A webhook Discord no longer knows has nothing left to delete.
     *
     * @throws ConnectionFailed to try again later
     */
    public function handle(): void
    {
        try {
            (new Webhook($this->webhook))->delete($this->messageId);
        } catch (WebhookRefused) {
            //
        }
    }
}
