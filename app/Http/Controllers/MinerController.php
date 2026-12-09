<?php

namespace App\Http\Controllers;

use App\Actions\Miners\CreateMiner;
use App\Http\Requests\Miners\StoreMinerRequest;
use App\Models\Miner;
use App\Models\PoolChange;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MinerController extends Controller
{
    /**
     * List the user's own miners.
     */
    public function index(#[CurrentUser] User $user): Response
    {
        $miners = $user->miners()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25)
            ->through(fn (Miner $miner): array => $this->minerProps($miner));

        return Inertia::render('miners/index', [
            'miners' => $miners,
        ]);
    }

    /**
     * Show the form for adding a miner.
     */
    public function create(): Response
    {
        return Inertia::render('miners/create');
    }

    /**
     * Add a miner for the user.
     */
    public function store(StoreMinerRequest $request, CreateMiner $createMiner, #[CurrentUser] User $user): RedirectResponse
    {
        $miner = $createMiner->handle(
            $user,
            [
                'name' => $request->string('name')->toString(),
                'ip_address' => $request->string('ip_address')->toString(),
                'worker_name' => $request->string('worker_name')->toString(),
            ],
            $request->string('pool_url')->toString(),
            $request->ip(),
            $request->userAgent(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Miner added.')]);

        return to_route('miners.show', $miner);
    }

    /**
     * Show one of the user's miners with its pool history, newest first.
     */
    public function show(Miner $miner): Response
    {
        $history = $miner->poolChanges()
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (PoolChange $change): array => [
                'id' => $change->id,
                'old_pool_url' => $change->old_pool_url,
                'new_pool_url' => $change->new_pool_url,
                'changed_by' => $change->user->name,
                'ip_address' => $change->ip_address,
                'user_agent' => $change->user_agent,
                'created_at' => $change->created_at->toIso8601String(),
            ]);

        return Inertia::render('miners/show', [
            'miner' => $this->minerProps($miner),
            'history' => $history,
        ]);
    }

    /**
     * The miner as pages see it: an explicit allow-list of fields.
     *
     * @return array{id: int, name: string, ip_address: string, pool_url: string, worker_name: string}
     */
    private function minerProps(Miner $miner): array
    {
        return [
            'id' => $miner->id,
            'name' => $miner->name,
            'ip_address' => $miner->ip_address,
            'pool_url' => $miner->pool_url,
            'worker_name' => $miner->worker_name,
        ];
    }
}
