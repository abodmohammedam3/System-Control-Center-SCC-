<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AuditLogController
{
    private const EXPORT_PERMISSION = 'audit.export';

    public function index(Request $request): View
    {
        $query = AuditLog::query();

        $this->applyFilters($query, $request);

        return view('audit.index', [
            'logs' => $query->orderByDesc('occurred_at')->orderByDesc('id')->paginate(50)->withQueryString(),
            'filters' => [
                'action' => (string) $request->query('action', ''),
                'actor_type' => (string) $request->query('actor_type', ''),
                'entity_type' => (string) $request->query('entity_type', ''),
                'from' => (string) $request->query('from', ''),
                'to' => (string) $request->query('to', ''),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorizeExport($request);

        $query = AuditLog::query();
        $this->applyFilters($query, $request);

        $filename = 'scc-audit-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['occurred_at', 'actor_type', 'actor_id', 'action', 'entity_type', 'entity_id', 'old_values', 'new_values', 'context', 'ip']);

            $query->orderBy('occurred_at')->chunk(500, function ($rows) use ($out): void {
                foreach ($rows as $row) {
                    fputcsv($out, [
                        $row->occurred_at?->toIso8601String(),
                        $row->actor_type,
                        $row->actor_id,
                        $row->action,
                        $row->entity_type,
                        $row->entity_id,
                        json_encode($row->old_values, JSON_UNESCAPED_UNICODE),
                        json_encode($row->new_values, JSON_UNESCAPED_UNICODE),
                        json_encode($row->context, JSON_UNESCAPED_UNICODE),
                        $row->ip,
                    ]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function applyFilters($query, Request $request): void
    {
        $action = trim((string) $request->query('action', ''));

        if ($action !== '') {
            $query->where('action', 'like', "%{$action}%");
        }

        $actorType = trim((string) $request->query('actor_type', ''));

        if ($actorType !== '') {
            $query->where('actor_type', $actorType);
        }

        $entityType = trim((string) $request->query('entity_type', ''));

        if ($entityType !== '') {
            $query->where('entity_type', $entityType);
        }

        $from = (string) $request->query('from', '');
        $to = (string) $request->query('to', '');

        if ($from !== '' && strtotime($from) !== false) {
            $query->where('occurred_at', '>=', Carbon::parse($from)->startOfDay());
        }

        if ($to !== '' && strtotime($to) !== false) {
            $query->where('occurred_at', '<=', Carbon::parse($to)->endOfDay());
        }
    }

    private function authorizeExport(Request $request): void
    {
        $user = $request->user();

        if ($user === null || ! $user->can(self::EXPORT_PERMISSION)) {
            abort(403);
        }
    }
}
