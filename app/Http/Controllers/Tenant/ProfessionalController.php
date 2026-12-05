<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Services\SecureUploadService;
use App\Services\TenantContext;
use App\Services\TenantMenuCatalog;
use App\Services\TenantRoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ProfessionalController extends Controller
{
    public function index(Request $request, TenantContext $tenantContext, SecureUploadService $uploadService): Response
    {
        $this->authorize('viewAny', User::class);

        $tenantType = $tenantContext->getTenant()?->type ?? \App\Models\Tenant::TYPE_GARAGE;
        $employeesByUserId = Employee::all()->keyBy('user_id');

        $professionals = User::with(['roles', 'agencies', 'defaultAgency'])
            ->orderBy('name')
            ->get()
            ->map(function (User $u) use ($employeesByUserId, $uploadService) {
                $emp = $employeesByUserId->get($u->id);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'phone' => $u->phone,
                    'is_active' => $u->is_active,
                    'is_owner' => (bool) $u->is_owner,
                    'roles' => $u->getRoleNames()->values(),
                    'role' => $u->getRoleNames()->first(),
                    'allowed_menus' => is_array($u->allowed_menus) ? array_values($u->allowed_menus) : null,
                    'default_agency_id' => $u->default_agency_id,
                    'default_agency' => $u->defaultAgency?->name,
                    'gender' => $emp?->gender,
                    'marital_status' => $emp?->marital_status,
                    'birth_date' => $emp?->birth_date?->format('Y-m-d'),
                    'birth_place' => $emp?->birth_place,
                    'base_salary' => $emp?->base_salary ?? 0,
                    'commission_rate' => $emp?->commission_rate ?? 0,
                    'photo_url' => $emp?->photo_path ? $uploadService->signedUrl($emp->photo_path, 60) : null,
                ];
            });

        return Inertia::render('Tenant/Professionals/Index', [
            'professionals' => $professionals,
            'agencies' => Agency::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'availableRoles' => [
                ['value' => 'gerant', 'label' => 'Gérant'],
                ['value' => 'receptionniste', 'label' => 'Réceptionniste'],
                ['value' => 'chef_atelier', 'label' => 'Chef d\'atelier'],
                ['value' => 'mecanicien', 'label' => 'Mécanicien'],
                ['value' => 'magasinier', 'label' => 'Magasinier'],
                ['value' => 'comptable', 'label' => 'Comptable'],
            ],
            'menuCatalog' => TenantMenuCatalog::groupedForTenantType($tenantType),
            'roleDefaultMenus' => TenantMenuCatalog::defaultMenusByRole($tenantType),
            'canManage' => $request->user('web')->can('users.manage'),
        ]);
    }

    public function store(
        Request $request,
        TenantContext $tenantContext,
        SecureUploadService $uploadService
    ): RedirectResponse {
        $this->authorize('create', User::class);

        $tenantId = $tenantContext->id();
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'role' => ['required', Rule::in(['gerant', 'receptionniste', 'chef_atelier', 'mecanicien', 'magasinier', 'comptable'])],
            'agency_id' => ['required', 'integer', Rule::exists('agencies', 'id')->where('tenant_id', $tenantId)],
            'gender' => ['required', Rule::in(['M', 'F'])],
            'marital_status' => ['required', Rule::in(['celibataire', 'marie', 'divorce', 'veuf'])],
            'birth_date' => ['nullable', 'date'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'base_salary' => ['required', 'integer', 'min:0'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'photo' => ['nullable', 'file', 'max:5120'],
            'has_custom_menus' => ['nullable', 'boolean'],
            'allowed_menus' => ['nullable', 'array'],
            'allowed_menus.*' => ['string', Rule::in(TenantMenuCatalog::allKeys())],
        ]);

        $hasCustomMenus = $request->boolean('has_custom_menus') || $request->has('allowed_menus');
        $allowedMenus = $hasCustomMenus
            ? array_values(array_unique($validated['allowed_menus'] ?? []))
            : null;

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $uploadService->storeImage($request->file('photo'), $tenantId, 'professionals/photos');
        }

        $roleLabels = [
            'gerant' => 'Gérant',
            'receptionniste' => 'Réceptionniste',
            'chef_atelier' => 'Chef d\'atelier',
            'mecanicien' => 'Mécanicien',
            'magasinier' => 'Magasinier',
            'comptable' => 'Comptable',
        ];

        $professional = DB::transaction(function () use ($validated, $tenantId, $photoPath, $roleLabels, $allowedMenus): User {
            $user = User::create([
                'tenant_id' => $tenantId,
                'default_agency_id' => $validated['agency_id'],
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'phone' => $validated['phone'] ?? null,
                'password' => $validated['password'],
                'is_active' => true,
                'allowed_menus' => $allowedMenus,
            ]);

            $this->ensureTenantRoleAndPermissions($tenantId, $validated['role'], $allowedMenus ?? []);
            setPermissionsTeamId($tenantId);
            $user->assignRole($validated['role']);
            if ($allowedMenus !== null) {
                $user->syncPermissions(TenantMenuCatalog::permissionsForMenus($allowedMenus));
            }
            $user->agencies()->attach($validated['agency_id'], ['tenant_id' => $tenantId]);

            // Crée automatiquement la fiche RH liée au professionnel
            Employee::create([
                'tenant_id' => $tenantId,
                'agency_id' => $validated['agency_id'],
                'user_id' => $user->id,
                'full_name' => $validated['name'],
                'role_title' => $roleLabels[$validated['role']] ?? $validated['role'],
                'phone' => $validated['phone'] ?? null,
                'gender' => $validated['gender'],
                'marital_status' => $validated['marital_status'],
                'birth_date' => $validated['birth_date'] ?? null,
                'birth_place' => $validated['birth_place'] ?? null,
                'photo_path' => $photoPath,
                'base_salary' => $validated['base_salary'],
                'commission_rate' => $validated['commission_rate'] ?? 0,
                'is_active' => true,
                'hired_at' => now()->toDateString(),
            ]);

            return $user;
        });

        AuditLog::record(
            'professional.created',
            subject: $professional,
            actor: $request->user('web'),
            tenantId: $tenantId,
            metadata: ['role' => $validated['role']],
            request: $request
        );

        return back()->with('success', "Professionnel « {$professional->name} » ajouté avec sa fiche RH.");
    }

    public function update(
        Request $request,
        User $professional,
        TenantContext $tenantContext,
        SecureUploadService $uploadService
    ): RedirectResponse {
        $this->authorize('update', $professional);

        $actor = $request->user('web');
        if ($professional->is_owner && (int) $professional->id !== (int) $actor->id) {
            return back()->with('error', 'Vous ne pouvez pas modifier le compte du propriétaire principal.');
        }

        $tenantId = $tenantContext->id();
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($professional->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'role' => ['required', Rule::in(['gerant', 'receptionniste', 'chef_atelier', 'mecanicien', 'magasinier', 'comptable'])],
            'agency_id' => ['required', 'integer', Rule::exists('agencies', 'id')->where('tenant_id', $tenantId)],
            'gender' => ['required', Rule::in(['M', 'F'])],
            'marital_status' => ['required', Rule::in(['celibataire', 'marie', 'divorce', 'veuf'])],
            'birth_date' => ['nullable', 'date'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'base_salary' => ['required', 'integer', 'min:0'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'photo' => ['nullable', 'file', 'max:5120'],
            'has_custom_menus' => ['nullable', 'boolean'],
            'allowed_menus' => ['nullable', 'array'],
            'allowed_menus.*' => ['string', Rule::in(TenantMenuCatalog::allKeys())],
        ]);

        $hasCustomMenus = $request->boolean('has_custom_menus') || $request->has('allowed_menus');
        $allowedMenus = $hasCustomMenus
            ? array_values(array_unique($validated['allowed_menus'] ?? []))
            : null;

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $uploadService->storeImage($request->file('photo'), $tenantId, 'professionals/photos');
        }

        $roleLabels = [
            'gerant' => 'Gérant',
            'receptionniste' => 'Réceptionniste',
            'chef_atelier' => 'Chef d\'atelier',
            'mecanicien' => 'Mécanicien',
            'magasinier' => 'Magasinier',
            'comptable' => 'Comptable',
        ];

        DB::transaction(function () use ($professional, $validated, $tenantId, $photoPath, $roleLabels, $hasCustomMenus, $allowedMenus): void {
            $updatePayload = [
                'default_agency_id' => $validated['agency_id'],
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'phone' => $validated['phone'] ?? null,
            ];
            if ($hasCustomMenus) {
                $updatePayload['allowed_menus'] = $allowedMenus;
            }
            $professional->update($updatePayload);

            $this->ensureTenantRoleAndPermissions($tenantId, $validated['role'], $hasCustomMenus ? ($allowedMenus ?? []) : []);
            setPermissionsTeamId($tenantId);
            $professional->syncRoles([$validated['role']]);
            if ($hasCustomMenus) {
                $professional->syncPermissions(TenantMenuCatalog::permissionsForMenus($allowedMenus ?? []));
            }
            $professional->agencies()->syncWithoutDetaching([$validated['agency_id'] => ['tenant_id' => $tenantId]]);

            $employee = Employee::firstOrNew(['user_id' => $professional->id, 'tenant_id' => $tenantId]);
            $employee->fill([
                'agency_id' => $validated['agency_id'],
                'full_name' => $validated['name'],
                'role_title' => $roleLabels[$validated['role']] ?? $validated['role'],
                'phone' => $validated['phone'] ?? null,
                'gender' => $validated['gender'],
                'marital_status' => $validated['marital_status'],
                'birth_date' => $validated['birth_date'] ?? null,
                'birth_place' => $validated['birth_place'] ?? null,
                'base_salary' => $validated['base_salary'],
                'commission_rate' => $validated['commission_rate'] ?? 0,
            ]);
            if ($photoPath !== null) {
                $employee->photo_path = $photoPath;
            }
            $employee->save();
        });

        AuditLog::record(
            'professional.updated',
            subject: $professional,
            actor: $request->user('web'),
            tenantId: $tenantId,
            request: $request
        );

        return back()->with('success', "Informations de « {$professional->name} » mises à jour.");
    }

    public function toggleActive(Request $request, User $professional, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $professional);

        if ($professional->is_owner) {
            return back()->with('error', 'Impossible de désactiver le compte du propriétaire principal.');
        }

        if ((int) $professional->id === (int) $request->user('web')->id) {
            return back()->with('error', 'Vous ne pouvez pas désactiver votre propre compte.');
        }

        $newState = ! $professional->is_active;
        $professional->update(['is_active' => $newState]);
        Employee::where('user_id', $professional->id)->update(['is_active' => $newState]);

        AuditLog::record(
            'professional.toggled_active',
            subject: $professional,
            actor: $request->user('web'),
            tenantId: $tenantContext->id(),
            metadata: ['is_active' => $newState],
            request: $request
        );

        return back()->with('success', 'Statut du professionnel mis à jour.');
    }

    public function resetPassword(Request $request, User $professional, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $professional);

        if ($professional->is_owner && (int) $professional->id !== (int) $request->user('web')->id) {
            return back()->with('error', 'Impossible de réinitialiser le mot de passe du propriétaire principal.');
        }

        $tempPassword = Str::password(12, symbols: false);

        $professional->update([
            'password' => $tempPassword,
            'must_change_password' => true,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ]);

        AuditLog::record(
            'professional.password_reset',
            subject: $professional,
            actor: $request->user('web'),
            tenantId: $tenantContext->id(),
            request: $request
        );

        return back()->with('success', "Mot de passe temporaire généré pour « {$professional->name} » : {$tempPassword} (changement obligatoire dès sa prochaine connexion).");
    }

    /**
     * Garantit que le rôle et toutes les permissions (y compris ajoutées après l'inscription du garage) existent en base.
     *
     * @param  array<int, string>  $allowedMenus
     */
    private function ensureTenantRoleAndPermissions(int $tenantId, string $roleName, array $allowedMenus): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(TenantRoleService::class)->ensurePermissionsExist();

        foreach (TenantMenuCatalog::permissionsForMenus($allowedMenus) as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        Role::firstOrCreate([
            'name' => $roleName,
            'guard_name' => 'web',
            'tenant_id' => $tenantId,
        ]);
    }
}
