<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\PoolChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_dashboard_counts_the_users_miners_and_lists_their_latest_pool_changes()
    {
        $user = User::factory()->create();
        $miner = Miner::factory()->for($user)->create(['name' => 'rig-01']);
        Miner::factory()->for($user)->create();
        PoolChange::factory()->for($miner)->count(5)->create(['created_at' => now()->subHour()]);
        $latest = PoolChange::factory()->for($miner)->create(['created_at' => now()]);
        PoolChange::factory()->create(['created_at' => now()->addMinute()]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('minersCount', 2)
                ->has('recentPoolChanges', 5)
                ->where('recentPoolChanges.0', [
                    'id' => $latest->id,
                    'miner' => ['id' => $miner->id, 'name' => 'rig-01'],
                    'old_pool_url' => $latest->old_pool_url,
                    'new_pool_url' => $latest->new_pool_url,
                    'created_at' => $latest->created_at->toIso8601String(),
                ]));
    }
}
