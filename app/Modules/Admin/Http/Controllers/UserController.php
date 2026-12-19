<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin user management: list and approve/deactivate accounts. */
final class UserController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        $users = User::query()
            ->with('roles')
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin::users.index', [
            'users' => $users,
        ]);
    }

    public function approve(Request $request, int $user): RedirectResponse
    {
        $model = User::query()->findOrFail($user);
        $model->forceFill(['is_active' => true])->save();

        $this->audit->log('admin.users.approved', ['user_id' => (int) $model->getKey()], $model);

        return back()->with('status', 'حساب کاربر فعال شد.');
    }

    public function deactivate(Request $request, int $user): RedirectResponse
    {
        $model = User::query()->findOrFail($user);

        /** @var User $actor */
        $actor = $request->user();

        if ((int) $model->getKey() === (int) $actor->getKey()) {
            return back()->withErrors(['user' => 'نمی‌توانید حساب خودتان را غیرفعال کنید.']);
        }

        $model->forceFill(['is_active' => false])->save();

        $this->audit->log('admin.users.deactivated', ['user_id' => (int) $model->getKey()], $model);

        return back()->with('status', 'حساب کاربر غیرفعال شد.');
    }
}
