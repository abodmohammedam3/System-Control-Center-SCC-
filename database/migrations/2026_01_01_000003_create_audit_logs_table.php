<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * سجل التدقيق — للإلحاق فقط (Append-only).
     * لا توجد واجهات تعديل أو حذف، والنموذج يرمي استثناءً عند أي محاولة تعديل أو حذف.
     * entity_id نصي (100) ليدعم ULID لاحقاً في المراحل القادمة.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('occurred_at')->index();
            $table->string('actor_type', 30)->index();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->unsignedBigInteger('support_session_id')->nullable()->index();
            $table->string('action', 100)->index();
            $table->string('entity_type', 100)->nullable()->index();
            $table->string('entity_id', 100)->nullable()->index();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('context')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
