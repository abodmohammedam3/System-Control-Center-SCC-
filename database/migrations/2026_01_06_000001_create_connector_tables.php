<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Connector API والمراقبة — مرحلة M6 (خطة التنفيذ §8-M6، §4.7–4.10، §5.6، §5.8).
     * الجداول: heartbeats، connection_status_history، api_nonces، idempotency_records،
     * connector_commands + أعمدة حالة الاتصال وبيانات Handshake على installations.
     * يؤجل إلى مراحله: devices (M7)، support_sessions/support_authorizations (M8)،
     * update_approvals/update_reports (M9)، alerts (M10 وفق §8-M10).
     */
    public function up(): void
    {
        // أعمدة M6 على installations: حالة الاتصال المشتقة + بيانات أول ربط (Handshake)
        Schema::table('installations', function (Blueprint $table) {
            // never_connected/online/offline — قيمة مشتقة من آخر Heartbeat (§6.5)
            $table->string('connection_status', 20)->default('never_connected')->index();
            $table->timestamp('last_heartbeat_at')->nullable();
            // IP آخر اتصال — تشخيصي فقط، لقيد العزل لا نصوص أسرار (§8 الخصوصية)
            $table->string('last_seen_ip', 45)->nullable();
            // بيانات Handshake: إصدار Connector ومكوناته وبيئة محدودة الحقول
            $table->string('connector_version', 50)->nullable();
            $table->json('connector_components')->nullable();
            $table->json('environment_meta')->nullable();
            $table->timestamp('handshake_at')->nullable();
        });

        // سجل Heartbeats — جدول كبير مع سياسة احتفاظ (تنظيف مجدول، §11)
        Schema::create('heartbeats', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            // deployment اختياري — النشر المرتبط بالفحص إن وُجد (§5 جدول heartbeats)
            $table->foreignUlid('deployment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('received_at')->index();
            $table->string('app_version', 50)->nullable();
            $table->string('connector_version', 50)->nullable();
            // ok/degraded
            $table->string('health', 20)->default('ok')->index();
            // مقاييس محدودة الحجم — JSON بحجم مقيّد في التحقق (≤ 4KB)
            $table->json('metrics')->nullable();
            $table->string('ip', 45)->nullable();

            $table->index(['installation_id', 'received_at']);
        });

        // تاريخ حالة الاتصال — صف عند كل تحول فقط (§6.5)، احتفاظ سنتان (تنظيف مجدول)
        Schema::create('connection_status_history', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            // never_connected/online/offline
            $table->string('status', 20)->index();
            $table->timestamp('from_at');
            $table->timestamp('to_at')->nullable();

            $table->index(['installation_id', 'from_at']);
        });

        // Nonces لمنع إعادة الإرسال — فريد (key_id, nonce)، حياة 10 دقائق (§4.8)
        Schema::create('api_nonces', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key_id', 64);
            $table->string('nonce', 128);
            $table->timestamp('expires_at')->index();

            $table->unique(['key_id', 'nonce']);
        });

        // سجلات Idempotency لعمليات Connector المغيرة للحالة (X-SCC-Idempotency-Key)
        Schema::create('idempotency_records', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key_id', 64);
            $table->string('idempotency_key', 128);
            $table->string('endpoint', 120);
            // بصمة جسم الطلب — نفس المفتاح مع جسم مختلف يرفض تعارضاً
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('response_status');
            $table->text('response_body');
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(['key_id', 'idempotency_key']);
        });

        // الأوامر — قائمة بيضاء مغلقة (§4.7، مواصفات البناء §7.4)
        Schema::create('connector_commands', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            // نوع الأمر من القائمة البيضاء فقط — يرفض SCC أي نوع آخر عند الإنشاء
            $table->string('type', 50)->index();
            $table->json('payload')->nullable();
            // pending/delivered/succeeded/failed/expired (§7.4)
            $table->string('status', 20)->default('pending')->index();
            // منع تكرار إنشاء الأمر ذاته من SCC — اختياري وفريد عند التعبئة
            $table->string('idempotency_key', 128)->nullable();
            // منشئ الأمر: مستخدم SCC (قد يكون null لعمليات نظامية مستقبلية) — users.id داخلي bigint (ADR-019)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('delivered_at')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('result_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['installation_id', 'status', 'created_at']);
            $table->unique(['installation_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connector_commands');
        Schema::dropIfExists('idempotency_records');
        Schema::dropIfExists('api_nonces');
        Schema::dropIfExists('connection_status_history');
        Schema::dropIfExists('heartbeats');

        // SQLite يرفض إسقاط عمود مفهرس — الفهرس أولاً (نمط ADR-005، إصلاح M12)
        Schema::table('installations', function (Blueprint $table) {
            $table->dropIndex(['connection_status']);
        });

        Schema::table('installations', function (Blueprint $table) {
            $table->dropColumn([
                'connection_status',
                'last_heartbeat_at',
                'last_seen_ip',
                'connector_version',
                'connector_components',
                'environment_meta',
                'handshake_at',
            ]);
        });
    }
};
