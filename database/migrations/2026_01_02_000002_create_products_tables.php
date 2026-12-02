<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * المنتجات والمكونات والميزات — مرحلة M2 (خطة التنفيذ §4.3 و§5.2).
     * أنواع المكونات الستة المبدئية: backend_api/web/android/ios/desktop/flutter.
     * مفتاح الميزة فريد داخل المنتج الواحد (فهرس مركّب product_id + key).
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('current_version', 50)->nullable();
            $table->string('status', 20)->default('draft')->index(); // draft/active/retired
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_components', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('type', 20)->index(); // backend_api/web/android/ios/desktop/flutter
            $table->boolean('is_required')->default(true);
            $table->string('current_version', 50)->nullable();
            $table->string('status', 20)->default('draft')->index(); // draft/active/retired
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_features', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('default_enabled')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['product_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_features');
        Schema::dropIfExists('product_components');
        Schema::dropIfExists('products');
    }
};
