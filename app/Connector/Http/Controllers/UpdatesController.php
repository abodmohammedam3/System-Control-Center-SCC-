<?php

namespace App\Connector\Http\Controllers;

use App\Connector\Actions\ReportUpdateAction;
use App\Connector\Http\Requests\UpdateReportRequest;
use App\Connector\Support\Envelope;
use App\Modules\Installations\Models\Installation;

/**
 * POST /updates/report — الإبلاغ عن بدء/نجاح/فشل تحديث — M9
 * (خطة التنفيذ §4.9/§8-M9؛ مواصفات البناء §5 FR-REL-004/005).
 * فرض «لا تثبيت صامت» خادمياً في ReportUpdateAction: أي started/succeeded
 * يشرط موافقة عميل معتمدة وغير مستهلكة (UPDATE_NOT_APPROVED).
 * الربط بالتثبيت من الاعتماد المصادق حصراً — وسيط Idempotency على المسار
 * (العملية مغيرة للحالة §4.8).
 */
final class UpdatesController
{
    public function store(UpdateReportRequest $request, ReportUpdateAction $action)
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('connector.installation');

        $data = $action($installation, (array) $request->validated());

        return Envelope::ok($data);
    }
}
