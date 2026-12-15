<?php

namespace Database\Factories;

use App\Enums\ControllerRating;
use App\Models\ControllerAccess;
use App\Models\Fir;
use App\Models\User;
use App\Services\Auth\RoleAssignments;
use App\Services\Auth\Roles;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => fake()->unique()->numberBetween(800000, 1999999),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'rating' => ControllerRating::OBS,
        ];
    }

    /**
     * A rated controller with manual Controller Access, Hub-wide or only in the given FIR, so able
     * to staff events.
     */
    public function controller(ControllerRating $rating = ControllerRating::S2, ?Fir $fir = null): static
    {
        return $this->rated($rating)->afterCreating(fn (User $user) => ControllerAccess::factory()->for($user)->state(['fir_id' => $fir?->id])->create());
    }

    /**
     * Someone with a Controller Rating but no Controller Access (yet), so can't staff events.
     */
    public function rated(ControllerRating $rating = ControllerRating::S2): static
    {
        return $this->state(['rating' => $rating]);
    }

    /**
     * Someone holding the Event Staff role, Hub-wide or only in the given FIR, who is also a rated
     * controller.
     */
    public function staff(?Fir $fir = null): static
    {
        return $this->rated(ControllerRating::C1)->withRole(Roles::EventStaff, $fir);
    }

    /**
     * Someone holding the vACC Staff role, Hub-wide or in one FIR.
     */
    public function vaccStaff(?Fir $fir = null): static
    {
        return $this->withRole(Roles::VaccStaff, $fir);
    }

    /**
     * An Administrator, who may do everything.
     */
    public function admin(): static
    {
        return $this->rated(ControllerRating::C1)->withRole(Roles::Administrator);
    }

    /**
     * Someone who sees event times in the given IANA time zone.
     */
    public function withTimezone(string $timezone): static
    {
        return $this->state(['timezone' => $timezone]);
    }

    /**
     * Someone holding the role Hub-wide, or only in the given FIR.
     */
    public function withRole(string $role, ?Fir $fir = null): static
    {
        return $this->afterCreating(fn (User $user) => app(RoleAssignments::class)->give($user, $role, $fir));
    }
}
