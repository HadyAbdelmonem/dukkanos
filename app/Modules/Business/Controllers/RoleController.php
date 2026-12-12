<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\CreateRoleAction;
use App\Modules\Business\Actions\DeleteRoleAction;
use App\Modules\Business\Actions\UpdateRoleAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Requests\CreateRoleRequest;
use App\Modules\Business\Requests\UpdateRoleRequest;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Role screens (F2.4). Roles are always resolved through their
 * business (a foreign role id 404s); the policy then decides
 * 403 vs allowed.
 */
final class RoleController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Role::class, $business]);

        // Explicit order: without one, sqlite may return the rows in
        // unique-index order (business_id, name) — alphabetical — and
        // the Owner template would not come first.
        $roles = $business->roles()->with('permissions')->withCount('memberRoles')->orderBy('id')->get();

        return Inertia::render('Business/Roles/Index', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
            ],
            'roles' => $roles->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'template' => $role->template,
                'is_template' => $role->isTemplate(),
                'permissions' => $role->permissions->pluck('name')->values(),
                'member_count' => $role->member_roles_count,
            ])->values(),
            'catalog' => $this->catalog(),
        ]);
    }

    public function store(
        int $business,
        CreateRoleRequest $request,
        CreateRoleAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('manageAny', [Role::class, $business]);

        $action($business, $request->validated(), $this->user());

        return back()->with('success', trans('roles.created'));
    }

    public function edit(int $business, int $role): Response
    {
        $business = $this->accessibleBusiness($business);
        $role = $this->roleOf($business, $role);

        Gate::authorize('manage', $role);

        return Inertia::render('Business/Roles/Edit', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
            ],
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'template' => $role->template,
                'is_template' => $role->isTemplate(),
                'permissions' => $role->permissions()->pluck('name')->values(),
            ],
            'catalog' => $this->catalog(),
        ]);
    }

    public function update(
        int $business,
        int $role,
        UpdateRoleRequest $request,
        UpdateRoleAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $role = $this->roleOf($business, $role);

        Gate::authorize('manage', $role);

        $action($role, $request->validated(), $this->user());

        return redirect()->route('businesses.roles.index', $business)
            ->with('success', trans('roles.updated'));
    }

    public function destroy(
        int $business,
        int $role,
        DeleteRoleAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $role = $this->roleOf($business, $role);

        Gate::authorize('manage', $role);

        $action($role, $this->user());

        return back()->with('success', trans('roles.deleted'));
    }

    /**
     * Catalog enriched for the UI: Arabic/English label and sidebar
     * group per permission (lang roles.permissions / roles.groups),
     * so the owner reads the same names as the sidebar instead of
     * raw permission keys.
     *
     * @return array<string, array{scope: string, description: string, label: string, group: string, group_label: string}>
     */
    private function catalog(): array
    {
        $catalog = [];
        $descriptions = (array) trans('role_descriptions');

        foreach (RoleTemplates::catalog() as $name => $definition) {
            $group = RoleTemplates::groupForPermission($name) ?? 'settings';

            $catalog[$name] = [
                ...$definition,
                'label' => trans('roles.permissions.'.$name),
                'description' => $descriptions[$name] ?? $definition['description'],
                'group' => $group,
                'group_label' => trans('roles.groups.'.$group),
            ];
        }

        return $catalog;
    }

    private function roleOf(Business $business, int $id): Role
    {
        /** @var Role $role */
        $role = $business->roles()->findOrFail($id);

        return $role;
    }
}
