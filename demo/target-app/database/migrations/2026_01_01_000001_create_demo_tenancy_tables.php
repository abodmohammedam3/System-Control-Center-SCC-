<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * جداول عزل العملاء التجريبية — M11 (مواصفات البناء §10 و§8-M11): تعمل على أي
     * اتصال (المشترك أو قاعدة مستأجر مستقلة)، فتُشغَّل scc:tenancy:setup مرتين:
     * على الاتصال الافتراضي (النموذج المشترك) وعلى كل اتصال مستأجر (قاعدة لكل
     * مستأجر مع تشغيل Migrations عليها — بند الموصّفات الصريح).
     */
    public function up(): void
    {
        // سجل المستأجرين — مرجعي غير محمول (الاب في علاقات العزل).
        Schema::create('demo_tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('name', 150);
            $table->timestamps();
        });

        // بيانات العملاء — الجدول المحمول (tenant_id + Global Scope إلزامي).
        Schema::create('demo_items', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id', 100)->index();
            $table->string('name', 150);
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamps();
        });

        // أرشيف البنود — هدف Job الواعي بالسياق (TenantAwareJob).
        Schema::create('demo_item_archives', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id', 100)->index();
            $table->string('item_name', 150);
            $table->unsignedBigInteger('item_value')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_item_archives');
        Schema::dropIfExists('demo_items');
        Schema::dropIfExists('demo_tenants');
    }
};
