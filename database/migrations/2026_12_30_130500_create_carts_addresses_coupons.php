<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $t): void {
            $t->id(); $t->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->string('guest_hash',64)->nullable()->unique(); $t->timestamp('merged_at')->nullable(); $t->timestamps();
        });
        Schema::create('cart_items', function (Blueprint $t): void {
            $t->id(); $t->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->unsignedInteger('quantity'); $t->timestamps(); $t->unique(['cart_id','variant_id']);
        });
        Schema::create('addresses', function (Blueprint $t): void {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('line1',120); $t->string('line2',120)->nullable(); $t->string('city',80);
            $t->string('region',80); $t->string('postal_code',20); $t->string('country',2); $t->timestamps();
        });
        Schema::create('coupons', function (Blueprint $t): void {
            $t->id(); $t->string('code',40)->unique(); $t->string('kind',16);
            $t->unsignedBigInteger('value'); $t->string('currency',3)->default('USD');
            $t->unsignedBigInteger('minimum_minor')->default(0); $t->unsignedInteger('usage_limit')->nullable();
            $t->unsignedInteger('redeemed_count')->default(0); $t->timestamp('starts_at'); $t->timestamp('ends_at');
            $t->boolean('active')->default(true); $t->timestamps();
        });
        if (DB::getDriverName()==='mysql') {
            // MySQL CHECK restrictions on referential-action columns: enforce owner XOR with triggers instead.
            foreach (['INSERT','UPDATE'] as $event) {
                DB::unprepared("CREATE TRIGGER carts_owner_".strtolower($event)." BEFORE $event ON carts FOR EACH ROW BEGIN IF NOT ((NEW.user_id IS NULL AND NEW.guest_hash IS NOT NULL) OR (NEW.user_id IS NOT NULL AND NEW.guest_hash IS NULL AND NEW.merged_at IS NULL)) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'cart owner'; END IF; END");
            }
            DB::statement('ALTER TABLE cart_items ADD CONSTRAINT cart_item_qty CHECK (quantity BETWEEN 1 AND 20)');
        } elseif (DB::getDriverName()==='sqlite') {
            foreach (['INSERT','UPDATE'] as $event) {
                DB::unprepared("CREATE TRIGGER carts_owner_".strtolower($event)." BEFORE $event ON carts WHEN NOT ((NEW.user_id IS NULL AND NEW.guest_hash IS NOT NULL) OR (NEW.user_id IS NOT NULL AND NEW.guest_hash IS NULL AND NEW.merged_at IS NULL)) BEGIN SELECT RAISE(ABORT,'cart owner'); END");
                DB::unprepared("CREATE TRIGGER cart_item_qty_".strtolower($event)." BEFORE $event ON cart_items WHEN NEW.quantity < 1 OR NEW.quantity > 20 BEGIN SELECT RAISE(ABORT,'cart quantity'); END");
            }
        }
    }
    public function down(): void
    {
        foreach (['coupons','addresses','cart_items','carts'] as $table) { Schema::dropIfExists($table); }
    }
};
