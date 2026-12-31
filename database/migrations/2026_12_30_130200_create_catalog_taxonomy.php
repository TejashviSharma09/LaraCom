<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $t): void {
            $t->id();
            $t->string('name', 120);
            $t->string('slug', 120)->unique();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
        });
        Schema::create('categories', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $t->string('name', 120);
            $t->string('slug', 120)->unique();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
        });
        Schema::table('products', function (Blueprint $t): void {
            $t->foreignId('brand_id')->nullable()->constrained()->restrictOnDelete();
            // NULL means pre-cutover legacy visibility, NOT a reviewed publication.
            $t->string('status', 16)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->index(['status', 'id']);
        });
        Schema::create('category_product', function (Blueprint $t): void {
            $t->foreignId('category_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->primary(['category_id', 'product_id']);
            $t->index(['product_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_product');
        Schema::table('products', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('brand_id');
            $t->dropIndex(['status', 'id']);
            $t->dropColumn(['status', 'published_at']);
        });
        Schema::dropIfExists('categories');
        Schema::dropIfExists('brands');
    }
};
