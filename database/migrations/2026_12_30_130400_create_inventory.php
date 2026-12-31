<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('inventories', function (Blueprint $t): void {
            $t->id(); $t->foreignId('variant_id')->unique()->constrained('product_variants')->restrictOnDelete();
            $t->bigInteger('on_hand'); $t->bigInteger('reserved')->default(0); $t->timestamps();
        });
        Schema::create('inventory_movements', function (Blueprint $t): void {
            $t->id(); $t->foreignId('inventory_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('operation_key')->unique(); $t->string('fingerprint',64);
            $t->bigInteger('on_hand_delta'); $t->bigInteger('reserved_delta');
            $t->string('reason',32); $t->string('note',255)->nullable(); $t->timestamp('created_at');
            $t->index(['inventory_id','id']);
        });
        Schema::create('reservations', function (Blueprint $t): void {
            $t->id(); $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->unsignedInteger('quantity'); $t->string('status',16);
            $t->timestamp('expires_at'); $t->timestamps();
            $t->unique(['order_id','variant_id']); $t->index(['status','expires_at','id']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE inventories ADD CONSTRAINT inventories_bounds CHECK (on_hand BETWEEN 0 AND 1000000000 AND reserved BETWEEN 0 AND on_hand)');
            DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_bounds CHECK (quantity BETWEEN 1 AND 20 AND status IN ('held','released','expired','consumed'))");
        } elseif (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT','UPDATE'] as $event) {
                DB::unprepared("CREATE TRIGGER inventories_bounds_".strtolower($event)." BEFORE $event ON inventories WHEN NEW.on_hand < 0 OR NEW.on_hand > 1000000000 OR NEW.reserved < 0 OR NEW.reserved > NEW.on_hand BEGIN SELECT RAISE(ABORT, 'inventory bounds'); END");
                DB::unprepared("CREATE TRIGGER reservations_bounds_".strtolower($event)." BEFORE $event ON reservations WHEN NEW.quantity < 1 OR NEW.quantity > 20 OR NEW.status NOT IN ('held','released','expired','consumed') BEGIN SELECT RAISE(ABORT, 'reservation bounds'); END");
            }
        } else {
            throw new RuntimeException('Inventory constraints require MySQL or SQLite.');
        }
        DB::table('permissions')->insertOrIgnore(['name'=>'adjust_inventory']);
    }
    public function down(): void
    {
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventories');
        // Retain permission and assignments; do not silently mutate RBAC on rollback.
    }
};
