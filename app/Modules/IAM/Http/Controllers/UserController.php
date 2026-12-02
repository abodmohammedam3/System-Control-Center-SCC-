<?php

namespace App\Modules\IAM\Http\Controllers;

use App\Models\User;
use App\Modules\IAM\Actions\CreateUserAction;
use App\Modules\IAM\Actions\SetUserStatusAction;
use App\Modules\IAM\Actions\UpdateUserAction;
use App\Modules\IAM\Http\Requests\SetUserStatusRequest;
use App\Modules\IAM\Http\Requests\StoreUserRequest;
use App\Modules\IAM\Http\Requests\UpdateUserRequest;
use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class UserController
{
    public function index(Request $request): View
    {
        $query = User::query()->with('roles');

        $search = trim((string) $request->query('q'));

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%");
            });
        }

        $status = (string) $request->query('status', '');

        if (in_array($status, ['active', 'disabled'], true)) {
            $query->where('status', $status);
        }

        return view('iam.users.index', [
            'users' => $query->orderByDesc('created_at')->paginate(20)->withQueryString(),
            'search' => $search,
            'statusFilter' => $status,
        ]);
    }

    public function create(): View
    {
        return view('iam.users.create', [
            'roles' => Role::query()->with('permissions')->orderBy('name')->get(),
            'permissions' => Permission::query()->orderBy('module')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreUserRequest $request, CreateUserAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $request->only(['name', 'email', 'password', 'timezone', 'roles', 'permissions']),
        );

        return redirect()->route('users.index')->with('status', __('iam.users.created'));
    }

    public function edit(User $user): View
    {
        $user->load('roles', 'permissions');

        return view('iam.users.edit', [
            'targetUser' => $user,
            'roles' => Role::query()->with('permissions')->orderBy('name')->get(),
            'permissions' => Permission::query()->orderBy('module')->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUserAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $user,
            $request->only(['name', 'email', 'password', 'timezone', 'roles', 'permissions']),
        );

        return redirect()->route('users.index')->with('status', __('iam.users.updated'));
    }

    public function setStatus(SetUserStatusRequest $request, User $user, SetUserStatusAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $user,
            (string) $request->input('status'),
            (string) $request->input('reason'),
        );

        return redirect()->route('users.index')->with('status', __('iam.users.status_changed'));
    }
}
