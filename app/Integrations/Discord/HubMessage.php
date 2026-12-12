<?php

namespace App\Integrations\Discord;

use App\Integrations\ConnectionFailed;

/**
 * A Hub message (an Announcement, a Reminder or a Roster message): posted through a webhook,
 * edited while what it shows changes, and deleted through the webhook that posted it. Each kind
 * says only which webhook it posts through and what being deleted in Discord means. Failures
 * are recorded on the message, so they need attention until Discord takes it.
 *
 * @property ?string $posted_webhook
 * @property ?string $message_id
 * @property ?string $rendered_hash
 * @property ?string $failure
 */
trait HubMessage
{
    /**
     * Posts the message, or edits it when what it shows has changed. One posted through another
     * webhook than it should be is deleted first, so the channel never shows two.
     *
     * @param  array<string, mixed>  $content
     * @return bool false when there was nothing to post through, it was Withdrawn, or Discord refused it
     *
     * @throws ConnectionFailed to try again later
     */
    public function show(array $content): bool
    {
        $hash = hash('sha256', (string) json_encode($content));
        $webhook = $this->webhookToPostThrough();

        try {
            if ($this->message_id !== null && $this->posted_webhook !== $webhook) {
                $this->deleteInDiscord();
                $this->forget(withdrawn: false);
                $this->save();
            }

            if ($this->message_id !== null && $this->rendered_hash === $hash && $this->failure === null) {
                return true;
            }

            if ($this->message_id !== null) {
                if ((new Webhook((string) $this->posted_webhook))->edit($this->message_id, $content)) {
                    $this->fill(['rendered_hash' => $hash, 'failure' => null])->save();

                    return true;
                }

                $this->forget(withdrawn: ! $this->repostsWhenDeletedInDiscord());

                if (! $this->repostsWhenDeletedInDiscord()) {
                    $this->save();

                    return false;
                }
            }

            if ($webhook === null) {
                return false;
            }

            $reply = (new Webhook($webhook))->post($content);
            $this->fill(['posted_webhook' => $webhook, 'message_id' => $reply['id'], 'rendered_hash' => $hash, 'failure' => null])->save();
            $this->posted($reply);

            return true;
        } catch (WebhookRefused $refused) {
            $this->fill(['failure' => $refused->getMessage()])->save();

            return false;
        } catch (ConnectionFailed $failed) {
            $this->fill(['failure' => $failed->getMessage()])->save();

            throw $failed;
        }
    }

    /**
     * Deletes the message in Discord now, then forgets it.
     *
     * @throws ConnectionFailed to try again later
     */
    public function withdraw(): void
    {
        try {
            $this->deleteInDiscord();
        } catch (ConnectionFailed $failed) {
            $this->fill(['failure' => $failed->getMessage()])->save();

            throw $failed;
        }

        $this->forget(withdrawn: ! $this->repostsWhenDeletedInDiscord());
        $this->save();
    }

    /**
     * Forgets the message now, once nothing will keep it up to date, and deletes it in Discord
     * through a queued job that keeps trying for as long as an outage could last.
     */
    public function withdrawLater(): void
    {
        if ($this->message_id !== null) {
            WithdrawMessage::dispatch((string) $this->posted_webhook, $this->message_id)->afterCommit();
        }

        $this->delete();
    }

    /**
     * The webhook the message should be posted through, or null when there's none.
     */
    abstract protected function webhookToPostThrough(): ?string;

    /**
     * Whether one deleted in Discord is posted again. Otherwise it's taken as Withdrawn by staff.
     */
    protected function repostsWhenDeletedInDiscord(): bool
    {
        return false;
    }

    /**
     * Learns what Discord's reply to a new message tells about it.
     *
     * @param  array{id: string, channel_id: ?string, name: ?string}  $reply
     * @return void
     */
    protected function posted(array $reply): void {}

    /**
     * One Discord no longer knows, or won't let delete, leaves nothing more to try.
     *
     * @throws ConnectionFailed
     */
    private function deleteInDiscord(): void
    {
        if ($this->message_id === null) {
            return;
        }

        try {
            (new Webhook((string) $this->posted_webhook))->delete($this->message_id);
        } catch (WebhookRefused) {
            //
        }
    }

    /**
     * Forgets the posted message, unsaved. A Withdrawn one is never posted again.
     */
    private function forget(bool $withdrawn): void
    {
        $this->fill(['posted_webhook' => null, 'message_id' => null, 'rendered_hash' => null, 'failure' => null]);

        if ($withdrawn) {
            $this->fill(['withdrawn_at' => now()]);
        }
    }
}
