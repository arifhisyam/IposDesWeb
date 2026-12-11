<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\UserGroupRequest;
use App\Models\Account;
use App\Models\UserGroup;
use App\Services\AccessGroupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccessGroupController extends Controller
{
    public function __construct(private readonly AccessGroupService $service) {}

    public function index(Request $request): Response
    {
        $groups = UserGroup::query()->withCount('users')->orderBy('name')->get();
        $selected = $groups->firstWhere('id', (int) $request->query('group'));

        return Inertia::render('Pengaturan/KelompokAkses', [
            'groups' => $groups->map(fn ($g) => ['id' => $g->id, 'code' => $g->code, 'name' => $g->name, 'description' => $g->description, 'is_super_admin' => $g->is_super_admin, 'users_count' => $g->users_count]),
            'selectedId' => $selected?->id,
            'matrix' => $selected ? $this->service->matrix($selected) : null,
            'ledger' => $selected ? $this->service->ledger($selected) : null,
            'accounts' => Account::query()->orderBy('kode')->get(['kode', 'nama', 'is_header'])->map(fn ($a) => ['kode' => $a->kode, 'nama' => $a->nama]),
            'can' => [
                'create' => (bool) $request->user()->hasPermission('pengaturan.user', 'create'),
                'edit' => (bool) $request->user()->hasPermission('pengaturan.user', 'edit'),
                'delete' => (bool) $request->user()->hasPermission('pengaturan.user', 'delete'),
            ],
        ]);
    }

    public function store(UserGroupRequest $request): RedirectResponse
    {
        $group = $this->service->create($request->validated());

        return redirect("/pengaturan/kelompok-akses?group={$group->id}")->with('success', "Kelompok {$group->name} berhasil dibuat.");
    }

    public function update(UserGroupRequest $request, UserGroup $group): RedirectResponse
    {
        $this->service->save($group, $request->validated(), $request->user());

        return redirect("/pengaturan/kelompok-akses?group={$group->id}")->with('success', "Hak akses kelompok {$group->name} berhasil disimpan.");
    }

    public function destroy(UserGroup $group): RedirectResponse
    {
        $name = $group->name;
        $this->service->delete($group);

        return redirect('/pengaturan/kelompok-akses')->with('success', "Kelompok {$name} berhasil dihapus.");
    }
}
