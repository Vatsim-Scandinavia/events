<?php

namespace Tests\Feature;

use App\Integrations\Discord\Bot;
use App\Integrations\Discord\ClearRosterChannel;
use App\Integrations\Discord\ClearRosterChannels;
use App\Integrations\Discord\RosterMessage;
use App\Integrations\Discord\RosterMessages;
use App\Models\Event;
use App\Models\Fir;
use App\Models\IntegrationSetting;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DiscordClearRosterChannelsTest extends TestCase
{
    use RefreshDatabase;

    private const string Webhook = 'https://discord.com/api/webhooks/123/roster-secret';

    private const string Token = 'bot-secret';

    /** @var list<string> What the bot was asked to do, as "METHOD path". */
    private array $botCalls = [];

    /** @var array<string, array<string, bool>> Each channel's messages, by id, and whether they're pinned. */
    private array $channels = [];

    /** @var list<array{0: int, 1: array<string, mixed>}> Answers the bot gets before Discord's own, as status and body. */
    private array $botAnswers = [];

    private int $nextMessageId = 900;

    private int $nextOffset = 0;

    /** Runs while Discord lists a channel's messages, before it answers. */
    private ?Closure $whileListing = null;

    private Fir $copenhagen;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-01 12:00', 'UTC'));
        config(['integrations.settings.discord' => []]);
        $this->switchOn();
        $this->copenhagen = Fir::factory()->create(['icao' => 'EKDK']);
        $this->staff = User::factory()->staff($this->copenhagen)->create();

        Http::fake(function (Request $request) {
            if (str_starts_with($request->url(), 'https://discord.com/api/webhooks/')) {
                return $this->answerWebhook($request);
            }

            if (str_starts_with($request->url(), Bot::ApiUrl.'/')) {
                return $this->answerBot($request);
            }

            return Http::response(null, 500);
        });
    }

    public function test_once_a_date_ends_everything_but_pins_and_the_roster_message_is_cleared(): void
    {
        $this->eventWithChannel();
        $rules = $this->say('2026-11-02 10:00', pinned: true);
        $old = $this->say('2026-11-05 10:00');
        $during = $this->say('2026-11-10 19:00');
        $afterwards = $this->say('2026-11-10 20:02');

        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));
        app(ClearRosterChannels::class)->sweep();

        $this->assertEqualsCanonicalizing([$rules, '900', $afterwards], $this->remaining());
        $this->assertContains('POST channels/channel-123/messages/bulk-delete', $this->botCalls);
        $this->assertNotContains($old, $this->remaining());
        $this->assertNotContains($during, $this->remaining());
        Http::assertSent(fn (Request $request) => ! str_contains($request->url(), '/channels/') || $request->hasHeader('Authorization', 'Bot '.self::Token));
        $this->assertSame('2026-11-10 20:00', RosterMessage::query()->sole()->cleared_through->format('Y-m-d H:i'));

        // Each date clears its channel once.
        $this->botCalls = [];
        app(ClearRosterChannels::class)->sweep();
        $this->assertSame([], $this->botCalls);
    }

    public function test_messages_older_than_14_days_are_deleted_one_at_a_time_and_a_short_rate_limit_is_waited_out(): void
    {
        Sleep::fake();
        $this->eventWithChannel();
        $first = $this->say('2026-10-20 10:00');
        $second = $this->say('2026-10-21 10:00');
        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));
        foreach (range(1, 150) as $number) {
            $this->say('2026-11-09 12:00');
        }

        $this->botAnswers = [[429, ['message' => 'You are being rate limited.', 'retry_after' => 0.5, 'global' => false]]];

        app(ClearRosterChannels::class)->sweep();

        $this->assertSame(['900'], $this->remaining());
        $this->assertSame(2, count(array_keys($this->botCalls, 'POST channels/channel-123/messages/bulk-delete')));
        $this->assertContains("DELETE channels/channel-123/messages/{$first}", $this->botCalls);
        $this->assertContains("DELETE channels/channel-123/messages/{$second}", $this->botCalls);
        Sleep::assertSleptTimes(1);
    }

    public function test_a_cancelled_date_never_clears_the_channel_and_the_next_date_clears_its_chat(): void
    {
        $event = $this->eventWithChannel();
        $next = $event->occurrences()->create(['starts_at' => '2026-11-17 16:00', 'ends_at' => '2026-11-17 20:00']);
        $event->occurrences()->where('id', '!=', $next->id)->sole()->update(['cancelled_at' => now()]);
        $chat = $this->say('2026-11-10 19:00');

        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));
        app(ClearRosterChannels::class)->sweep();
        $this->assertSame([], $this->botCalls);

        $this->travelTo(Carbon::parse('2026-11-17 20:05', 'UTC'));
        app(ClearRosterChannels::class)->sweep();
        $this->assertNotContains($chat, $this->remaining());
    }

    public function test_a_date_that_ended_before_the_channel_was_watched_clears_nothing(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));
        $this->eventWithChannel(watch: false);
        $this->say('2026-11-10 19:00');

        app(ClearRosterChannels::class)->sweep();
        app(ClearRosterChannels::class)->sweep();

        $this->assertSame([], $this->botCalls);
    }

    public function test_nothing_is_cleared_unless_roster_messages_are_on_too(): void
    {
        $event = $this->eventWithChannel();
        $chat = $this->say('2026-11-10 19:00');
        $this->switchOn(['clearing']);
        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));

        $this->assertFalse(app(ClearRosterChannels::class)->isOn());
        ClearRosterChannel::dispatch($event->id);

        $this->assertSame([], $this->botCalls);
        $this->assertContains($chat, $this->remaining());
        $this->artisan('schedule:list')->expectsOutputToContain('integrations:discord.clearing');
    }

    public function test_a_bot_that_may_not_clear_the_channel_needs_attention_and_is_tried_again_an_hour_later(): void
    {
        $event = $this->eventWithChannel();
        Log::spy();
        $chat = $this->say('2026-11-10 19:00');
        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));
        $this->botAnswers = [[403, ['message' => 'Missing Permissions', 'code' => 50013]]];

        app(ClearRosterChannels::class)->sweep();

        $failure = 'The bot can’t clear the channel. Add it to the server, and let it view the channel, read message history and manage messages there.';
        $this->assertSame(["Copenhagen Tuesday: roster channel not cleared. {$failure}"], app(ClearRosterChannels::class)->needsAttention());
        $this->actingAs($this->staff)->get("/events/{$event->getRouteKey()}/edit")->assertInertia(fn (Assert $page) => $page
            ->where('integrationFields.0.status', "Posts as Event Hub in channel channel-123. Not cleared: {$failure}"));
        Log::shouldNotHaveReceived('warning');

        $this->botCalls = [];
        $this->travelTo(Carbon::parse('2026-11-10 20:30', 'UTC'));
        app(ClearRosterChannels::class)->sweep();
        $this->assertSame([], $this->botCalls);

        $this->travelTo(Carbon::parse('2026-11-10 21:10', 'UTC'));
        app(ClearRosterChannels::class)->sweep();
        $this->assertNotContains($chat, $this->remaining());
        $this->assertSame([], app(ClearRosterChannels::class)->needsAttention());
    }

    public function test_a_channel_two_events_already_share_is_never_cleared(): void
    {
        $this->eventWithChannel();
        $other = Event::factory()->for($this->copenhagen)->create(['name' => 'Billund Friday']);
        RosterMessage::query()->create(['event_id' => $other->id, 'webhook' => self::Webhook, 'channel_id' => 'channel-123', 'cleared_through' => now()]);
        $chat = $this->say('2026-11-10 19:00');

        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));
        app(ClearRosterChannels::class)->sweep();

        $this->assertSame([], $this->botCalls);
        $this->assertContains($chat, $this->remaining());
        $this->assertContains(
            'Copenhagen Tuesday: roster channel not cleared. The channel is also the roster channel of Billund Friday. Give each event a channel of its own.',
            app(ClearRosterChannels::class)->needsAttention(),
        );
    }

    public function test_a_webhook_changed_while_the_channel_is_cleared_is_watched_afresh(): void
    {
        $event = $this->eventWithChannel();
        $this->say('2026-11-10 19:00');
        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));
        $this->whileListing = fn () => RosterMessage::query()->where('event_id', $event->id)
            ->update(['channel_id' => 'channel-456', 'cleared_through' => null]);

        app(ClearRosterChannels::class)->sweep();

        $message = RosterMessage::query()->sole();
        $this->assertSame('channel-456', $message->channel_id);
        $this->assertNull($message->cleared_through);
    }

    public function test_switching_it_on_checks_the_bot_token(): void
    {
        IntegrationSetting::query()->delete();
        $admin = User::factory()->admin()->create();
        $payload = ['enabled' => true, 'features' => ['roster', 'clearing']];

        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['bot_token' => '']])
            ->assertSessionHasErrors(['enabled' => 'Couldn’t connect, so it stays off: Enter the bot token first.']);
        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['bot_token' => 'reset-token']])
            ->assertSessionHasErrors(['enabled' => 'Couldn’t connect, so it stays off: Discord doesn’t accept the bot token. It may have been reset; copy a new one.']);
        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['bot_token' => self::Token]])
            ->assertSessionHasNoErrors();

        $this->assertTrue(app(ClearRosterChannels::class)->isOn());
    }

    public function test_a_channel_another_event_uses_is_turned_down(): void
    {
        $this->eventWithChannel();
        $other = Event::factory()->withShifts()->for($this->copenhagen)->create(['name' => 'Billund Friday']);

        $this->actingAs($this->staff)->put("/events/{$other->getRouteKey()}", [
            'fir_id' => $other->fir_id,
            'name' => $other->name,
            'airports' => $other->airports,
            'routes' => [],
            'starts_at' => $other->starts_at->format('Y-m-d H:i'),
            'ends_at' => $other->ends_at->format('Y-m-d H:i'),
            'timezone' => 'UTC',
            'repeats' => $other->repeats->value,
            'repeat_ends' => 'count',
            'repeat_count' => 1,
            'integration_fields' => [RosterMessages::FIELD => 'https://discord.com/api/webhooks/123/another-secret'],
        ])->assertSessionHasErrors(['integration_fields.'.RosterMessages::FIELD => 'That channel is already the roster channel of Copenhagen Tuesday. Give each event a channel of its own.']);

        $this->assertSame(1, RosterMessage::query()->count());
    }

    /**
     * A published event on 10 Nov 16:00–20:00z whose Roster message is posted in channel-123,
     * and, unless told not to, watched for Clearing from now on.
     */
    private function eventWithChannel(bool $watch = true): Event
    {
        $event = Event::factory()->withShifts()->for($this->copenhagen)->create([
            'name' => 'Copenhagen Tuesday',
            'starts_at' => Carbon::parse('2026-11-10 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 20:00', 'UTC'),
        ]);

        $this->actingAs($this->staff)->put("/events/{$event->getRouteKey()}", [
            'fir_id' => $event->fir_id,
            'name' => $event->name,
            'airports' => $event->airports,
            'routes' => [],
            'starts_at' => '2026-11-10 16:00',
            'ends_at' => '2026-11-10 20:00',
            'timezone' => 'UTC',
            'repeats' => $event->repeats->value,
            'repeat_ends' => 'count',
            'repeat_count' => 1,
            'integration_fields' => [RosterMessages::FIELD => self::Webhook],
        ])->assertSessionHasNoErrors();

        if ($watch) {
            app(ClearRosterChannels::class)->sweep();
        }

        return $event;
    }

    /**
     * Someone posts in channel-123 at that moment.
     */
    private function say(string $at, bool $pinned = false): string
    {
        $id = (string) ((int) Bot::idAt(Carbon::parse($at, 'UTC')) + $this->nextOffset++);
        $this->channels['channel-123'][$id] = $pinned;

        return $id;
    }

    /**
     * The ids of the messages still in channel-123.
     *
     * @return list<string>
     */
    private function remaining(): array
    {
        return array_map('strval', array_keys($this->channels['channel-123'] ?? []));
    }

    /**
     * @param  list<string>  $features
     */
    private function switchOn(array $features = ['roster', 'clearing']): void
    {
        IntegrationSetting::query()->updateOrCreate(['key' => 'discord'], [
            'enabled' => true,
            'features' => $features,
            'settings' => ['bot_token' => self::Token],
        ]);
    }

    private function answerWebhook(Request $request): mixed
    {
        $webhookId = str($request->url())->after('/api/webhooks/')->before('/')->toString();

        return match ($request->method()) {
            'GET' => Http::response(['id' => $webhookId, 'channel_id' => "channel-{$webhookId}", 'name' => 'Event Hub']),
            'POST' => $this->posted($webhookId),
            'DELETE' => Http::response(null, 204),
            default => Http::response(['id' => 'edited']),
        };
    }

    private function posted(string $webhookId): mixed
    {
        $id = (string) $this->nextMessageId++;
        $this->channels["channel-{$webhookId}"][$id] = false;

        return Http::response(['id' => $id, 'channel_id' => "channel-{$webhookId}", 'author' => ['username' => 'Event Hub']]);
    }

    private function answerBot(Request $request): mixed
    {
        $path = str($request->url())->after(Bot::ApiUrl.'/')->before('?')->toString();
        $this->botCalls[] = "{$request->method()} {$path}";

        if (! $request->hasHeader('Authorization', 'Bot '.self::Token)) {
            return Http::response(['message' => '401: Unauthorized', 'code' => 0], 401);
        }

        if ($this->botAnswers !== []) {
            [$status, $body] = array_shift($this->botAnswers);

            return Http::response($body, $status);
        }

        if ($path === 'users/@me') {
            return Http::response(['id' => '42', 'username' => 'Event Hub Bot']);
        }

        $segments = explode('/', $path);
        $channelId = $segments[1];
        $messages = $this->channels[$channelId] ?? [];

        if ($request->method() === 'GET') {
            if ($this->whileListing) {
                ($this->whileListing)();
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $listed = collect($messages)
                ->filter(fn (bool $pinned, string|int $id) => (int) $id < (int) $query['before'])
                ->sortKeysDesc()
                ->take((int) $query['limit'])
                ->map(fn (bool $pinned, string|int $id) => ['id' => (string) $id, 'pinned' => $pinned])
                ->values()
                ->all();

            return Http::response($listed);
        }

        if ($request->method() === 'POST') {
            foreach ($request->data()['messages'] as $id) {
                unset($this->channels[$channelId][$id]);
            }

            return Http::response(null, 204);
        }

        $messageId = $segments[3];

        if (! array_key_exists($messageId, $messages)) {
            return Http::response(['message' => 'Unknown Message', 'code' => 10008], 404);
        }

        unset($this->channels[$channelId][$messageId]);

        return Http::response(null, 204);
    }
}
