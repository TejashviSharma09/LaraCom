<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('attributes', function (Blueprint $t): void {
            $t->id(); $t->string('code', 64)->unique(); $t->string('name', 120); $t->timestamps();
        });
        Schema::create('attribute_options', function (Blueprint $t): void {
            $t->id(); $t->foreignId('attribute_id')->constrained()->restrictOnDelete();
            $t->string('code', 64); $t->string('name', 120); $t->timestamps();
            $t->unique(['attribute_id', 'code']); $t->unique(['attribute_id', 'id']);
        });
        Schema::create('product_variants', function (Blueprint $t): void {
            $t->id(); $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->string('sku', 100)->unique(); $t->string('fingerprint', 64);
            $t->unsignedBigInteger('price_minor'); $t->string('currency', 3)->default('USD');
            $t->boolean('active')->default(true); $t->timestamps();
            $t->unique(['product_id', 'fingerprint']); $t->index(['product_id', 'active']);
        });
        Schema::create('variant_options', function (Blueprint $t): void {
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->foreignId('attribute_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('option_id');
            $t->foreign(['attribute_id', 'option_id'])->references(['attribute_id', 'id'])->on('attribute_options')->restrictOnDelete();
            $t->primary(['variant_id', 'attribute_id']);
        });
        Schema::create('product_media', function (Blueprint $t): void {
            $t->id(); $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->string('path')->unique(); $t->unsignedInteger('position')->default(0); $t->timestamps();
            $t->index(['product_id', 'position', 'id']);
        });
        foreach (['product', 'category'] as $entity) {
            Schema::create($entity.'_translations', function (Blueprint $t) use ($entity): void {
                $t->id(); $t->foreignId($entity.'_id')->constrained()->restrictOnDelete();
                $t->string('locale', 8); $t->string('name', 255);
                $t->text('description')->nullable(); $t->timestamps();
                $t->unique([$entity.'_id', 'locale']);
            });
        }
        Schema::table('order_items', function (Blueprint $t): void {
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $t->string('sku_snapshot', 100)->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('variant_id'); $t->dropColumn('sku_snapshot');
        });
        foreach (['category_translations','product_translations','product_media','variant_options','product_variants','attribute_options','attributes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
