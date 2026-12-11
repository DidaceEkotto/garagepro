<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\CashRegisterClosure;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\Quote;
use App\Models\RepairOrder;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleInspection;
use App\Services\TenantContext;
use App\Services\TenantRoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GarageFeedbackLot123Test extends TestCase
{
    use RefreshDatabase;

    private function createTenantAndOwner(): array
    {
        $tenant = Tenant::create([
            'name' => 'VICHI Technologies Test',
            'slug' => 'vichi-test-' . uniqid(),
            'email' => 'vichi' . uniqid() . '@test.local',
            'status' => Tenant::STATUS_ACTIVE,
            'vat_rate' => 19.25,
        ]);

        app(TenantContext::class)->setTenant($tenant);
        app(TenantRoleService::class)->provisionForTenant($tenant);

        $agency = Agency::create([
            'tenant_id' => $tenant->id,
            'name' => 'Agence Yaoundé',
            'code' => 'YDE',
            'is_active' => true,
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'default_agency_id' => $agency->id,
            'is_owner' => true,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $owner->assignRole('gerant');

        return [$tenant, $agency, $owner];
    }

    public function test_customer_assurance_type_and_search_by_repair_order_number(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $this->actingAs($owner, 'web')->post('/clients', [
            'agency_id' => $agency->id,
            'type' => 'assurance',
            'name' => 'AXA Cameroun',
            'phone' => '699112233',
        ])->assertRedirect();

        $customer = Customer::where('tenant_id', $tenant->id)->where('name', 'AXA Cameroun')->firstOrFail();
        $this->assertSame('assurance', $customer->type);

        $ro = RepairOrder::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $customer->id,
            'order_number' => 'OR-YDE-2026-9999',
            'status' => RepairOrder::STATUS_IN_PROGRESS,
        ]);

        $this->actingAs($owner, 'web')
            ->get('/clients?search=OR-YDE-2026-9999')
            ->assertOk()
            ->assertSee('AXA Cameroun');
    }

    public function test_repair_order_pf_10_percent_tst_closure_reopen_and_locked_edits(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Landry Client',
            'phone' => '677001122',
        ]);

        $ro = RepairOrder::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $customer->id,
            'order_number' => 'OR-YDE-2026-0001',
            'status' => RepairOrder::STATUS_IN_PROGRESS,
            'customer_complaint' => 'Dépose et remplacement crémaillère',
        ]);

        // Add labor 100,000 => PF 10% = 10,000
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/main-doeuvre", [
                'description' => 'MO Mécanique',
                'quantity' => 1,
                'unit_price' => 100000,
            ])
            ->assertRedirect();

        // Add TST lump-sum 25,000
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/tst", [
                'description' => 'Réparation radiateur',
                'subcontractor_name' => 'Radiateur Express',
                'amount' => 25000,
            ])
            ->assertRedirect();

        $ro->refresh();
        $this->assertSame(10000, (int) $ro->petite_fourniture_amount);
        $this->assertSame(135000, (int) $ro->subtotal_ht);
        $this->assertCount(1, $ro->tst_lines);

        // Close OR
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/cloturer")
            ->assertRedirect();

        $ro->refresh();
        $this->assertSame(RepairOrder::STATUS_CLOSED, $ro->status);
        $this->assertNotNull($ro->closed_at);

        // Editing labor while closed is blocked
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/main-doeuvre", [
                'description' => 'MO Extra',
                'quantity' => 1,
                'unit_price' => 5000,
            ])
            ->assertSessionHas('error');

        // Reopen OR
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/reouvrir")
            ->assertRedirect();

        $ro->refresh();
        $this->assertSame(RepairOrder::STATUS_IN_PROGRESS, $ro->status);
    }

    public function test_invoice_credit_note_requires_reason_and_pdfs_render(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Didace Client',
            'phone' => '699556677',
        ]);
        $vehicle = Vehicle::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'license_plate' => 'CE-123-AA',
            'brand' => 'Toyota',
            'model' => 'RAV4',
        ]);
        $ro = RepairOrder::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'order_number' => 'OR-YDE-2026-0002',
            'status' => RepairOrder::STATUS_CLOSED,
            'customer_complaint' => 'Remplacement filtre à air et parallélisme',
        ]);

        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/facturer", [
                'type' => Invoice::TYPE_INVOICE,
                'items' => [
                    ['type' => 'piece', 'description' => 'Filtre à air', 'quantity' => 1, 'unit_price' => 15000],
                    ['type' => 'main_oeuvre', 'description' => 'MO Mec', 'quantity' => 1, 'unit_price' => 20000],
                    ['type' => 'petite_fourniture', 'description' => 'PF 10%', 'quantity' => 1, 'unit_price' => 2000],
                ],
            ])
            ->assertRedirect();

        $invoice = Invoice::where('tenant_id', $tenant->id)->firstOrFail();

        // Missing credit_note_reason fails validation
        $this->actingAs($owner, 'web')
            ->post("/factures/{$invoice->id}/avoir", [])
            ->assertSessionHasErrors('credit_note_reason');

        // Valid reason creates credit note
        $this->actingAs($owner, 'web')
            ->post("/factures/{$invoice->id}/avoir", [
                'credit_note_reason' => 'Erreur de facturation validée par le comptable',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('invoices', [
            'parent_invoice_id' => $invoice->id,
            'type' => Invoice::TYPE_CREDIT_NOTE,
            'credit_note_reason' => 'Erreur de facturation validée par le comptable',
        ]);

        // Invoice PDF renders cleanly
        $this->actingAs($owner, 'web')
            ->get("/factures/{$invoice->id}/pdf")
            ->assertOk();

        // Quote with label & availability_status + PDF
        $this->actingAs($owner, 'web')
            ->post('/devis', [
                'agency_id' => $agency->id,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'label' => 'Révision complète train avant',
                'items' => [
                    [
                        'type' => 'piece',
                        'urgency' => 'urgent',
                        'availability_status' => 'EC',
                        'description' => 'Crémaillère',
                        'quantity' => 1,
                        'unit_price' => 120000,
                    ],
                ],
            ])
            ->assertRedirect();

        $quote = Quote::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame('Révision complète train avant', $quote->label);
        $this->assertSame('EC', $quote->items()->first()->availability_status);

        $this->actingAs($owner, 'web')
            ->get("/devis/{$quote->id}/pdf")
            ->assertOk();
    }

    public function test_lot3_inspection_optional_vehicle_stock_external_sale_and_po_pdf(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Client Lot 3',
            'phone' => '699887766',
        ]);
        $ro = RepairOrder::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $customer->id,
            'order_number' => 'OR-YDE-2026-0003',
            'status' => RepairOrder::STATUS_IN_PROGRESS,
        ]);

        // Inspection without vehicle_id when repair_order_id is provided + PDF
        $this->actingAs($owner, 'web')
            ->post('/inspections', [
                'agency_id' => $agency->id,
                'repair_order_id' => $ro->id,
                'checklist' => [
                    ['category' => 'Freinage', 'item' => 'Plaquettes', 'state' => 'ok', 'note' => 'RAS'],
                ],
            ])
            ->assertRedirect();

        $inspection = VehicleInspection::where('tenant_id', $tenant->id)->firstOrFail();
        $this->actingAs($owner, 'web')
            ->get("/inspections/{$inspection->id}/pdf")
            ->assertOk();

        // Stock external counter sale without OR
        $part = Part::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'sku' => 'SKU-EXT-01',
            'name' => 'Bidon Huile 5W30',
            'category' => 'lubrifiant',
            'condition' => 'neuve',
            'quantity_on_hand' => 10,
            'min_threshold' => 2,
            'purchase_price' => 10000,
            'selling_price' => 15000,
        ]);

        $this->actingAs($owner, 'web')
            ->post("/stock/pieces/{$part->id}/sortie", [
                'external_sale' => true,
                'external_customer_name' => 'Client Passage',
                'quantity' => 2,
            ])
            ->assertRedirect();

        $this->assertSame(8, $part->fresh()->quantity_on_hand);
        $this->assertDatabaseHas('stock_movements', [
            'part_id' => $part->id,
            'type' => 'vente_externe',
            'reference' => 'VENTE-COMPTOIR',
        ]);

        // Purchase order with free-text supplier + PDF
        $this->actingAs($owner, 'web')
            ->post('/approvisionnement', [
                'agency_id' => $agency->id,
                'supplier_name' => 'Fournisseur Libre Akwa',
                'supplier_contact' => '699000111',
                'items' => [
                    ['description' => 'Filtres assortis', 'quantity_ordered' => 5, 'unit_cost' => 4000],
                ],
            ])
            ->assertRedirect();

        $po = PurchaseOrder::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame('Fournisseur Libre Akwa', $po->supplier_name);
        $this->assertStringStartsWith('BC-YDE-', $po->po_number);

        $this->actingAs($owner, 'web')
            ->get("/approvisionnement/{$po->id}/pdf")
            ->assertOk();
    }

    public function test_agency_auto_code_on_or_and_client_advance_in_reports(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        // Create second agency without code -> auto-generates AG02
        $this->actingAs($owner, 'web')
            ->post('/agences', [
                'name' => 'Agence Douala Akwa',
            ])
            ->assertRedirect();

        $agency2 = Agency::where('tenant_id', $tenant->id)->where('name', 'Agence Douala Akwa')->firstOrFail();
        $this->assertSame('AG02', $agency2->code);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency2->id,
            'name' => 'Client Avance',
            'billing_code' => '411-AV01',
            'phone' => '699111222',
        ]);

        // Create OR on agency2 -> OR-AG02-...
        $this->actingAs($owner, 'web')
            ->post('/ordres-reparation', [
                'agency_id' => $agency2->id,
                'customer_id' => $customer->id,
                'customer_complaint' => 'Révision moteur',
            ])
            ->assertRedirect();

        $ro = RepairOrder::where('tenant_id', $tenant->id)->where('agency_id', $agency2->id)->firstOrFail();
        $this->assertStringStartsWith('OR-AG02-', $ro->order_number);

        // Record client advance via /rapports/depenses
        $this->actingAs($owner, 'web')
            ->post('/rapports/depenses', [
                'agency_id' => $agency2->id,
                'category' => 'avance_client',
                'repair_order_id' => $ro->id,
                'description' => 'Avance sur travaux',
                'amount' => 50000,
                'expense_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('payments', [
            'tenant_id' => $tenant->id,
            'payable_type' => RepairOrder::class,
            'payable_id' => $ro->id,
            'amount' => 50000,
            'reference_code' => $ro->order_number,
        ]);
        $this->assertDatabaseCount('expenses', 0);

        // Invoicing the OR auto-deducts the 50,000 advance
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/facturer", [
                'type' => Invoice::TYPE_INVOICE,
                'items' => [
                    ['type' => 'main_oeuvre', 'description' => 'Révision', 'quantity' => 1, 'unit_price' => 100000],
                ],
            ])
            ->assertRedirect();

        $invoice = Invoice::where('repair_order_id', $ro->id)->firstOrFail();
        $this->assertSame(50000, (int) $invoice->deposit_deducted);
    }

    public function test_all_tenant_get_pages_render_without_relation_or_server_errors(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Smoke Client',
            'phone' => '699000999',
        ]);
        $vehicle = Vehicle::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'license_plate' => 'LT-999-ZZ',
            'brand' => 'Toyota',
            'model' => 'Hilux',
        ]);
        $ro = RepairOrder::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'order_number' => 'OR-YDE-2026-0777',
            'status' => RepairOrder::STATUS_IN_PROGRESS,
        ]);
        $part = Part::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'sku' => 'SKU-SMK-01',
            'name' => 'Filtre Smoke',
            'category' => 'piece',
            'condition' => 'neuve',
            'quantity_on_hand' => 5,
            'min_threshold' => 1,
            'purchase_price' => 5000,
            'selling_price' => 8000,
        ]);
        StockMovement::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'part_id' => $part->id,
            'repair_order_id' => $ro->id,
            'user_id' => $owner->id,
            'type' => 'sortie_or',
            'quantity' => -1,
            'unit_cost' => 5000,
            'reference' => $ro->order_number,
        ]);

        $routes = [
            '/tableau-de-bord',
            '/agences',
            '/clients',
            '/vehicules',
            '/receptions',
            '/rendez-vous',
            '/planning-atelier',
            '/rappels-entretien',
            '/inspections',
            '/ordres-reparation',
            '/devis',
            '/stock',
            '/approvisionnement',
            '/factures',
            '/rapports',
        ];

        foreach ($routes as $url) {
            $this->actingAs($owner, 'web')->get($url)->assertOk();
        }
    }

    public function test_repair_order_creates_or_reuses_vehicle_from_free_text_vin(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'VIN Client',
            'phone' => '699123456',
        ]);

        $this->actingAs($owner, 'web')
            ->post('/ordres-reparation', [
                'agency_id' => $agency->id,
                'customer_id' => $customer->id,
                'vehicle_vin' => 'jtdbr32e000999888',
                'vehicle_brand' => 'Toyota',
                'vehicle_license_plate' => 'lt-888-mc',
                'vehicle_mileage' => 92000,
                'customer_complaint' => 'Contrôle injection',
            ])
            ->assertRedirect();

        $vehicle = Vehicle::where('tenant_id', $tenant->id)
            ->where('vin', 'JTDBR32E000999888')
            ->firstOrFail();

        $this->assertSame($customer->id, $vehicle->customer_id);
        $this->assertSame('LT-888-MC', $vehicle->license_plate);

        $ro = RepairOrder::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertSame($vehicle->id, $ro->vehicle_id);
    }

    public function test_or_dedicated_show_page_add_part_by_sku_and_quote_without_urgency(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Show Page Client',
            'phone' => '699111333',
        ]);
        $vehicle = Vehicle::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'license_plate' => 'LT-777-SP',
            'brand' => 'Peugeot',
            'model' => '3008',
        ]);
        $ro = RepairOrder::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'order_number' => 'OR-YDE-2026-0888',
            'status' => RepairOrder::STATUS_IN_PROGRESS,
        ]);
        $part = Part::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'sku' => 'ALT-SKU-88',
            'name' => 'Alternateur Bosch',
            'category' => 'piece',
            'condition' => 'neuve',
            'quantity_on_hand' => 4,
            'min_threshold' => 1,
            'purchase_price' => 45000,
            'selling_price' => 65000,
        ]);

        // Dedicated OR Show page renders OK
        $this->actingAs($owner, 'web')
            ->get("/ordres-reparation/{$ro->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Tenant/RepairOrders/Show'));

        // Add part by SKU reference directly on the OR
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/pieces", [
                'sku' => 'alt-sku-88',
                'quantity' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(3, $part->fresh()->quantity_on_hand);
        $this->assertSame(65000, (int) $ro->fresh()->subtotal_ht);

        // Create quote without urgency field
        $this->actingAs($owner, 'web')
            ->post('/devis', [
                'agency_id' => $agency->id,
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'items' => [
                    [
                        'type' => 'piece',
                        'availability_status' => 'D',
                        'description' => 'Alternateur Bosch',
                        'quantity' => 1,
                        'unit_price' => 65000,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $quote = Quote::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertSame('urgent', $quote->items()->first()->urgency);
    }

    public function test_or_comptoir_type_accounting_cash_payment_cheque_aged_balance_and_credit_note_reopens_or(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Kamdem Joseph',
            'billing_code' => '411-KAM01',
            'phone' => '699445566',
        ]);

        // 1. Open daily cash register with added funds + origin
        $this->actingAs($owner, 'web')
            ->post('/caisse/ouvrir', [
                'agency_id' => $agency->id,
                'opening_float' => 50000,
                'added_funds' => 20000,
                'added_funds_origin' => 'Retrait banque direction',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cash_register_closures', [
            'agency_id' => $agency->id,
            'opening_float' => 70000,
            'added_funds' => 20000,
            'added_funds_origin' => 'Retrait banque direction',
        ]);

        // 1b. Second cash injection on an already-open register cumulates instead of overwriting
        $this->actingAs($owner, 'web')
            ->post('/caisse/ouvrir', [
                'agency_id' => $agency->id,
                'opening_float' => 70000,
                'added_funds' => 30000,
                'added_funds_origin' => 'Direction',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cash_register_closures', [
            'agency_id' => $agency->id,
            'opening_float' => 100000,
            'added_funds' => 50000,
            'added_funds_origin' => 'Retrait banque direction · Direction',
        ]);

        // 2. Create OR Comptoir (Vente externe sans véhicule)
        $this->actingAs($owner, 'web')
            ->post('/ordres-reparation', [
                'agency_id' => $agency->id,
                'order_type' => RepairOrder::TYPE_COMPTOIR,
                'customer_id' => $customer->id,
                'customer_complaint' => 'Vente externe démarreur',
            ])
            ->assertRedirect();

        $ro = RepairOrder::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertSame(RepairOrder::TYPE_COMPTOIR, $ro->order_type);
        $this->assertNull($ro->vehicle_id);

        // 3. Invoice the OR Comptoir (1,000,000 HT)
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/facturer", [
                'type' => Invoice::TYPE_INVOICE,
                'items' => [
                    ['type' => 'piece', 'description' => 'Démarreur neuf', 'quantity' => 1, 'unit_price' => 100000],
                ],
            ])
            ->assertRedirect();

        $invoice = Invoice::where('repair_order_id', $ro->id)->firstOrFail();

        // 4. Cheque payment without check_number / check_bank fails validation
        $this->actingAs($owner, 'web')
            ->post('/comptabilite/encaissement-or', [
                'repair_order_id' => $ro->id,
                'payment_date' => now()->toDateString(),
                'label' => 'Avance travaux',
                'payment_nature' => 'avance',
                'amount' => 40000,
                'payment_method' => 'cheque',
            ])
            ->assertSessionHasErrors(['check_number', 'check_bank']);

        // 5. Valid cheque payment credits client & updates invoice
        $this->actingAs($owner, 'web')
            ->post('/comptabilite/encaissement-or', [
                'repair_order_id' => $ro->id,
                'payment_date' => now()->toDateString(),
                'label' => 'Avance travaux',
                'payment_nature' => 'avance',
                'amount' => 40000,
                'payment_method' => 'cheque',
                'check_number' => 'CHQ-778899',
                'check_bank' => 'Afriland First Bank',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(40000, (int) $invoice->fresh()->paid_amount);
        $this->assertSame(Invoice::STATUS_PARTIAL, $invoice->fresh()->status);

        // Accounting page renders OK with agedCustomerBalance, liveCashSessions & recentCashPayments
        $this->actingAs($owner, 'web')
            ->get('/comptabilite')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Tenant/Accounting/Index')
                ->has('agedCustomerBalance', 1)
                ->where('agedCustomerBalance.0.billing_code', '411-KAM01')
                ->where('liveCashSessions.0.opening_float', 100000)
                ->where('liveCashSessions.0.expected_cash', 100000)
                ->has('recentCashPayments', 1)
                ->where('recentCashPayments.0.amount', 40000)
                ->where('recentCashPayments.0.check_number', 'CHQ-778899')
                ->where('recentCashPayments.0.check_bank', 'Afriland First Bank')
                ->where('recentCashPayments.0.billing_code', '411-KAM01')
            );

        // 6. Credit note by OR cancels invoice and reopens OR to en_cours
        $this->actingAs($owner, 'web')
            ->post('/comptabilite/avoir-or', [
                'repair_order_id' => $ro->id,
                'credit_note_reason' => 'Erreur de référence pièce à corriger',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(Invoice::STATUS_CANCELLED, $invoice->fresh()->status);
        $this->assertSame(RepairOrder::STATUS_IN_PROGRESS, $ro->fresh()->status);
        $this->assertDatabaseHas('invoices', [
            'parent_invoice_id' => $invoice->id,
            'type' => Invoice::TYPE_CREDIT_NOTE,
            'credit_note_reason' => 'Erreur de référence pièce à corriger',
        ]);
    }

    public function test_customer_deletion_blocks_linked_customer_with_custom_message_and_deletes_unlinked_customer(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $linkedCustomer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Client Rattaché',
            'phone' => '699112233',
        ]);

        $vehicle = Vehicle::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $linkedCustomer->id,
            'license_plate' => 'LT-999-CL',
            'brand' => 'Toyota',
            'model' => 'RAV4',
        ]);

        RepairOrder::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $linkedCustomer->id,
            'vehicle_id' => $vehicle->id,
            'order_number' => 'OR-DEL-2026-0001',
            'status' => RepairOrder::STATUS_IN_PROGRESS,
        ]);

        // 1. Linked customer cannot be deleted and returns a personalized error message
        $response = $this->actingAs($owner, 'web')
            ->delete("/clients/{$linkedCustomer->id}")
            ->assertRedirect()
            ->assertSessionHas('error');

        $errorMessage = (string) session('error');
        $this->assertStringContainsString('Suppression impossible', $errorMessage);
        $this->assertStringContainsString('1 véhicule(s)', $errorMessage);
        $this->assertStringContainsString('1 ordre(s) de réparation', $errorMessage);
        $this->assertNotSoftDeleted('customers', ['id' => $linkedCustomer->id]);

        // 2. Unlinked customer can be deleted cleanly
        $freeCustomer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Client Libre',
            'phone' => '699445577',
        ]);

        $this->actingAs($owner, 'web')
            ->delete("/clients/{$freeCustomer->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSoftDeleted('customers', ['id' => $freeCustomer->id]);
    }

    public function test_reception_owner_vs_billed_client_work_description_and_printable_pdfs(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $insurer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Zénith Assurance',
            'billing_code' => '411-ZEN01',
            'phone' => '699000111',
            'type' => 'assurance',
        ]);

        $vehicleOwner = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Camtel',
            'phone' => '699000222',
            'type' => 'entreprise',
        ]);

        $vehicle = Vehicle::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $vehicleOwner->id,
            'license_plate' => 'CE-237-CM',
            'brand' => 'Toyota',
            'model' => 'Hilux',
        ]);

        // 1. Create reception with billed client (Zénith) and distinct vehicle owner (Camtel)
        $this->actingAs($owner, 'web')
            ->post('/receptions', [
                'agency_id' => $agency->id,
                'customer_id' => $insurer->id,
                'owner_customer_id' => $vehicleOwner->id,
                'owner_name' => 'Camtel',
                'vehicle_id' => $vehicle->id,
                'visit_reason' => 'accident',
                'mileage_in' => 45000,
                'fuel_level' => 60,
                'notes' => 'Choc avant droit',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $reception = \App\Models\VehicleReception::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertSame($insurer->id, $reception->customer_id);
        $this->assertSame($vehicleOwner->id, $reception->owner_customer_id);
        $this->assertSame('Camtel', $reception->owner_name);

        // 2. Reception PDF is printable
        $this->actingAs($owner, 'web')
            ->get("/receptions/{$reception->id}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // 3. Generate OR from reception carries owner info
        $this->actingAs($owner, 'web')
            ->post("/receptions/{$reception->id}/generer-or")
            ->assertRedirect();

        $ro = RepairOrder::where('reception_id', $reception->id)->firstOrFail();
        $this->assertSame($insurer->id, $ro->customer_id);
        $this->assertSame($vehicleOwner->id, $ro->owner_customer_id);
        $this->assertSame('Camtel', $ro->owner_name);

        // 4. Update Libellé des travaux on OR
        $this->actingAs($owner, 'web')
            ->patch("/ordres-reparation/{$ro->id}/libelle-travaux", [
                'work_description' => 'Remplacement du pare-chocs, de la calandre, remise en état, préparation et mise en peinture.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            'Remplacement du pare-chocs, de la calandre, remise en état, préparation et mise en peinture.',
            $ro->fresh()->work_description
        );

        // 5. Close OR (unbilled) and print OR PDF
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/cloturer")
            ->assertRedirect();

        $this->assertSame(RepairOrder::STATUS_CLOSED, $ro->fresh()->status);

        $this->actingAs($owner, 'web')
            ->get("/ordres-reparation/{$ro->id}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_dashboard_billed_ca_kpi_and_active_orders_excludes_invoiced_orders(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Zénith Assurances',
            'phone' => '699111222',
        ]);

        $ro = RepairOrder::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $customer->id,
            'order_number' => 'OR-DASH-001',
            'status' => RepairOrder::STATUS_IN_PROGRESS,
        ]);

        // Advance payment of 200,000 FCFA
        Payment::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'payable_type' => RepairOrder::class,
            'payable_id' => $ro->id,
            'reference_code' => $ro->order_number,
            'idempotency_key' => 'idem-dash-1',
            'provider' => 'manual',
            'payment_method' => 'especes',
            'amount' => 200000,
            'currency' => 'XAF',
            'status' => Payment::STATUS_SUCCESS,
            'paid_at' => now(),
        ]);

        // Invoiced for 1,425,038 FCFA on the OR
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/facturer", [
                'type' => Invoice::TYPE_INVOICE,
                'vat_rate' => 0,
                'items' => [
                    ['type' => 'main_oeuvre', 'description' => 'Remise en état', 'quantity' => 1, 'unit_price' => 1425038],
                ],
            ])
            ->assertRedirect();

        $this->assertSame(RepairOrder::STATUS_DELIVERED, $ro->fresh()->status);

        $this->actingAs($owner, 'web')
            ->get('/tableau-de-bord')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('kpis.monthRevenue', 1425038)
                ->where('kpis.monthCollected', 200000)
                ->where('kpis.activeOrdersCount', 0)
            );
    }

    public function test_or_ast_lines_manual_zero_vat_auto_save_work_description_on_close_and_invoice(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Client Sans TVA',
            'phone' => '699334455',
        ]);

        $ro = RepairOrder::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'customer_id' => $customer->id,
            'order_number' => 'OR-AST-001',
            'status' => RepairOrder::STATUS_IN_PROGRESS,
            'customer_complaint' => 'Plainte initiale',
        ]);

        // Set manual VAT to 0% (override tenant 19.25%)
        $this->actingAs($owner, 'web')
            ->patch("/ordres-reparation/{$ro->id}/tva", ['vat_rate' => 0])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Add AST line (Achat Sur Place: 2 * 15000 = 30000)
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/ast", [
                'description' => 'Ingrédients peinture (forfait)',
                'quantity' => 2,
                'unit_price' => 15000,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fresh = $ro->fresh();
        $this->assertCount(1, $fresh->ast_lines);
        $this->assertSame(30000, (int) $fresh->subtotal_ht);
        $this->assertSame(0, (int) $fresh->vat_amount);
        $this->assertSame(30000, (int) $fresh->total_ttc);

        // Close OR passing unsaved work_description directly
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/cloturer", [
                'work_description' => 'Peinture pare-chocs + vernis',
                'vat_rate' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $closedRo = $ro->fresh();
        $this->assertSame(RepairOrder::STATUS_CLOSED, $closedRo->status);
        $this->assertSame('Peinture pare-chocs + vernis', $closedRo->work_description);

        // Invoice inherits 0% VAT, AST line, and work_description
        $this->actingAs($owner, 'web')
            ->post("/ordres-reparation/{$ro->id}/facturer", [
                'type' => Invoice::TYPE_INVOICE,
                'vat_rate' => 0,
                'items' => [
                    ['type' => 'achat_sur_place', 'description' => 'Ingrédients peinture (forfait)', 'quantity' => 2, 'unit_price' => 15000],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice = Invoice::where('repair_order_id', $ro->id)->latest('id')->firstOrFail();
        $this->assertSame(0.0, (float) $invoice->vat_rate);
        $this->assertSame(0, (int) $invoice->vat_amount);
        $this->assertSame(30000, (int) $invoice->total_ttc);
        $this->assertSame('Peinture pare-chocs + vernis', $invoice->label);
    }

    public function test_quote_supports_manual_zero_vat_ast_type_and_distinct_owner(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'name' => 'Zénith Assurances',
            'phone' => '699556677',
        ]);

        $vehicle = Vehicle::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'license_plate' => 'LT-101-QT',
            'brand' => 'Toyota',
            'model' => 'Prado',
        ]);

        $this->actingAs($owner, 'web')
            ->post('/devis', [
                'agency_id' => $agency->id,
                'customer_id' => $customer->id,
                'owner_name' => 'Camtel',
                'vehicle_id' => $vehicle->id,
                'vat_rate' => 0,
                'label' => 'Remise en état carrosserie',
                'items' => [
                    [
                        'type' => 'achat_sur_place',
                        'availability_status' => 'D',
                        'description' => 'Peinture métallisée complète',
                        'quantity' => 1,
                        'unit_price' => 120000,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $quote = Quote::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertSame('Camtel', $quote->owner_name);
        $this->assertSame(120000, (int) $quote->subtotal_ht);
        $this->assertSame(0, (int) $quote->vat_amount);
        $this->assertSame(120000, (int) $quote->total_ttc);
    }

    public function test_cash_register_supports_two_vacations_per_day_and_preserves_history(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();
        $today = now()->toDateString();

        // 1. Morning opening (7h30) with 100,000 FCFA
        $this->actingAs($owner, 'web')
            ->post('/caisse/ouvrir', [
                'agency_id' => $agency->id,
                'closure_date' => $today,
                'opening_float' => 100000,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // 2. Noon closure (12h00)
        $this->actingAs($owner, 'web')
            ->post('/caisse/cloture', [
                'agency_id' => $agency->id,
                'closure_date' => $today,
                'counted_cash' => 100000,
            ])
            ->assertRedirect();

        // 3. Reopen without flag is blocked; reopen with reopen=true succeeds
        $this->actingAs($owner, 'web')
            ->post('/caisse/ouvrir', [
                'agency_id' => $agency->id,
                'closure_date' => $today,
                'opening_float' => 100000,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($owner, 'web')
            ->post('/caisse/ouvrir', [
                'agency_id' => $agency->id,
                'closure_date' => $today,
                'opening_float' => 100000,
                'added_funds' => 25000,
                'added_funds_origin' => 'Apport après-midi',
                'reopen' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $closure = CashRegisterClosure::where('agency_id', $agency->id)->whereDate('closure_date', $today)->firstOrFail();
        $this->assertSame(CashRegisterClosure::STATUS_OPEN, $closure->status);
        $this->assertSame(1, (int) $closure->reopen_count);
        $this->assertCount(1, $closure->vacation_history);
        $this->assertSame(125000, (int) $closure->opening_float);

        // 4. Evening closure (17h00)
        $this->actingAs($owner, 'web')
            ->post('/caisse/cloture', [
                'agency_id' => $agency->id,
                'closure_date' => $today,
                'counted_cash' => 125000,
            ])
            ->assertRedirect();

        $this->assertSame(CashRegisterClosure::STATUS_CLOSED, $closure->fresh()->status);
    }

    public function test_stock_index_exposes_full_catalog_for_instant_price_and_availability_lookup(): void
    {
        [$tenant, $agency, $owner] = $this->createTenantAndOwner();

        Part::create([
            'tenant_id' => $tenant->id,
            'agency_id' => $agency->id,
            'sku' => 'REF-FILTRE-77',
            'name' => 'Filtre à huile Toyota',
            'category' => 'piece',
            'condition' => 'neuve',
            'quantity_on_hand' => 12,
            'min_threshold' => 2,
            'purchase_price' => 4000,
            'selling_price' => 7500,
        ]);

        $this->actingAs($owner, 'web')
            ->get('/stock')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Tenant/Inventory/Index')
                ->has('catalogParts', 1)
                ->where('catalogParts.0.sku', 'REF-FILTRE-77')
                ->where('catalogParts.0.selling_price', 7500)
                ->where('catalogParts.0.quantity_on_hand', 12)
            );
    }
}
