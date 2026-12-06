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

    public function test_security_audit_remediations_symlink_removed_and_strong_temp_password_enforced(): void
    {
        [$tenant, $owner, $subManager, $mechanic] = $this->createGarageTeam();
        $base = 'http://garage-perm-pro.mboacar.com';

        // 1. La route publique /create-symlink n'existe plus
        $this->get('/create-symlink')->assertStatus(404);

        // 2. Le reset mot de passe génère un MDP aléatoire (jamais 00000000) + must_change_password = true
        $this->actingAs($owner, 'web')
            ->post("{$base}/professionnels/{$mechanic->id}/reinitialiser-mot-de-passe")
            ->assertRedirect()
            ->assertSessionHas('success');

        $mechanic->refresh();
        $this->assertTrue($mechanic->must_change_password);
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('00000000', $mechanic->password));

        // 3. Le mécanicien avec must_change_password est redirigé vers /mon-profil
        $this->actingAs($mechanic, 'web')
            ->get("{$base}/tableau-de-bord")
            ->assertRedirect("{$base}/mon-profil");
    }

    public function test_space_settings_garage_name_is_immutable_after_creation(): void
    {
        [$tenant, $owner] = $this->createGarageTeam();
        $base = 'http://garage-perm-pro.mboacar.com';
        $originalName = $tenant->name;

        $this->actingAs($owner, 'web')
            ->post("{$base}/parametres-espace", [
                'name' => 'Nom Pirate Modifie',
                'phone' => '+237699112233',
                'vat_rate' => 19.25,
                'hourly_rate' => 7500,
                'work_start_time' => '08:00',
                'work_end_time' => '17:30',
                'work_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
                'late_penalty_per_hour' => 1500,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $tenant->refresh();
        $this->assertSame($originalName, $tenant->name);
        $this->assertSame('+237699112233', $tenant->phone);
        $this->assertSame(7500, (int) $tenant->hourly_rate);
    }

    public function test_admin_can_grant_custom_ambassador_days_to_single_tenant_and_login_has_back_link(): void
    {
        // 1. La page de connexion admin contient un bouton pour revenir sur le site
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Retour sur le site');

        // 2. Attribution de jours gratuits Ambassadeur à un seul compte sans impacter un autre compte
        [$targetTenant] = $this->createGarageTeam();
        $targetTenant->update([
            'status' => Tenant::STATUS_TRIALING,
            'trial_ends_at' => now()->addDays(7),
        ]);
        $otherTenant = Tenant::create([
            'name' => 'Autre Garage Standard',
            'slug' => 'autre-garage-std',
            'type' => Tenant::TYPE_GARAGE,
            'email' => 'std@autre-garage.cm',
            'status' => Tenant::STATUS_TRIALING,
            'trial_ends_at' => now()->addDays(7),
        ]);
        $otherOriginalEnd = $otherTenant->trial_ends_at->copy();

        $admin = \App\Models\Admin::create([
            'name' => 'Super Admin Test',
            'email' => 'superadmin-ambassador@mboacar.test',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'role' => \App\Models\Admin::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        \Livewire\Livewire::actingAs($admin, 'admin')
            ->test(\App\Livewire\Admin\PlatformDashboard::class)
            ->call('openAmbassadorModal', $targetTenant->id)
            ->set('ambassadorDays', 90)
            ->set('ambassadorFlag', true)
            ->set('ambassadorNote', 'Garage pilote lancement Douala')
            ->set('ambassadorNotifyOwner', false)
            ->call('saveAmbassadorAccess')
            ->assertHasNoErrors();

        $targetTenant->refresh();
        $otherTenant->refresh();

        $this->assertTrue($targetTenant->is_ambassador);
        $this->assertSame('Garage pilote lancement Douala', $targetTenant->ambassador_note);
        $this->assertSame(Tenant::STATUS_TRIALING, $targetTenant->status);
        $this->assertTrue($targetTenant->trial_ends_at->greaterThan(now()->addDays(85)));

        // L'autre compte n'est pas affecté
        $this->assertFalse((bool) $otherTenant->is_ambassador);
        $this->assertEquals($otherOriginalEnd->timestamp, $otherTenant->trial_ends_at->timestamp);
    }

    public function test_deferred_whatsapp_otp_read_only_after_60_days_and_in_app_unlock(): void
    {
        [$tenant, $owner] = $this->createGarageTeam();
        $base = 'http://garage-perm-pro.mboacar.com';

        // 1. Pendant les 60 jours : compte non vérifié mais NON bloqué en lecture seule
        $tenant->update([
            'phone_verified_at' => null,
            'phone_verification_deadline' => now()->addDays(45),
        ]);
        $tenant->refresh();
        $this->assertTrue($tenant->isPhoneVerificationPending());
        $this->assertFalse($tenant->isPhoneVerificationExpired());
        $this->assertFalse($tenant->isReadOnly());

        // 2. Après 60 jours (sans cron ni job) : passage automatique en lecture seule
        $tenant->update([
            'phone_verification_deadline' => now()->subDay(),
        ]);
        $tenant->refresh();
        $this->assertTrue($tenant->isPhoneVerificationExpired());
        $this->assertTrue($tenant->isReadOnly());

        // Écriture bloquée par EnsureTenantWritable
        $this->actingAs($owner, 'web')
            ->postJson("{$base}/parametres-espace", ['phone' => '+237699000000'])
            ->assertStatus(403);

        // 3. Validation OTP dans l'espace reste autorisée même en lecture seule et débloque immédiatement
        $otpCode = 'AB7K9';
        $this->actingAs($owner, 'web')
            ->withSession([
                "tenant_phone_otp_{$tenant->id}" => [
                    'phone' => '+237699112244',
                    'otp_hash' => \Illuminate\Support\Facades\Hash::make($otpCode),
                    'expires_at' => now()->addMinutes(5)->timestamp,
                    'resend_available_at' => now()->addMinutes(2)->timestamp,
                    'channel' => 'whatsapp',
                ],
            ])
            ->postJson("{$base}/verifier-whatsapp/valider", ['code' => $otpCode])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $tenant->refresh();
        $this->assertNotNull($tenant->phone_verified_at);
        $this->assertNull($tenant->phone_verification_deadline);
        $this->assertFalse($tenant->isReadOnly());
    }

    public function test_public_insurance_claim_tracking_and_customer_portal_include_all_three_sectors(): void
    {
        [$tenant] = $this->createGarageTeam();

        $globalCustomer = \App\Models\GlobalCustomer::create([
            'name' => 'Jean Client Live',
            'phone' => '+237677112233',
            'whatsapp_phone' => '+237677112233',
        ]);

        $customer = \App\Models\Customer::create([
            'tenant_id' => $tenant->id,
            'global_customer_id' => $globalCustomer->id,
            'name' => 'Jean Client Live',
            'phone' => '+237677112233',
        ]);

        $vehicle = \App\Models\Vehicle::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'license_plate' => 'LT-999-AA',
            'brand' => 'Toyota',
            'model' => 'RAV4',
        ]);

        $policy = \App\Models\InsurancePolicy::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'policy_number' => 'POL-TEST-01',
            'insurer_name' => 'Allianz Cameroun',
            'coverage_type' => 'tous_risques',
            'starts_at' => now()->subMonth(),
            'expires_at' => now()->addMonths(11),
            'status' => 'active',
        ]);

        $claim = \App\Models\InsuranceClaim::create([
            'tenant_id' => $tenant->id,
            'insurance_policy_id' => $policy->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'incident_date' => now()->toDateString(),
            'description' => 'Choc pare-choc avant',
            'estimated_amount' => 350000,
            'approved_amount' => 300000,
            'insurance_share_percent' => 80,
            'client_deductible_amount' => 60000,
            'status' => 'accord_prise_en_charge',
        ]);

        $pv = \App\Models\TechnicalInspection::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'mileage' => 85000,
            'verdict' => \App\Models\TechnicalInspection::VERDICT_FAVORABLE,
            'defects' => [],
            'expires_at' => now()->addYear(),
        ]);

        $this->assertNotEmpty($claim->public_token);

        // 1. Page publique de suivi sinistre + PDF
        $this->get("/suivi-sinistre/{$claim->public_token}")
            ->assertOk()
            ->assertSee($claim->claim_number);

        $this->get("/suivi-sinistre/{$claim->public_token}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // 2. Portail client unique inclut Visites Techniques + Polices + Sinistres
        $this->withSession(['global_customer_id' => $globalCustomer->id])
            ->get('/mon-espace-client')
            ->assertOk()
            ->assertSee($pv->pv_number)
            ->assertSee($claim->claim_number)
            ->assertSee('POL-TEST-01');
    }

    public function test_sos_depannage_live_gps_review_cancel_and_convert_to_repair_order(): void
    {
        [$tenant, $owner] = $this->createGarageTeam();
        $base = 'http://garage-perm-pro.mboacar.com';

        $sos = \App\Models\RoadsideSosRequest::create([
            'token' => \Illuminate\Support\Str::random(40),
            'driver_name' => 'Paul Conducteur',
            'driver_phone' => '+237690123456',
            'vehicle_brand' => 'Peugeot',
            'vehicle_model' => '308',
            'vehicle_plate' => 'CE-456-BB',
            'vehicle_info' => 'Peugeot 308 (CE-456-BB)',
            'breakdown_type' => 'remorquage',
            'description' => 'Courroie cassée sur le pont',
            'latitude' => 4.0511,
            'longitude' => 9.7679,
            'location_label' => 'Pont du Wouri, Douala',
            'status' => \App\Models\RoadsideSosRequest::STATUS_ACCEPTED,
            'accepted_tenant_id' => $tenant->id,
            'accepted_price' => 25000,
            'accepted_eta_minutes' => 20,
            'accepted_at' => now(),
        ]);

        // 1. Partage GPS en direct par le dépanneur
        $this->actingAs($owner, 'web')
            ->postJson("{$base}/depannage-sos/{$sos->id}/position", [
                'latitude' => 4.0605,
                'longitude' => 9.7402,
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $sos->refresh();
        $this->assertEquals(4.0605, round((float) $sos->responder_latitude, 4));
        $this->assertNotNull($sos->responder_location_updated_at);

        // 2. Conversion en 1 clic en Client + Véhicule + Ordre de Réparation
        $this->actingAs($owner, 'web')
            ->post("{$base}/depannage-sos/{$sos->id}/convertir-or")
            ->assertRedirect("{$base}/ordres-reparation");

        $sos->refresh();
        $this->assertNotNull($sos->repair_order_id);
        $this->assertDatabaseHas('repair_orders', [
            'id' => $sos->repair_order_id,
            'tenant_id' => $tenant->id,
        ]);

        // 3. Clôture + avis 5 étoiles publié sur le garage
        $sos->update(['status' => \App\Models\RoadsideSosRequest::STATUS_RESOLVED, 'resolved_at' => now()]);
        $this->post("/sos-depannage/{$sos->token}/avis", [
            'rating' => 5,
            'comment' => 'Arrivé en 15 minutes, super service !',
        ])->assertRedirect();

        $sos->refresh();
        $this->assertSame(5, $sos->driver_rating);
        $this->assertNotNull($sos->reviewed_at);
        $this->assertDatabaseHas('client_reviews', [
            'tenant_id' => $tenant->id,
            'rating' => 5,
            'published_publicly' => true,
        ]);

        // 4. Annulation d'un SOS ouvert par le conducteur
        $openSos = \App\Models\RoadsideSosRequest::create([
            'token' => \Illuminate\Support\Str::random(40),
            'driver_name' => 'Marie Test',
            'driver_phone' => '+237691000111',
            'breakdown_type' => 'batterie',
            'latitude' => 3.848,
            'longitude' => 11.502,
            'status' => \App\Models\RoadsideSosRequest::STATUS_OPEN,
        ]);

        $this->post("/sos-depannage/{$openSos->token}/annuler")->assertRedirect();
        $openSos->refresh();
        $this->assertSame(\App\Models\RoadsideSosRequest::STATUS_CANCELLED, $openSos->status);
        $this->assertNotNull($openSos->cancelled_at);
    }

    public function test_marketplace_vehicle_create_edit_pages_public_filter_visit_and_sold(): void
    {
        [$tenant, $owner] = $this->createGarageTeam();
        $base = 'http://garage-perm-pro.mboacar.com';

        // 1. Page dédiée Create (voiture)
        $this->actingAs($owner, 'web')
            ->get("{$base}/marketplace-gestion/produits/creer?type=vehicle")
            ->assertOk();

        // 2. Création d'une voiture à vendre (auto-catégorie Véhicules & Voitures)
        $this->actingAs($owner, 'web')
            ->post("{$base}/marketplace-gestion/produits", [
                'listing_type' => 'vehicle',
                'title' => 'Toyota RAV4 2020 Automatique Essence',
                'vehicle_brand' => 'Toyota',
                'vehicle_model' => 'RAV4',
                'condition' => 'occasion',
                'price' => 11500000,
                'stock_quantity' => 1,
                'country_code' => 'CM',
                'description' => 'Véhicule très propre, entretien suivi au garage.',
                'vehicle_specs' => [
                    'year' => 2020,
                    'mileage' => 62000,
                    'fuel' => 'essence',
                    'transmission' => 'automatique',
                    'color' => 'Gris métallisé',
                    'doors' => 5,
                    'city' => 'Douala',
                    'vin' => 'JTMB1RFV5LD012345',
                    'negotiable' => true,
                    'papers_ok' => true,
                ],
            ])
            ->assertRedirect("{$base}/marketplace-gestion/produits");

        $vehicleProduct = \App\Models\Product::withoutTenantScope()
            ->where('tenant_id', $tenant->id)
            ->where('listing_type', 'vehicle')
            ->firstOrFail();

        $this->assertSame(11500000, $vehicleProduct->price);
        $this->assertSame(2020, $vehicleProduct->vehicle_specs['year']);
        $this->assertSame(62000, $vehicleProduct->vehicle_specs['mileage']);

        // 3. Page dédiée Edit + mise à jour
        $this->actingAs($owner, 'web')
            ->get("{$base}/marketplace-gestion/produits/{$vehicleProduct->id}/modifier")
            ->assertOk();

        $this->actingAs($owner, 'web')
            ->post("{$base}/marketplace-gestion/produits/{$vehicleProduct->id}", [
                'listing_type' => 'vehicle',
                'category_id' => $vehicleProduct->category_id,
                'title' => 'Toyota RAV4 2020 Automatique — Prix réduit',
                'vehicle_brand' => 'Toyota',
                'vehicle_model' => 'RAV4',
                'condition' => 'occasion',
                'price' => 10900000,
                'stock_quantity' => 1,
                'country_code' => 'CM',
                'vehicle_specs' => [
                    'year' => 2020,
                    'mileage' => 62500,
                    'fuel' => 'essence',
                    'transmission' => 'automatique',
                    'city' => 'Douala',
                    'negotiable' => true,
                    'papers_ok' => true,
                ],
            ])
            ->assertRedirect("{$base}/marketplace-gestion/produits");

        $vehicleProduct->refresh();
        $this->assertSame(10900000, $vehicleProduct->price);

        // 4. Marketplace public filtre Voitures + fiche détail + demande de visite
        $this->get('/marketplace?listing_type=vehicle')
            ->assertOk()
            ->assertSee('Toyota RAV4 2020 Automatique');

        $this->get("/marketplace/produit/{$vehicleProduct->slug}")
            ->assertOk()
            ->assertSee('Toyota RAV4 2020 Automatique');

        $this->post("/marketplace/produit/{$vehicleProduct->slug}/demander-visite", [
            'buyer_name' => 'Marc Acheteur',
            'buyer_phone' => '+237699887766',
            'message' => 'Disponible samedi matin pour un essai ?',
        ])->assertRedirect();

        $this->assertDatabaseHas('platform_messages', [
            'tenant_id' => $tenant->id,
            'subject' => "Demande de visite véhicule : {$vehicleProduct->title}",
        ]);

        // 5. Marquer comme vendu
        $this->actingAs($owner, 'web')
            ->post("{$base}/marketplace-gestion/produits/{$vehicleProduct->id}/vendu")
            ->assertRedirect();

        $vehicleProduct->refresh();
        $this->assertSame(0, $vehicleProduct->stock_quantity);
        $this->assertFalse($vehicleProduct->is_published);
    }

    public function test_demo_sandbox_is_isolated_and_suspended_garage_is_hidden_and_blocked(): void
    {
        // 1. Crée un tenant démo + un vrai garage géolocalisé SOS + un produit publié pour chacun
        $demoTenant = Tenant::create([
            'name' => 'Garage Excellence Douala (Démo)',
            'slug' => Tenant::DEMO_SLUG,
            'email' => 'demo@garagepro.app',
            'city' => 'Douala',
            'latitude' => 4.0511,
            'longitude' => 9.7679,
            'b2b_directory_visible' => true,
            'sos_enabled' => true,
            'status' => Tenant::STATUS_TRIALING,
            'trial_ends_at' => now()->addDays(7),
        ]);

        $realTenant = Tenant::create([
            'name' => 'Garage Suspendable Pro',
            'slug' => 'garage-suspendable',
            'email' => 'suspendable@example.com',
            'city' => 'Douala',
            'latitude' => 4.0511,
            'longitude' => 9.7679,
            'b2b_directory_visible' => true,
            'sos_enabled' => true,
            'status' => Tenant::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $agency = Agency::withoutTenantScope()->create([
            'tenant_id' => $realTenant->id,
            'name' => 'Agence Principale',
            'code' => 'AG01',
            'is_main' => true,
            'is_active' => true,
        ]);

        $owner = User::withoutTenantScope()->create([
            'tenant_id' => $realTenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Patron Suspendable',
            'email' => 'patron-suspendable@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'is_active' => true,
        ]);

        $staff = User::withoutTenantScope()->create([
            'tenant_id' => $realTenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Mécanicien Suspendable',
            'email' => 'staff-suspendable@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'is_active' => true,
        ]);

        $category = \App\Models\Category::create([
            'tenant_id' => null,
            'name' => 'Freinage Test',
            'slug' => 'freinage-test-suspend',
            'is_active' => true,
        ]);

        $demoProduct = \App\Models\Product::withoutTenantScope()->create([
            'tenant_id' => $demoTenant->id,
            'category_id' => $category->id,
            'listing_type' => 'part',
            'title' => 'Produit Démo Invisible',
            'slug' => 'produit-demo-invisible',
            'condition' => 'neuf',
            'price' => 15000,
            'stock_quantity' => 5,
            'country_code' => 'CM',
            'is_published' => true,
        ]);

        $realProduct = \App\Models\Product::withoutTenantScope()->create([
            'tenant_id' => $realTenant->id,
            'category_id' => $category->id,
            'listing_type' => 'part',
            'title' => 'Disque Frein Pro Visible',
            'slug' => 'disque-frein-pro-visible',
            'condition' => 'neuf',
            'price' => 35000,
            'stock_quantity' => 4,
            'country_code' => 'CM',
            'is_published' => true,
        ]);

        // 2. La démo est exclue de Tenant::withoutDemo(), de la vitrine publique, de SOS et du Marketplace
        $this->assertFalse(Tenant::withoutDemo()->where('id', $demoTenant->id)->exists());
        $this->assertTrue(Tenant::withoutDemo()->where('id', $realTenant->id)->exists());

        $this->get('/garage/'.Tenant::DEMO_SLUG)->assertNotFound();
        $this->get("/marketplace/produit/{$demoProduct->slug}")->assertNotFound();
        $this->get('/marketplace')->assertOk()->assertDontSee('Produit Démo Invisible')->assertSee('Disque Frein Pro Visible');

        $nearbyBefore = $this->getJson('/sos-depannage/proximite?lat=4.0511&lon=9.7679&radius_km=50')
            ->assertOk()
            ->json('establishments');
        $nearbySlugsBefore = collect($nearbyBefore)->pluck('slug')->all();
        $this->assertNotContains(Tenant::DEMO_SLUG, $nearbySlugsBefore);
        $this->assertContains('garage-suspendable', $nearbySlugsBefore);

        // 3. Suspension du vrai garage (sans suppression !)
        $realTenant->update(['status' => Tenant::STATUS_SUSPENDED]);
        $this->assertDatabaseHas('tenants', ['id' => $realTenant->id, 'status' => Tenant::STATUS_SUSPENDED, 'deleted_at' => null]);

        // Vitrine publique + SOS + Marketplace doivent immédiatement masquer le garage suspendu
        $this->get('/garage/garage-suspendable')->assertNotFound();
        $this->get("/marketplace/produit/{$realProduct->slug}")->assertNotFound();
        $this->get('/marketplace')->assertOk()->assertDontSee('Disque Frein Pro Visible');

        $nearbyAfter = $this->getJson('/sos-depannage/proximite?lat=4.0511&lon=9.7679&radius_km=50')
            ->assertOk()
            ->json('establishments');
        $this->assertNotContains('garage-suspendable', collect($nearbyAfter)->pluck('slug')->all());

        // 4. Aucun compte pro (patron ni sous-compte) ne peut se connecter, avec message d'erreur clair
        $this->post('/connexion', [
            'email' => $owner->email,
            'password' => 'SecretPass123!',
        ])->assertRedirect()->assertSessionHasErrors('email');
        $this->assertStringContainsString('suspendu', (string) session('errors')->first('email'));
        $this->assertGuest('web');

        $this->post('/connexion', [
            'email' => $staff->email,
            'password' => 'SecretPass123!',
        ])->assertRedirect()->assertSessionHasErrors('email');
        $this->assertStringContainsString('suspendu', (string) session('errors')->first('email'));
        $this->assertGuest('web');
    }

    public function test_admin_tenant_history_page_csv_export_suspend_and_ambassador_default_note(): void
    {
        $admin = \App\Models\Admin::create([
            'name' => 'Super Admin Test',
            'email' => 'superadmin-history@example.com',
            'role' => \App\Models\Admin::ROLE_SUPER_ADMIN,
            'password' => \Illuminate\Support\Facades\Hash::make('AdminPass123!'),
            'is_active' => true,
        ]);

        $tenant = Tenant::create([
            'name' => 'Garage Historique Pro',
            'slug' => 'garage-historique-pro',
            'email' => 'historique@example.com',
            'city' => 'Yaoundé',
            'status' => Tenant::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(25),
        ]);

        $agency = Agency::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Agence Bastos',
            'code' => 'AG01',
            'is_main' => true,
            'is_active' => true,
        ]);

        $owner = User::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Jean Gérant',
            'email' => 'jean-gerant@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'is_active' => true,
        ]);

        \App\Models\AuditLog::record(
            action: 'auth.login_success',
            subject: $owner,
            actor: $owner,
            tenantId: $tenant->id
        );

        \App\Models\Customer::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Client Historique Test',
            'phone' => '699112233',
            'type' => 'particulier',
            'city' => 'Yaoundé',
        ]);

        $cat = \App\Models\Category::create([
            'tenant_id' => null,
            'name' => 'Moteur Test Hist',
            'slug' => 'moteur-test-hist',
            'is_active' => true,
        ]);

        \App\Models\Product::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'category_id' => $cat->id,
            'listing_type' => 'vehicle',
            'title' => 'Toyota Corolla 2021 Historique',
            'slug' => 'toyota-corolla-2021-historique',
            'condition' => 'occasion',
            'price' => 8500000,
            'stock_quantity' => 1,
            'country_code' => 'CM',
            'is_published' => true,
        ]);

        \App\Models\Expense::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'created_by' => $owner->id,
            'category' => 'outillage',
            'description' => 'Achat clé dynamométrique',
            'amount' => 45000,
            'expense_date' => now()->toDateString(),
        ]);

        // 1. Invité bloqué
        $this->get("/admin/garages/{$tenant->id}/historique")
            ->assertRedirect('/admin/login');

        // 2. Super-Admin voit la page historique + KPI + événements + bouton Actualiser
        $this->actingAs($admin, 'admin')
            ->get("/admin/garages/{$tenant->id}/historique")
            ->assertOk()
            ->assertSee('Garage Historique Pro')
            ->assertSee('Actualiser')
            ->assertSee('Client Historique Test')
            ->assertSee('Toyota Corolla 2021 Historique')
            ->assertSee('Achat clé dynamométrique')
            ->assertSee('Connexion réussie');

        // 3. Onglet Équipe du garage
        $this->actingAs($admin, 'admin')
            ->get("/admin/garages/{$tenant->id}/historique?tab=team")
            ->assertOk()
            ->assertSee('Jean Gérant')
            ->assertSee('jean-gerant@example.com');

        // 4. Export CSV
        $csvRes = $this->actingAs($admin, 'admin')
            ->get("/admin/garages/{$tenant->id}/historique/export");
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));

        // 5. Suspendre / Réactiver depuis la page historique
        $this->actingAs($admin, 'admin')
            ->post("/admin/garages/{$tenant->id}/historique/toggle-suspend")
            ->assertRedirect("/admin/garages/{$tenant->id}/historique");
        $tenant->refresh();
        $this->assertSame(Tenant::STATUS_SUSPENDED, $tenant->status);

        $this->actingAs($admin, 'admin')
            ->post("/admin/garages/{$tenant->id}/historique/toggle-suspend")
            ->assertRedirect("/admin/garages/{$tenant->id}/historique");
        $tenant->refresh();
        $this->assertSame(Tenant::STATUS_ACTIVE, $tenant->status);

        // 6. Modale Jours / Ambassadeur pré-remplit une note par défaut si vide
        $this->actingAs($admin, 'admin');
        $component = new \App\Livewire\Admin\PlatformDashboard();
        $component->openAmbassadorModal($tenant->id);
        $this->assertNotEmpty($component->ambassadorNote);
        $this->assertStringContainsString('MboaCar', $component->ambassadorNote);
    }

    public function test_seo_opengraph_sitemap_image_optimizer_and_dashboard_onboarding(): void
    {
        \Illuminate\Support\Facades\Cache::forget('mboacar_sitemap_xml_v1');

        $demoTenant = Tenant::create([
            'name' => 'Garage Démo Sitemap',
            'slug' => Tenant::DEMO_SLUG,
            'email' => 'demo-sitemap@example.com',
            'city' => 'Douala',
            'b2b_directory_visible' => true,
            'status' => Tenant::STATUS_TRIALING,
            'trial_ends_at' => now()->addDays(7),
        ]);

        $suspendedTenant = Tenant::create([
            'name' => 'Garage Suspendu Sitemap',
            'slug' => 'garage-suspendu-sitemap',
            'email' => 'susp-sitemap@example.com',
            'city' => 'Douala',
            'b2b_directory_visible' => true,
            'status' => Tenant::STATUS_SUSPENDED,
        ]);

        $publicTenant = Tenant::create([
            'name' => 'Garage Excellence SEO',
            'slug' => 'garage-excellence-seo',
            'email' => 'seo@example.com',
            'city' => 'Douala',
            'phone' => '+237699001122',
            'b2b_directory_visible' => true,
            'sos_enabled' => true,
            'status' => Tenant::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $agency = Agency::withoutTenantScope()->create([
            'tenant_id' => $publicTenant->id,
            'name' => 'Agence SEO',
            'code' => 'AG01',
            'is_main' => true,
            'is_active' => true,
        ]);

        $owner = User::withoutTenantScope()->create([
            'tenant_id' => $publicTenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Gérant SEO',
            'email' => 'gerant-seo@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'is_active' => true,
        ]);

        $cat = \App\Models\Category::create([
            'tenant_id' => null,
            'name' => 'Véhicules SEO',
            'slug' => 'vehicules-seo',
            'is_active' => true,
        ]);

        $product = \App\Models\Product::withoutTenantScope()->create([
            'tenant_id' => $publicTenant->id,
            'category_id' => $cat->id,
            'listing_type' => 'vehicle',
            'title' => 'Hyundai Tucson 2022 Automatique',
            'slug' => 'hyundai-tucson-2022-automatique',
            'condition' => 'occasion',
            'price' => 14500000,
            'stock_quantity' => 1,
            'country_code' => 'CM',
            'is_published' => true,
            'vehicle_specs' => ['year' => 2022, 'mileage' => 38000, 'fuel' => 'essence', 'transmission' => 'automatique', 'city' => 'Douala'],
        ]);

        // 1. OpenGraph dynamique sur fiche véhicule & vitrine garage
        $this->get("/marketplace/produit/{$product->slug}")
            ->assertOk()
            ->assertSee('og:title', false)
            ->assertSee('Hyundai Tucson 2022 Automatique', false)
            ->assertSee('14 500 000 FCFA', false);

        $this->get('/garage/garage-excellence-seo')
            ->assertOk()
            ->assertSee('og:title', false)
            ->assertSee('Garage Excellence SEO', false)
            ->assertSee('business.business', false);

        // 2. Sitemap XML automatique (inclut public, exclut démo et suspendu)
        $sitemap = $this->get('/sitemap.xml')
            ->assertOk();
        $this->assertStringContainsString('application/xml', (string) $sitemap->headers->get('Content-Type'));
        $sitemap->assertSee('/garage/garage-excellence-seo', false)
            ->assertSee('/marketplace/produit/hyundai-tucson-2022-automatique', false)
            ->assertDontSee(Tenant::DEMO_SLUG, false)
            ->assertDontSee('garage-suspendu-sitemap', false);

        // 3. ImageOptimizerService redimensionne et compresse une grande image proprement
        \Illuminate\Support\Facades\Storage::fake('public');
        $fakeUpload = \Illuminate\Http\UploadedFile::fake()->image('big-car.jpg', 2200, 1200);
        $storedPath = app(\App\Services\ImageOptimizerService::class)
            ->storeOptimized($fakeUpload, 'test-optimized', 'public', 1400, 80);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($storedPath);

        if (function_exists('getimagesizefromstring')) {
            $bytes = \Illuminate\Support\Facades\Storage::disk('public')->get($storedPath);
            $dims = getimagesizefromstring($bytes);
            $this->assertNotFalse($dims);
            $this->assertLessThanOrEqual(1400, $dims[0]);
            $this->assertLessThanOrEqual(1400, $dims[1]);
        }

        // 4. Checklist Bien démarrer sur le Dashboard pro
        $base = "http://{$publicTenant->slug}.".config('garagepro.tenant_base_domain', 'garagepro.app');
        $this->actingAs($owner, 'web')
            ->get("{$base}/tableau-de-bord")
            ->assertOk()
            ->assertSee('onboarding', false);
    }

    public function test_garage_marketplace_showcase_vehicle_filters_and_admin_inactive_filter(): void
    {
        $tenant = Tenant::create([
            'name' => 'Auto Parc Douala',
            'slug' => 'auto-parc-douala',
            'email' => 'autoparc@example.com',
            'city' => 'Douala',
            'phone' => '+237699445566',
            'b2b_directory_visible' => true,
            'status' => Tenant::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $cat = \App\Models\Category::create([
            'tenant_id' => null,
            'name' => 'Véhicules Parc Test',
            'slug' => 'vehicules-parc-test',
            'is_active' => true,
        ]);

        \App\Models\Product::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'category_id' => $cat->id,
            'listing_type' => 'vehicle',
            'title' => 'Toyota Land Cruiser Diesel Auto',
            'slug' => 'toyota-land-cruiser-diesel-auto',
            'vehicle_brand' => 'Toyota',
            'vehicle_model' => 'Land Cruiser',
            'condition' => 'occasion',
            'price' => 18000000,
            'stock_quantity' => 1,
            'country_code' => 'CM',
            'is_published' => true,
            'vehicle_specs' => ['year' => 2021, 'mileage' => 45000, 'fuel' => 'diesel', 'transmission' => 'automatique', 'city' => 'Douala'],
        ]);

        \App\Models\Product::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'category_id' => $cat->id,
            'listing_type' => 'vehicle',
            'title' => 'Suzuki Swift Essence Manuelle',
            'slug' => 'suzuki-swift-essence-manuelle',
            'vehicle_brand' => 'Suzuki',
            'vehicle_model' => 'Swift',
            'condition' => 'occasion',
            'price' => 4500000,
            'stock_quantity' => 1,
            'country_code' => 'CM',
            'is_published' => true,
            'vehicle_specs' => ['year' => 2019, 'mileage' => 60000, 'fuel' => 'essence', 'transmission' => 'manuelle', 'city' => 'Yaoundé'],
        ]);

        // 1. La vitrine /garage/{slug} expose les véhicules & pièces publiés du pro
        $this->get('/garage/auto-parc-douala')
            ->assertOk()
            ->assertSee('marketplaceProducts', false)
            ->assertSee('Toyota Land Cruiser Diesel Auto', false)
            ->assertSee('Suzuki Swift Essence Manuelle', false);

        // 2. Filtres avancés Voitures sur /marketplace (budget max + boîte + carburant + ville)
        $this->get('/marketplace?listing_type=vehicle&max_price=6000000&fuel=essence&transmission=manuelle&city=Yaound')
            ->assertOk()
            ->assertSee('Suzuki Swift Essence Manuelle', false)
            ->assertDontSee('Toyota Land Cruiser Diesel Auto', false);

        // 3. Filtre Admin "À accompagner (inactifs 7j+)" sur /admin/garages
        $admin = \App\Models\Admin::create([
            'name' => 'Admin Activité',
            'email' => 'admin-activite@example.com',
            'role' => \App\Models\Admin::ROLE_SUPER_ADMIN,
            'password' => \Illuminate\Support\Facades\Hash::make('AdminPass123!'),
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/garages')
            ->assertOk()
            ->assertSee('Jamais connecté', false)
            ->assertSee('À accompagner', false);
    }

    public function test_pro_verified_badge_qr_print_flyers_and_marketplace_lead_capture(): void
    {
        $tenant = Tenant::create([
            'name' => 'Garage Vérifié QR',
            'slug' => 'garage-verifie-qr',
            'email' => 'verifie-qr@example.com',
            'city' => 'Douala',
            'phone' => '+237699778899',
            'phone_verified_at' => now(),
            'latitude' => 4.0511,
            'longitude' => 9.7679,
            'showcase_photos' => ['garages/demo.jpg'],
            'b2b_directory_visible' => true,
            'status' => Tenant::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $agency = Agency::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Agence QR',
            'code' => 'AG01',
            'is_main' => true,
            'is_active' => true,
        ]);

        $owner = User::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Gérant QR',
            'email' => 'gerant-qr@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'is_active' => true,
        ]);

        app(\App\Services\TenantRoleService::class)->provisionForTenant($tenant);
        setPermissionsTeamId($tenant->id);
        $owner->assignRole('gerant');

        $cat = \App\Models\Category::create([
            'tenant_id' => null,
            'name' => 'Voitures QR Test',
            'slug' => 'voitures-qr-test',
            'is_active' => true,
        ]);

        $vehicle = \App\Models\Product::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'category_id' => $cat->id,
            'listing_type' => 'vehicle',
            'title' => 'Mercedes C300 2020 QR',
            'slug' => 'mercedes-c300-2020-qr',
            'vehicle_brand' => 'Mercedes',
            'vehicle_model' => 'C300',
            'condition' => 'occasion',
            'price' => 16500000,
            'stock_quantity' => 1,
            'country_code' => 'CM',
            'is_published' => true,
            'vehicle_specs' => ['year' => 2020, 'mileage' => 52000, 'fuel' => 'essence', 'transmission' => 'automatique', 'city' => 'Douala', 'negotiable' => true, 'papers_ok' => true],
        ]);

        // 1. Badge Pro Vérifié MboaCar actif sur le modèle, la vitrine et la fiche produit
        $this->assertTrue($tenant->isVerifiedPro());
        $this->get('/garage/garage-verifie-qr')
            ->assertOk()
            ->assertSee('"is_verified_pro":true', false);
        $this->get('/marketplace/produit/mercedes-c300-2020-qr')
            ->assertOk()
            ->assertSee('"is_verified_pro":true', false);

        // 2. Affiche QR Code comptoir garage + Fiche pare-brise A4 voiture (QR généré localement via qrcode)
        $base = "http://{$tenant->slug}.".config('garagepro.tenant_base_domain', 'garagepro.app');
        $this->actingAs($owner, 'web')
            ->get("{$base}/parametres-espace/affiche-qr")
            ->assertOk()
            ->assertSee('GarageQrPoster', false)
            ->assertSee('garage-verifie-qr', false);

        $this->actingAs($owner, 'web')
            ->get("{$base}/marketplace-gestion/produits/{$vehicle->id}/fiche-pare-brise")
            ->assertOk()
            ->assertSee('VehicleWindshield', false)
            ->assertSee('Mercedes C300 2020 QR', false)
            ->assertSee('16500000', false);

        // 3. Capture de leads acheteurs (Pièce ou Voiture introuvable)
        $this->post('/marketplace/demande-recherche', [
            'lead_type' => 'vehicle',
            'query_text' => 'Toyota Prado TXL 2021 Diesel',
            'buyer_name' => 'Alain Acheteur',
            'buyer_phone' => '+237690112233',
            'city' => 'Douala',
            'budget' => '25 000 000 FCFA',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('platform_messages', [
            'sender_name' => 'Alain Acheteur (Lead Marketplace)',
            'recipient_type' => \App\Models\PlatformMessage::TYPE_ADMIN,
        ]);
    }

    public function test_super_admin_secure_database_backup_download_and_artisan_command(): void
    {
        $superAdmin = \App\Models\Admin::create([
            'name' => 'Super Admin Backup',
            'email' => 'superadmin-backup@example.com',
            'role' => \App\Models\Admin::ROLE_SUPER_ADMIN,
            'password' => \Illuminate\Support\Facades\Hash::make('AdminPass123!'),
            'is_active' => true,
        ]);

        $moderator = \App\Models\Admin::create([
            'name' => 'Modérateur Backup',
            'email' => 'moderator-backup@example.com',
            'role' => \App\Models\Admin::ROLE_MODERATOR,
            'password' => \Illuminate\Support\Facades\Hash::make('AdminPass123!'),
            'is_active' => true,
        ]);

        // 1. Invité bloqué
        $this->post('/admin/securite/backup-bdd')->assertRedirect('/admin/login');

        // 2. Non Super-Admin (modérateur) bloqué (403)
        $this->actingAs($moderator, 'admin')
            ->post('/admin/securite/backup-bdd')
            ->assertForbidden();

        // 3. Super-Admin voit la carte dans /admin/securite et télécharge un .sql.gz valide + AuditLog
        $this->actingAs($superAdmin, 'admin')
            ->get('/admin/securite')
            ->assertOk()
            ->assertSee('Sauvegarde sécurisée de la base de données', false);

        $response = $this->actingAs($superAdmin, 'admin')
            ->post('/admin/securite/backup-bdd');
        $response->assertOk();
        $this->assertStringContainsString('application/gzip', (string) $response->headers->get('Content-Type'));

        $gzBytes = $response->streamedContent();
        $decodedSql = gzdecode($gzBytes);
        $this->assertIsString($decodedSql);
        $this->assertStringContainsString('MboaCar Database Backup', $decodedSql);
        $this->assertStringContainsString('tenants', $decodedSql);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.database_backup_downloaded',
            'actor_id' => $superAdmin->id,
        ]);

        // 4. Commande Artisan mboacar:backup-db écrit une archive hors webroot avec rotation
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->artisan('mboacar:backup-db', ['--keep' => 14])
            ->assertExitCode(0);
        $files = \Illuminate\Support\Facades\Storage::disk('local')->files('backups');
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.sql.gz', $files[0]);
    }

    public function test_pwa_manifest_starts_at_root_and_main_domain_dashboard_redirects_cleanly(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertIsArray($manifest);
        $this->assertSame('/', $manifest['start_url'] ?? null);

        // Un visiteur ouvrant une ancienne PWA pointant sur /tableau-de-bord (domaine principal) est redirigé vers / au lieu d'une 404
        $baseDomain = config('garagepro.tenant_base_domain', 'mboacar.com');
        $this->get("http://{$baseDomain}/tableau-de-bord")
            ->assertRedirect("http://{$baseDomain}");
    }

    public function test_professional_custom_sidebar_menu_permissions_create_update_and_enforce(): void
    {
        $tenant = Tenant::create([
            'name' => 'Garage Menus Custom',
            'slug' => 'garage-menus-custom',
            'email' => 'menus-custom@example.com',
            'city' => 'Douala',
            'status' => Tenant::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $agency = Agency::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Agence Principale',
            'code' => 'AG01',
            'is_main' => true,
            'is_active' => true,
        ]);

        $owner = User::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'default_agency_id' => $agency->id,
            'name' => 'Patron Menus',
            'email' => 'patron-menus@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'is_active' => true,
            'is_owner' => true,
        ]);

        app(\App\Services\TenantRoleService::class)->provisionForTenant($tenant);
        setPermissionsTeamId($tenant->id);
        $owner->assignRole('gerant');

        $base = "http://{$tenant->slug}.".config('garagepro.tenant_base_domain', 'garagepro.app');

        // 1. La page /professionnels expose le catalogue complet des menus de la sidebar
        $this->actingAs($owner, 'web')
            ->get("{$base}/professionnels")
            ->assertOk()
            ->assertSee('menuCatalog', false)
            ->assertSee('roleDefaultMenus', false);

        // 2. Création d'un professionnel avec uniquement Tableau de bord + Clients + Marketplace Produits
        $this->actingAs($owner, 'web')
            ->post("{$base}/professionnels", [
                'name' => 'Commercial Voitures',
                'email' => 'commercial-menus@example.com',
                'phone' => '699123456',
                'password' => 'SecretPass123!',
                'password_confirmation' => 'SecretPass123!',
                'role' => 'mecanicien',
                'agency_id' => $agency->id,
                'gender' => 'M',
                'marital_status' => 'celibataire',
                'base_salary' => 150000,
                'commission_rate' => 5,
                'has_custom_menus' => true,
                'allowed_menus' => ['dashboard', 'clients', 'marketplace_products'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $staff = User::withoutTenantScope()->where('email', 'commercial-menus@example.com')->firstOrFail();
        $this->assertSame(['dashboard', 'clients', 'marketplace_products'], $staff->allowed_menus);

        // 3. Le professionnel accède aux menus cochés (Clients, Marketplace Produits), mais est bloqué (403) sur Factures & RH
        $this->actingAs($staff, 'web')->get("{$base}/tableau-de-bord")->assertOk();
        $this->actingAs($staff, 'web')->get("{$base}/clients")->assertOk();
        $this->actingAs($staff, 'web')->get("{$base}/marketplace-gestion/produits")->assertOk();
        $this->actingAs($staff, 'web')->get("{$base}/factures")->assertForbidden();
        $this->actingAs($staff, 'web')->get("{$base}/rh")->assertForbidden();
        $this->actingAs($staff, 'web')->get("{$base}/comptabilite")->assertForbidden();

        // 4. Modification du professionnel : on coche Factures et on décoche Marketplace Produits
        $this->actingAs($owner, 'web')
            ->put("{$base}/professionnels/{$staff->id}", [
                'name' => 'Commercial Voitures',
                'email' => 'commercial-menus@example.com',
                'phone' => '699123456',
                'role' => 'mecanicien',
                'agency_id' => $agency->id,
                'gender' => 'M',
                'marital_status' => 'celibataire',
                'base_salary' => 160000,
                'commission_rate' => 5,
                'has_custom_menus' => true,
                'allowed_menus' => ['dashboard', 'clients', 'invoices'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $staff->refresh();
        $this->assertSame(['dashboard', 'clients', 'invoices'], $staff->allowed_menus);

        // Effet immédiat : Factures autorisé, Marketplace Produits désormais bloqué (403)
        $this->actingAs($staff, 'web')->get("{$base}/factures")->assertOk();
        $this->actingAs($staff, 'web')->get("{$base}/marketplace-gestion/produits")->assertForbidden();
    }

    public function test_garage_feedback_aged_balance_ca_extraction_optional_cni_and_agency_coded_repair_orders(): void
    {
        $tenant = Tenant::create([
            'name' => 'Garage Multi Agences',
            'slug' => 'garage-multi-agences',
            'email' => 'multi-agences@example.com',
            'city' => 'Yaoundé',
            'status' => Tenant::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $agencyYde = Agency::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Agence Yaoundé',
            'code' => 'YDE',
            'is_main' => true,
            'is_active' => true,
        ]);

        $agencyGar = Agency::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Agence Garoua',
            'code' => 'GAR',
            'is_main' => false,
            'is_active' => true,
        ]);

        $owner = User::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'default_agency_id' => $agencyYde->id,
            'name' => 'Patron Multi',
            'email' => 'patron-multi@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'is_active' => true,
            'is_owner' => true,
        ]);

        app(\App\Services\TenantRoleService::class)->provisionForTenant($tenant);
        setPermissionsTeamId($tenant->id);
        $owner->assignRole('gerant');

        $base = "http://{$tenant->slug}.".config('garagepro.tenant_base_domain', 'garagepro.app');

        // 1. Création client SANS CNI, SANS sexe, SANS photo (désormais optionnels)
        $this->actingAs($owner, 'web')
            ->post("{$base}/clients", [
                'name' => 'Client Rapide Sans CNI',
                'phone' => '699554433',
                'type' => 'particulier',
                'city' => 'Yaoundé',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $customer = \App\Models\Customer::withoutTenantScope()->where('name', 'Client Rapide Sans CNI')->firstOrFail();

        $vehicle = \App\Models\Vehicle::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'license_plate' => 'CE 100 AA',
            'brand' => 'Toyota',
            'model' => 'Hilux',
            'vin' => 'JTDBR32E000111222',
            'mileage' => 50000,
        ]);

        // 2. Ouverture d'un OR sur Yaoundé (YDE) et sur Garoua (GAR) : numéros distincts + mise à jour véhicule
        $this->actingAs($owner, 'web')
            ->post("{$base}/ordres-reparation", [
                'agency_id' => $agencyYde->id,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'opened_at' => '2026-12-01',
                'vehicle_vin' => 'JTDBR32E000999888',
                'vehicle_license_plate' => 'CE 100 AB',
                'vehicle_mileage' => 62000,
                'vehicle_first_registration_date' => '2020-05-15',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($owner, 'web')
            ->post("{$base}/ordres-reparation", [
                'agency_id' => $agencyGar->id,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $year = now()->year;
        $this->assertDatabaseHas('repair_orders', [
            'tenant_id' => $tenant->id,
            'agency_id' => $agencyYde->id,
            'order_number' => "OR-YDE-{$year}-00001",
        ]);
        $this->assertDatabaseHas('repair_orders', [
            'tenant_id' => $tenant->id,
            'agency_id' => $agencyGar->id,
            'order_number' => "OR-GAR-{$year}-00001",
        ]);

        $vehicle->refresh();
        $this->assertSame('JTDBR32E000999888', $vehicle->vin);
        $this->assertSame('CE 100 AB', $vehicle->license_plate);
        $this->assertSame(62000, (int) $vehicle->mileage);

        // 3. Extraction CA par période / client + Balance Âgée + Export CSV
        \App\Models\Invoice::withoutTenantScope()->create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agencyYde->id,
            'customer_id' => $customer->id,
            'type' => \App\Models\Invoice::TYPE_INVOICE,
            'invoice_number' => 'FAC-2026-99001',
            'status' => \App\Models\Invoice::STATUS_ISSUED,
            'subtotal_ht' => 100000,
            'vat_amount' => 0,
            'total_ttc' => 100000,
            'paid_amount' => 30000,
            'issued_at' => now()->subDays(45),
        ]);

        $from = now()->startOfMonth()->toDateString();
        $to = now()->toDateString();

        $this->actingAs($owner, 'web')
            ->get("{$base}/rapports?from={$from}&to={$to}&customer_id={$customer->id}")
            ->assertOk()
            ->assertSee('FAC-2026-99001', false)
            ->assertSee('agedBalance', false);

        $csv = $this->actingAs($owner, 'web')
            ->get("{$base}/rapports/balance-agee/export?from={$from}&to={$to}&customer_id={$customer->id}");
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('FAC-2026-99001', $csv->streamedContent());
    }

    public function test_login_is_always_persistent_and_auto_disconnects_after_14_days_inactivity(): void
    {
        [$tenant, $owner] = $this->createGarageTeam();
        $base = 'http://garage-perm-pro.mboacar.com';

        // 1. Connexion sans envoyer remember=true -> remember_token + last_active_at renseignés automatiquement
        $this->post("{$base}/connexion", [
            'email' => $owner->email,
            'password' => 'Password123!',
        ])->assertRedirect("{$base}/tableau-de-bord");

        $owner->refresh();
        $this->assertNotNull($owner->remember_token);
        $this->assertNotNull($owner->last_active_at);
        $originalRemember = $owner->remember_token;

        // 2. Actif à J+13 (moins de 14 jours) -> reste connecté et last_active_at rafraîchi
        $owner->forceFill(['last_active_at' => now()->subDays(13)])->saveQuietly();
        $this->actingAs($owner, 'web')
            ->get("{$base}/tableau-de-bord")
            ->assertOk();

        $owner->refresh();
        $this->assertTrue($owner->last_active_at->greaterThan(now()->subMinute()));

        // 3. Inactif depuis plus de 14 jours (J+15) -> déconnexion automatique sans cron/job + rotation remember_token
        $owner->forceFill(['last_active_at' => now()->subDays(15)])->saveQuietly();
        $this->actingAs($owner, 'web')
            ->get("{$base}/tableau-de-bord")
            ->assertRedirect("{$base}/connexion")
            ->assertSessionHasErrors('email');

        $this->assertGuest('web');
        $this->assertNotSame($originalRemember, $owner->fresh()->remember_token);
    }

    public function test_or_optional_brand_customer_complaint_and_stock_lubrifiant_coefficient_and_or_billing(): void
    {
        [$tenant, $owner] = $this->createGarageTeam();
        $agency = \App\Models\Agency::withoutTenantScope()->where('tenant_id', $tenant->id)->firstOrFail();
        $base = 'http://garage-perm-pro.mboacar.com';

        $customer = \App\Models\Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'Client Atelier',
            'phone' => '+237699001122',
        ]);

        // 1. Création véhicule sans marque (facultatif)
        $this->actingAs($owner, 'web')
            ->post("{$base}/vehicules", [
                'customer_id' => $customer->id,
                'license_plate' => 'LT 999 ZZ',
                'brand' => '',
                'model' => 'Berline',
                'fuel_type' => 'essence',
                'transmission' => 'manuelle',
                'mileage' => 45000,
                'vin' => 'JTDBR32E000999999',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $vehicle = \App\Models\Vehicle::withoutTenantScope()->where('license_plate', 'LT 999 ZZ')->firstOrFail();
        $this->assertNull($vehicle->brand);

        // 2. Ouverture d'un OR avec marque saisie librement + ressenti client
        $this->actingAs($owner, 'web')
            ->post("{$base}/ordres-reparation", [
                'agency_id' => $agency->id,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'priority' => 'normale',
                'vehicle_brand' => 'Suzuki',
                'vehicle_vin' => 'JTDBR32E000999999',
                'customer_complaint' => 'Bruit suspect au freinage avant droit',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $order = \App\Models\RepairOrder::withoutTenantScope()->where('vehicle_id', $vehicle->id)->firstOrFail();
        $this->assertSame('Suzuki', $vehicle->fresh()->brand);
        $this->assertSame('Bruit suspect au freinage avant droit', $order->customer_complaint);

        // 3. Fournisseur sans email ni NIU/RCCM
        $this->actingAs($owner, 'web')
            ->post("{$base}/stock/fournisseurs", [
                'name' => 'Fournisseur Express',
                'phone' => '699445566',
                'email' => '',
                'tax_id' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // 4. Ajout pièce catégorie 'lubrifiant' avec coefficient utilisant une virgule ('1,25')
        $this->actingAs($owner, 'web')
            ->post("{$base}/stock/pieces", [
                'agency_id' => $agency->id,
                'sku' => 'LUB-5W30-5L',
                'name' => 'Huile Moteur 5W30',
                'category' => 'lubrifiant',
                'condition' => 'neuve',
                'quantity_on_hand' => 10,
                'min_threshold' => 2,
                'purchase_price' => 10000,
                'margin_coefficient' => '1,25',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $part = \App\Models\Part::withoutTenantScope()->where('sku', 'LUB-5W30-5L')->firstOrFail();
        $this->assertSame('lubrifiant', $part->category);
        $this->assertEquals(1.25, $part->margin_coefficient);
        $this->assertSame(12500, $part->selling_price);

        // 5. Sortie et facturation directe sur le numéro d'OR sans avoir besoin du client ni d'un mécanicien
        $this->actingAs($owner, 'web')
            ->post("{$base}/stock/pieces/{$part->id}/sortie", [
                'order_number' => $order->order_number,
                'quantity' => 2,
                'bill_to_order' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(8, $part->fresh()->quantity_on_hand);
        $this->assertSame(25000, $order->fresh()->subtotal_ht);

        // 6. Ouverture d'un OR sans véhicule, sans priorité et sans mécanicien (tous facultatifs)
        $this->actingAs($owner, 'web')
            ->post("{$base}/ordres-reparation", [
                'agency_id' => $agency->id,
                'customer_id' => $customer->id,
                'customer_complaint' => 'Client passe demain avec le véhicule',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $orNoVeh = \App\Models\RepairOrder::withoutTenantScope()
            ->where('customer_complaint', 'Client passe demain avec le véhicule')
            ->firstOrFail();
        $this->assertNull($orNoVeh->vehicle_id);
        $this->assertNull($orNoVeh->assigned_mechanic_id);
    }

    public function test_or_labor_lines_billing_code_third_party_payer_and_reception_to_or(): void
    {
        [$tenant, $owner] = $this->createGarageTeam();
        $agency = \App\Models\Agency::withoutTenantScope()->where('tenant_id', $tenant->id)->firstOrFail();
        $base = 'http://garage-perm-pro.mboacar.com';

        // 1. Client conducteur (Didace) + Société payeuse avec code de facturation (Max Service / 411-MAX01)
        $didace = \App\Models\Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'Didace',
            'phone' => '+237699111111',
        ]);
        $this->actingAs($owner, 'web')
            ->post("{$base}/clients", [
                'name' => 'Max Service',
                'billing_code' => '411-max01',
                'phone' => '699222222',
                'type' => 'entreprise',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $maxService = \App\Models\Customer::withoutTenantScope()->where('name', 'Max Service')->firstOrFail();
        $this->assertSame('411-MAX01', $maxService->billing_code);

        $vehicle = \App\Models\Vehicle::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $didace->id,
            'license_plate' => 'LT 555 MX',
            'brand' => 'Toyota',
            'model' => 'Hilux',
            'vin' => 'JTDBR32E000555555',
            'fuel_type' => 'diesel',
            'transmission' => 'manuelle',
            'mileage' => 60000,
        ]);

        // 2. Activer l'exigence de réception avant OR dans Paramètres Espace
        $settings = $tenant->settings ?? [];
        $settings['require_reception_before_or'] = true;
        $tenant->update(['settings' => $settings]);

        // Sans réception -> refusé
        $this->actingAs($owner, 'web')
            ->post("{$base}/ordres-reparation", [
                'agency_id' => $agency->id,
                'customer_id' => $didace->id,
                'vehicle_id' => $vehicle->id,
            ])
            ->assertSessionHasErrors('reception_id');

        // 3. Créer une réception puis générer l'OR depuis la réception
        $reception = \App\Models\VehicleReception::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $didace->id,
            'vehicle_id' => $vehicle->id,
            'received_by_user_id' => $owner->id,
            'visit_reason' => 'panne',
            'mileage_in' => 60000,
            'fuel_level' => 50,
            'received_at' => now(),
            'notes' => 'Alternateur défaillant',
        ]);

        $this->actingAs($owner, 'web')
            ->post("{$base}/receptions/{$reception->id}/generer-or")
            ->assertRedirect("{$base}/ordres-reparation")
            ->assertSessionHas('success');

        $order = \App\Models\RepairOrder::withoutTenantScope()->where('reception_id', $reception->id)->firstOrFail();

        // 4. Ajouter et supprimer une ligne de main-d'œuvre manuelle sur l'OR
        $this->actingAs($owner, 'web')
            ->post("{$base}/ordres-reparation/{$order->id}/main-doeuvre", [
                'description' => 'Montage alternateur',
                'quantity' => 1,
                'unit_price' => 20000,
            ])
            ->assertSessionHas('success');

        $this->assertSame(22000, $order->fresh()->subtotal_ht);
        $this->assertSame(2000, $order->fresh()->petite_fourniture_amount);
        $this->assertCount(1, $order->fresh()->labor_lines);

        // 5. Facturer l'OR de Didace en utilisant le code de facturation 411-MAX01 -> facture émise au nom de Max Service
        $this->actingAs($owner, 'web')
            ->post("{$base}/ordres-reparation/{$order->id}/facturer", [
                'billing_code' => '411-MAX01',
                'items' => [
                    ['type' => 'main_oeuvre', 'description' => 'Montage alternateur', 'quantity' => 1, 'unit_price' => 20000],
                ],
            ])
            ->assertSessionHas('success');

        $invoice = \App\Models\Invoice::withoutTenantScope()->where('repair_order_id', $order->id)->firstOrFail();
        $this->assertSame($maxService->id, $invoice->customer_id);
        $this->assertSame('411-MAX01', $invoice->billing_code);
        $this->assertSame($vehicle->id, $invoice->vehicle_id);

        // 6. Création client sans code -> généré automatiquement (411-XXXX) puis modifiable après création
        $this->actingAs($owner, 'web')
            ->post("{$base}/clients", [
                'name' => 'Client Auto Code',
                'phone' => '699333333',
                'type' => 'particulier',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $autoClient = \App\Models\Customer::withoutTenantScope()->where('name', 'Client Auto Code')->firstOrFail();
        $this->assertMatchesRegularExpression('/^411-\d{4}$/', (string) $autoClient->billing_code);

        $this->actingAs($owner, 'web')
            ->put("{$base}/clients/{$autoClient->id}", [
                'name' => 'Client Auto Code',
                'billing_code' => '411-CUSTOM',
                'phone' => '699333333',
                'type' => 'particulier',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('411-CUSTOM', $autoClient->fresh()->billing_code);
    }
}
