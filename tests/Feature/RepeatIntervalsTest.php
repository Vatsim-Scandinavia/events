<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepeatIntervalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_offers_each_interval_that_fits_the_first_date_in_words(): void
    {
        // Tuesday 15 December 2026: the third Tuesday, but not the last.
        $this->actingAs(User::factory()->create())
            ->getJson('/events/repeat-intervals?first=2026-12-15&repeats=weekly')
            ->assertOk()
            ->assertExactJson([
                'options' => [
                    ['value' => 'none', 'label' => 'Doesn’t repeat'],
                    ['value' => 'weekly', 'label' => 'Every week on Tuesday'],
                    ['value' => 'biweekly', 'label' => 'Every 2 weeks on Tuesday'],
                    ['value' => 'monthly_weekday', 'label' => 'Monthly on the third Tuesday'],
                ],
                'repeats' => 'weekly',
            ]);
    }

    public function test_swaps_a_monthly_interval_that_no_longer_fits_for_the_other_monthly_one(): void
    {
        $user = User::factory()->create();

        // Tuesday 29 December 2026 is a fifth Tuesday, so only "the last Tuesday" fits.
        $this->actingAs($user)
            ->getJson('/events/repeat-intervals?first=2026-12-29&repeats=monthly_weekday')
            ->assertJsonPath('repeats', 'monthly_last_weekday');

        // Tuesday 22 December 2026 is neither the last Tuesday nor past the 28th, so the swap goes the other way.
        $this->actingAs($user)
            ->getJson('/events/repeat-intervals?first=2026-12-22&repeats=monthly_last_weekday')
            ->assertJsonPath('repeats', 'monthly_weekday');
    }

    public function test_rejects_a_first_date_or_interval_it_cannot_read(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/events/repeat-intervals?first=15-12-2026&repeats=daily')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['first', 'repeats']);
    }

    public function test_redirects_visitors_to_sign_in(): void
    {
        $this->get('/events/repeat-intervals?first=2026-12-15&repeats=none')->assertRedirect('/sign-in');
    }
}
