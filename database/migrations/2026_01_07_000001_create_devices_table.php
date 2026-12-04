<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إدارة الأجهزة — مرحلة M7 (خطة التنفيذ §4.11، §8-M7، §5.6؛ مواصفات البناء §5، §6.3).
     * الجهاز كيان تابع للتثبيت بـ device_uid فريد داخل التثبيت حصراً (Unique مركّب).
     * الحالة: active/unregistered/blocked عبر آلة الحالة §6.3 (Actions فقط).
     * إلغاء التسجيل لا يمسح بيانات الجهاز — لا مسار حذف إطلاقاً؛ البيانات
     * الشخصية مصغّرة (app_user_ref اختياري نصي فقط — §4.11 قلل جمع البيانات).
     */
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            // معرف الجهاز كما يرسله Connector — فريد داخل التثبيت فقط (§4.11)
            $table->string('device_uid', 191);
            // android/ios/windows/macos/linux/web (§4.11 الأنواع)
            $table->string('type', 20)->index();
            $table->string('os_name', 100)->nullable();
            $table->string('os_version', 50)->nullable();
            $table->string('app_version', 50)->nullable();
            // مرجع مستخدم اختياري من جهة العميل — نص محدود، بلا بيانات شخصية مجانية
            $table->string('app_user_ref', 191)->nullable();
            // active/unregistered/blocked — الانتقالات عبر آلة الحالة §6.3
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('first_seen_at');
            // آخر اتصال — فلاتر القائمة الإدارية و«آخر اتصال» (§9.2)
            $table->timestamp('last_seen_at')->index();
            $table->timestamp('blocked_at')->nullable();
            // سبب الحظر إلزامي عند الحظر (§9.2 بسبب إلزامي)
            $table->text('block_reason')->nullable();

            // فريد داخل التثبيت حصراً (§5 قاعدة الجداول، §4.11)
            $table->unique(['installation_id', 'device_uid']);
            // عدّ الحد الأقصى للجهاز النشط (FR-LIC-008) وفلاتر القائمة
            $table->index(['installation_id', 'status']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
