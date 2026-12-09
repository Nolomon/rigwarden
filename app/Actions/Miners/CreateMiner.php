<?php

namespace App\Actions\Miners;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateMiner
{
    public function __construct(private ChangeMinerPool $changeMinerPool) {}

    /**
     * Add a miner for the user, recording its initial pool in the audit log.
     *
     * The request checks that the name is free, but two requests at once can
     * both pass that check. The unique index then stops the second one, and
     * it gets the same form error instead of a server error.
     *
     * @param  array{name: string, ip_address: string, worker_name: string}  $details
     *
     * @throws ValidationException when the user already has a miner with this name
     */
    public function handle(User $owner, array $details, string $poolUrl, ?string $ipAddress, ?string $userAgent): Miner
    {
        try {
            return DB::transaction(function () use ($owner, $details, $poolUrl, $ipAddress, $userAgent): Miner {
                $miner = $owner->miners()->make($details);

                $this->changeMinerPool->handle($miner, $poolUrl, $owner, $ipAddress, $userAgent);

                return $miner;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'name' => __('You already have a miner with this name.'),
            ]);
        }
    }
}
