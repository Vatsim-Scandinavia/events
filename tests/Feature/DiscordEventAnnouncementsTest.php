<?php

namespace Tests\Feature;

use App\Enums\RepeatInterval;
use App\Integrations\Discord\Announcement;
use App\Integrations\Discord\Discord;
use App\Integrations\Discord\EventAnnouncements;
use App\Integrations\Integrations;
use App\Models\Event;
use App\Models\Fir;
use App\Models\IntegrationSetting;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\FakesDiscordWebhooks;
use Tests\TestCase;

class DiscordEventAnnouncementsTest extends TestCase
{
    use FakesDiscordWebhooks;
    use RefreshDatabase;

    private const WEBHOOK = 'https://discord.com/api/webhooks/123/secret';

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

        $this->fakeDiscord();
    }

    public function test_publishing_posts_an_announcement_of_the_next_date_that_is_not_cancelled(): void
    {
        $event = $this->weeklyDraft();
        $event->update(['summary' => 'Bring *any* aircraft', 'banner_path' => 'banners/tuesday.png']);
        $event->occurrences()->orderBy('starts_at')->first()->update(['cancelled_at' => now()]);

        $this->publish($event);
        $this->publish($event);

        $this->assertSame(['POST 123?wait=true&with_components=true'], $this->methods());
        $message = $this->calls[0][1];
        $this->assertSame(1 << 15, $message['flags']);
        $this->assertSame(['parse' => []], $message['allowed_mentions']);

        [$container] = $message['components'];
        $this->assertSame(17, $container['type']);
        [$banner, $heading, $divider, $facts, $secondDivider, $actions] = $container['components'];
        $this->assertStringEndsWith('banners/tuesday.png', $banner['items'][0]['media']['url']);
        $this->assertSame("## Copenhagen Tuesday @everyone\n\nBring \\*any\\* aircraft", $heading['content']);
        $this->assertSame(['type' => 14, 'divider' => true, 'spacing' => 2], $divider);
        $this->assertSame($divider, $secondDivider);
        $start = Carbon::parse('2026-11-17 18:00', 'UTC')->timestamp;
        $end = Carbon::parse('2026-11-17 21:00', 'UTC')->timestamp;
        $this->assertSame("🗓️ <t:{$start}:F> – <t:{$end}:t>\n\n🔁 Every week on Tuesday, until 24 November 2026\n\n📍 Copenhagen (EKDK)", $facts['content']);
        $this->assertSame([['type' => 2, 'style' => 5, 'label' => 'View event', 'url' => url("/events/{$event->getRouteKey()}")]], $actions['components']);
    }

    public function test_the_announcement_is_edited_in_place_and_moves_on_once_its_date_ends(): void
    {
        $event = $this->weeklyDraft();
        $this->publish($event);

        $this->saveEvent($event, ['name' => 'Copenhagen Tuesday II']);
        $this->assertSame('PATCH 123 messages/900?with_components=true', $this->lastCall());
        $this->assertStringStartsWith('## Copenhagen Tuesday II', $this->lastText(0));

        // Nothing changed, nothing sent.
        $this->sweep();
        $this->assertCount(2, $this->calls);

        $this->travelTo(Carbon::parse('2026-11-10 21:01', 'UTC'));
        $this->sweep();
        $this->assertSame('PATCH 123 messages/900?with_components=true', $this->lastCall());
        $this->assertStringStartsWith('🗓️ <t:'.Carbon::parse('2026-11-17 18:00', 'UTC')->timestamp.':F>', $this->lastText(2));
    }

    public function test_the_announcement_is_withdrawn_once_no_date_is_left_to_come_and_never_posted_again(): void
    {
        $event = $this->weeklyDraft();
        $this->publish($event);

        $this->actingAs($this->staff)->post("/events/{$event->getRouteKey()}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('DELETE 123 messages/900', $this->lastCall());

        $this->actingAs($this->staff)->delete("/events/{$event->getRouteKey()}/cancel")->assertSessionHasNoErrors();
        $this->sweep();
        $this->assertCount(2, $this->calls);
    }

    public function test_the_last_date_ending_or_deleting_the_event_withdraws_it(): void
    {
        $ended = $this->weeklyDraft();
        $this->publish($ended);
        $deleted = $this->weeklyDraft();
        $this->publish($deleted);

        $this->actingAs($this->staff)->delete("/events/{$deleted->getRouteKey()}")->assertSessionHasNoErrors();
        $this->assertSame('DELETE 123 messages/901', $this->lastCall());

        $this->travelTo(Carbon::parse('2026-11-24 21:01', 'UTC'));
        $this->sweep();
        $this->assertSame('DELETE 123 messages/900', $this->lastCall());
        $this->assertCount(4, $this->calls);
    }

    public function test_the_announcement_is_withdrawn_once_it_has_been_up_for_the_stale_limit(): void
    {
        $event = Event::factory()->draft()->for($this->copenhagen)->create([
            'starts_at' => Carbon::parse('2026-11-03 18:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-03 21:00', 'UTC'),
            'repeats' => RepeatInterval::Weekly,
        ]);
        $event->occurrences()->create(['starts_at' => '2026-11-24 18:00', 'ends_at' => '2026-11-24 21:00']);
        $this->publish($event);

        $this->travelTo(Carbon::parse('2026-11-15 11:59', 'UTC'));
        $this->sweep();
        $this->assertSame('PATCH 123 messages/900?with_components=true', $this->lastCall());

        $this->travelTo(Carbon::parse('2026-11-15 12:00', 'UTC'));
        $this->sweep();
        $this->assertSame('DELETE 123 messages/900', $this->lastCall());

        $this->sweep();
        $this->assertCount(3, $this->calls);
    }

    public function test_admins_can_shorten_the_stale_limit(): void
    {
        $this->switchOn(settings: ['announcement_stale_days' => '2']);
        $event = $this->weeklyDraft();
        $this->publish($event);

        $this->travelTo(Carbon::parse('2026-11-03 12:00', 'UTC'));
        $this->sweep();

        $this->assertSame('DELETE 123 messages/900', $this->lastCall());
    }

    public function test_an_announcement_deleted_in_discord_is_left_withdrawn(): void
    {
        $event = $this->weeklyDraft();
        $this->publish($event);
        $this->deletedInDiscord[] = '900';

        $this->saveEvent($event, ['name' => 'Renamed']);
        $this->saveEvent($event, ['name' => 'Renamed again']);

        $this->assertSame(['POST 123?wait=true&with_components=true', 'PATCH 123 messages/900?with_components=true'], $this->methods());
    }

    public function test_events_published_before_announcements_were_kept_are_left_alone(): void
    {
        $this->switchOn(features: []);
        $event = $this->weeklyDraft();
        $this->publish($event);
        $this->switchOn();

        $this->saveEvent($event, ['name' => 'Renamed']);
        $this->sweep();

        $this->assertSame([], $this->calls);
    }

    public function test_edits_go_through_the_webhook_that_posted_it_after_the_setting_changes(): void
    {
        $event = $this->weeklyDraft();
        $this->publish($event);
        $this->switchOn(settings: ['events_webhook' => 'https://discord.com/api/webhooks/456/new']);

        $this->saveEvent($event, ['name' => 'Renamed']);

        $this->assertSame('PATCH 123 messages/900?with_components=true', $this->lastCall());
    }

    public function test_discord_being_down_never_stops_publishing_and_needs_attention_until_it_is_back(): void
    {
        $event = $this->weeklyDraft();
        $this->discordDown = true;

        $this->publish($event);

        $this->assertFalse($event->fresh()->isDraft());
        $this->assertSame(['Copenhagen Tuesday @everyone: announcement not updated. Discord couldn’t take it (HTTP 503). Try again later.'], app(EventAnnouncements::class)->needsAttention());

        $this->discordDown = false;
        $this->sweep();
        $this->assertSame('POST 123?wait=true&with_components=true', $this->lastCall());
        $this->assertSame([], app(EventAnnouncements::class)->needsAttention());
    }

    public function test_switching_announcements_off_withdraws_them(): void
    {
        $event = $this->weeklyDraft();
        $this->publish($event);

        $this->actingAs(User::factory()->admin()->create())->put('/admin/integrations/discord', [
            'enabled' => true,
            'features' => [],
            'settings' => [],
        ])->assertSessionHasNoErrors();

        $this->assertSame('DELETE 123 messages/900', $this->lastCall());
        $this->assertSame(0, Announcement::query()->count());
    }

    public function test_nothing_is_posted_while_announcements_or_discord_are_off(): void
    {
        $this->switchOn(features: []);
        $this->publish($this->weeklyDraft());

        $this->switchOn(enabled: false);
        $this->publish($this->weeklyDraft());

        $this->assertSame([], $this->calls);
    }

    public function test_the_sweep_runs_every_five_minutes_while_it_is_on(): void
    {
        Artisan::call('schedule:list');
        $sweep = collect(app(Schedule::class)->events())->sole(fn (object $event) => $event->description === 'integrations:discord.announcements');

        $this->assertSame('*/5 * * * *', $sweep->expression);
    }

    public function test_an_admin_can_switch_announcements_on_once_discord_knows_the_webhook(): void
    {
        IntegrationSetting::query()->delete();

        $this->actingAs(User::factory()->admin()->create())->put('/admin/integrations/discord', [
            'enabled' => true,
            'features' => ['announcements'],
            'settings' => ['events_webhook' => 'https://discord.com/api/webhooks/789/new-token', 'announcement_stale_days' => ''],
        ])->assertSessionHasNoErrors();

        $discord = app(Discord::class);
        $this->assertTrue(app(Integrations::class)->isOn($discord, $discord->feature('announcements')));
        $this->assertSame(['GET 789'], $this->methods());
    }

    public function test_announcements_stay_off_without_a_webhook_discord_knows_or_with_a_bad_stale_limit(): void
    {
        IntegrationSetting::query()->delete();
        $admin = User::factory()->admin()->create();
        $payload = ['enabled' => true, 'features' => ['announcements']];

        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['events_webhook' => '']])
            ->assertSessionHasErrors(['enabled' => 'Couldn’t connect, so it stays off: Enter the events channel webhook first.']);
        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['events_webhook' => 'https://example.com/hook']])
            ->assertSessionHasErrors('settings.events_webhook');
        $this->actingAs($admin)->put('/admin/integrations/discord', [...$payload, 'settings' => ['events_webhook' => self::WEBHOOK, 'announcement_stale_days' => '0']])
            ->assertSessionHasErrors('settings.announcement_stale_days');

        $this->assertDatabaseCount('integration_settings', 0);
    }

    public function test_upgrading_switches_announcements_on_where_the_webhook_was_set_in_the_environment(): void
    {
        $migration = require database_path('migrations/2026_10_30_184405_switch_on_discord_announcements_where_the_webhook_is_set.php');
        IntegrationSetting::query()->delete();

        $migration->up();
        $this->assertDatabaseCount('integration_settings', 0);

        config(['integrations.settings.discord' => ['events_webhook' => self::WEBHOOK]]);
        $migration->up();

        $discord = app(Discord::class);
        $this->assertTrue(app(Integrations::class)->isOn($discord, $discord->feature('announcements')));
    }

    /**
     * Save the event's form with its own values, apart from the ones given.
     *
     * @param  array<string, mixed>  $changes
     */
    private function saveEvent(Event $event, array $changes): void
    {
        $event->refresh();

        $this->actingAs($this->staff)->put("/events/{$event->getRouteKey()}", [
            'fir_id' => $event->fir_id,
            'name' => $event->name,
            'airports' => $event->airports,
            'routes' => [],
            'starts_at' => $event->starts_at->format('Y-m-d H:i'),
            'ends_at' => $event->ends_at->format('Y-m-d H:i'),
            'timezone' => 'UTC',
            'repeats' => $event->repeats->value,
            'repeat_ends' => 'count',
            'repeat_count' => $event->repeat_count ?? 1,
            ...$changes,
        ])->assertSessionHasNoErrors();
    }

    /**
     * The text of the last card sent, at its place among the card's components.
     */
    private function lastText(int $index): string
    {
        $sent = collect($this->calls)->filter(fn (array $call) => isset($call[1]['components']))->last();

        return $sent[1]['components'][0]['components'][$index]['content'];
    }

    /**
     * A Draft every Tuesday 18:00–21:00z, three times from 10 November.
     */
    private function weeklyDraft(): Event
    {
        $event = Event::factory()->draft()->for($this->copenhagen)->create([
            'name' => 'Copenhagen Tuesday @everyone',
            'summary' => null,
            'banner_path' => null,
            'starts_at' => Carbon::parse('2026-11-10 18:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 21:00', 'UTC'),
            'repeats' => RepeatInterval::Weekly,
            'repeat_count' => 3,
        ]);

        $event->occurrences()->createMany([
            ['starts_at' => '2026-11-17 18:00', 'ends_at' => '2026-11-17 21:00'],
            ['starts_at' => '2026-11-24 18:00', 'ends_at' => '2026-11-24 21:00'],
        ]);

        return $event;
    }

    private function publish(Event $event): void
    {
        $this->actingAs($this->staff)->post("/events/{$event->getRouteKey()}/publish")->assertSessionHasNoErrors();
    }

    /**
     * @param  list<string>  $features
     * @param  array<string, string>  $settings
     */
    private function switchOn(array $features = ['announcements'], array $settings = [], bool $enabled = true): void
    {
        IntegrationSetting::query()->updateOrCreate(['key' => 'discord'], [
            'enabled' => $enabled,
            'features' => $features,
            'settings' => ['events_webhook' => self::WEBHOOK, ...$settings],
        ]);
    }

    private function sweep(): void
    {
        app(EventAnnouncements::class)->sweep();
    }
}
