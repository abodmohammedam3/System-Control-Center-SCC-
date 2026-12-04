<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * مركز التنبيهات — مرحلة M10 (خطة التنفيذ §8-M10، مواصفات البناء §Dashboard/§Monitoring).
     * التنبيه الداخلي (لوحة التحكم/صفحة التنبيهات) + البريد الاختياري عند الانقطاع والعودة
     * وتنبيهات انتهاء التراخيص والاشتراكات — تنبيه واحد لكل حدث (التحوّل/العتبة) دون تكرار:
     * المصادر نفسها تحولات وعتبات مرة واحدة (ConnectionStatusService، EvaluateLicense/SubscriptionStatusAction).
     * الموضوع polymorphic نصي (ULID) وفق عرف §5، وinstallation_id مرجع مباشر للفلترة السريعة.
     * الإقرار (acknowledge) لا يحذف — أثره يبقى مع من أقرّ ومتى (Audit + الأعمدة هنا).
     */
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // نوع مغلق من القائمة الثابتة (Alert::TYPES) — offline_detected/connection_returned/
            // license_expiry_warning/license_grace_entered/license_expired/subscription_expiry_warning/subscription_expired
            $table->string('type', 40)->index();
            // شدة موحّدة: info/warning/critical (الألوان الموحدة §11: Expired رمادي، حالات ملوّنة)
            $table->string('severity', 20)->index();
            // الموضوع polymorphic — License/Subscription/Installation
            $table->string('subject_type', 80)->nullable()->index();
            $table->string('subject_id', 26)->nullable()->index();
            // التثبيت المرتبط إن وُجد — فلترة وعرض بلا Join
            $table->foreignUlid('installation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->text('body');
            $table->json('meta')->nullable();
            // البريد الاختياري: وقت صفّ رسالة التنبيه في Queue (قناة §11) — null يعني داخلي فقط
            $table->timestamp('email_queued_at')->nullable()->index();
            // الإقرار: يبقى أثر المعالجة (من ومتى) — الحذف ليس مساراً
            $table->timestamp('acknowledged_at')->nullable()->index();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // قوائم التنبيهات: غير المقروء أولاً بالأحدث، وفلاتر النوع/الشدة
            $table->index(['acknowledged_at', 'created_at']);
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
