<?php
namespace Tests\Feature;
use App\Models\{Role,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;
class Phase4HorizonTest extends TestCase {
    use RefreshDatabase;
    public function test_horizon_fails_closed_even_for_guests(): void {
        config(['horizon.enabled'=>true]);
        $this->getJson('/horizon/api/stats')->assertForbidden();
        $customer=User::factory()->create();$customer->markEmailAsVerified();
        $this->actingAs($customer,'web')->getJson('/horizon/api/stats')->assertForbidden();
        $admin=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);
        $this->assertFalse(Gate::forUser($admin)->allows('viewHorizon'));
        $admin->markEmailAsVerified();$this->assertTrue(Gate::forUser($admin)->allows('viewHorizon'));
        foreach(config('horizon.defaults') as $supervisor) { $this->assertLessThan(config('queue.connections.redis.retry_after'),$supervisor['timeout']); }
    }
}
