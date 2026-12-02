<?php

namespace App\Modules\Installations\Http\Controllers;

use App\Modules\Installations\Actions\CreateDeploymentAction;
use App\Modules\Installations\Actions\SetDeploymentStatusAction;
use App\Modules\Installations\Actions\UpdateDeploymentAction;
use App\Modules\Installations\Http\Requests\SetDeploymentStatusRequest;
use App\Modules\Installations\Http\Requests\StoreDeploymentRequest;
use App\Modules\Installations\Http\Requests\UpdateDeploymentRequest;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DeploymentController
{
    public function create(Installation $installation, Request $request): View
    {
        $selectedComponentId = (string) $request->query('component', '');

        return view('installations.deployments.create', [
            'installation' => $installation,
            'components' => $installation->productComponents()->orderBy('name')->get(['id', 'name', 'type', 'status']),
            'selectedComponentId' => $selectedComponentId,
        ]);
    }

    public function store(StoreDeploymentRequest $request, Installation $installation, CreateDeploymentAction $action): RedirectResponse
    {
        $deployment = $action($request->user(), $installation, $request->only([
            'component_id', 'hosting_type', 'isolation', 'base_url', 'version', 'notes',
        ]));

        return redirect()->route('installations.show', $installation)->with('status', __('installations.deployment_created'));
    }

    public function edit(Installation $installation, Deployment $deployment): View
    {
        return view('installations.deployments.edit', [
            'installation' => $installation,
            'deployment' => $deployment,
            'components' => $installation->productComponents()->orderBy('name')->get(['id', 'name', 'type', 'status']),
        ]);
    }

    public function update(UpdateDeploymentRequest $request, Installation $installation, Deployment $deployment, UpdateDeploymentAction $action): RedirectResponse
    {
        $action($request->user(), $installation, $deployment, $request->only([
            'component_id', 'hosting_type', 'isolation', 'base_url', 'version', 'notes',
        ]));

        return redirect()->route('installations.show', $installation)->with('status', __('installations.deployment_updated'));
    }

    public function setStatus(SetDeploymentStatusRequest $request, Installation $installation, Deployment $deployment, SetDeploymentStatusAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $installation,
            $deployment,
            (string) $request->input('status'),
            (string) $request->input('reason'),
        );

        return redirect()->route('installations.show', $installation)->with('status', __('installations.deployment_status_changed'));
    }
}
