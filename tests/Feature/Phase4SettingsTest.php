<?php
namespace Tests\Feature;
use App\Models\{Role,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class Phase4SettingsTest extends TestCase {
    use RefreshDatabase;
    public function test_typed_allowlist_and_versioned_audit(): void {
        $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonMissingPath('data.notifications.email_enabled');
        $admin=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);$admin->markEmailAsVerified();
        $this->actingAs($admin,'web')->patchJson('/api/v1/staff/settings/catalog.low_stock_threshold',['value'=>'7','version'=>0])->assertUnprocessable();
        $this->patchJson('/api/v1/staff/settings/catalog.low_stock_threshold',['value'=>7,'version'=>0])->assertOk()->assertJsonPath('data.version',1);
        $this->patchJson('/api/v1/staff/settings/catalog.low_stock_threshold',['value'=>9,'version'=>0])->assertConflict();
        $this->patchJson('/api/v1/staff/settings/payment.secret',['value'=>'x','version'=>0])->assertNotFound();
        $this->assertDatabaseCount('store_setting_audits',1);
        $this->withHeader('X-Locale','hi')->patchJson('/api/v1/staff/settings/store.name',['value'=>'Store','version'=>0])->assertOk()->assertJsonPath('message','सेटिंग सहेज ली गई।');
        $this->assertSame('Store',$this->getJson('/api/v1/settings/public')->json('data')['store.name']['value']);
    }
}
