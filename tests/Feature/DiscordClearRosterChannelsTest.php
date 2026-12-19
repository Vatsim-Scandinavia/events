<?php

namespace Tests\Feature;

use App\Jobs\Discord\ClearRosterChannel;
use App\Models\Discord\RosterMessage;
use App\Models\Event;
use App\Models\Fir;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Integrations\Discord\Bot;
use App\Services\Integrations\Discord\ClearRosterChannels;
use App\Services\Integrations\Discord\RosterMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakeDiscord;
use Tests\Fakes\FakeDiscordChannel;
use Tests\TestCase;

class DiscordClearRosterChannelsTest extends TestCase
{
    use RefreshDatabase;

    private const string Webhook = 'https://discord.com/api/webhooks/123/roster-secret';

    private FakeDiscord $discord;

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

        $this->discord = FakeDiscord::install();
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

        $this->assertEqualsCanonicalizing([$rules, $this->rosterMessageId(), $afterwards], $this->remaining());
        $this->assertNotContains($old, $this->remaining());
        $this->assertNotContains($during, $this->remaining());
        $this->assertContains('POST channels/channel-123/messages/bulk-delete', $this->botRequests());
        $this->assertSame('2026-11-10 20:00', RosterMessage::query()->sole()->cleared_through->format('Y-m-d H:i'));

        // Each date clears its channel once.
        $requests = $this->discord->requests();
        app(ClearRosterChannels::class)->sweep();
        $this->assertSame($requests, $this->discord->requests());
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

        $this->discord->botRefusesNext(429, ['message' => 'You are being rate limited.', 'retry_after' => 0.5, 'global' => false]);

        app(ClearRosterChannels::class)->sweep();

        $this->assertSame([$this->rosterMessageId()], $this->remaining());
        $this->assertSame(2, count(array_keys($this->botRequests(), 'POST channels/channel-123/messages/bulk-delete')));
        $this->assertContains("DELETE channels/channel-123/messages/{$first}", $this->botRequests());
        $this->assertContains("DELETE channels/channel-123/messages/{$second}", $this->botRequests());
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
        $this->assertSame([], $this->botRequests());
        $this->assertContains($chat, $this->remaining());

        $this->travelTo(Carbon::parse('2026-11-17 20:05', 'UTC'));
        app(ClearRosterChannels::class)->sweep();
        $this->assertNotContains($chat, $this->remaining());
    }

    public function test_a_date_that_ended_before_the_channel_was_watched_clears_nothing(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));
        $this->eventWithChannel(watch: false);
        $chat = $this->say('2026-11-10 19:00');

        app(ClearRosterChannels::class)->sweep();
        app(ClearRosterChannels::class)->sweep();

        $this->assertContains($chat, $this->remaining());
    }

    public function test_nothing_is_cleared_unless_roster_messages_are_on_too(): void
    {
        $event = $this->eventWithChannel();
        $chat = $this->say('2026-11-10 19:00');
        $this->switchOn(['clearing']);
        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));

        $this->assertFalse(app(ClearRosterChannels::class)->isOn());
        ClearRosterChannel::dispatch($event->id);

        $this->assertContains($chat, $this->remaining());
        $this->artisan('schedule:list')->expectsOutputToContain('integrations:discord.clearing');
    }

    public function test_a_bot_that_may_not_clear_the_channel_needs_attention_and_is_tried_again_an_hour_later(): void
    {
        $event = $this->eventWithChannel();
        Log::spy();
        $chat = $this->say('2026-11-10 19:00');
        $this->travelTo(Carbon::parse('2026-11-10 20:05', 'UTC'));
        $this->discord->botRefusesNext(403, ['message' => 'Missing Permissions', 'code' => 50013]);

        app(ClearRosterChannels::class)->sweep();

        $failure = 'The bot can’t clear the channel. Add it to the server, and let it view the channel, read message history and manage messages there.';
        $this->assertSame(["Copenhagen Tuesday: roster channel not cleared. {$failure}"], app(ClearRosterChannels::class)->needsAttention());
        $this->actingAs($this->staff)->get("/events/{$event->getRouteKey()}/edit")->assertInertia(fn (Assert $page) => $page
            ->where('integrationFields.0.status', "Posts as Event Hub in channel channel-123. Not cleared: {$failure}"));
        Log::shouldNotHaveReceived('warning');

        $requests = $this->discord->requests();
        $this->travelTo(Carbon::parse('2026-11-10 20:30', 'UTC'));
        app(ClearRosterChannels::class)->sweep();
        $this->assertSame($requests, $this->discord->requests());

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

        $this->assertSame([], $this->botRequests());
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
        $this->discord->whileListing(fn () => RosterMessage::query()->where('event_id', $event->id)
            ->update(['channel_id' => 'channel-456', 'cleared_through' => null]));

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
        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['bot_token' => FakeDiscord::BotToken]])
            ->assertSessionHasNoErrors();

        $this->assertTrue(app(ClearRosterChannels::class)->isOn());
    }

    public function test_it_cannot_be_switched_on_without_roster_messages(): void
    {
        IntegrationSetting::query()->delete();

        $this->actingAs(User::factory()->admin()->create())->put('/admin/integrations/discord', [
            'enabled' => true,
            'features' => ['clearing'],
            'settings' => ['bot_token' => FakeDiscord::BotToken],
        ])->assertSessionHasErrors(['features' => 'Clear Roster channels needs Roster messages on.']);

        $this->assertDatabaseCount('integration_settings', 0);
        $this->assertSame([], $this->discord->requests());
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
            'integration_fields' => [RosterMessages::Field => 'https://discord.com/api/webhooks/123/another-secret'],
        ])->assertSessionHasErrors(['integration_fields.'.RosterMessages::Field => 'That channel is already the roster channel of Copenhagen Tuesday. Give each event a channel of its own.']);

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
            'integration_fields' => [RosterMessages::Field => self::Webhook],
        ])->assertSessionHasNoErrors();

        if ($watch) {
            app(ClearRosterChannels::class)->sweep();
        }

        return $event;
    }

    /**
     * Someone writes in the Roster channel at that moment.
     */
    private function say(string $at, bool $pinned = false): string
    {
        $id = $this->discord->peopleWrite('channel-123', 'Who takes EKCH_TWR?', Carbon::parse($at, 'UTC'));

        if ($pinned) {
            $this->discord->pin($id);
        }

        return $id;
    }

    /**
     * The ids of the messages still in the Roster channel.
     *
     * @return list<string>
     */
    private function remaining(): array
    {
        return $this->rosterChannel()->ids();
    }

    private function rosterChannel(): FakeDiscordChannel
    {
        return $this->discord->channel('channel-123');
    }

    private function rosterMessageId(): string
    {
        return (string) RosterMessage::query()->value('message_id');
    }

    /**
     * What the bot was asked to do, as "METHOD path".
     *
     * @return list<string>
     */
    private function botRequests(): array
    {
        return array_values(array_filter($this->discord->requests(), fn (string $request) => ! str_contains($request, 'webhooks/')));
    }

    /**
     * @param  list<string>  $features
     */
    private function switchOn(array $features = ['roster', 'clearing']): void
    {
        IntegrationSetting::query()->updateOrCreate(['key' => 'discord'], [
            'enabled' => true,
            'features' => $features,
            'settings' => ['bot_token' => FakeDiscord::BotToken],
        ]);
        $this->startNewRequest();
    }
}
