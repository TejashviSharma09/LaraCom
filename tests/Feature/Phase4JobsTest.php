<?php
namespace Tests\Feature;
use App\Jobs\{BuildOrderExport,ImportProductChunk,BuildInvoiceArtifact,PrepareReceipt};
use App\Models\{CommerceTransfer,DomainEffect,DomainOutbox,Product,Role,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Bus,Storage};
use Illuminate\Support\Str;
use Tests\TestCase;
class Phase4JobsTest extends TestCase {
    use RefreshDatabase;
    private function staff(): User { return User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]); }
    public function test_import_batch_rows_are_validated_and_idempotent(): void {
        Bus::fake(); $staff=$this->staff();$staff->markEmailAsVerified();
        $csv="title,description,image,price\nA,Description,https://example.test/a.png,10.00\nA,Description,https://example.test/a.png,10.00\nB,Description,bad,-1\n";
        $key=(string)Str::uuid();
        $this->actingAs($staff,'web')->post('/api/v1/staff/transfers/import',['operation_key'=>$key,'file'=>UploadedFile::fake()->createWithContent('products.csv',$csv)])->assertAccepted();
        Bus::assertBatched(fn($batch)=>$batch->jobs->count()===1);
        $transfer=CommerceTransfer::firstOrFail();$this->assertSame(2,$transfer->rows()->where('status','invalid')->count());
        $job=new ImportProductChunk($transfer->id,$transfer->rows()->pluck('id')->all());
        app()->call([$job,'handle']);app()->call([$job,'handle']);
        $this->assertDatabaseCount('products',1);$this->assertSame('draft',Product::first()->status->value);
        $this->assertSame('completed',$transfer->fresh()->status);
        $this->getJson('/api/v1/staff/transfers/'.$transfer->id)->assertOk();
        $other=$this->staff();$other->markEmailAsVerified();$this->app['auth']->forgetGuards();
        $this->actingAs($other,'web')->getJson('/api/v1/staff/transfers/'.$transfer->id)->assertNotFound();
    }
    public function test_export_deduplicated_private_and_expires(): void {
        Bus::fake();Storage::fake('local');$staff=$this->staff();$staff->markEmailAsVerified();
        $this->actingAs($staff,'web')->postJson('/api/v1/staff/transfers/export',['operation_key'=>(string)Str::uuid()])->assertAccepted();
        $t=CommerceTransfer::firstOrFail();$job=new BuildOrderExport($t->id);
        app()->call([$job,'handle']);app()->call([$job,'handle']);
        $t->refresh();Storage::disk('local')->assertExists($t->artifact);
        $this->get('/api/v1/staff/transfers/'.$t->id.'/download')->assertOk();
        $this->travel(25)->hours();$this->get('/api/v1/staff/transfers/'.$t->id.'/download')->assertNotFound();
    }
    public function test_invoice_chain_local_effect_idempotency(): void {
        config(['checkout.atomic_sandbox'=>true,'checkout.phase2_test_rules'=>true,'payments.sandbox_enabled'=>true]);
        $event=DomainOutbox::create(['event_key'=>'fixture:invoice','event_type'=>'order_paid','subject_id'=>1,'payload'=>[],'available_at'=>now()]);
        $invoice=DomainEffect::create(['outbox_id'=>$event->id,'channel'=>'invoice_snapshot','recipient_key'=>'order:1','status'=>'recorded','payload'=>['total_minor'=>10]]);
        $receipt=DomainEffect::create(['outbox_id'=>$event->id,'channel'=>'receipt','recipient_key'=>'order:1','status'=>'pending_delivery','payload'=>[]]);
        (new PrepareReceipt($invoice->id))->handle();$this->assertSame('pending_delivery',$receipt->fresh()->status);
        (new BuildInvoiceArtifact($invoice->id))->handle();(new BuildInvoiceArtifact($invoice->id))->handle();
        (new PrepareReceipt($invoice->id))->handle();$this->assertSame('ready_for_delivery',$receipt->fresh()->status);
        $this->assertDatabaseCount('domain_effects',2);
    }
}
