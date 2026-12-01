<?php

namespace Tests\Feature\Security;

use App\Models\Agency;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantRoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAndOwnerAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createGarageTeam(): array
    {
        $tenant = Tenant::create([
            'name' => 'Garage Permissions Pro',
            'slug' => 'garage-perm-pro',
            'type' => Tenant::TYPE_GARAGE,
            'email' => 'perm@mboacar.test',
            'phone' => '+237690000200',
            'status' => Tenant::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $agency = Agency::create([
            'tenant_id' => $tenant->id,
            'name' => 'Agence Principale',
            'is_main' => true,
        ]);

        app(TenantRoleService::class)->provisionForTenant($tenant);
        setPermissionsTeamId($tenant->id);

        $owner = User::create([
            'tenant_id' => $tenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Propriétaire Principal',
            'email' => 'owner@perm.test',
            'password' => 'Password123!',
            'is_active' => true,
            'is_owner' => true,
        ]);
        $owner->assignRole('gerant');

        $subManager = User::create([
            'tenant_id' => $tenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Co-Gérant',
            'email' => 'comanager@perm.test',
            'password' => 'Password123!',
            'is_active' => true,
            'is_owner' => false,
        ]);
        $subManager->assignRole('gerant');

        $mechanic = User::create([
            'tenant_id' => $tenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Mécanicien Test',
            'email' => 'mecano@perm.test',
            'password' => 'Password123!',
            'is_active' => true,
            'is_owner' => false,
        ]);
        $mechanic->assignRole('mecanicien');

        $accountant = User::create([
            'tenant_id' => $tenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Comptable Test',
            'email' => 'compta@perm.test',
            'password' => 'Password123!',
            'is_active' => true,
            'is_owner' => false,
        ]);
        $accountant->assignRole('comptable');

        return [$tenant, $owner, $subManager, $mechanic, $accountant];
    }

    public function test_mechanic_and_accountant_route_restrictions_and_dashboard_financial_isolation(): void
    {
        [$tenant, $owner, $subManager, $mechanic, $accountant] = $this->createGarageTeam();
        $base = 'http://garage-perm-pro.mboacar.com';

        // Mécanicien bloqué sur Marketplace, Vitrine, SOS Dépannage, Comptabilité, Abonnement
        $this->actingAs($mechanic, 'web')->get("{$base}/marketplace-gestion/produits")->assertStatus(403);
        $this->actingAs($mechanic, 'web')->get("{$base}/marketplace-gestion/commandes")->assertStatus(403);
        $this->actingAs($mechanic, 'web')->get("{$base}/vitrine-prestations")->assertStatus(403);
        $this->actingAs($mechanic, 'web')->get("{$base}/depannage-sos")->assertStatus(403);
        $this->actingAs($mechanic, 'web')->get("{$base}/comptabilite")->assertStatus(403);
        $this->actingAs($mechanic, 'web')->get("{$base}/factures")->assertStatus(403);
        $this->actingAs($mechanic, 'web')->get("{$base}/abonnement")->assertStatus(403);

        // Mécanicien sur /tableau-de-bord : aucune donnée financière (canViewFinancials = false)
        $this->actingAs($mechanic, 'web')
            ->get("{$base}/tableau-de-bord")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('canViewFinancials', false)
                ->where('kpis.monthRevenue', null)
                ->where('kpis.unpaidTotal', null)
                ->where('revenueSeries', [])
            );

        // Comptable bloqué sur Atelier / Mes OR, Paramètres Espace, Assistant IA, Abonnement
        $this->actingAs($accountant, 'web')->get("{$base}/atelier/mes-or")->assertStatus(403);
        $this->actingAs($accountant, 'web')->get("{$base}/ordres-reparation")->assertStatus(403);
        $this->actingAs($accountant, 'web')->get("{$base}/parametres-espace")->assertStatus(403);
        $this->actingAs($accountant, 'web')->get("{$base}/assistant-ia")->assertStatus(403);
        $this->actingAs($accountant, 'web')->get("{$base}/abonnement")->assertStatus(403);

        // Comptable sur /tableau-de-bord : voit les finances
        $this->actingAs($accountant, 'web')
            ->get("{$base}/tableau-de-bord")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('canViewFinancials', true));
    }

    public function test_only_owner_can_access_subscription_and_co_manager_cannot_deactivate_owner(): void
    {
        [$tenant, $owner, $subManager] = $this->createGarageTeam();
        $base = 'http://garage-perm-pro.mboacar.com';

        // Co-gérant ne peut pas accéder à /abonnement
        $this->actingAs($subManager, 'web')->get("{$base}/abonnement")->assertStatus(403);

        // Seul le propriétaire peut accéder à /abonnement
        $this->actingAs($owner, 'web')->get("{$base}/abonnement")->assertOk();

        // Co-gérant ne peut pas désactiver ni réinitialiser le mot de passe du propriétaire
        $this->actingAs($subManager, 'web')
            ->post("{$base}/professionnels/{$owner->id}/statut")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_deactivated_user_and_suspended_tenant_cannot_login_and_get_clear_errors(): void
    {
        [$tenant, $owner, $subManager, $mechanic] = $this->createGarageTeam();
        $base = 'http://garage-perm-pro.mboacar.com';

        // 1. Sous-compte désactivé -> message explicite
        $mechanic->update(['is_active' => false]);
        $this->post("{$base}/connexion", [
            'email' => $mechanic->email,
            'password' => 'Password123!',
        ])->assertSessionHasErrors('email');

        // 2. Compte principal banni / suspendu -> ni propriétaire ni co-gérant ne peuvent se connecter
        $tenant->update(['status' => Tenant::STATUS_SUSPENDED]);

        $this->post("{$base}/connexion", [
            'email' => $owner->email,
            'password' => 'Password123!',
        ])->assertStatus(403);

        $this->post("{$base}/connexion", [
            'email' => $subManager->email,
            'password' => 'Password123!',
        ])->assertStatus(403);
    }
}
