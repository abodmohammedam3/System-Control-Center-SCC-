<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * توسيع audit_logs.support_session_id — M8 (خطة التنفيذ §4.14: Support Session ID
     * ضمن سجل التدقيق). الجلسات معرفاتها ULID نصية (§5 قاعدة البيانات: ULID/UUID
     * للمعرفات المعروضة خارجياً) بينما العمود السابق عدد — كل قيمه null حتى M8
     * لأن جلسات الدعم لم تكن موجودة، فالتحويل آمن وبرجعيته ضمن مرحلة M8.
     */
    public function up(): void
    {
        // SQLite يعيد بناء الجدول عند change() — إسقاط الفهرس القديم أولاً لتفادي تعارض الاسم
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex(['support_session_id']);
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->string('support_session_id', 26)->nullable()->index()->change();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex(['support_session_id']);
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('support_session_id')->nullable()->index()->change();
        });
    }
};
