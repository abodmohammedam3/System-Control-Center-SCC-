<?php

namespace App\Modules\Installations\Http\Controllers;

use App\Modules\Installations\Actions\CreateInstallationCredentialAction;
use App\Modules\Installations\Actions\RevokeInstallationCredentialAction;
use App\Modules\Installations\Actions\RotateInstallationCredentialAction;
use App\Modules\Installations\Http\Requests\RevokeCredentialRequest;
use App\Modules\Installations\Http\Requests\RotateCredentialRequest;
use App\Modules\Installations\Http\Requests\StoreCredentialRequest;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class InstallationCredentialController
{
    public function create(Installation $installation): View
    {
        return view('installations.credentials.create', [
            'installation' => $installation,
        ]);
    }

    public function store(StoreCredentialRequest $request, Installation $installation, CreateInstallationCredentialAction $action): RedirectResponse
    {
        $result = $action(
            $request->user(),
            $installation,
            $request->input('expires_at'),
        );

        // السر يمر عبر الجلسة مرة واحدة فقط (flash) — لا يُخزن ولا يُسترجع لاحقاً
        return redirect()
            ->route('installations.show', $installation)
            ->with('status', __('installations.credential_created'))
            ->with('secret_once', $result['secret'])
            ->with('secret_key_id', $result['credential']->key_id);
    }

    public function rotate(RotateCredentialRequest $request, Installation $installation, InstallationCredential $credential, RotateInstallationCredentialAction $action): RedirectResponse
    {
        $result = $action(
            $request->user(),
            $installation,
            $credential,
            (string) $request->input('reason'),
        );

        return redirect()
            ->route('installations.show', $installation)
            ->with('status', __('installations.credential_rotated'))
            ->with('secret_once', $result['secret'])
            ->with('secret_key_id', $result['credential']->key_id);
    }

    public function revoke(RevokeCredentialRequest $request, Installation $installation, InstallationCredential $credential, RevokeInstallationCredentialAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $installation,
            $credential,
            (string) $request->input('reason'),
        );

        return redirect()->route('installations.show', $installation)->with('status', __('installations.credential_revoked'));
    }
}
