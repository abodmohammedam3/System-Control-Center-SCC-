<?php

// رسائل التحقق الأساسية — العربية (طبقة فرعية عن حزمة الإطار)
return [
    'required' => 'الحقل :attribute مطلوب.',
    'required_if' => 'الحقل :attribute مطلوب.',
    'email' => 'يجب أن يكون :attribute بريداً إلكترونياً صحيحاً.',
    'unique' => 'قيمة :attribute مستخدمة مسبقاً.',
    'string' => 'يجب أن يكون :attribute نصاً.',
    'min' => [
        'numeric' => 'يجب أن يكون :attribute على الأقل :min.',
        'string' => 'يجب أن يتكون :attribute من :min حروف على الأقل.',
        'array' => 'يجب أن يحتوي :attribute على :min عناصر على الأقل.',
    ],
    'max' => [
        'numeric' => 'يجب ألا يزيد :attribute عن :max.',
        'string' => 'يجب ألا يتجاوز :attribute :max حرفاً.',
        'array' => 'يجب ألا يحتوي :attribute على أكثر من :max عنصراً.',
    ],
    'integer' => 'يجب أن يكون :attribute رقماً صحيحاً.',
    'numeric' => 'يجب أن يكون :attribute رقماً.',
    'digits' => 'يجب أن يتكون :attribute من :digits رقم.',
    'array' => 'يجب أن يكون :attribute قائمة.',
    'in' => 'قيمة :attribute غير مقبولة.',
    'exists' => 'قيمة :attribute المختارة غير صحيحة.',
    'timezone' => 'يجب أن يكون :attribute منطقة زمنية صحيحة.',
    'confirmed' => 'تأكيد :attribute غير مطابق.',
    'attributes' => [
        'email' => 'البريد الإلكتروني',
        'password' => 'كلمة المرور',
        'current_password' => 'كلمة المرور الحالية',
        'name' => 'الاسم',
        'code' => 'الرمز',
        'status' => 'الحالة',
        'reason' => 'السبب',
        'timezone' => 'المنطقة الزمنية',
        'settings' => 'الإعدادات',
        'roles' => 'الأدوار',
        'permissions' => 'الصلاحيات',
        'q' => 'البحث',
    ],
];
