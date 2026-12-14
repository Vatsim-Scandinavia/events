<?php

namespace App\Services\Integrations\Discord;

use App\Exceptions\ConnectionFailed;
use App\Exceptions\Discord\BotRefused;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use SensitiveParameter;

/**
 * The vACC's Discord bot, called through Discord's REST API with its token, only to clear
 * Roster channels. There's no gateway connection: the Hub calls it from its own jobs. The token
 * is a secret, so it never appears in what's thrown.
 */
class Bot
{
    public const string ApiUrl = 'https://discord.com/api/v10';

    /** How many messages Discord lists, or bulk-deletes, at once. */
    public const int PageSize = 100;

    /** Discord's error code for a message it doesn't know. */
    private const int UnknownMessage = 10008;

    /** The longest wait Discord can ask for that is waited out rather than tried again later. */
    private const int MaxWaitSeconds = 10;

    /** How many times one request waits out a rate limit before giving up for now. */
    private const int MaxWaits = 5;

    /** Discord's epoch, in milliseconds, which message ids count from. */
    private const int Epoch = 1420070400000;

    public function __construct(
        #[SensitiveParameter] private string $token,
    ) {}

    /**
     * The smallest message id Discord could give a message posted at that moment, so listing
     * the messages before it lists those posted earlier.
     */
    public static function idAt(CarbonInterface $moment): string
    {
        return (string) (((int) $moment->getPreciseTimestamp(3) - self::Epoch) << 22);
    }

    public static function postedAt(string $messageId): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestampMs(((int) $messageId >> 22) + self::Epoch);
    }

    /**
     * The bot's name, which only a token Discord accepts can read.
     *
     * @throws ConnectionFailed
     * @throws BotRefused
     */
    public function check(): string
    {
        return (string) $this->send(fn (PendingRequest $http) => $http->get(self::ApiUrl.'/users/@me'))->json('username');
    }

    /**
     * Up to a page of the channel's messages posted before the given one, newest first.
     *
     * @return list<array{id: string, pinned: bool}>
     *
     * @throws ConnectionFailed
     * @throws BotRefused
     */
    public function messagesBefore(string $channelId, string $beforeId): array
    {
        $response = $this->send(fn (PendingRequest $http) => $http->get(self::ApiUrl."/channels/{$channelId}/messages", [
            'before' => $beforeId,
            'limit' => self::PageSize,
        ]));

        return collect($response->json())
            ->filter(fn (mixed $message) => is_array($message) && is_string($message['id'] ?? null))
            ->map(fn (array $message) => ['id' => $message['id'], 'pinned' => ($message['pinned'] ?? false) === true])
            ->values()
            ->all();
    }

    /**
     * Deletes 2 to 100 messages at once. Discord only allows it for messages under 14 days old.
     *
     * @param  list<string>  $messageIds
     *
     * @throws ConnectionFailed
     * @throws BotRefused
     */
    public function bulkDelete(string $channelId, array $messageIds): void
    {
        $this->send(fn (PendingRequest $http) => $http->post(self::ApiUrl."/channels/{$channelId}/messages/bulk-delete", ['messages' => $messageIds]));
    }

    /**
     * Deletes one message; one that's already gone is fine.
     *
     * @throws ConnectionFailed
     * @throws BotRefused
     */
    public function delete(string $channelId, string $messageId): void
    {
        try {
            $this->send(fn (PendingRequest $http) => $http->delete(self::ApiUrl."/channels/{$channelId}/messages/{$messageId}"));
        } catch (BotRefused $refused) {
            if ($refused->getCode() !== self::UnknownMessage) {
                throw $refused;
            }
        }
    }

    /**
     * A short rate limit is waited out, as deleting old messages one by one runs into it.
     *
     * @param  callable(PendingRequest): Response  $request
     *
     * @throws ConnectionFailed when it's worth trying again later
     * @throws BotRefused when it isn't
     */
    private function send(callable $request): Response
    {
        for ($waits = 0; ; $waits++) {
            try {
                $response = $request(Http::acceptJson()->withoutRedirecting()->timeout(10)->withToken($this->token, 'Bot'));
            } catch (ConnectionException) {
                throw new ConnectionFailed('Discord didn’t answer. Try again later.');
            }

            if ($response->successful()) {
                return $response;
            }

            $retryAfter = $response->json('retry_after');

            if ($response->status() !== 429 || ! is_numeric($retryAfter) || $retryAfter > self::MaxWaitSeconds || $waits >= self::MaxWaits) {
                break;
            }

            Sleep::for((int) ceil((float) $retryAfter * 1000))->milliseconds();
        }

        $code = is_int($response->json('code')) ? $response->json('code') : null;

        if ($response->unauthorized()) {
            throw new BotRefused('Discord doesn’t accept the bot token. It may have been reset; copy a new one.');
        }

        if ($response->forbidden()) {
            throw new BotRefused('The bot can’t clear the channel. Add it to the server, and let it view the channel, read message history and manage messages there.', $code ?? 0);
        }

        if ($response->status() === 429 || $response->serverError() || $response->redirect()) {
            throw new ConnectionFailed("Discord couldn’t take it (HTTP {$response->status()}). Try again later.");
        }

        if ($response->notFound() && $code !== self::UnknownMessage) {
            throw new BotRefused('Discord doesn’t know the channel. It may have been deleted.', $code ?? 0);
        }

        throw new BotRefused("Discord turned it down (HTTP {$response->status()}).", $code ?? 0);
    }
}
