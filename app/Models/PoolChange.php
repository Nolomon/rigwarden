<?php

namespace App\Models;

use Database\Factories\PoolChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One audit row: a miner was pointed at a new pool. Rows are append-only, so
 * the model refuses to update or delete them.
 *
 * @property int $id
 * @property int $miner_id
 * @property int $user_id
 * @property string|null $old_pool_url
 * @property string $new_pool_url
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 * @property-read Miner $miner
 * @property-read User $user
 */
#[Fillable(['old_pool_url', 'new_pool_url', 'ip_address', 'user_agent'])]
class PoolChange extends Model
{
    /** @use HasFactory<PoolChangeFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Refuse to change or remove an audit row once it is written.
     */
    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Pool change audit rows are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Pool change audit rows are append-only.'));
    }

    /**
     * The miner whose pool changed.
     *
     * @return BelongsTo<Miner, $this>
     */
    public function miner(): BelongsTo
    {
        return $this->belongsTo(Miner::class);
    }

    /**
     * The user who made the change.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
