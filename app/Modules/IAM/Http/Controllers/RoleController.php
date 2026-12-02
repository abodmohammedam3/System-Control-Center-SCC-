<?php

namespace App\Modules\IAM\Http\Controllers;

use App\Modules\IAM\Models\Role;
use Illuminate\View\View;

final class RoleController
{
    /**
     * مصفوفة الأدوار والصلاحيات — عرض فقط (قرار v1: لا تُعدَّل الأدوار من الواجهة).
     */
    public function index(): View
    {
        return view('iam.roles.index', [
            'roles' => Role::query()->with(['permissions', 'users'])->orderBy('name')->get(),
        ]);
    }
}
