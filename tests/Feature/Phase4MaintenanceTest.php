<?php
namespace Tests\Feature;
use App\Models\{CommerceTransfer,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
class Phase4MaintenanceTest extends TestCase {
    use RefreshDatabase;
    public function test_prune_preview_and_apply_only_expired_export(): void {
        Storage::fake('local');$user=User::factory()->create();
        $t=CommerceTransfer::create(['user_id'=>$user->id,'operation_key'=>(string)Str::uuid(),'kind'=>'export','fingerprint'=>str_repeat('a',64),'status'=>'completed','artifact'=>'commerce/exports/test.csv','expires_at'=>now()->subHour()]);
        Storage::disk('local')->put($t->artifact,'fixture');
        $this->artisan('laracom:prune-transfers')->assertSuccessful();Storage::disk('local')->assertExists($t->artifact);
        $this->artisan('laracom:prune-transfers --apply')->assertSuccessful();Storage::disk('local')->assertMissing($t->artifact);
        $this->assertSame('expired',$t->fresh()->status);
        $this->artisan('laracom:ops-status')->assertSuccessful();
        $this->artisan('laracom:daily-report --date=bad')->assertFailed();
        $this->artisan('laracom:daily-report --date=2026-12-31')->assertSuccessful();
    }
}
