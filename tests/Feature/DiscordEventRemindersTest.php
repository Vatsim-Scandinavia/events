<?php

namespace Tests\Feature;

use App\Jobs\Discord\UpdateReminders;
use App\Models\Discord\Reminder;
use App\Models\Event;
use App\Models\Fir;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Integrations\Discord\EventReminders;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\Fakes\FakeDiscord;
use Tests\Fakes\FakeDiscordChannel;
use Tests\TestCase;

class DiscordEventRemindersTest extends TestCase
{
    use RefreshDatabase;

    private const Webhook = 'https://discord.com/api/webhooks/123/secret';

    private const Role = '112233445566778899';

    private FakeDiscord $discord;

    private Fir $copenhagen;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-01 12:00', 'UTC'));
        config(['integrations.settings.discord' => []]);
        $this->switchOn();

        $this->copenhagen = Fir::factory()->create(['icao' => 'EKDK', 'name' => 'Copenhagen']);
        $this->staff = User::factory()->staff($this->copenhagen)->create();

        $this->discord = FakeDiscord::install();
    }

    public function test_a_reminder_pinging_the_role_is_posted_the_lead_time_before_each_date(): void
    {
        $event = $this->tuesdays();
        $event->update(['banner_path' => 'banners/tuesday.png']);

        $this->travelTo(Carbon::parse('2026-11-10 15:59', 'UTC'));
        $this->sweep();
        $this->assertTrue($this->eventsChannel()->isEmpty());

        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));
        $this->sweep();
        $this->sweep();

        $message = $this->eventsChannel()->sole()->body;
        $this->assertSame(1 << 15, $message['flags']);
        $this->assertSame(['parse' => [], 'roles' => [self::Role]], $message['allowed_mentions']);

        [$mention, $container] = $message['components'];
        $this->assertSame(['type' => 10, 'content' => '<@&'.self::Role.'>'], $mention);
        [$banner, $heading, , $facts, , $actions] = $container['components'];
        $start = Carbon::parse('2026-11-10 18:00', 'UTC')->timestamp;
        $end = Carbon::parse('2026-11-10 21:00', 'UTC')->timestamp;
        $this->assertStringEndsWith('banners/tuesday.png', $banner['items'][0]['media']['url']);
        $this->assertSame("## ⏰ Copenhagen Tuesday\nStarts <t:{$start}:R>", $heading['content']);
        $this->assertSame("🗓️ <t:{$start}:t> – <t:{$end}:t>\n\n📍 Copenhagen (EKDK)", $facts['content']);
        $this->assertSame('View event', $actions['components'][0]['label']);
    }

    public function test_without_a_role_the_reminder_pings_no_one(): void
    {
        $this->switchOn(settings: ['event_notification_role' => '']);
        $this->tuesdays();

        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));
        $this->sweep();

        $message = $this->eventsChannel()->sole()->body;
        $this->assertSame(['parse' => []], $message['allowed_mentions']);
        $this->assertCount(1, $message['components']);
        $this->assertSame(17, $message['components'][0]['type']);
    }

    public function test_publishing_inside_the_lead_time_reminds_straight_away_but_not_once_the_date_has_started(): void
    {
        $soon = $this->tuesdays();
        $soon->forceFill(['published_at' => null])->save();
        $started = $this->tuesdays();
        $started->forceFill(['published_at' => null])->save();
        $started->occurrences()->orderBy('starts_at')->first()->update(['starts_at' => '2026-11-10 17:00']);

        $this->travelTo(Carbon::parse('2026-11-10 17:30', 'UTC'));
        $this->actingAs($this->staff)->post("/events/{$soon->getRouteKey()}/publish")->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->post("/events/{$started->getRouteKey()}/publish")->assertSessionHasNoErrors();
        $this->sweep();

        $this->eventsChannel()->sole();
    }

    public function test_the_reminder_is_removed_once_its_date_ends_and_cancelled_dates_get_none(): void
    {
        $event = $this->tuesdays();
        $event->occurrences()->reorder('starts_at', 'desc')->first()->update(['cancelled_at' => now()]);

        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));
        $this->sweep();
        $this->eventsChannel()->sole();

        $this->travelTo(Carbon::parse('2026-11-10 21:00', 'UTC'));
        $this->sweep();
        $this->assertTrue($this->eventsChannel()->isEmpty());

        $this->travelTo(Carbon::parse('2026-11-17 16:00', 'UTC'));
        $this->sweep();
        $this->assertTrue($this->eventsChannel()->isEmpty());
    }

    public function test_cancelling_the_date_or_deleting_the_event_removes_its_reminder(): void
    {
        $cancelled = $this->tuesdays();
        $deleted = $this->tuesdays();
        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));
        $this->sweep();
        $this->assertCount(2, $this->eventsChannel()->messages());

        $occurrence = $cancelled->occurrences()->orderBy('starts_at')->first();
        $this->actingAs($this->staff)->post("/occurrences/{$occurrence->id}/cancel")->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->delete("/events/{$deleted->getRouteKey()}")->assertSessionHasNoErrors();

        $this->assertTrue($this->eventsChannel()->isEmpty());
    }

    public function test_renaming_the_event_edits_its_reminder(): void
    {
        $event = $this->tuesdays();
        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));
        $this->sweep();
        $posted = $this->eventsChannel()->sole()->id;

        $event->update(['name' => 'Copenhagen Tuesday II']);
        $this->sweep();

        $this->assertSame($posted, $this->eventsChannel()->sole()->id);
        $this->assertStringStartsWith('## ⏰ Copenhagen Tuesday II', $this->eventsChannel()->sole()->texts()[1]);
    }

    public function test_administrators_can_change_the_lead_time(): void
    {
        $this->switchOn(settings: ['reminder_lead_minutes' => '30']);
        $this->tuesdays();

        $this->travelTo(Carbon::parse('2026-11-10 17:29', 'UTC'));
        $this->sweep();
        $this->assertTrue($this->eventsChannel()->isEmpty());

        $this->travelTo(Carbon::parse('2026-11-10 17:30', 'UTC'));
        $this->sweep();
        $this->eventsChannel()->sole();
    }

    public function test_a_reminder_discord_wont_take_is_tried_until_its_date_starts_then_needs_attention(): void
    {
        $this->tuesdays();
        $this->discord->goesDown();

        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));
        $this->sweep();
        $this->travelTo(Carbon::parse('2026-11-10 17:59', 'UTC'));
        $this->sweep();
        $this->assertSame(['POST webhooks/123', 'POST webhooks/123'], $this->discord->requests());
        $this->assertSame([], app(EventReminders::class)->needsAttention());

        $this->travelTo(Carbon::parse('2026-11-10 18:00', 'UTC'));
        $this->discord->comesBack();
        $this->sweep();

        $this->assertTrue($this->eventsChannel()->isEmpty());
        $this->assertSame(['Copenhagen Tuesday: reminder for Tue 10 Nov, 18:00z not posted. Discord couldn’t take it (HTTP 503). Try again later.'], app(EventReminders::class)->needsAttention());
    }

    public function test_switching_reminders_off_removes_them(): void
    {
        $this->tuesdays();
        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));
        $this->sweep();

        $this->actingAs(User::factory()->admin()->create())->put('/admin/integrations/discord', [
            'enabled' => true,
            'features' => [],
            'settings' => [],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->eventsChannel()->isEmpty());
        $this->assertSame(0, Reminder::query()->count());
    }

    public function test_an_update_queued_before_reminders_were_switched_off_posts_nothing(): void
    {
        $event = $this->tuesdays();
        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));

        $this->switchOn(features: []);
        UpdateReminders::dispatchSync($event->id);

        $this->assertTrue($this->eventsChannel()->isEmpty());
        $this->assertSame([], $this->discord->requests());
        $this->assertSame(0, Reminder::query()->count());
    }

    public function test_a_posted_reminder_discord_wont_let_be_edited_needs_attention(): void
    {
        $event = $this->tuesdays();
        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));
        $this->sweep();
        // The setting moved on to a new webhook, and the one that posted it was deleted in Discord.
        $this->switchOn(settings: ['events_webhook' => 'https://discord.com/api/webhooks/456/new']);
        $this->discord->deleteWebhook(self::Webhook);

        $event->update(['name' => 'Copenhagen Tuesday II']);
        $this->sweep();

        $this->assertSame(['Copenhagen Tuesday II: reminder for Tue 10 Nov, 18:00z not updated. Discord doesn’t know the webhook. It may have been deleted; copy a new one.'], app(EventReminders::class)->needsAttention());
    }

    public function test_the_sweep_runs_every_minute_while_it_is_on(): void
    {
        $this->assertSame('* * * * *', $this->scheduled('integrations:discord.reminders')->expression);
    }

    public function test_reminders_need_a_webhook_discord_knows_and_a_role_id_that_looks_like_one(): void
    {
        IntegrationSetting::query()->delete();
        $admin = User::factory()->admin()->create();
        $payload = ['enabled' => true, 'features' => ['reminders']];

        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['events_webhook' => '']])
            ->assertSessionHasErrors(['enabled' => 'Couldn’t connect, so it stays off: Enter the events channel webhook first.']);
        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['events_webhook' => self::Webhook, 'event_notification_role' => '@Events']])
            ->assertSessionHasErrors('settings.event_notification_role');
        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['events_webhook' => self::Webhook, 'reminder_lead_minutes' => 'soon']])
            ->assertSessionHasErrors('settings.reminder_lead_minutes');

        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['events_webhook' => self::Webhook, 'event_notification_role' => self::Role]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['GET webhooks/123'], $this->discord->requests());
    }

    /**
     * A published event on Tuesdays 18:00–21:00z, on 10 and 17 November.
     */
    private function tuesdays(): Event
    {
        $event = Event::factory()->for($this->copenhagen)->create([
            'name' => 'Copenhagen Tuesday',
            'banner_path' => null,
            'starts_at' => Carbon::parse('2026-11-10 18:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 21:00', 'UTC'),
        ]);

        $event->occurrences()->create(['starts_at' => '2026-11-17 18:00', 'ends_at' => '2026-11-17 21:00']);

        return $event;
    }

    /**
     * @param  list<string>  $features
     * @param  array<string, string>  $settings
     */
    private function switchOn(array $features = ['reminders'], array $settings = []): void
    {
        IntegrationSetting::query()->updateOrCreate(['key' => 'discord'], [
            'enabled' => true,
            'features' => $features,
            'settings' => ['events_webhook' => self::Webhook, 'event_notification_role' => self::Role, ...$settings],
        ]);
        $this->startNewRequest();
    }

    private function eventsChannel(): FakeDiscordChannel
    {
        return $this->discord->channel('channel-123');
    }

    private function scheduled(string $name): CallbackEvent
    {
        Artisan::call('schedule:list');

        return collect(app(Schedule::class)->events())->sole(fn (object $event) => $event->description === $name);
    }

    private function sweep(): void
    {
        app(EventReminders::class)->sweep();
    }
}
