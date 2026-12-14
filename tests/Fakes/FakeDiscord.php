<?php

namespace Tests\Fakes;

use App\Services\Integrations\Discord\Bot;
use Carbon\CarbonInterface;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;

/**
 * An in-memory Discord behind Http::fake, so the Hub's own Webhook and Bot adapters are what
 * talk to it. It holds channels and their messages: each webhook posts in a channel of its
 * own, named after the webhook's id ("channel-123" for .../webhooks/123/...), and the bot reads
 * and deletes in those same channels. Tests assert on what a channel shows rather than on
 * the requests that got it there.
 */
class FakeDiscord
{
    /** The only bot token it accepts. */
    public const string BotToken = 'bot-secret';

    /** The name every webhook posts as. */
    public const string WebhookName = 'Event Hub';

    private const string WebhookUrl = 'https://discord.com/api/webhooks/';

    /** Discord's error codes. */
    private const int UnknownMessage = 10008;

    private const int UnknownWebhook = 10015;

    private const int InvalidFormBody = 50035;

    private const int MessageTooOldToBulkDelete = 50034;

    /** @var array<string, FakeDiscordChannel> */
    private array $channels = [];

    /** @var list<string> Ids of webhooks deleted in Discord. */
    private array $deletedWebhooks = [];

    /** @var list<array{0: int, 1: array<string, mixed>}> Answers the bot gets before the channel's own, as status and body. */
    private array $botRefusals = [];

    /** @var list<string> What it was asked to do, as "METHOD path", without secrets or query. */
    private array $requests = [];

    private bool $down = false;

    private int $sequence = 0;

    private ?Closure $whilePosting = null;

    private ?Closure $whileListing = null;

    public static function install(): self
    {
        $discord = new self;

        Http::fake(fn (Request $request) => $discord->answer($request));

        return $discord;
    }

    public function channel(string $id): FakeDiscordChannel
    {
        return $this->channels[$id] ??= new FakeDiscordChannel($id);
    }

    /**
     * What it was asked to do, in order, as "METHOD path" such as "POST webhooks/123" or
     * "DELETE channels/channel-123/messages/456". Only for tests where the order or absence of
     * calls is the point.
     *
     * @return list<string>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    /**
     * Every request is answered with a 503 until it comes back.
     */
    public function goesDown(): void
    {
        $this->down = true;
    }

    public function comesBack(): void
    {
        $this->down = false;
    }

    /**
     * Someone deletes the webhook in Discord, which then no longer knows it.
     */
    public function deleteWebhook(string $url): void
    {
        $this->deletedWebhooks[] = $this->webhookId($url);
    }

    /**
     * Someone deletes the message in Discord.
     */
    public function deleteInDiscord(string $messageId): void
    {
        foreach ($this->channels as $channel) {
            $channel->remove($messageId);
        }
    }

    /**
     * Someone writes in the channel, now or at the moment given, and gets the message's id.
     *
     * @param  string  $channelId
     * @param  string  $text
     * @param  ?CarbonInterface  $at
     * @return string
     */
    public function peopleWrite(string $channelId, string $text, ?CarbonInterface $at = null): string
    {
        $message = new FakeDiscordMessage($this->nextId($at), ['content' => $text]);
        $this->channel($channelId)->add($message);

        return $message->id;
    }

    public function pin(string $messageId): void
    {
        $this->find($messageId)->pinned = true;
    }

    /**
     * The bot's next call is answered with this rather than what the channel holds.
     *
     * @param  int  $status
     * @param  array<string, mixed>  $body
     * @return void
     */
    public function botRefusesNext(int $status, array $body): void
    {
        $this->botRefusals[] = [$status, $body];
    }

    /**
     * Runs once, while Discord takes the next post and before it answers.
     */
    public function whilePosting(Closure $callback): void
    {
        $this->whilePosting = $callback;
    }

    /**
     * Runs once, while Discord lists a channel's messages for the bot and before it answers.
     */
    public function whileListing(Closure $callback): void
    {
        $this->whileListing = $callback;
    }

    private function answer(Request $request): PromiseInterface
    {
        if (str_starts_with($request->url(), self::WebhookUrl)) {
            return $this->answerWebhook($request);
        }

        if (str_starts_with($request->url(), Bot::ApiUrl.'/')) {
            return $this->answerBot($request);
        }

        return Http::response(null, 500);
    }

    private function answerWebhook(Request $request): PromiseInterface
    {
        $path = Str::of($request->url())->after(self::WebhookUrl)->before('?')->explode('/');
        $webhookId = $path[0];
        $messageId = $path[3] ?? null;
        $this->requests[] = $request->method().' webhooks/'.$webhookId.($messageId === null ? '' : "/messages/{$messageId}");

        if ($this->down) {
            return Http::response(['message' => 'Service unavailable'], 503);
        }

        if (in_array($webhookId, $this->deletedWebhooks, true)) {
            return Http::response(['message' => 'Unknown Webhook', 'code' => self::UnknownWebhook], 404);
        }

        $channel = $this->channel("channel-{$webhookId}");

        if (in_array($request->method(), ['POST', 'PATCH'], true) && array_key_exists('components', $request->data()) && $this->query($request, 'with_components') !== 'true') {
            return Http::response(['message' => 'Components need with_components=true', 'code' => self::InvalidFormBody], 400);
        }

        if ($request->method() === 'GET') {
            return Http::response(['id' => $webhookId, 'channel_id' => $channel->id, 'name' => self::WebhookName]);
        }

        if ($request->method() === 'POST') {
            return $this->post($channel, $webhookId, $request->data(), waitForMessage: $this->query($request, 'wait') === 'true');
        }

        $message = $channel->find((string) $messageId);

        if ($message === null || $message->webhookId !== $webhookId) {
            return Http::response(['message' => 'Unknown Message', 'code' => self::UnknownMessage], 404);
        }

        if ($request->method() === 'DELETE') {
            $channel->remove($message->id);

            return Http::response(null, 204);
        }

        $message->body = [...$message->body, ...$request->data()];

        return $this->messageResponse($channel, $message);
    }

    /**
     * Discord only answers with the message it posted when asked to wait for it.
     *
     * @param  FakeDiscordChannel  $channel
     * @param  string  $webhookId
     * @param  array<string, mixed>  $body
     * @param  bool  $waitForMessage
     * @return PromiseInterface
     */
    private function post(FakeDiscordChannel $channel, string $webhookId, array $body, bool $waitForMessage): PromiseInterface
    {
        if ($this->whilePosting !== null) {
            $whilePosting = $this->whilePosting;
            $this->whilePosting = null;
            $whilePosting();
        }

        $message = new FakeDiscordMessage($this->nextId(), $body, $webhookId);
        $channel->add($message);

        return $waitForMessage ? $this->messageResponse($channel, $message) : Http::response(null, 204);
    }

    private function messageResponse(FakeDiscordChannel $channel, FakeDiscordMessage $message): PromiseInterface
    {
        return Http::response(['id' => $message->id, 'channel_id' => $channel->id, 'author' => ['username' => self::WebhookName]]);
    }

    private function answerBot(Request $request): PromiseInterface
    {
        $path = Str::of($request->url())->after(Bot::ApiUrl.'/')->before('?')->toString();
        $this->requests[] = "{$request->method()} {$path}";

        if ($this->down) {
            return Http::response(['message' => 'Service unavailable'], 503);
        }

        if (! $request->hasHeader('Authorization', 'Bot '.self::BotToken)) {
            return Http::response(['message' => '401: Unauthorized', 'code' => 0], 401);
        }

        if ($this->botRefusals !== []) {
            [$status, $body] = array_shift($this->botRefusals);

            return Http::response($body, $status);
        }

        if ($path === 'users/@me') {
            return Http::response(['id' => '42', 'username' => 'Event Hub Bot']);
        }

        $segments = explode('/', $path);
        $channel = $this->channel($segments[1]);

        return match (true) {
            $request->method() === 'GET' => $this->list($channel, $request),
            ($segments[3] ?? null) === 'bulk-delete' => $this->bulkDelete($channel, $request->data()['messages'] ?? []),
            default => $this->deleteForBot($channel, $segments[3]),
        };
    }

    private function list(FakeDiscordChannel $channel, Request $request): PromiseInterface
    {
        if ($this->whileListing !== null) {
            $whileListing = $this->whileListing;
            $this->whileListing = null;
            $whileListing();
        }

        $before = (int) $this->query($request, 'before');
        $limit = (int) ($this->query($request, 'limit') ?? 50);

        return Http::response(collect(array_reverse($channel->messages()))
            ->filter(fn (FakeDiscordMessage $message) => (int) $message->id < $before)
            ->take($limit)
            ->map(fn (FakeDiscordMessage $message) => ['id' => $message->id, 'pinned' => $message->pinned, 'content' => $message->body['content'] ?? ''])
            ->values()
            ->all());
    }

    /**
     * Discord only bulk-deletes 2 to 100 messages at once, none older than 14 days.
     *
     * @param  FakeDiscordChannel  $channel
     * @param  list<string>  $messageIds
     * @return PromiseInterface
     */
    private function bulkDelete(FakeDiscordChannel $channel, array $messageIds): PromiseInterface
    {
        if (count($messageIds) < 2 || count($messageIds) > Bot::PageSize) {
            return Http::response(['message' => 'Invalid Form Body', 'code' => self::InvalidFormBody], 400);
        }

        foreach ($messageIds as $messageId) {
            if (Bot::postedAt($messageId)->isBefore(now()->subDays(14))) {
                return Http::response(['message' => 'You can only bulk delete messages that are under 14 days old.', 'code' => self::MessageTooOldToBulkDelete], 400);
            }
        }

        foreach ($messageIds as $messageId) {
            $channel->remove($messageId);
        }

        return Http::response(null, 204);
    }

    private function deleteForBot(FakeDiscordChannel $channel, string $messageId): PromiseInterface
    {
        if ($channel->find($messageId) === null) {
            return Http::response(['message' => 'Unknown Message', 'code' => self::UnknownMessage], 404);
        }

        $channel->remove($messageId);

        return Http::response(null, 204);
    }

    private function find(string $messageId): FakeDiscordMessage
    {
        foreach ($this->channels as $channel) {
            $message = $channel->find($messageId);

            if ($message !== null) {
                return $message;
            }
        }

        throw new LogicException("No message {$messageId} in Discord.");
    }

    /**
     * A message id as Discord gives them, counting from the moment it's posted.
     */
    private function nextId(?CarbonInterface $at = null): string
    {
        return (string) ((int) Bot::idAt($at ?? now()) + $this->sequence++);
    }

    private function webhookId(string $url): string
    {
        return Str::of($url)->after(self::WebhookUrl)->before('/')->toString();
    }

    private function query(Request $request, string $key): ?string
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return isset($query[$key]) ? (string) $query[$key] : null;
    }
}
