<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الدعم الفني عن بُعد — مرحلة M8 (خطة التنفيذ §4.12/§8-M8، §5.7؛ مواصفات البناء §6.4، §7.6، §9.2).
     * الطريقتان إلزاميتان (§4.12): موافقة لكل جلسة عبر رابط موقّع أحادي الاستخدام،
     * وتفويض مسبق معطّل افتراضياً (إعداد support_preauthorization_enabled = false).
     * Scopes مغلقة (§7.6) — لا admin_all ولا execute_command. أحداث الجلسة تُسجَّل
     * في support_events وفي audit_logs بربط support_session_id (§4.14، §7.6).
     */
    public function up(): void
    {
        // جلسات الدعم — آلة الحالة §6.4: requested → awaiting_approval → approved →
        // active → ended؛ مسارات rejected/expired/cancelled/terminated.
        Schema::create('support_sessions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            // طالب الجلسة وموظف الدعم المنفّذ — هوية الموظف تُرسل إلى Connector (FR-SUP-008).
            // مستخدمو SCC معرفاتهم عددية (نفس عرف جداول M5/M6: foreignId → users)
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('agent_id')->constrained('users')->index();
            // الحالات المسموحة حصراً عبر Actions — لا تعديل status مباشرة (§7)
            $table->string('status', 20)->index();
            // Scopes مغلقة من قائمة ثابتة (§7.6) — مصفوفة نصوص
            $table->json('scopes');
            $table->text('reason');
            $table->unsignedInteger('requested_duration_min');
            // مسار الموافقة: approval_link أو preauthorization — مع مرجع التفويض عند استخدامه
            $table->string('approved_via', 30)->nullable();
            $table->foreignUlid('support_authorization_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            // موعد نهائي للموافقة/لبدء الجلسة المعتمدة (support_approval_ttl_hours)
            $table->timestamp('approval_deadline_at')->nullable()->index();
            // رمز الجلسة المستقل قصير العمر (§7.6) — مخزن مشفراً في السكون (Laravel Crypt §1-10)،
            // يمر عبر قناة Connector المصادقة حصراً أثناء النشاط، ويُفرَّغ آلياً عند
            // الانتهاء/الإنهاء اليدوي/الانتهاء التلقائي — ولا يُسجل في Audit (تنقيح SENSITIVE_KEYS)
            $table->text('session_token_encrypted')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('ended_at')->nullable();
            // من أنهى الجلسة (موظف/مدير) — null يعني انتهاء آلي بالمدة
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ended_reason', 40)->nullable();
            $table->timestamps();

            // قوائم المراقبة الحية ولوحة الجلسات النشطة
            $table->index(['installation_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        // رموز رابط الموافقة — أحادي الاستخدام مع تخزين Hash حصراً (§10: تخزين Hash لرموز الموافقة)
        Schema::create('support_approval_tokens', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('session_id')->constrained('support_sessions')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            // الاستهلاك الذري: consumed_at يمنع الاستخدام الثاني (بند M8: الرابط أحادي الاستخدام)
            $table->timestamp('consumed_at')->nullable();
            $table->string('consumed_ip', 45)->nullable();
            $table->string('decision', 20)->nullable();
            $table->timestamps();
        });

        // التفويض المسبق — معطّل افتراضياً (§3 القرارات: «مدعوم بنموذج البيانات ومعطّل افتراضياً»)
        Schema::create('support_authorizations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            // Scopes المغطاة — مجموعة جزئية من القائمة المغلقة
            $table->json('scopes');
            $table->timestamp('valid_until')->index();
            // مرجع جهة العميل المانحة للتفويض (اسم/بريد/مرجع تذكرة) — لا حساب دخول
            $table->string('created_by_customer_ref', 191);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            // الإلغاء يمنع الاستخدام فوراً (بند M8: إلغاء التفويض يمنع الاستخدام)
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();

            $table->index(['installation_id', 'revoked_at']);
        });

        // أحداث الدعم — كل حدث يُسجَّل بربطه بالجلسة (§7.6) وأنواعه من القائمة المغلقة
        // لكل Scope، ويُنقل إلى audit_logs بـ support_session_id عبر RecordSupportEventAction.
        Schema::create('support_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('session_id')->constrained('support_sessions')->cascadeOnDelete();
            $table->string('type', 60);
            $table->string('scope', 40)->index();
            // بيانات وصفية اختيارية محدودة — لا محتوى سجلات ولا بيانات تشغيلية (FR-DB-005)
            $table->json('detail')->nullable();
            $table->string('source', 20)->default('connector');
            $table->timestamp('occurred_at')->index();
            $table->timestamps();

            $table->index(['session_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_events');
        Schema::dropIfExists('support_authorizations');
        Schema::dropIfExists('support_approval_tokens');
        Schema::dropIfExists('support_sessions');
    }
};
