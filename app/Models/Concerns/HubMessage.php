<?php

namespace App\Models\Concerns;

use App\Exceptions\ConnectionFailed;
use App\Exceptions\Discord\WebhookRefused;
use App\Jobs\Discord\WithdrawMessage;
use App\Models\Discord\Announcement;
use App\Models\Discord\Reminder;
use App\Services\Integrations\Discord\Discord;
use App\Services\Integrations\Discord\Webhook;

/**
 * A Discord Message (an Announcement, a Reminder or a Roster Message): posted through a webhook,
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
     * @return bool false when there was nothing to post through, it was removed for good, or Discord refused it
     *
     * @throws ConnectionFailed to try again later
     */
    public function show(array $content): bool
    {
        try {
            return $this->postOrEdit($content);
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
     * Whether one deleted in Discord is posted again. Otherwise it's taken as removed for good by
     * staff.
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
     * @param  array<string, mixed>  $content
     * @return bool
     *
     * @throws ConnectionFailed
     * @throws WebhookRefused
     */
    private function postOrEdit(array $content): bool
    {
        $hash = hash('sha256', (string) json_encode($content));
        $webhook = $this->webhookToPostThrough();

        if ($this->isPostedThroughAnotherWebhook($webhook)) {
            $this->deleteInDiscord();
            $this->forget(withdrawn: false);
            $this->save();
        }

        if ($this->message_id === null) {
            return $this->postThrough($webhook, $content, $hash);
        }

        if ($this->alreadyShows($hash)) {
            return true;
        }

        $isEdited = (new Webhook((string) $this->posted_webhook))->edit($this->message_id, $content);

        if (! $isEdited) {
            return $this->afterDeletedInDiscord($webhook, $content, $hash);
        }

        $this->fill(['rendered_hash' => $hash, 'failure' => null])->save();

        return true;
    }

    private function isPostedThroughAnotherWebhook(?string $webhook): bool
    {
        return $this->message_id !== null && $this->posted_webhook !== $webhook;
    }

    /**
     * Whether Discord already shows this content, with no failure left to clear.
     */
    private function alreadyShows(string $hash): bool
    {
        return $this->rendered_hash === $hash && $this->failure === null;
    }

    /**
     * Posts it again, or takes it as removed for good by staff, depending on the kind.
     *
     * @param  ?string  $webhook
     * @param  array<string, mixed>  $content
     * @param  string  $hash
     * @return bool
     *
     * @throws ConnectionFailed
     * @throws WebhookRefused
     */
    private function afterDeletedInDiscord(?string $webhook, array $content, string $hash): bool
    {
        $reposts = $this->repostsWhenDeletedInDiscord();

        $this->forget(withdrawn: ! $reposts);

        if (! $reposts) {
            $this->save();

            return false;
        }

        return $this->postThrough($webhook, $content, $hash);
    }

    /**
     * @param  ?string  $webhook
     * @param  array<string, mixed>  $content
     * @param  string  $hash
     * @return bool false when there's no webhook to post through
     *
     * @throws ConnectionFailed
     * @throws WebhookRefused
     */
    private function postThrough(?string $webhook, array $content, string $hash): bool
    {
        if ($webhook === null) {
            return false;
        }

        $reply = (new Webhook($webhook))->post($content);

        $this->fill(['posted_webhook' => $webhook, 'message_id' => $reply['id'], 'rendered_hash' => $hash, 'failure' => null])->save();

        $this->posted($reply);

        return true;
    }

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
     * Forgets the posted message, unsaved. One removed for good is never posted again.
     */
    private function forget(bool $withdrawn): void
    {
        $this->fill(['posted_webhook' => null, 'message_id' => null, 'rendered_hash' => null, 'failure' => null]);

        if ($withdrawn) {
            $this->fill(['withdrawn_at' => now()]);
        }
    }
}
