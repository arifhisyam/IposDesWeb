<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\UserRequest;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\Warehouse;
use App\Services\UserAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private readonly UserAdminService $service) {}

    public function index(Request $request): Response
    {
        $u = $request->user();

        return Inertia::render('Pengaturan/DaftarUser', [
            'users' => User::query()->with('userGroup:id,name')->orderBy('username')->get()->map(fn (User $x) => [
                'id' => $x->id, 'username' => $x->username, 'name' => $x->name, 'location_code' => $x->location_code,
                'user_group_id' => $x->user_group_id, 'group' => $x->userGroup?->name, 'is_active' => $x->is_active,
                'login_gudang_mode' => $x->login_gudang_mode ?: 'TERBATAS', 'login_shift' => (bool) $x->login_shift,
                'last_login_at' => $x->last_login_at?->format('d/m/Y H:i'),
            ]),
            'groups' => UserGroup::query()->orderBy('name')->get(['id', 'name']),
            'locations' => Warehouse::query()->where('is_active', true)->orderBy('kode')->pluck('kode'),
            'can' => ['create' => (bool) $u->hasPermission('pengaturan.user', 'create'), 'edit' => (bool) $u->hasPermission('pengaturan.user', 'edit'), 'delete' => (bool) $u->hasPermission('pengaturan.user', 'delete')],
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $user = $this->service->create($request->validated());

        return back()->with('success', "User {$user->username} berhasil dibuat.");
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $this->service->update($user, $request->validated(), $request->user());

        return back()->with('success', "User {$user->username} berhasil diperbarui.");
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'min:4', 'max:100']]);
        $this->service->resetPassword($user, $data['password']);

        return back()->with('success', "Password user {$user->username} berhasil direset.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $name = $user->username;
        $this->service->delete($user, $request->user());

        return back()->with('success', "User {$name} berhasil dihapus.");
    }
}
