<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class Phase6OperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_telemetry_does_not_log_query_or_authorization(): void
    {
        config(['operations.telemetry_enabled' => true]);
        $logger = \Mockery::mock(LoggerInterface::class);
        Log::shouldReceive('channel')->with('telemetry')->andReturn($logger);
        $logger->shouldReceive('info')->once()->with('http_request', \Mockery::on(
            fn (array $context) => $context['status'] === 200
                && $context['route'] === 'up'
                && ! str_contains(json_encode($context), 'never-log-this')
                && isset($context['request_id'], $context['duration_ms'])
        ));
        $this->get('/up?token=never-log-this', ['Authorization' => 'Bearer never-log-this'])
            ->assertOk()->assertHeader('X-Request-ID');
    }

    public function test_readiness_and_aggregate_metrics(): void
    {
        config(['queue.default' => 'database', 'cache.default' => 'array']);
        $this->artisan('laracom:ready')->expectsOutput('ready')->assertSuccessful();
        $this->artisan('laracom:metrics --check')->assertFailed();
        DB::table('operation_heartbeats')->insert([
            'name' => 'laracom:expire-checkouts',
            'last_success_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->artisan('laracom:metrics --check')->assertSuccessful();
    }
}
