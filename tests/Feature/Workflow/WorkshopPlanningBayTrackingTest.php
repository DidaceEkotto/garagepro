<?php

namespace Tests\Feature\Workflow;

use App\Models\Agency;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\TenantRoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkshopPlanningBayTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_planning_has_pont_1_to_8_and_diagnostic_zones_and_tracks_mechanic_live(): void
    {
        config([
            'services.greenapi.url' => 'https://api.green-api.com',
            'services.greenapi.id_instance' => '123456',
            'services.greenapi.api_token_instance' => 'token-abc',
        ]);

        Http::fake([
            'https://api.green-api.com/*' => Http::response(['idMessage' => 'WA-MECH-1'], 200),
        ]);

        $tenant = Tenant::create([
            'name' => 'Garage Planning Pro',
            'slug' => 'garage-planning-pro',
            'type' => Tenant::TYPE_GARAGE,
            'email' => 'planning@mboacar.test',
            'phone' => '+237690000100',
            'status' => Tenant::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $agency = Agency::create([
            'tenant_id' => $tenant->id,
            'name' => 'Atelier Principal',
            'is_main' => true,
        ]);

        app(TenantRoleService::class)->provisionForTenant($tenant);
        setPermissionsTeamId($tenant->id);

        $owner = User::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Patron Garage',
            'email' => 'patron@planning.test',
            'password' => 'Password123!',
            'role' => 'gerant',
            'is_active' => true,
        ]);
        $owner->assignRole('gerant');

        $mechanic = User::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Moussa Mécanicien',
            'email' => 'moussa@planning.test',
            'phone' => '+237699112244',
            'password' => 'Password123!',
            'role' => 'mecanicien',
            'is_active' => true,
        ]);
        $mechanic->assignRole('mecanicien');

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'Jean Client',
            'phone' => '+237677000111',
            'type' => 'particulier',
        ]);

        $vehicle = Vehicle::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'license_plate' => 'LT-456-CD',
            'brand' => 'Toyota',
            'model' => 'Corolla',
        ]);

        $appointment = Appointment::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'channel' => 'telephone',
            'scheduled_at' => now()->setTime(10, 0),
            'duration_minutes' => 60,
            'status' => Appointment::STATUS_CONFIRMED,
            'reason' => 'entretien',
        ]);

        $baseUrl = 'http://garage-planning-pro.mboacar.com';

        // 1. /rendez-vous et /planning-atelier exposent Piste 1..6 et plusieurs Zone Diagnostic
        $this->actingAs($owner, 'web')
            ->get("{$baseUrl}/planning-atelier")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Tenant/Planning/Index')
                ->where('bays', fn ($bays) => collect($bays)->contains('Piste 1')
                    && collect($bays)->contains('Piste 6')
                    && collect($bays)->contains('Zone Diagnostic 1')
                    && collect($bays)->contains('Zone Diagnostic 3'))
            );

        // 2. Affectation de la Piste 6 au mécanicien -> alerte + WhatsApp + badge
        $this->actingAs($owner, 'web')
            ->patch("{$baseUrl}/planning-atelier/rdv/{$appointment->id}", [
                'bay_name' => 'Piste 6',
                'assigned_mechanic_id' => $mechanic->id,
            ])
            ->assertRedirect();

        $appointment->refresh();
        $this->assertSame('Piste 6', $appointment->bay_name);
        $this->assertSame($mechanic->id, $appointment->assigned_mechanic_id);
        $this->assertNotNull($appointment->mechanic_notified_at);
        $this->assertNull($appointment->mechanic_acknowledged_at);
        Http::assertSent(fn ($req) => str_contains((string) ($req['message'] ?? ''), 'Piste 6'));

        // 3. Le mécanicien voit son alerte sur live-badges et son poste sur /tableau-de-bord
        $this->actingAs($mechanic, 'web')
            ->getJson("{$baseUrl}/api/tenant/live-badges")
            ->assertOk()
            ->assertJsonPath('my_bay_alerts', 1);

        $this->actingAs($mechanic, 'web')
            ->get("{$baseUrl}/tableau-de-bord")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('mechanicWorkspace.unacknowledgedCount', 1)
                ->where('mechanicWorkspace.appointments.0.bay_name', 'Piste 6')
            );

        // 4. Le mécanicien démarre sur le pont avec une note -> visible par le propriétaire en direct
        $this->actingAs($mechanic, 'web')
            ->patch("{$baseUrl}/mon-poste/rdv/{$appointment->id}/progression", [
                'workshop_status' => 'sur_pont',
                'mechanic_note' => 'Vidange et contrôle freinage démarrés',
            ])
            ->assertRedirect();

        $appointment->refresh();
        $this->assertSame('sur_pont', $appointment->workshop_status);
        $this->assertNotNull($appointment->work_started_at);
        $this->assertNotNull($appointment->mechanic_acknowledged_at);

        $this->actingAs($owner, 'web')
            ->get("{$baseUrl}/planning-atelier")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('liveTracker.0.bay_name', 'Piste 6')
                ->where('liveTracker.0.workshop_status', 'sur_pont')
                ->where('liveTracker.0.mechanic_note', 'Vidange et contrôle freinage démarrés')
                ->where('liveTracker.0.acknowledged', true)
            );
    }
}
