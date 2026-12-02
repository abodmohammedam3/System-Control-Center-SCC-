<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * أعمدة IAM على جدول المستخدمين: الحالة، القفل المؤقت، بيانات 2FA، المنطقة الزمنية.
     * السر المشفر يُخزَّن عبر cast 'encrypted' ولا يظهر أبداً في السجلات أو الاستجابات.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 20)->default('active')->index()->after('password');
            $table->timestamp('last_login_at')->nullable()->after('status');
            $table->unsignedInteger('failed_login_count')->default(0)->after('last_login_at');
            $table->timestamp('locked_until')->nullable()->after('failed_login_count');
            $table->text('two_factor_secret')->nullable()->after('locked_until');
            $table->timestamp('two_factor_enabled_at')->nullable()->after('two_factor_secret');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_enabled_at');
            $table->unsignedBigInteger('last_totp_step')->nullable()->after('two_factor_recovery_codes');
            $table->string('timezone', 64)->nullable()->after('last_totp_step');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // SQLite يرفض إسقاط عمود مفهرس — الفهرس أولاً
            $table->dropIndex(['status']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'status',
                'last_login_at',
                'failed_login_count',
                'locked_until',
                'two_factor_secret',
                'two_factor_enabled_at',
                'two_factor_recovery_codes',
                'last_totp_step',
                'timezone',
            ]);
        });
    }
};
