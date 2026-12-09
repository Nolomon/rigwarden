<?php

namespace App\Http\Controllers;

use App\Actions\Miners\ChangeMinerPool;
use App\Http\Requests\Miners\UpdateMinerPoolRequest;
use App\Models\Miner;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MinerPoolController extends Controller
{
    /**
     * Point one of the user's miners at another pool.
     */
    public function update(UpdateMinerPoolRequest $request, Miner $miner, ChangeMinerPool $changeMinerPool, #[CurrentUser] User $user): RedirectResponse
    {
        $changed = $changeMinerPool->handle(
            $miner,
            $request->string('pool_url')->toString(),
            $user,
            $request->ip(),
            $request->userAgent(),
        );

        // Unchanged only when a concurrent request set the same pool first.
        Inertia::flash('toast', $changed
            ? ['type' => 'success', 'message' => __('Pool changed.')]
            : ['type' => 'info', 'message' => __('The miner already uses this pool.')]);

        return to_route('miners.show', $miner);
    }
}
