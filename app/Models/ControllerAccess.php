<?php

namespace App\Models;

use App\Enums\ControllerAccessOrigin;
use Database\Factories\ControllerAccessFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A User's stored Controller Access in one FIR, or Hub-wide when there's no FIR, either automatic
 * or manual. See App\Services\Auth\Controllers.
 */
class ControllerAccess extends Model
{
    /** @use HasFactory<ControllerAccessFactory> */
    use HasFactory;

    protected $table = 'controller_grants';

    /**
     * @var list<string>
     */
    protected $fillable = ['user_id', 'fir_id', 'origin'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'origin' => ControllerAccessOrigin::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The FIR the Controller Access applies in, or null when it applies Hub-wide.
     *
     * @return BelongsTo<Fir, $this>
     */
    public function fir(): BelongsTo
    {
        return $this->belongsTo(Fir::class);
    }
}
