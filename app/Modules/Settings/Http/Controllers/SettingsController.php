<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Settings\Http\Requests\SettingsUpdateRequest;
use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class SettingsController
{
    public function edit(): View
    {
        return view('settings.edit', [
            'definitions' => config('scc.settings.definitions'),
            'values' => SettingsRepository::all(),
        ]);
    }

    public function update(SettingsUpdateRequest $request): RedirectResponse
    {
        $definitions = (array) config('scc.settings.definitions');
        $input = (array) $request->input('settings', []);

        $validated = [];
        $previous = [];

        foreach ($input as $key => $value) {
            $definition = $definitions[$key] ?? null;

            if ($definition === null) {
                throw ValidationException::withMessages([
                    "settings.{$key}" => __('settings.unknown_key', ['key' => $key]),
                ]);
            }

            $validated[$key] = $this->validateValue($key, $value, $definition);
            $previous[$key] = SettingsRepository::get($key);
        }

        if ($validated !== []) {
            SettingsRepository::setMany($validated, $previous, $request->user());
        }

        return redirect()->route('settings.edit')->with('status', __('settings.updated'));
    }

    private function validateValue(string $key, mixed $value, array $definition): mixed
    {
        // مفاتيح التفعيل/التعطيل — M8 (مثل: support_preauthorization_enabled)
        // الواجهة تُرسل 1/0 عبر checkbox مع hidden fallback
        if (($definition['type'] ?? 'integer') === 'boolean') {
            $bool = in_array($value, [true, 1, '1', 'true', 'on'], true);

            if (! $bool && ! in_array($value, [false, 0, '0', 'false', 'off', null, ''], true)) {
                throw ValidationException::withMessages([
                    "settings.{$key}" => __('settings.must_be_boolean', ['key' => $key]),
                ]);
            }

            return $bool;
        }

        // نص حر مع حد أقصى للطول (مثل: billing_default_currency) — M5
        if (($definition['type'] ?? 'integer') === 'string') {
            $stringValue = trim((string) $value);
            $max = $definition['max'] ?? null;

            if ($max !== null && mb_strlen($stringValue) > (int) $max) {
                throw ValidationException::withMessages([
                    "settings.{$key}" => __('settings.string_too_long', ['key' => $key, 'max' => $max]),
                ]);
            }

            return $stringValue;
        }

        if (($definition['type'] ?? 'integer') === 'array') {
            $items = $value;

            // الواجهة تُرسل القوائم كنص مفصول بفواصل (مثل: 30,14,7,1)
            if (is_string($value)) {
                $items = $value === '' ? [] : explode(',', $value);
            }

            if (! is_array($items)) {
                throw ValidationException::withMessages([
                    "settings.{$key}" => __('settings.must_be_array', ['key' => $key]),
                ]);
            }

            $normalized = [];

            foreach ($items as $item) {
                $item = trim((string) $item);

                if ($item === '') {
                    continue;
                }

                if (! is_numeric($item)) {
                    throw ValidationException::withMessages([
                        "settings.{$key}" => __('settings.must_be_numeric_array', ['key' => $key]),
                    ]);
                }

                $normalized[] = (int) $item;
            }

            return $normalized;
        }

        if (! is_numeric($value)) {
            throw ValidationException::withMessages([
                "settings.{$key}" => __('settings.must_be_integer', ['key' => $key]),
            ]);
        }

        $intValue = (int) $value;

        $min = $definition['min'] ?? null;
        $max = $definition['max'] ?? null;

        if (($min !== null && $intValue < $min) || ($max !== null && $intValue > $max)) {
            throw ValidationException::withMessages([
                "settings.{$key}" => __('settings.out_of_range', ['key' => $key, 'min' => $min, 'max' => $max]),
            ]);
        }

        return $intValue;
    }
}
