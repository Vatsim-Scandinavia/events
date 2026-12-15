<?php

namespace Database\Factories;

use App\Enums\ControllerAccessOrigin;
use App\Models\ControllerAccess;
use App\Models\Fir;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ControllerAccess>
 */
class ControllerAccessFactory extends Factory
{
    /**
     * Manual Controller Access, Hub-wide.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'fir_id' => null,
            'origin' => ControllerAccessOrigin::Manual,
        ];
    }

    /**
     * Only in the given FIR.
     */
    public function in(Fir $fir): static
    {
        return $this->state(['fir_id' => $fir->id]);
    }

    /**
     * Automatic Controller Access, given by an Integration feature.
     */
    public function automatic(): static
    {
        return $this->state(['origin' => ControllerAccessOrigin::Automatic]);
    }
}
