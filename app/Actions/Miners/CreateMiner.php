<?php

namespace App\Actions\Miners;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateMiner
{
    public function __construct(private ChangeMinerPool $changeMinerPool) {}

    /**
     * Add a miner for the user, recording its initial pool in the audit log.
     *
     * @param  array{name: string, ip_address: string, worker_name: string}  $details
     */
    public function handle(User $owner, array $details, string $poolUrl, ?string $ipAddress, ?string $userAgent): Miner
    {
        return DB::transaction(function () use ($owner, $details, $poolUrl, $ipAddress, $userAgent): Miner {
            $miner = $owner->miners()->make($details);

            $this->changeMinerPool->handle($miner, $poolUrl, $owner, $ipAddress, $userAgent);

            return $miner;
        });
    }
}
