<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الوحدة المالية: الخطط والأسعار، الفواتير وبنودها، المدفوعات وتوزيعها،
     * السجل المالي الإلحاقي — مرحلة M5 (خطة التنفيذ §4.6 و§5.5 و§8-M5).
     *
     * القواعد المالية المفروضة هنا (خطة التنفيذ §4.6):
     * - DECIMAL للأموال ولا float، والتقريب half-up على مستوى البند قبل الجمع (ADR-020).
     * - رقم الفاتورة فريد ضمن نطاق محدد: ترقيم سنوي عبر invoice_sequences
     *   مع قيد فريد + lockForUpdate في الخدمة.
     * - لا حذف لفاتورة صادرة أو دفعة مؤكدة: void/reversed انتقالات موثقة فقط.
     * - منع تكرار الدفع: مرجع خارجي فريد للدفعة (external_ref).
     * - financial_events سجل إلحاقي بلا updated_at وبلا مسارات تعديل.
     * - جداول currencies/exchange_rates وcredit_notes مؤجلة (§5.5 «عند اعتمادها») — ADR-020.
     */
    public function up(): void
    {
        // خطط الخدمة والأسعار — سعر الوحدة للفترة الواحدة؛ لقطة السعر تُحفظ في بند الفاتورة
        // فلا يمس تغيير السعر لاحقاً البنود الصادرة (خطة التنفيذ §4.6-1)
        Schema::create('service_plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            // الخطة قد تكون لمنتج محدد أو خدمة عامة
            $table->foreignUlid('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('description')->nullable();
            $table->decimal('unit_price', 15, 2);
            $table->string('currency', 3)->default('SAR');
            // one_time/monthly/quarterly/semiannual/annual
            $table->string('billing_period', 20)->default('monthly')->index();
            // draft/active/retired — آلة حالة مثل المنتجات (SCC-ADR-016) عبر Actions فقط
            $table->string('status', 20)->default('draft')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // عدّاد الترقيم السنوي — رقم الفاتورة فريد ضمن نطاقه (خطة التنفيذ §4.6-2)؛
        // القيد الفريد على (scope, year) يضمن السلامة مع lockForUpdate في الخدمة
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 30)->default('invoice');
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps();

            $table->unique(['scope', 'year']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // INV-{year}-{seq} — يُولَّد في الخدمة فقط وليس mass-assignable
            $table->string('number', 30)->unique();
            $table->foreignUlid('customer_id')->constrained()->restrictOnDelete();
            // الفاتورة قد تصرف فترة اشتراك (E2E-B: أثر التجديد على الترخيص)
            $table->foreignUlid('subscription_id')->nullable()->constrained()->nullOnDelete();
            // draft/issued/partially_paid/paid/void — آلة الحالة §7 عبر Actions فقط؛
            // partially_paid/paid تُدار آلياً من التوزيعات، والانحدار عند عكس دفعة
            // موثق كاستثناء مطلوب للعكس المنضبط (ADR-020)
            $table->string('status', 20)->default('draft')->index();
            $table->string('currency', 3)->default('SAR');
            $table->timestamp('issued_at')->nullable()->index();
            $table->timestamp('due_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            // المحصل فعلياً = مجموع توزيعات الدفعات المؤكدة — يعاد حسابه ذرياً عند كل تغيير
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // فحص المستحقات (overdue مشتقة من الاستحقاق والرصيد — خطة التنفيذ §4.6)
            $table->index(['status', 'due_date']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained()->cascadeOnDelete();
            // الخطة المصدرية — لقطة السعر تحفظ في البند نفسه
            $table->foreignUlid('service_plan_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 300);
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 15, 2);
            // مبلغ خصم على مستوى البند (لا نسبة) و≤ إجمالي السطر — تحقق في الخدمة
            $table->decimal('discount', 15, 2)->default(0);
            // نسبة ضريبة يدوية لكل بند بلا سياسة تلقائية (خطة التنفيذ §4.6: لا تخترع سياسة ضريبية)
            $table->decimal('tax_rate', 5, 2)->default(0);
            // لقطة البند المحسوبة خادمياً: net + tax — لا يُقبل من العميل
            $table->decimal('line_total', 15, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('invoice_id');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('customer_id')->constrained()->restrictOnDelete();
            // pending/confirmed/failed/reversed — آلة الحالة §7 عبر Actions فقط
            $table->string('status', 20)->default('pending')->index();
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('SAR');
            // cash/bank_transfer/cheque/card/other
            $table->string('method', 20)->default('bank_transfer')->index();
            // منع تكرار الدفع بمرجع فريد (خطة التنفيذ §4.6-4: idempotency أو مرجع فريد)
            $table->string('external_ref', 100)->nullable()->unique();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('fail_reason')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_id', 'status']);
        });

        // توزيع الدفعات على الفواتير — لا توزيع بأكثر من المتاح أو من الرصيد (خطة التنفيذ §4.6-5)
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('invoice_id');
            $table->index('payment_id');
        });

        // السجل المالي الإلحاقي (خطة التنفيذ §5.5) — يكمل audit_logs بمنظور مالي
        // مفصل لكل عملية؛ بلا تحديث وبلا حذف عبر التطبيق
        Schema::create('financial_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // service_plan/invoice/payment/payment_allocation
            $table->string('entity_type', 30)->index();
            $table->string('entity_id', 26)->index();
            // plan_created/plan_updated/plan_status_changed/plan_status_rejected
            // invoice_created/invoice_updated/invoice_issued/invoice_voided/invoice_status_rejected
            // payment_recorded/payment_confirmed/payment_failed/payment_reversed/payment_status_rejected
            // allocation_created/allocation_neutralized/allocation_rejected
            $table->string('type', 40)->index();
            // ممثل SCC داخلي — users.id bigint (SCC-ADR-014)
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_type', 10)->default('system');
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->index();
            // إلحاق فقط: بلا updated_at وبلا حذف عبر التطبيق
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_events');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
        Schema::dropIfExists('service_plans');
    }
};
