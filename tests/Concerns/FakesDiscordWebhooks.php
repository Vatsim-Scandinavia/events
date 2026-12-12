<?php

namespace Tests\Concerns;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Stands in for Discord's webhook API, recording what it was asked to do.
 */
trait FakesDiscordWebhooks
{
    /**
     * What Discord was asked to do, as "METHOD webhook-id path?query", with the body sent.
     *
     * @var list<array{0: string, 1: array<string, mixed>}>
     */
    private array $calls = [];

    /** @var list<string> Messages deleted in Discord, by id. */
    private array $deletedInDiscord = [];

    private bool $discordDown = false;

    private int $nextMessageId = 900;

    private function fakeDiscord(): void
    {
        Http::fake(function (Request $request) {
            if (! str_starts_with($request->url(), 'https://discord.com/api/webhooks/')) {
                return Http::response(null, 500);
            }

            $after = str($request->url())->after('/api/webhooks/');
            $path = $after->before('?')->explode('/');
            $query = $after->contains('?') ? '?'.$after->after('?') : '';
            $this->calls[] = [strtoupper($request->method()).' '.$path[0].($path->count() > 2 ? ' '.$path->slice(2)->implode('/') : '').$query, $request->data()];

            if ($this->discordDown) {
                return Http::response(['message' => 'Service unavailable'], 503);
            }

            if ($path[1] === 'deleted') {
                return Http::response(['message' => 'Unknown Webhook', 'code' => 10015], 404);
            }

            $messageId = $path[3] ?? null;

            return match (true) {
                $messageId !== null && in_array($messageId, $this->deletedInDiscord, true) => Http::response(['message' => 'Unknown Message', 'code' => 10008], 404),
                $request->method() === 'GET' => Http::response(['id' => $path[0], 'channel_id' => "channel-{$path[0]}", 'name' => 'Event Hub']),
                $request->method() === 'POST' => $this->posted($path[0]),
                $request->method() === 'DELETE' => Http::response(null, 204),
                default => Http::response(['id' => $messageId]),
            };
        });
    }

    private function posted(string $webhookId): PromiseInterface
    {
        return Http::response([
            'id' => (string) $this->nextMessageId++,
            'channel_id' => "channel-{$webhookId}",
            'author' => ['username' => 'Event Hub'],
        ]);
    }

    /**
     * @return list<string>
     */
    private function methods(): array
    {
        return array_column($this->calls, 0);
    }

    private function lastCall(): string
    {
        return $this->calls[array_key_last($this->calls)][0];
    }
}
