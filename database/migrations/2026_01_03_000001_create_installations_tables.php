<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * التثبيتات واعتماداتها وعمليات النشر — مرحلة M3 (خطة التنفيذ §4.4 و§5.3).
     * مفاتيح ULID للكيانات المعروضة خارجيًا (SCC-ADR-014).
     * جدول deployment_release_history وعمود installed_release_id يؤجلان إلى M9
     * لأنهما مرتبطان بجدول releases (SCC-ADR-003/ADR-016، §14).
     */
    public function up(): void
    {
        Schema::create('installations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // المعرف الخارجي الفريد للتثبيت (خطة التنفيذ §4.4: UID فريد لكل تثبيت)
            $table->string('uid', 26)->unique();
            $table->foreignUlid('customer_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            // pending_activation/active/suspended/maintenance/expired/archived
            $table->string('status', 20)->default('pending_activation')->index();
            // استراتيجية قاعدة البيانات لنظام العميل: shared_database/database_per_tenant
            $table->string('db_strategy', 30)->default('shared_database');
            // معرف المستأجر في النظام المستهدف (بيان وصفي فقط — SCC لا يستعلم من قواعد العملاء)
            $table->string('tenant_id', 100)->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspend_reason')->nullable();
            $table->timestamp('maintenance_started_at')->nullable();
            $table->timestamp('maintenance_until')->nullable();
            $table->text('maintenance_reason')->nullable();
            // افتراضيات خطة التنفيذ §4.10: Heartbeat كل 5 دقائق، Offline بعد 3 فواصل
            $table->unsignedSmallInteger('heartbeat_interval_sec')->default(300);
            $table->unsignedSmallInteger('offline_after_missed')->default(3);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_id', 'status']);
            $table->index(['product_id', 'status']);
        });

        // اعتمادات Connector للتثبيت — السر مشفر ولا يُعرض إلا مرة واحدة عند الإنشاء/التدوير
        // (خطة التنفيذ §4.8، مواصفات البناء §5: secret_encrypted + key_id عام)
        Schema::create('installation_credentials', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            // المعرّف العام للاعتماد (X-SCC-Key-Id في M6) — فريد
            $table->string('key_id', 64)->unique();
            // السر مشفر في السكون (Laravel encrypted) — التحقق في M6 يحتاج قيمته لإعادة حساب HMAC
            $table->text('secret_encrypted');
            // active/rotating/revoked — rotating: ما يزال صالحاً خلال فترة تداخل التدوير
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('rotated_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoked_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['installation_id', 'status']);
        });

        // عمليات نشر مكونات المنتج للتثبيت — كل مكون قد يكون على خادم مختلف (خطة التنفيذ §4.4)
        Schema::create('deployments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('component_id')->constrained('product_components')->restrictOnDelete();
            // customer_hosted/provider_hosted
            $table->string('hosting_type', 30)->index();
            // shared_environment/dedicated_environment
            $table->string('isolation', 30)->default('shared_environment');
            $table->string('base_url', 255)->nullable();
            // إصدار النشر الحالي نصاً — الربط الرسمي بـ releases يبدأ في M9
            $table->string('version', 50)->nullable();
            // planned/deployed/degraded/offline/decommissioned
            $table->string('status', 20)->default('planned')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['installation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployments');
        Schema::dropIfExists('installation_credentials');
        Schema::dropIfExists('installations');
    }
};
