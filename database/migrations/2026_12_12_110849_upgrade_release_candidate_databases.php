<?php

use App\Integrations\Integrations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings a database made by a 2.0 release candidate up to 2.0. Several of the candidates' migrations
 * were edited before the release, and a database that already ran them never sees those edits, so
 * this makes them on such a database. On any other database it changes nothing.
 *
 * - Accounts were keyed by a surrogate id with the CID in `users.vatsim_cid`; now the CID is `users.id`
 *   (ADR 0001). Every reference to an Account moves to the CID, and sessions are ended.
 * - Being a Controller was a role; now it's a Controller Grant. Controller role assignments an admin
 *   gave become hand grants, and those a Controller Source gave become source grants. Those the
 *   Controller Rule gave are dropped, because the rule is now worked out live.
 * - `role_assignments.source` is gone, and so is the `book-positions` permission.
 */
return new class extends Migration
{
    /**
     * The columns that reference an Account, by table, with what deleting the Account does to them.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const array ACCOUNT_REFERENCES = [
        'role_assignments' => ['user_id', 'cascade'],
        'shift_bookings' => ['user_id', 'cascade'],
        'staffing_interests' => ['user_id', 'cascade'],
        'roster_entries' => ['user_id', 'cascade'],
        'integration_runs' => ['approved_by', 'set null'],
        'controller_grants' => ['user_id', 'cascade'],
    ];

    public function up(): void
    {
        if (Schema::hasColumn('users', 'vatsim_cid')) {
            $this->keyAccountsByCid();
        }

        $this->turnControllerRoleIntoGrants();

        if (Schema::hasColumn('role_assignments', 'source')) {
            Schema::table('role_assignments', fn (Blueprint $table) => $table->dropColumn('source'));
        }

        $this->removePermission('book-positions');
    }

    /**
     * The release candidates' data can't be put back.
     */
    public function down(): void
    {
        //
    }

    private function keyAccountsByCid(): void
    {
        foreach (self::ACCOUNT_REFERENCES as $table => [$column]) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign([$column]));

            DB::table($table)->whereNotNull($column)->update([
                $column => DB::raw("(select vatsim_cid from users where users.id = {$table}.{$column})"),
            ]);
        }

        DB::table('users')->update(['id' => DB::raw('vatsim_cid')]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['vatsim_cid']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('vatsim_cid');
            $table->unsignedBigInteger('id')->change();
        });

        foreach (self::ACCOUNT_REFERENCES as $table => [$column, $onDelete]) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->foreign($column)->references('id')->on('users')->onDelete($onDelete));
        }

        DB::table('sessions')->delete();
    }

    private function turnControllerRoleIntoGrants(): void
    {
        $role = DB::table('roles')->where('name', 'Controller')->first();

        if ($role === null) {
            return;
        }

        $sourceIsOn = app(Integrations::class)->controllerSource() !== null;
        $now = now();

        $grants = DB::table('role_assignments')->where('role_id', $role->id)->get()
            ->map(fn (object $assignment) => [
                'user_id' => $assignment->user_id,
                'fir_id' => $assignment->fir_id,
                'origin' => match ($assignment->source ?? 'manual') {
                    'manual' => 'hand',
                    default => $sourceIsOn ? 'source' : null,
                },
                'created_at' => $assignment->created_at ?? $now,
                'updated_at' => $now,
            ])
            ->filter(fn (array $grant) => $grant['origin'] !== null);

        DB::table('controller_grants')->insertOrIgnore($grants->values()->all());
        DB::table('role_assignments')->where('role_id', $role->id)->delete();
        DB::table('roles')->where('id', $role->id)->delete();
    }

    private function removePermission(string $permission): void
    {
        foreach (DB::table('roles')->get() as $role) {
            $permissions = json_decode($role->permissions, true);

            if (in_array($permission, $permissions, true)) {
                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode(array_values(array_diff($permissions, [$permission]))),
                ]);
            }
        }
    }
};
