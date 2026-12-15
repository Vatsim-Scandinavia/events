<?php

namespace Database\Seeders;

use App\Enums\ControllerRating;
use App\Models\Fir;
use App\Models\User;
use App\Services\Auth\Roles;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(EventSeeder::class);

        // A few people to sign in as, from the sign-in page's dev links: the test VATSIM members in
        // the Connect sandbox, so a real sandbox sign-in lands on the same Users.
        $copenhagen = Fir::query()->where('icao', 'EKDK')->firstOrFail();

        User::factory()->admin()->create(['name' => 'Hub Administrator', 'email' => 'admin@example.com', 'id' => 10000001]);
        User::factory()->staff()->withRole(Roles::Administrator)->create(['name' => 'Event Staff', 'email' => 'staff@example.com', 'id' => 10000002]);
        User::factory()->staff($copenhagen)->create(['name' => 'Copenhagen Event Staff', 'email' => 'ekdk-staff@example.com', 'id' => 10000003]);
        User::factory()->vaccStaff()->create(['name' => 'vACC Director', 'email' => 'director@example.com', 'id' => 10000004]);
        User::factory()->controller(ControllerRating::S2)->create(['name' => 'Tower Controller', 'email' => 'twr@example.com', 'id' => 10000005]);
        User::factory()->controller(ControllerRating::S3)->create(['name' => 'Approach Controller', 'email' => 'app@example.com', 'id' => 10000006]);
        User::factory()->controller(ControllerRating::C1)->create(['name' => 'Centre Controller', 'email' => 'ctr@example.com', 'id' => 10000007]);
        User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com', 'id' => 10000008]);
        User::factory()->rated(ControllerRating::S1)->create(['name' => 'Student Controller', 'email' => 'student@example.com', 'id' => 10000009]);
        User::factory()->create(['name' => 'Second Test User', 'email' => 'test2@example.com', 'id' => 10000010]);
    }
}
