<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الإصدارات والتحديثات بموافقة العميل — مرحلة M9 (خطة التنفيذ §4.13/§8-M9،
     * §5.2 releases و§5.3 deployment_release_history و§5.7 update_approvals/update_reports؛
     * مواصفات البناء §5 FR-REL وFR-REL-004/005).
     *
     * - كل إصدار مرتبط بمكون منتج محدد (v1 بلا إصدارات على مستوى المنتج — SCC-ADR-024):
     *   التحديث يربط بعملية نشر (deployments.component_id) وتقريره يحتاج component_id.
     * - موافقة العميل شرط قبل بدء أي تحديث (§1.3): رابط موقّع أحادي الاستخدام
     *   بنمط M8 — الخام لا يخزن إطلاقاً، Hash فقط، والاستهلاك ذري.
     * - SCC يدير البيانات الوصفية والمتابعة فقط — لا دفع ملفات تنفيذية في v1
     *   (التنزيل إن وجد download_url مع checksum_sha256 إلزامي معه).
     * - عمود deployments.installed_release_id وجدول deployment_release_history
     *   مؤجلان من M3 عمداً إلى هذه المرحلة (SCC-ADR-016 §1).
     */
    public function up(): void
    {
        // الإصدارات — machine عبر Actions فقط: draft → released → withdrawn (§7)
        Schema::create('releases', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_id')->constrained()->restrictOnDelete();
            // الإصدار موجّه لمكون محدد من المنتج — التحديث يربط بنشر ذلك المكون (ADR-024)
            $table->foreignUlid('component_id')->constrained('product_components')->restrictOnDelete();
            // إصدار دلالي MAJOR.MINOR.PATCH (مع لاحقة اختيارية) — التحقق في Action
            $table->string('version', 50);
            // قناة التوزيع المغلقة: stable/beta (§4.13)
            $table->string('channel', 10)->default('stable')->index();
            $table->text('notes')->nullable();
            // draft → released (تعيين released_at عند النشر) → withdrawn (نهائية)
            $table->string('status', 20)->default('draft')->index();
            // Optional/Mandatory مع موعد نهائي (§4.13): الإلزامية الفعلية =
            // is_mandatory أو تجاوز mandatory_after — تُحسب خادمياً عند العرض
            $table->boolean('is_mandatory')->default(false);
            $table->timestamp('mandatory_after')->nullable()->index();
            // v1: بيانات وصفية فقط — لا دفع ملفات من SCC؛ مع وجود رابط تنزيل
            // يصبح checksum_sha256 إلزامياً (بند M9: checksum إذا توزعت ملفات)
            $table->string('download_url', 500)->nullable();
            $table->string('checksum_sha256', 64)->nullable();
            $table->timestamp('released_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();

            // تفرد الإصدار داخل المكون نفسه (التحقق الإضافي للنص غير الدلالي في Action)
            $table->unique(['product_id', 'component_id', 'version']);
        });

        // موافقات التحديث — آلة الحالة (§7): pending → approved/rejected/expired/cancelled.
        // approved تظل صالحة حتى approval_deadline_at لاستقبال تقرير started،
        // وتستهلك (consumed_at) ذرّياً عند أول تقرير succeeded ناجح.
        Schema::create('update_approvals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('release_id')->constrained('releases')->restrictOnDelete();
            $table->string('status', 20)->index();
            // طالب الموافقة من موظفي SCC — القرار من جهة العميل عبر الرابط
            $table->foreignId('requested_by')->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->string('approved_via', 30)->nullable();
            // مهلة صلاحية الرابط والقرار (update_approval_ttl_hours)
            $table->timestamp('approval_deadline_at')->nullable()->index();
            // استهلاك الموافقة عند أول succeeded — التحديث المنفذ مرة لا يعاد دون موافقة جديدة
            $table->timestamp('consumed_at')->nullable();
            $table->string('decided_ip', 45)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['installation_id', 'release_id', 'status']);
        });

        // رموز رابط الموافقة — أحادي الاستخدام مع تخزين Hash حصراً (§10)
        Schema::create('update_approval_tokens', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('approval_id')->constrained('update_approvals')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            // الاستهلاك الذري: consumed_at يمنع الاستخدام الثاني (بنود M9: لا تثبيت صامت)
            $table->timestamp('consumed_at')->nullable();
            $table->string('consumed_ip', 45)->nullable();
            $table->string('decision', 20)->nullable();
            $table->timestamps();
        });

        // تقارير التنفيذ — الإبلاغ عن بدء/نجاح/فشل التحديث من Connector (FR-REL-004/005).
        // SCC يرفض أي started دون موافقة معتمدة وغير مستهلكة (لا تثبيت صامت).
        Schema::create('update_reports', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('installation_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('component_id')->constrained('product_components')->restrictOnDelete();
            $table->foreignUlid('from_release_id')->nullable()->constrained('releases')->nullOnDelete();
            $table->foreignUlid('to_release_id')->constrained('releases')->restrictOnDelete();
            // ربط التقرير بموافقته الموثقة — سلسلة الإثبات للقبول: «لا تحديث دون موافقة موثقة»
            $table->foreignUlid('update_approval_id')->nullable()->constrained('update_approvals')->nullOnDelete();
            // started/succeeded/failed
            $table->string('status', 20)->index();
            $table->text('error_summary')->nullable();
            $table->string('source', 20)->default('connector');
            $table->timestamp('reported_at')->index();
            $table->timestamps();

            $table->index(['installation_id', 'to_release_id', 'reported_at']);
        });

        // تاريخ إصدارات النشر (§5.3) — صف عند كل تغيير لإصدار عملية النشر عبر تقرير ناجح
        Schema::create('deployment_release_history', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('deployment_id')->constrained('deployments')->cascadeOnDelete();
            $table->foreignUlid('from_release_id')->nullable()->constrained('releases')->nullOnDelete();
            $table->foreignUlid('to_release_id')->constrained('releases')->restrictOnDelete();
            $table->foreignUlid('update_report_id')->nullable()->constrained('update_reports')->nullOnDelete();
            $table->timestamp('changed_at')->index();
            $table->timestamps();

            $table->index(['deployment_id', 'changed_at']);
        });

        // الربط الرسمي بين عملية النشر والإصدار المثبّت — مؤجل من M3 إلى M9 (ADR-016 §1)
        Schema::table('deployments', function (Blueprint $table): void {
            $table->foreignUlid('installed_release_id')->nullable()->constrained('releases')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('deployments', function (Blueprint $table): void {
            $table->dropForeign(['installed_release_id']);
            $table->dropColumn('installed_release_id');
        });

        Schema::dropIfExists('deployment_release_history');
        Schema::dropIfExists('update_reports');
        Schema::dropIfExists('update_approval_tokens');
        Schema::dropIfExists('update_approvals');
        Schema::dropIfExists('releases');
    }
};
