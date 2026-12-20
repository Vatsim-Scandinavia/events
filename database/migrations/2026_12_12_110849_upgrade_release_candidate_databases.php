<?php

use App\Services\Auth\Controllers;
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
 *
 * MySQL commits schema changes one by one, so every step checks what is left to do: if the upgrade
 * stops part-way, running it again picks up where it stopped.
 */
return new class extends Migration
{
    /**
     * The columns that reference an Account, by table, with what deleting the Account does to them.
     * Tables a later migration drops are skipped once they're gone (see references()).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const array AccountReferences = [
        'role_assignments' => ['user_id', 'cascade'],
        'shift_bookings' => ['user_id', 'cascade'],
        'staffing_interests' => ['user_id', 'cascade'],
        'roster_entries' => ['user_id', 'cascade'],
        'integration_runs' => ['approved_by', 'set null'],
        'controller_grants' => ['user_id', 'cascade'],
    ];

    public function up(): void
    {
        if ($this->accountsNeedKeyingByCid()) {
            $this->keyAccountsByCid();
        }

        // Only the release candidates had both the Controller role and who gave each assignment.
        if (Schema::hasColumn('role_assignments', 'source')) {
            $this->turnControllerRoleIntoGrants();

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

    /**
     * Accounts still have their CID beside the id, or an earlier run stopped before every reference
     * to them had its foreign key back.
     */
    private function accountsNeedKeyingByCid(): bool
    {
        return Schema::hasColumn('users', 'vatsim_cid')
            || collect($this->references())->contains(fn (array $reference, string $table) => ! $this->hasForeignKey($table, $reference[0]));
    }

    private function keyAccountsByCid(): void
    {
        if (Schema::hasColumn('users', 'vatsim_cid')) {
            $this->ensureCidsAndIdsDontOverlap();
        }

        foreach ($this->references() as $table => [$column]) {
            if ($this->hasForeignKey($table, $column)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign([$column]));
            }
        }

        if (Schema::hasColumn('users', 'vatsim_cid')) {
            $this->moveAccountsToTheirCid();
        }

        Schema::table('users', fn (Blueprint $table) => $table->unsignedBigInteger('id')->change());

        foreach ($this->references() as $table => [$column, $onDelete]) {
            if (! $this->hasForeignKey($table, $column)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->foreign($column)->references('id')->on('users')->onDelete($onDelete));
            }
        }

        DB::table('sessions')->delete();
    }

    /**
     * A reference still pointing at a surrogate id moves to that Account's CID, then each Account
     * does. A reference already moved points at no surrogate id, so it is left alone.
     */
    private function moveAccountsToTheirCid(): void
    {
        foreach ($this->references() as $table => [$column]) {
            DB::table($table)
                ->whereIn($column, DB::table('users')->whereColumn('id', '!=', 'vatsim_cid')->select('id'))
                ->update([$column => DB::raw("(select vatsim_cid from users where users.id = {$table}.{$column})")]);
        }

        DB::table('users')->update(['id' => DB::raw('vatsim_cid')]);

        if (Schema::hasIndex('users', ['vatsim_cid'], 'unique')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['vatsim_cid']));
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('vatsim_cid'));
    }

    /**
     * Moving an Account to its CID can't be told apart from a reference already moved when the CID
     * is also another Account's surrogate id. CIDs start in the hundreds of thousands, so a Hub
     * never gets there, but refuse rather than mix Accounts up.
     */
    private function ensureCidsAndIdsDontOverlap(): void
    {
        $overlap = DB::table('users')->whereColumn('id', '!=', 'vatsim_cid')
            ->whereIn('vatsim_cid', DB::table('users')->whereColumn('id', '!=', 'vatsim_cid')->select('id'))
            ->exists();

        if ($overlap) {
            throw new RuntimeException('An Account\'s CID is also another Account\'s id, so Accounts can\'t be keyed by CID safely. Nothing about Accounts was changed.');
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    private function references(): array
    {
        return array_filter(self::AccountReferences, fn (string $table) => Schema::hasTable($table), ARRAY_FILTER_USE_KEY);
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        return collect(Schema::getForeignKeys($table))->contains(fn (array $foreignKey) => $foreignKey['columns'] === [$column]);
    }

    private function turnControllerRoleIntoGrants(): void
    {
        $role = DB::table('roles')->where('name', 'Controller')->first();

        if ($role === null) {
            return;
        }

        $sourceIsInCharge = app(Controllers::class)->sourceIsInCharge();
        $now = now();

        $grants = DB::table('role_assignments')->where('role_id', $role->id)->get()
            ->map(fn (object $assignment) => [
                'user_id' => $assignment->user_id,
                'fir_id' => $assignment->fir_id,
                'origin' => match ($assignment->source) {
                    'manual' => 'hand',
                    default => $sourceIsInCharge ? 'source' : null,
                },
                'created_at' => $assignment->created_at ?? $now,
                'updated_at' => $now,
            ])
            ->filter(fn (array $grant) => $grant['origin'] !== null);

        DB::transaction(function () use ($grants, $role) {
            DB::table('controller_grants')->insertOrIgnore($grants->values()->all());
            DB::table('role_assignments')->where('role_id', $role->id)->delete();
            DB::table('roles')->where('id', $role->id)->delete();
        });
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
