<?php

namespace App\Connector\Http\Controllers;

use App\Connector\Actions\PollConnectorCommandsAction;
use App\Connector\Actions\ReportCommandResultAction;
use App\Connector\Http\Requests\CommandResultRequest;
use App\Connector\Support\Envelope;
use App\Modules\Installations\Models\Installation;
use Illuminate\Http\Request;

/**
 * Polling الأوامر (خطة التنفيذ §4.7/§4.9):
 * - GET /commands: سحب الأوامر المعلقة — Polling من Connector لا دفع وارد (§7.1).
 * - POST /commands/{id}/result: تقرير نتيجة Idempotent — تكرار التقرير على أمر
 *   نهائي يعيد حالته دون ازدواج (بند اختبارات M6 «تكرار أمر»).
 */
final class CommandsController
{
    public function index(Request $request, PollConnectorCommandsAction $action)
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('connector.installation');

        return Envelope::ok([
            'commands' => $action($installation),
        ]);
    }

    public function result(CommandResultRequest $request, string $commandId, ReportCommandResultAction $action)
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('connector.installation');

        $outcome = $action(
            $installation,
            $commandId,
            (string) $request->input('status'),
            $request->input('result'),
        );

        $command = $outcome['command'];

        return Envelope::ok([
            'command' => [
                'id' => (string) $command->getKey(),
                'type' => $command->type,
                'status' => $command->status,
                'result_at' => $command->result_at?->clone()->utc()->toIso8601String(),
            ],
            'idempotent_replay' => $outcome['idempotent_replay'],
        ]);
    }
}
