<?php

namespace App\Modules\Installations\Http\Controllers;

use App\Connector\Actions\QueueConnectorCommandAction;
use App\Modules\Installations\Http\Requests\StoreCommandRequest;
use App\Modules\Installations\Models\Installation;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * أوامر Connector من لوحة الإدارة — القائمة البيضاء المغلقة (§4.7، مواصفات البناء §7.4):
 * العرض والطلب عبر QueueConnectorCommandAction فقط؛ النتائج تصل من Connector
 * عبر القناة الموقعة ولا تعاد كتابتها من هنا.
 */
final class InstallationCommandController
{
    public function index(Installation $installation): View
    {
        $commands = $installation->connectorCommands()
            ->with('creator:id,name')
            ->limit(50)
            ->get();

        return view('installations.commands.index', [
            'installation' => $installation,
            'commands' => $commands,
        ]);
    }

    public function store(StoreCommandRequest $request, Installation $installation, QueueConnectorCommandAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $installation,
            (string) $request->input('type'),
            $request->input('payload'),
            (string) $request->input('idempotency_key', ''),
        );

        return redirect()
            ->route('installations.commands.index', $installation)
            ->with('status', __('connector.command_queued'));
    }
}
