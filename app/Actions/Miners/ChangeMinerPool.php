<?php

namespace App\Actions\Miners;

use App\Models\Miner;
use App\Models\PoolChange;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only way a miner's pool URL is set: saves the miner with its new pool
 * and writes the audit row in one transaction, so neither exists without the
 * other. A new, unsaved miner gets its initial pool (an audit row with no old
 * value) the same way.
 */
class ChangeMinerPool
{
    /**
     * Point the miner at the pool and record who did it, from where.
     *
     * Returns false, writing nothing, when the miner already uses that pool.
     */
    public function handle(Miner $miner, string $poolUrl, User $actor, ?string $ipAddress, ?string $userAgent): bool
    {
        return DB::transaction(function () use ($miner, $poolUrl, $actor, $ipAddress, $userAgent): bool {
            $oldPoolUrl = null;

            if ($miner->exists) {
                // Read the current pool under a row lock, so two concurrent
                // changes each record the value the other one replaced.
                $oldPoolUrl = Miner::query()->lockForUpdate()->findOrFail($miner->id)->pool_url;

                if ($oldPoolUrl === $poolUrl) {
                    return false;
                }

                // Start from the stored pool, so save() writes the new one
                // even when the caller's copy of the miner is stale.
                $miner->pool_url = $oldPoolUrl;
                $miner->syncOriginalAttribute('pool_url');
            }

            $miner->pool_url = $poolUrl;
            $miner->save();

            $change = new PoolChange([
                'old_pool_url' => $oldPoolUrl,
                'new_pool_url' => $poolUrl,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent === null ? null : $this->storableUserAgent($userAgent),
            ]);
            $change->user()->associate($actor);
            $miner->poolChanges()->save($change);

            return true;
        });
    }

    /**
     * The User-Agent header is whatever the client sent. Keep it as valid
     * UTF-8 without NUL bytes, which PostgreSQL refuses to store, and cut it
     * to the column's length.
     */
    private function storableUserAgent(string $userAgent): string
    {
        return mb_substr(str_replace("\0", '', mb_scrub($userAgent, 'UTF-8')), 0, 512);
    }
}
