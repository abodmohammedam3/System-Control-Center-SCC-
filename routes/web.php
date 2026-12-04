<?php

use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Billing\Http\Controllers\BillingReportController;
use App\Modules\Billing\Http\Controllers\InvoiceController;
use App\Modules\Billing\Http\Controllers\PaymentController;
use App\Modules\Billing\Http\Controllers\ServicePlanController;
use App\Modules\Customers\Http\Controllers\CustomerContactController;
use App\Modules\Customers\Http\Controllers\CustomerController;
use App\Modules\Devices\Http\Controllers\DeviceController;
use App\Modules\Features\Http\Controllers\InstallationFeatureController;
use App\Modules\IAM\Http\Controllers\DashboardController;
use App\Modules\IAM\Http\Controllers\LoginController;
use App\Modules\IAM\Http\Controllers\RoleController;
use App\Modules\IAM\Http\Controllers\TwoFactorController;
use App\Modules\IAM\Http\Controllers\UserController;
use App\Modules\Installations\Http\Controllers\DeploymentController;
use App\Modules\Installations\Http\Controllers\InstallationCommandController;
use App\Modules\Installations\Http\Controllers\InstallationController;
use App\Modules\Installations\Http\Controllers\InstallationCredentialController;
use App\Modules\Monitoring\Http\Controllers\AlertController;
use App\Modules\Monitoring\Http\Controllers\MonitoringController;
use App\Modules\Licensing\Http\Controllers\LicenseController;
use App\Modules\Licensing\Http\Controllers\LicenseLifecycleController;
use App\Modules\Products\Http\Controllers\ProductComponentController;
use App\Modules\Products\Http\Controllers\ProductController;
use App\Modules\Products\Http\Controllers\ProductFeatureController;
use App\Modules\Releases\Http\Controllers\ReleaseController;
use App\Modules\Settings\Http\Controllers\SettingsController;
use App\Modules\Subscriptions\Http\Controllers\SubscriptionController;
use App\Modules\Support\Http\Controllers\SupportApprovalController;
use App\Modules\Support\Http\Controllers\SupportAuthorizationController;
use App\Modules\Support\Http\Controllers\SupportSessionController;
use App\Modules\Updates\Http\Controllers\UpdateApprovalController;
use App\Modules\Updates\Http\Controllers\UpdateApprovalPublicController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(Auth::check() ? 'dashboard' : 'login'));

// مسارات الضيوف
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
});

Route::post('/login', [LoginController::class, 'store'])
    ->middleware('throttle:login')
    ->name('login.attempt');

// مسار الموافقة العام — M8 (خطة التنفيذ §4.12؛ مواصفات البناء §7.6): رابط موقّع
// أحادي الاستخدام لجهة اتصال العميل دون حساب دخول، خارج وسيط الإدارة بالكامل.
// التحقق المزدوج: توقيع signed + رمز عشوائي يستهلك ذرياً (DecideSessionApprovalAction).
Route::get('/support/approval/{session}/{token}', [SupportApprovalController::class, 'show'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('support.approval.show');

Route::post('/support/approval/{session}/{token}', [SupportApprovalController::class, 'decide'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('support.approval.decide');

// مسار الموافقة العام على التحديثات — M9 (خطة التنفيذ §1.3/§4.13): نفس نمط M8 —
// رابط موقّع أحادي الاستخدام لجهة اتصال العميل دون حساب دخول، خارج وسيط الإدارة
// بالكامل. التحقق المزدوج: توقيع signed + رمز عشوائي يستهلك ذرياً
// (DecideUpdateApprovalAction) — لا تحديث يبدأ دون قرار موثق.
Route::get('/updates/approval/{approval}/{token}', [UpdateApprovalPublicController::class, 'show'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('updates.approval.show');

Route::post('/updates/approval/{approval}/{token}', [UpdateApprovalPublicController::class, 'decide'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('updates.approval.decide');

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// مسارات 2FA داخل الجلسة (مستثناة من وسيط iam.session)
Route::middleware('auth')->group(function (): void {
    Route::get('/2fa/challenge', [TwoFactorController::class, 'challenge'])->name('2fa.challenge');
    // حد محاولات 5/دقيقة (M12): TOTP 6 خانات بلا حد يُكسر بالقوة الغاشمة
    Route::post('/2fa/verify', [TwoFactorController::class, 'verify'])
        ->middleware('throttle:2fa')->name('2fa.verify');
    Route::get('/2fa/setup', [TwoFactorController::class, 'setup'])->name('2fa.setup');
    Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm'])
        ->middleware('throttle:2fa')->name('2fa.confirm');
    Route::get('/2fa/codes', [TwoFactorController::class, 'codes'])->name('2fa.codes');
});

// لوحة الإدارة: جلسة نشطة + مستخدم نشط + جلسة 2FA مكتملة
Route::middleware(['auth', 'user.active', 'iam.session'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // خدمة 2FA الذاتية (إلغاء/إعادة توليد تتطلب جلسة مكتملة)
    Route::post('/2fa/disable', [TwoFactorController::class, 'disable'])->name('2fa.disable');
    Route::post('/2fa/regenerate', [TwoFactorController::class, 'regenerate'])->name('2fa.regen');

    // المستخدمون
    Route::middleware('permission:users.view')->group(function (): void {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
    });

    Route::middleware('permission:users.create')->group(function (): void {
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
    });

    Route::middleware('permission:users.update')->group(function (): void {
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    });

    Route::middleware('permission:users.disable')->group(function (): void {
        Route::patch('/users/{user}/status', [UserController::class, 'setStatus'])->name('users.status');
    });

    // الأدوار (عرض المصفوفة فقط في v1)
    Route::get('/roles', [RoleController::class, 'index'])
        ->middleware('permission:roles.view')
        ->name('roles.index');

    // سجل التدقيق — عرض/فلترة/تصدير فقط، بلا تعديل أو حذف
    Route::get('/audit', [AuditLogController::class, 'index'])
        ->middleware('permission:audit.view')
        ->name('audit.index');

    Route::get('/audit/export', [AuditLogController::class, 'export'])
        ->middleware('permission:audit.export')
        ->name('audit.export');

    // الإعدادات
    Route::get('/settings', [SettingsController::class, 'edit'])
        ->middleware('permission:settings.view')
        ->name('settings.edit');

    Route::put('/settings', [SettingsController::class, 'update'])
        ->middleware('permission:settings.manage')
        ->name('settings.update');

    // العملاء (M2) — لا مسارات حذف؛ الحالات عبر customers.archive فقط
    // المسارات الثابتة قبل {customer} لتفادي التقاط "create" كمعرف
    Route::get('/customers', [CustomerController::class, 'index'])
        ->middleware('permission:customers.view')
        ->name('customers.index');

    Route::get('/customers/create', [CustomerController::class, 'create'])
        ->middleware('permission:customers.create')
        ->name('customers.create');

    Route::post('/customers', [CustomerController::class, 'store'])
        ->middleware('permission:customers.create')
        ->name('customers.store');

    Route::get('/customers/{customer}', [CustomerController::class, 'show'])
        ->middleware('permission:customers.view')
        ->name('customers.show');

    Route::middleware('permission:customers.update')->group(function (): void {
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');

        // جهات الاتصال — جزء من إدارة العميل
        Route::post('/customers/{customer}/contacts', [CustomerContactController::class, 'store'])->name('customers.contacts.store');
        Route::get('/customers/{customer}/contacts/{contact}/edit', [CustomerContactController::class, 'edit'])->name('customers.contacts.edit');
        Route::put('/customers/{customer}/contacts/{contact}', [CustomerContactController::class, 'update'])->name('customers.contacts.update');
        Route::delete('/customers/{customer}/contacts/{contact}', [CustomerContactController::class, 'destroy'])->name('customers.contacts.destroy');
    });

    Route::patch('/customers/{customer}/status', [CustomerController::class, 'setStatus'])
        ->middleware('permission:customers.archive')
        ->name('customers.status');

    // المنتجات (M2) — لا مسارات حذف؛ الحالات عبر products.archive فقط
    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('products.index');

    Route::get('/products/create', [ProductController::class, 'create'])
        ->middleware('permission:products.create')
        ->name('products.create');

    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('products.store');

    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('permission:products.view')
        ->name('products.show');

    Route::middleware('permission:products.update')->group(function (): void {
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    });

    Route::patch('/products/{product}/status', [ProductController::class, 'setStatus'])
        ->middleware('permission:products.archive')
        ->name('products.status');

    // مكونات المنتج (M2)
    Route::get('/products/{product}/components/create', [ProductComponentController::class, 'create'])
        ->middleware('permission:components.create')
        ->name('products.components.create');

    Route::post('/products/{product}/components', [ProductComponentController::class, 'store'])
        ->middleware('permission:components.create')
        ->name('products.components.store');

    Route::get('/products/{product}/components/{component}/edit', [ProductComponentController::class, 'edit'])
        ->middleware('permission:components.update')
        ->name('products.components.edit');

    Route::put('/products/{product}/components/{component}', [ProductComponentController::class, 'update'])
        ->middleware('permission:components.update')
        ->name('products.components.update');

    Route::patch('/products/{product}/components/{component}/status', [ProductComponentController::class, 'setStatus'])
        ->middleware('permission:components.archive')
        ->name('products.components.status');

    // ميزات المنتج (M2)
    Route::get('/products/{product}/features/create', [ProductFeatureController::class, 'create'])
        ->middleware('permission:features.create')
        ->name('products.features.create');

    Route::post('/products/{product}/features', [ProductFeatureController::class, 'store'])
        ->middleware('permission:features.create')
        ->name('products.features.store');

    Route::get('/products/{product}/features/{feature}/edit', [ProductFeatureController::class, 'edit'])
        ->middleware('permission:features.update')
        ->name('products.features.edit');

    Route::put('/products/{product}/features/{feature}', [ProductFeatureController::class, 'update'])
        ->middleware('permission:features.update')
        ->name('products.features.update');

    // التثبيتات (M3) — لا مسارات حذف؛ الحالات عبر installations.archive فقط
    Route::get('/installations', [InstallationController::class, 'index'])
        ->middleware('permission:installations.view')
        ->name('installations.index');

    Route::get('/installations/create', [InstallationController::class, 'create'])
        ->middleware('permission:installations.create')
        ->name('installations.create');

    Route::post('/installations', [InstallationController::class, 'store'])
        ->middleware('permission:installations.create')
        ->name('installations.store');

    Route::get('/installations/{installation}', [InstallationController::class, 'show'])
        ->middleware('permission:installations.view')
        ->name('installations.show');

    Route::middleware('permission:installations.update')->group(function (): void {
        Route::get('/installations/{installation}/edit', [InstallationController::class, 'edit'])->name('installations.edit');
        Route::put('/installations/{installation}', [InstallationController::class, 'update'])->name('installations.update');
    });

    Route::patch('/installations/{installation}/status', [InstallationController::class, 'setStatus'])
        ->middleware('permission:installations.archive')
        ->name('installations.status');

    // أوامر Connector من الإدارة (M6) — القائمة البيضاء المغلقة عبر Action فقط
    Route::get('/installations/{installation}/commands', [InstallationCommandController::class, 'index'])
        ->middleware('permission:commands.view')
        ->name('installations.commands.index');

    Route::post('/installations/{installation}/commands', [InstallationCommandController::class, 'store'])
        ->middleware('permission:commands.create')
        ->name('installations.commands.store');

    // المراقبة (M6) — حالة الاتصال وسجل النبضات والتحوّلات
    Route::get('/monitoring', [MonitoringController::class, 'index'])
        ->middleware('permission:monitoring.view')
        ->name('monitoring.index');

    Route::get('/monitoring/{installation}', [MonitoringController::class, 'show'])
        ->middleware('permission:monitoring.view')
        ->name('monitoring.show');

    // مركز التنبيهات (M10) — خطة التنفيذ §8-M10، مواصفات البناء §Monitoring:
    // العرض للقارئ (monitoring.view)، والإقرار بصلاحية خاصة (monitoring.acknowledge)
    Route::get('/alerts', [AlertController::class, 'index'])
        ->middleware('permission:monitoring.view')
        ->name('alerts.index');

    Route::post('/alerts/{alert}/acknowledge', [AlertController::class, 'acknowledge'])
        ->middleware('permission:monitoring.acknowledge')
        ->name('alerts.acknowledge');

    // الأجهزة (M7) — قائمة بفلاتر، تفصيل بسجل العمليات، إلغاء تسجيل وحظر/فك حظر
    // بسبب إلزامي (خطة التنفيذ §4.11/§8-M7، مواصفات البناء §9.2) — الانتقالات عبر Actions
    Route::get('/devices', [DeviceController::class, 'index'])
        ->middleware('permission:devices.view')
        ->name('devices.index');

    Route::get('/devices/{device}', [DeviceController::class, 'show'])
        ->middleware('permission:devices.view')
        ->name('devices.show');

    Route::post('/devices/{device}/unregister', [DeviceController::class, 'unregister'])
        ->middleware('permission:devices.unregister')
        ->name('devices.unregister');

    Route::post('/devices/{device}/block', [DeviceController::class, 'block'])
        ->middleware('permission:devices.block')
        ->name('devices.block');

    Route::post('/devices/{device}/unblock', [DeviceController::class, 'unblock'])
        ->middleware('permission:devices.unblock')
        ->name('devices.unblock');

    // الدعم الفني عن بُعد (M8) — جلسات الدعم: الطلب، المراقبة الحية، البدء، الإنهاء
    // اليدوي، والإلغاء — كل الانتقالات عبر Actions (خطة التنفيذ §4.12/§8-M8، §9.2)
    Route::get('/support/sessions', [SupportSessionController::class, 'index'])
        ->middleware('permission:support.view')
        ->name('support.sessions.index');

    Route::get('/support/sessions/create', [SupportSessionController::class, 'create'])
        ->middleware('permission:support.request')
        ->name('support.sessions.create');

    Route::post('/support/sessions', [SupportSessionController::class, 'store'])
        ->middleware('permission:support.request')
        ->name('support.sessions.store');

    Route::get('/support/sessions/{session}', [SupportSessionController::class, 'show'])
        ->middleware('permission:support.view')
        ->name('support.sessions.show');

    Route::post('/support/sessions/{session}/start', [SupportSessionController::class, 'start'])
        ->middleware('permission:support.request')
        ->name('support.sessions.start');

    Route::post('/support/sessions/{session}/cancel', [SupportSessionController::class, 'cancel'])
        ->middleware('permission:support.request')
        ->name('support.sessions.cancel');

    Route::post('/support/sessions/{session}/end', [SupportSessionController::class, 'end'])
        ->middleware('permission:support.request')
        ->name('support.sessions.end');

    Route::post('/support/sessions/{session}/terminate', [SupportSessionController::class, 'terminate'])
        ->middleware('permission:support.terminate')
        ->name('support.sessions.terminate');

    // التفويضات المسبقة (M8) — معطّلة افتراضياً؛ الإدارة عبر support.authorizations.manage
    // لمدير العمليات حصراً (لا لموظف الدعم — ADR-023)
    Route::get('/support/authorizations', [SupportAuthorizationController::class, 'index'])
        ->middleware('permission:support.authorizations.manage')
        ->name('support.authorizations.index');

    Route::post('/support/authorizations', [SupportAuthorizationController::class, 'store'])
        ->middleware('permission:support.authorizations.manage')
        ->name('support.authorizations.store');

    Route::post('/support/authorizations/{authorization}/revoke', [SupportAuthorizationController::class, 'revoke'])
        ->middleware('permission:support.authorizations.manage')
        ->name('support.authorizations.revoke');

    // اعتمادات التثبيت (M3) — السر يعرض مرة واحدة عند الإنشاء/التدوير فقط
    Route::get('/installations/{installation}/credentials/create', [InstallationCredentialController::class, 'create'])
        ->middleware('permission:credentials.create')
        ->name('installations.credentials.create');

    Route::post('/installations/{installation}/credentials', [InstallationCredentialController::class, 'store'])
        ->middleware('permission:credentials.create')
        ->name('installations.credentials.store');

    Route::post('/installations/{installation}/credentials/{credential}/rotate', [InstallationCredentialController::class, 'rotate'])
        ->middleware('permission:credentials.create')
        ->name('installations.credentials.rotate');

    Route::post('/installations/{installation}/credentials/{credential}/revoke', [InstallationCredentialController::class, 'revoke'])
        ->middleware('permission:credentials.revoke')
        ->name('installations.credentials.revoke');

    // عمليات النشر (M3) — كل مكون قد يكون على خادم مختلف
    Route::get('/installations/{installation}/deployments/create', [DeploymentController::class, 'create'])
        ->middleware('permission:deployments.create')
        ->name('installations.deployments.create');

    Route::post('/installations/{installation}/deployments', [DeploymentController::class, 'store'])
        ->middleware('permission:deployments.create')
        ->name('installations.deployments.store');

    Route::get('/installations/{installation}/deployments/{deployment}/edit', [DeploymentController::class, 'edit'])
        ->middleware('permission:deployments.update')
        ->name('installations.deployments.edit');

    Route::put('/installations/{installation}/deployments/{deployment}', [DeploymentController::class, 'update'])
        ->middleware('permission:deployments.update')
        ->name('installations.deployments.update');

    Route::patch('/installations/{installation}/deployments/{deployment}/status', [DeploymentController::class, 'setStatus'])
        ->middleware('permission:deployments.archive')
        ->name('installations.deployments.status');

    // تجاوزات ميزات التثبيت (M4، FR-FEAT-002) — تعيين/مسح عبر Actions فقط
    Route::post('/installations/{installation}/features/override', [InstallationFeatureController::class, 'override'])
        ->middleware('permission:installations.features')
        ->name('installations.features.override');

    Route::post('/installations/{installation}/features/clear', [InstallationFeatureController::class, 'clear'])
        ->middleware('permission:installations.features')
        ->name('installations.features.clear');

    // التراخيص (M4) — آلة الحالة عبر Actions؛ لا مسارات حذف ولا تعديل مباشر للحالة
    Route::get('/licenses', [LicenseController::class, 'index'])
        ->middleware('permission:licenses.view')
        ->name('licenses.index');

    Route::get('/licenses/{license}', [LicenseController::class, 'show'])
        ->middleware('permission:licenses.view')
        ->name('licenses.show');

    Route::get('/installations/{installation}/licenses/create', [LicenseController::class, 'create'])
        ->middleware('permission:licenses.issue')
        ->name('licenses.create');

    Route::post('/installations/{installation}/licenses', [LicenseController::class, 'store'])
        ->middleware('permission:licenses.issue')
        ->name('licenses.store');

    Route::post('/licenses/{license}/activate', [LicenseLifecycleController::class, 'activate'])
        ->middleware('permission:licenses.issue')
        ->name('licenses.activate');

    Route::middleware('permission:licenses.manage')->group(function (): void {
        Route::post('/licenses/{license}/renew', [LicenseLifecycleController::class, 'renew'])->name('licenses.renew');
        Route::post('/licenses/{license}/extend', [LicenseLifecycleController::class, 'extend'])->name('licenses.extend');
        Route::post('/licenses/{license}/suspend', [LicenseLifecycleController::class, 'suspend'])->name('licenses.suspend');
        Route::post('/licenses/{license}/resume', [LicenseLifecycleController::class, 'resume'])->name('licenses.resume');
        Route::post('/licenses/{license}/revoke', [LicenseLifecycleController::class, 'revoke'])->name('licenses.revoke');
        Route::post('/licenses/{license}/evaluate', [LicenseLifecycleController::class, 'evaluate'])->name('licenses.evaluate');
        Route::post('/licenses/{license}/verify', [LicenseLifecycleController::class, 'verify'])->name('licenses.verify');
        Route::post('/licenses/{license}/token', [LicenseLifecycleController::class, 'token'])->name('licenses.token');
    });

    // الاشتراكات (M4) — سجل فترات الخدمة التجارية؛ لا تُخلط تواريخها بتواريخ الترخيص
    Route::get('/subscriptions', [SubscriptionController::class, 'index'])
        ->middleware('permission:subscriptions.view')
        ->name('subscriptions.index');

    Route::get('/subscriptions/{subscription}', [SubscriptionController::class, 'show'])
        ->middleware('permission:subscriptions.view')
        ->name('subscriptions.show');

    Route::get('/installations/{installation}/subscriptions/create', [SubscriptionController::class, 'create'])
        ->middleware('permission:subscriptions.manage')
        ->name('subscriptions.create');

    Route::post('/installations/{installation}/subscriptions', [SubscriptionController::class, 'store'])
        ->middleware('permission:subscriptions.manage')
        ->name('subscriptions.store');

    Route::middleware('permission:subscriptions.manage')->group(function (): void {
        Route::post('/subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew'])->name('subscriptions.renew');
        Route::post('/subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
        Route::post('/subscriptions/{subscription}/evaluate', [SubscriptionController::class, 'evaluate'])->name('subscriptions.evaluate');
    });

    // المالية (M5) — خطط الخدمة والأسعار؛ لا مسارات حذف، retired نهائي
    Route::get('/billing/plans', [ServicePlanController::class, 'index'])
        ->middleware('permission:billing.plans.view')
        ->name('billing.plans.index');

    Route::get('/billing/plans/create', [ServicePlanController::class, 'create'])
        ->middleware('permission:billing.plans.create')
        ->name('billing.plans.create');

    Route::post('/billing/plans', [ServicePlanController::class, 'store'])
        ->middleware('permission:billing.plans.create')
        ->name('billing.plans.store');

    Route::get('/billing/plans/{plan}', [ServicePlanController::class, 'show'])
        ->middleware('permission:billing.plans.view')
        ->name('billing.plans.show');

    Route::middleware('permission:billing.plans.update')->group(function (): void {
        Route::get('/billing/plans/{plan}/edit', [ServicePlanController::class, 'edit'])->name('billing.plans.edit');
        Route::put('/billing/plans/{plan}', [ServicePlanController::class, 'update'])->name('billing.plans.update');
    });

    Route::patch('/billing/plans/{plan}/status', [ServicePlanController::class, 'setStatus'])
        ->middleware('permission:billing.plans.archive')
        ->name('billing.plans.status');

    // الفواتير (M5) — لا مسارات حذف؛ الصرف والإلغاء عبر آلة الحالة فقط
    Route::get('/invoices', [InvoiceController::class, 'index'])
        ->middleware('permission:billing.invoices.view')
        ->name('billing.invoices.index');

    Route::get('/invoices/create', [InvoiceController::class, 'create'])
        ->middleware('permission:billing.invoices.create')
        ->name('billing.invoices.create');

    Route::post('/invoices', [InvoiceController::class, 'store'])
        ->middleware('permission:billing.invoices.create')
        ->name('billing.invoices.store');

    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])
        ->middleware('permission:billing.invoices.view')
        ->name('billing.invoices.show');

    Route::middleware('permission:billing.invoices.update')->group(function (): void {
        Route::get('/invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('billing.invoices.edit');
        Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('billing.invoices.update');
    });

    Route::post('/invoices/{invoice}/issue', [InvoiceController::class, 'issue'])
        ->middleware('permission:billing.invoices.issue')
        ->name('billing.invoices.issue');

    Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void'])
        ->middleware('permission:billing.invoices.void')
        ->name('billing.invoices.void');

    // المدفوعات والتوزيع (M5) — لا مسارات حذف؛ العكس عبر عملية موثقة
    Route::get('/payments', [PaymentController::class, 'index'])
        ->middleware('permission:billing.payments.view')
        ->name('billing.payments.index');

    Route::get('/payments/create', [PaymentController::class, 'create'])
        ->middleware('permission:billing.payments.record')
        ->name('billing.payments.create');

    Route::post('/payments', [PaymentController::class, 'store'])
        ->middleware('permission:billing.payments.record')
        ->name('billing.payments.store');

    Route::get('/payments/{payment}', [PaymentController::class, 'show'])
        ->middleware('permission:billing.payments.view')
        ->name('billing.payments.show');

    Route::middleware('permission:billing.payments.confirm')->group(function (): void {
        Route::post('/payments/{payment}/confirm', [PaymentController::class, 'confirm'])->name('billing.payments.confirm');
        Route::post('/payments/{payment}/fail', [PaymentController::class, 'fail'])->name('billing.payments.fail');
    });

    Route::post('/payments/{payment}/allocate', [PaymentController::class, 'allocate'])
        ->middleware('permission:billing.payments.allocate')
        ->name('billing.payments.allocate');

    Route::post('/payments/{payment}/reverse', [PaymentController::class, 'reverse'])
        ->middleware('permission:billing.payments.reverse')
        ->name('billing.payments.reverse');

    // التقارير المالية (M5) — التحصيل والإيرادات والمستحقات
    Route::get('/billing/reports', [BillingReportController::class, 'index'])
        ->middleware('permission:billing.reports.view')
        ->name('billing.reports.index');

    // الإصدارات (M9) — تسجيل الإصدارات وربطها بالمكونات؛ لا مسارات حذف —
    // السحب انتقال حالة موثق بسبب إلزامي (خطة التنفيذ §4.13/§8-M9، §9.2)
    Route::get('/releases', [ReleaseController::class, 'index'])
        ->middleware('permission:releases.view')
        ->name('releases.index');

    Route::middleware('permission:releases.create')->group(function (): void {
        Route::get('/releases/create', [ReleaseController::class, 'create'])->name('releases.create');
        Route::post('/releases', [ReleaseController::class, 'store'])->name('releases.store');
    });

    Route::get('/releases/{release}', [ReleaseController::class, 'show'])
        ->middleware('permission:releases.view')
        ->name('releases.show');

    Route::middleware('permission:releases.update')->group(function (): void {
        Route::get('/releases/{release}/edit', [ReleaseController::class, 'edit'])->name('releases.edit');
        Route::put('/releases/{release}', [ReleaseController::class, 'update'])->name('releases.update');
        Route::post('/releases/{release}/publish', [ReleaseController::class, 'publish'])->name('releases.publish');
        Route::post('/releases/{release}/withdraw', [ReleaseController::class, 'withdraw'])->name('releases.withdraw');
    });

    // التحديثات والموافقات (M9) — لوحة التوزيع وتقارير التنفيذ؛ طلب موافقة العميل
    // عبر updates.request فقط، والإلغاء بسبب إلزامي (خطة التنفيذ §8-M9)
    Route::get('/updates', [UpdateApprovalController::class, 'index'])
        ->middleware('permission:releases.view')
        ->name('updates.index');

    Route::middleware('permission:updates.request')->group(function (): void {
        Route::get('/updates/approvals/create', [UpdateApprovalController::class, 'create'])->name('updates.approvals.create');
        Route::post('/updates/approvals', [UpdateApprovalController::class, 'store'])->name('updates.approvals.store');
        Route::post('/updates/approvals/{approval}/cancel', [UpdateApprovalController::class, 'cancel'])->name('updates.approvals.cancel');
    });

    Route::get('/updates/approvals/{approval}', [UpdateApprovalController::class, 'show'])
        ->middleware('permission:releases.view')
        ->name('updates.approvals.show');
});
