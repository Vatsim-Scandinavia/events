<?php

namespace Tests\Feature;

use App\Enums\RepeatInterval;
use App\Events\StaffingChanged;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\Fir;
use App\Models\IntegrationSetting;
use App\Services\EventAuthoring;
use App\Services\EventInput;
use App\Services\Staffing\ScheduleInput;
use App\Services\Staffing\Staffing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Fakes\FakeDiscord;
use Tests\TestCase;

class EventAuthoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-01 12:00', 'UTC'));
        Storage::fake('public');
    }

    public function test_a_new_event_is_a_draft_whose_dates_are_announced_once(): void
    {
        Events::fake([StaffingChanged::class]);

        $event = $this->save(null, count: 3);

        $this->assertTrue($event->isDraft());
        $this->assertSame(
            ['2026-11-10 18:00', '2026-11-17 18:00', '2026-11-24 18:00'],
            $event->occurrences()->get()->map(fn (EventOccurrence $occurrence) => $occurrence->starts_at->format('Y-m-d H:i'))->all(),
        );
        Events::assertDispatchedTimes(StaffingChanged::class, 1);
        Events::assertDispatched(StaffingChanged::class, fn (StaffingChanged $changed) => $changed->occurrenceIds === $event->occurrences()->pluck('id')->all());
    }

    public function test_a_refused_schedule_saves_neither_the_event_nor_its_banner(): void
    {
        try {
            $this->save(null, startsAt: '2026-10-01 18:00', banner: UploadedFile::fake()->image('banner.png', 1200, 400));
            $this->fail('The schedule should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('starts_at', $exception->errors());
        }

        $this->assertDatabaseEmpty('events');
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_a_save_that_fails_halfway_leaves_the_event_and_its_banner_as_they_were(): void
    {
        $event = $this->save(null, banner: UploadedFile::fake()->image('banner.png', 1200, 400));
        Events::fake([StaffingChanged::class]);
        // Fails while adding the second date, after the event's own details are written.
        EventOccurrence::creating(fn () => throw new RuntimeException('Database is down.'));

        try {
            $this->save($event->fresh(), name: 'Renamed', count: 2, banner: UploadedFile::fake()->image('new.png', 1200, 400));
            $this->fail('The save should have failed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Database is down.', $exception->getMessage());
        }

        $this->assertSame('Copenhagen Fly-in', $event->fresh()->name);
        $this->assertSame([$event->banner_path], Storage::disk('public')->allFiles());
        Events::assertNotDispatched(StaffingChanged::class);
    }

    /**
     * Creating announces a Staffing change, whose queued jobs must neither show the Draft in
     * Discord nor get in the way of the ones publishing queues.
     */
    #[TestWith([true], 'jobs from creating it ran before publishing')]
    #[TestWith([false], 'jobs from creating it were still waiting')]
    public function test_a_new_event_reaches_discord_once_and_only_when_published(bool $workBeforePublishing): void
    {
        config(['queue.default' => 'database', 'integrations.settings.discord' => []]);
        IntegrationSetting::query()->updateOrCreate(['key' => 'discord'], [
            'enabled' => true,
            'features' => ['announcements', 'reminders'],
            'settings' => ['events_webhook' => 'https://discord.com/api/webhooks/123/secret'],
        ]);
        $discord = FakeDiscord::install();

        // Starts within the Reminder's lead time, so creating it queues a job for it.
        $event = $this->save(null, startsAt: '2026-11-01 12:30');
        $this->assertDatabaseCount('jobs', 1);

        if ($workBeforePublishing) {
            $this->work();
            $this->assertDatabaseEmpty('jobs');
        }

        $this->assertEmpty($discord->channel('channel-123')->messages());

        app(Staffing::class)->publish($event);
        $this->work();

        // Its Announcement and its Reminder.
        $this->assertCount(2, $discord->channel('channel-123')->messages());
        $this->assertDatabaseEmpty('jobs');
        $this->assertDatabaseEmpty('failed_jobs');
    }

    /**
     * Runs every queued job, including those waiting for more changes. Without a memory limit: the
     * worker runs inside PHPUnit, so it would count what every earlier test has used against its own.
     */
    private function work(): void
    {
        $this->travel(10)->seconds();
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 0])->assertSuccessful();
    }

    /**
     * Saves a four-hour event, repeating weekly when it has more than one date.
     */
    private function save(?Event $event, string $name = 'Copenhagen Fly-in', string $startsAt = '2026-11-10 18:00', ?int $count = null, ?UploadedFile $banner = null): Event
    {
        $first = CarbonImmutable::parse($startsAt, 'UTC');

        return app(EventAuthoring::class)->save($event, new EventInput(
            ['fir_id' => $event->fir_id ?? Fir::factory()->create()->id, 'name' => $name, 'airports' => ['EKCH']],
            new ScheduleInput($first, $first->addHours(4), repeats: $count === null ? RepeatInterval::None : RepeatInterval::Weekly, count: $count),
            banner: $banner,
        ));
    }
}
