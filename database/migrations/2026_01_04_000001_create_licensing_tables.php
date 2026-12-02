<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * التراخيص والاشتراكات والميزات ومفاتيح التوقيع — مرحلة M4
     * (خطة التنفيذ §4.5 و§4.8 و§5.4، مواصفات البناء §5 و§6.2 و§7.5).
     *
     * مفاتيح ULID للكيانات المعروضة خارجيًا (SCC-ADR-014).
     * القيود الجوهرية:
     * - ترخيص غير نهائي واحد لكل تثبيت: فهرس مساعد على (installation_id, status)
     *   والقيد يفرضه الخدمة (IssueLicenseAction/ActivateLicenseAction) وفق مواصفات البناء §5.1.
     * - المفتاح الخاص لتوقيع التراخيص مشفر في السكون ولا يظهر في أي استجابة أو سجل.
     * - license_events/subscription_events إلحاق فقط: بلا updated_at وبلا مسارات تعديل.
     * - installation_features تحفظ التجاوز فقط؛ غياب الصف يعني الافتراضي من المنتج (SCC-ADR-019).
     */
    public function up(): void
    {
        // مفاتيح توقيع التراخيص Ed25519 — الخاص يبقى في SCC فقط، العام يوزَّع مع Connector
        // وفق خطة التنفيذ §4.8، وkid يدعم التدوير: المفاتيح المتقاعدة تبقى للتحقق من الرموز القديمة
        Schema::create('signing_keys', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // معرّف المفتاح العام (kid) — يظهر في ترويسة رمز الترخيص
            $table->string('kid', 64)->unique();
            $table->string('algorithm', 20)->default('ed25519');
            // المفتاح العام hex — معلن بطبيعته ويوزَّع مع الحزمة المرجعية
            $table->string('public_key_hex', 66)->unique();
            // المفتاح الخاص hex مشفر في السكون (Laravel encrypted cast) — لا يُسجل في Audit
            $table->text('private_key_encrypted');
            // active/retired — retired: ما زال صالحًا للتحقق فقط
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('rotated_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('licenses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->restrictOnDelete();
            // draft/active/grace/suspended/expired/revoked — آلة الحالة §7 عبر Actions فقط
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            // 7 × 24 ساعة افتراضيًا وفق UTC (خطة التنفيذ §4.5)
            $table->unsignedSmallInteger('grace_period_days')->default(7);
            // حدود الاستخدام JSON: max_devices/max_users — الفرض الخادمي يبدأ في M5 (devices)
            $table->json('limits')->nullable();
            // لقطة الميزات الفعالة (مفاتيح الميزات الممكنة) وقت التوقيع — FR-FEAT-002
            $table->json('features')->nullable();
            $table->unsignedInteger('version')->default(1);
            // آخر رمز ترخيص موقّع (JWS compact) ومعرّف مفتاح التوقيع المستخدم
            $table->text('signed_token')->nullable();
            $table->string('last_issued_token_kid', 64)->nullable()->index();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspend_reason')->nullable();
            $table->timestamp('grace_started_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoked_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // فهرس مساعد لقيد «ترخيص غير نهائي واحد لكل تثبيت» (مواصفات البناء §5.1)
            $table->index(['installation_id', 'status']);
            // فهرس فحص الانتهاء اليومي (Scheduler §11)
            $table->index(['status', 'ends_at']);
        });

        // أحداث الترخيص — سجل تاريخي إلحاقي (مواصفات البناء §5)
        Schema::create('license_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('license_id')->constrained()->cascadeOnDelete();
            // issued/activated/renewed/extended/suspended/resumed/revoked/expired/
            // grace_entered/expiry_warning/status_rejected
            $table->string('type', 30)->index();
            // ممثل SCC داخلي — users.id bigint (SCC-ADR-014: مفاتيح داخلية bigint)
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // user/system — انتقالات آلة التراخيص الآلية تسجل بممثل system
            $table->string('actor_type', 10)->default('system');
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->index();
            // إلحاق فقط: بلا updated_at وبلا حذف عبر التطبيق
            $table->timestamp('created_at')->nullable();
        });

        // الاشتراكات — سجل فترة الخدمة التجارية؛ لا تُخلط تواريخها بتواريخ الترخيص (§4.5)
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->restrictOnDelete();
            // الترخيص الناتج/المرتبط — قابل للفراغ حتى يصدر الترخيص
            $table->foreignUlid('license_id')->nullable()->constrained()->nullOnDelete();
            // active/pending_renewal/expired/cancelled (مواصفات البناء §5)
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->string('external_ref', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['installation_id', 'status']);
            // فحص انتهاء فترة الاشتراك اليومي (Scheduler §11)
            $table->index(['status', 'period_end']);
        });

        Schema::create('subscription_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('subscription_id')->constrained()->cascadeOnDelete();
            // created/renewed/cancelled/expired/license_linked/status_rejected
            $table->string('type', 30)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_type', 10)->default('system');
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamp('created_at')->nullable();
        });

        // تجاوزات الميزات لكل تثبيت (FR-FEAT-002): غياب الصف = افتراضي المنتج،
        // والصف الموجود تجاوز صريح — وتنعكس في الترخيص الموقّع التالي (مواصفات البناء §9.1)
        Schema::create('installation_features', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_feature_id')->constrained('product_features')->restrictOnDelete();
            $table->boolean('is_enabled');
            // override في v1؛ plan محفوظ لاستخدام مستقبلي (مجموعات ميزات الخطة في M5)
            $table->string('source', 10)->default('override');
            // آخر معدّل — مستخدم SCC داخلي (bigint، SCC-ADR-014)
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['installation_id', 'product_feature_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_features');
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('license_events');
        Schema::dropIfExists('licenses');
        Schema::dropIfExists('signing_keys');
    }
};
