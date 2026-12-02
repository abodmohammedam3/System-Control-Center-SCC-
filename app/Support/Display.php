<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * عرض الأوقات: تُخزَّن UTC وتُعرض حسب المنطقة الزمنية للمستخدم
 * (أو الافتراضي config/scc.display_timezone إن لم تُحدد).
 */
final class Display
{
    public static function datetime(mixed $value, ?User $user = null, string $format = 'Y-m-d H:i'): ?string
    {
        if ($value === null) {
            return null;
        }

        $carbon = $value instanceof Carbon ? $value : Carbon::parse($value);
        $timezone = ($user ?? Auth::user())?->timezone ?? (string) config('scc.display_timezone', 'UTC');

        return $carbon->copy()->timezone($timezone)->format($format);
    }
}
