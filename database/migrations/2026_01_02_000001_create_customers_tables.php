<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * العملاء وجهات الاتصال — مرحلة M2 (خطة التنفيذ §4.2 و§5.2).
     * مفاتيح ULID للكيانات المعروضة خارجيًا (SCC-ADR-014).
     * الحالة active/disabled/archived — الأرشفة نهائية، ولا حذف فعلي للعميل (السجلات التاريخية لا تُحذف).
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->string('contact_name', 150)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // جهات الاتصال القانونية والتجارية المتعددة للعميل (خطة التنفيذ §4.2)
        Schema::create('customer_contacts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->index(); // legal/commercial/other
            $table->string('name', 150);
            $table->string('title', 150)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_contacts');
        Schema::dropIfExists('customers');
    }
};
