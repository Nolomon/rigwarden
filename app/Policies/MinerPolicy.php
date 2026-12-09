<?php

namespace App\Policies;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A user can only see and change their own miners. Anyone else's miner
 * answers 404, so miner IDs can't be probed.
 */
class MinerPolicy
{
    /**
     * Determine whether the user can view the miner and its pool history.
     */
    public function view(User $user, Miner $miner): Response
    {
        return $this->owns($user, $miner);
    }

    /**
     * Determine whether the user can change the miner's pool.
     */
    public function update(User $user, Miner $miner): Response
    {
        return $this->owns($user, $miner);
    }

    private function owns(User $user, Miner $miner): Response
    {
        return $miner->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
