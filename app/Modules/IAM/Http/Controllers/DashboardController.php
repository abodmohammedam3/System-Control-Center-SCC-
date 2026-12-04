<?php

namespace App\Modules\IAM\Http\Controllers;

use App\Modules\Monitoring\Actions\BuildDashboardMetricsAction;
use Illuminate\View\View;

/**
 * لوحة تحكم SCC — اللوحة الكاملة المرحلة M10 (خطة التنفيذ §8-M10، مواصفات
 * البناء §Dashboard): بطاقات العملاء والتثبيتات وOnline/Offline، تراخيص
 * واشتراكات قريبة الانتهاء (نافذة قابلة للضبط)، جلسات دعم نشطة، آخر 20 حدثاً
 * من Audit، والتنبيهات — كل الاستعلامات مجمّعة عبر BuildDashboardMetricsAction
 * مع Cache قصير 60 ثانية.
 * الوصول لمصادق نشط كما في M1 (الصفحة بوابة الدخول الرئيسية)، والأقسام
 * الحساسة تُخفى خادمياً وفق الصلاحيات (Blade @can يستخدم Gate الخادمي).
 */
final class DashboardController
{
    public function __invoke(BuildDashboardMetricsAction $metrics): View
    {
        return view('dashboard.index', [
            'metrics' => $metrics(),
        ]);
    }
}
