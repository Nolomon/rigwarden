<?php

namespace App\Http\Controllers;

use App\Models\PoolChange;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the fleet at a glance: how many miners, and the latest pool changes.
     */
    public function __invoke(#[CurrentUser] User $user): Response
    {
        $recentPoolChanges = PoolChange::query()
            ->whereIn('miner_id', $user->miners()->select('id'))
            ->with('miner:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (PoolChange $change): array => [
                'id' => $change->id,
                'miner' => ['id' => $change->miner->id, 'name' => $change->miner->name],
                'old_pool_url' => $change->old_pool_url,
                'new_pool_url' => $change->new_pool_url,
                'created_at' => $change->created_at->toIso8601String(),
            ]);

        return Inertia::render('dashboard', [
            'minersCount' => $user->miners()->count(),
            'recentPoolChanges' => $recentPoolChanges,
        ]);
    }
}
