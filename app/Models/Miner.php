<?php

namespace App\Models;

use Database\Factories\MinerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A mining machine owned by one user.
 *
 * The pool URL is deliberately not fillable: it changes only through
 * ChangeMinerPool, which writes the audit row in the same transaction.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $ip_address
 * @property string $pool_url
 * @property string $worker_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'ip_address', 'worker_name'])]
class Miner extends Model
{
    /** @use HasFactory<MinerFactory> */
    use HasFactory;

    /**
     * The user who owns the miner.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Every pool the miner has been pointed at, oldest first.
     *
     * @return HasMany<PoolChange, $this>
     */
    public function poolChanges(): HasMany
    {
        return $this->hasMany(PoolChange::class);
    }
}
