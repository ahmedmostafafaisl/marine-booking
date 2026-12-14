<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Policies\RolePolicy;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Roles and permissions of the staff. Everybody with roles.view can read them; only a super admin creates a role or changes what a role may do (RolePolicy). The permissions
 * themselves are fixed by what the dashboard can do, so a role is a choice among them. `system.*` and `roles.*` are never handed to a role: they stay with the super admin.
 */
class RoleController extends Controller
{
    use AuthorizesRequests;

    /** Permissions no role but super_admin may hold. */
    private const RESERVED = ['system.', 'roles.'];

    public function index(): View
    {
        $this->authorize('viewAny', Role::class);

        return view('admin.roles.index', ['roles' => Role::where('guard_name', 'web')->withCount(['permissions', 'users'])->orderBy('id')->get()]);
    }

    public function permissions(): View
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::where('guard_name', 'web')->with('permissions')->orderBy('id')->get();

        return view('admin.roles.permissions', ['groups' => Permission::orderBy('name')->get()->groupBy(fn ($p) => explode('.', $p->name)[0]), 'roles' => $roles]);
    }

    public function create(): View
    {
        $this->authorize('create', Role::class);

        return view('admin.roles.form', ['role' => null, 'groups' => $this->assignable(), 'granted' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Role::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,39}$/', Rule::unique('roles', 'name')->where('guard_name', 'web')],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in($this->assignable()->flatten()->pluck('name')->all())],
        ]);

        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        $role->syncPermissions($data['permissions'] ?? []);

        return redirect()->route('admin.roles.index')->with('status', __('admin.roles.created'));
    }

    public function edit(Role $role): View
    {
        $this->authorize('update', $role);

        return view('admin.roles.form', ['role' => $role, 'groups' => $this->assignable(), 'granted' => $role->permissions->pluck('name')->all()]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->authorize('update', $role);

        $system = in_array($role->name, RolePolicy::SYSTEM_ROLES, true);
        $data = $request->validate([
            // A role of the system keeps its name: the code refers to it.
            'name' => $system ? ['prohibited'] : ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,39}$/', Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role->id)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in($this->assignable()->flatten()->pluck('name')->all())],
        ]);

        if (! $system) {
            $role->update(['name' => $data['name']]);
        }

        // What a role holds of the reserved permissions is not touched here (the form never shows them).
        $kept = $role->permissions->filter(fn ($p) => $this->reserved($p->name))->pluck('name')->all();
        $role->syncPermissions([...($data['permissions'] ?? []), ...$kept]);
        Cache::forget('spatie.permission.cache');

        return redirect()->route('admin.roles.index')->with('status', __('admin.roles.updated'));
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->authorize('delete', $role);

        $role->delete();

        return redirect()->route('admin.roles.index')->with('status', __('admin.roles.deleted'));
    }

    private function reserved(string $permission): bool
    {
        foreach (self::RESERVED as $prefix) {
            if (str_starts_with($permission, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** The permissions a role can be given, by area. */
    private function assignable()
    {
        return Permission::where('guard_name', 'web')->orderBy('name')->get()->reject(fn ($p) => $this->reserved($p->name))->groupBy(fn ($p) => explode('.', $p->name)[0]);
    }
}
