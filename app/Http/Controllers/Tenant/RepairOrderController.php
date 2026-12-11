<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreRepairOrderRequest;
use App\Models\Agency;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTask;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleReception;
use App\Services\NumberSequenceService;
use App\Services\StockService;
use App\Services\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RepairOrderController extends Controller
{
    public function index(Request $request, TenantContext $tenantContext): Response
    {
        $this->authorize('viewAny', RepairOrder::class);

        $user = $request->user('web');
        $query = RepairOrder::with([
            'customer',
            'ownerCustomer:id,name,phone',
            'vehicle',
            'agency:id,name,code',
            'mechanic',
            'tasks',
            'invoices:id,repair_order_id,invoice_number,type,status,total_ttc,paid_amount,issued_at',
            'reception:id,customer_id,vehicle_id,visit_reason,mileage_in,created_at',
            'stockMovements' => fn ($q) => $q->where('type', 'sortie_or')->with('part:id,sku,name,category,selling_price'),
        ]);

        if (! $user->can('repair_orders.view') && $user->can('repair_orders.view_own')) {
            $query->where('assigned_mechanic_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->string('status'));
        }

        $orders = $query->latest()->paginate(20)->withQueryString();
        $orders->getCollection()->each->ensureTrackingToken();

        $tenant = $tenantContext->getTenant();
        $tenantSettings = $tenant?->settings ?? [];
        $closedUnbilledCount = RepairOrder::whereIn('status', [RepairOrder::STATUS_CLOSED, RepairOrder::STATUS_COMPLETED])
            ->whereDoesntHave('invoices', fn ($q) => $q->where('type', '!=', 'avoir')->where('status', '!=', 'annulee'))
            ->count();

        return Inertia::render('Tenant/RepairOrders/Index', [
            'repairOrders' => $orders,
            'statusFilter' => (string) $request->string('status', ''),
            'closedUnbilledCount' => $closedUnbilledCount,
            'vatRate' => (float) ($tenant?->vat_rate ?? 0),
            'agencies' => Agency::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'phone', 'billing_code']),
            'vehicles' => Vehicle::orderBy('license_plate')->get(['id', 'customer_id', 'license_plate', 'brand', 'model', 'vin', 'mileage', 'first_registration_date']),
            'receptions' => VehicleReception::with(['customer:id,name', 'vehicle:id,license_plate,brand,vin,mileage,first_registration_date'])
                ->latest('id')
                ->take(50)
                ->get(['id', 'agency_id', 'customer_id', 'vehicle_id', 'visit_reason', 'mileage_in', 'created_at']),
            'requireReceptionBeforeOr' => (bool) ($tenantSettings['require_reception_before_or'] ?? false),
            'mechanics' => User::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(RepairOrder $repairOrder, TenantContext $tenantContext): Response
    {
        $this->authorize('view', $repairOrder);

        $repairOrder->ensureTrackingToken();
        $repairOrder->load([
            'customer',
            'ownerCustomer:id,name,phone',
            'vehicle',
            'agency:id,name,code',
            'mechanic:id,name',
            'tasks',
            'invoices:id,repair_order_id,invoice_number,type,status,total_ttc,paid_amount,issued_at',
            'reception:id,customer_id,vehicle_id,visit_reason,mileage_in,created_at',
            'stockMovements' => fn ($q) => $q->where('type', 'sortie_or')->with('part:id,sku,name,category,selling_price'),
        ]);

        $tenant = $tenantContext->getTenant();
        $effectiveVatRate = $repairOrder->vat_rate !== null
            ? (float) $repairOrder->vat_rate
            : (float) ($tenant?->vat_rate ?? 0);

        return Inertia::render('Tenant/RepairOrders/Show', [
            'repairOrder' => $repairOrder,
            'vatRate' => $effectiveVatRate,
            'defaultTenantVatRate' => (float) ($tenant?->vat_rate ?? 0),
            'parts' => Part::where('quantity_on_hand', '>', 0)
                ->orderBy('name')
                ->get(['id', 'sku', 'name', 'category', 'selling_price', 'quantity_on_hand']),
            'mechanics' => User::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function pdf(RepairOrder $repairOrder, TenantContext $tenantContext): HttpResponse
    {
        $this->authorize('view', $repairOrder);

        $repairOrder->load([
            'customer',
            'ownerCustomer',
            'vehicle',
            'agency:id,name,code',
            'mechanic:id,name',
            'reception',
            'stockMovements' => fn ($q) => $q->where('type', 'sortie_or')->with('part:id,sku,name,category,selling_price'),
        ]);

        $tenant = $tenantContext->getTenant();
        $effectiveVatRate = $repairOrder->vat_rate !== null
            ? (float) $repairOrder->vat_rate
            : (float) ($tenant?->vat_rate ?? 0);

        $pdf = Pdf::loadView('pdf.repair_order', [
            'order' => $repairOrder,
            'tenant' => $tenant,
            'vatRate' => $effectiveVatRate,
        ]);

        return $pdf->stream("OR-{$repairOrder->order_number}.pdf");
    }

    public function updateWorkDescription(
        Request $request,
        RepairOrder $repairOrder,
        TenantContext $tenantContext
    ): RedirectResponse {
        $this->authorize('update', $repairOrder);

        if ($this->isOrderLocked($repairOrder)) {
            return back()->with('error', 'Cet OR est clôturé ou déjà facturé. Remettez-le en cours pour modifier le libellé des travaux.');
        }

        $validated = $request->validate([
            'work_description' => ['nullable', 'string', 'max:5000'],
        ]);

        if (Schema::hasColumn('repair_orders', 'work_description')) {
            $repairOrder->update([
                'work_description' => trim((string) ($validated['work_description'] ?? '')) ?: null,
            ]);
        }

        AuditLog::record('repair_order.work_description_updated', subject: $repairOrder, actor: $request->user('web'), tenantId: $tenantContext->id(), request: $request);

        return back()->with('success', 'Libellé des travaux enregistré.');
    }

    public function addPart(
        Request $request,
        RepairOrder $repairOrder,
        TenantContext $tenantContext,
        StockService $stockService
    ): RedirectResponse {
        $this->authorize('update', $repairOrder);

        if ($this->isOrderLocked($repairOrder)) {
            return back()->with('error', 'Cet OR est clôturé ou déjà facturé. Remettez-le en cours avant d\'ajouter des pièces.');
        }

        $tenantId = $tenantContext->id();
        $validated = $request->validate([
            'part_id' => ['nullable', 'integer', Rule::exists('parts', 'id')->where('tenant_id', $tenantId)],
            'sku' => ['nullable', 'string', 'max:60'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $part = null;
        if (! empty($validated['part_id'])) {
            $part = Part::find($validated['part_id']);
        } elseif (! empty($validated['sku'])) {
            $sku = strtoupper(trim((string) $validated['sku']));
            $part = Part::where('tenant_id', $tenantId)
                ->whereRaw('UPPER(sku) = ?', [$sku])
                ->first();
        }

        if (! $part) {
            return back()->withErrors([
                'sku' => 'Aucune pièce trouvée avec cette référence (SKU) dans votre stock.',
            ]);
        }

        if ($part->quantity_on_hand < (int) $validated['quantity']) {
            return back()->withErrors([
                'quantity' => "Stock insuffisant pour « {$part->name} » (disponible : {$part->quantity_on_hand}).",
            ]);
        }

        $stockService->issueToRepairOrder(
            $part,
            (int) $validated['quantity'],
            $repairOrder,
            $request->user('web'),
            false,
            null,
            true
        );

        $this->recalculateOrderTotals($repairOrder->fresh(), null, null, $tenantContext);

        return back()->with('success', "Pièce « {$part->name} » (×{$validated['quantity']}) ajoutée à l'OR {$repairOrder->order_number}.");
    }

    public function store(
        StoreRepairOrderRequest $request,
        TenantContext $tenantContext,
        NumberSequenceService $sequences
    ): RedirectResponse {
        $data = $request->validated();
        $tenantId = $tenantContext->id();
        $tenantSettings = $tenantContext->getTenant()?->settings ?? [];

        if (! empty($tenantSettings['require_reception_before_or']) && empty($data['reception_id'])) {
            return back()->withErrors([
                'reception_id' => 'Vous devez d\'abord réceptionner le véhicule dans Réceptions avant d\'ouvrir un Ordre de Réparation.',
            ]);
        }

        $order = DB::transaction(function () use ($data, $tenantId, $sequences) {
            $diagnosticAction = $data['diagnostic_action'] ?? null;
            $status = $diagnosticAction ? RepairOrder::STATUS_DIAGNOSTIC : RepairOrder::STATUS_PENDING;
            $diagnosticStartedAt = $diagnosticAction ? now() : null;
            $diagnosticEndedAt = $diagnosticAction === 'finish' ? now() : null;

            $agency = Agency::find($data['agency_id']);
            $agencyCode = trim((string) ($agency?->code ?? ''));
            if ($agencyCode === '' && $agency) {
                $agencyCode = 'AG'.str_pad((string) $agency->id, 2, '0', STR_PAD_LEFT);
            }

            // Met à jour la fiche véhicule avec les informations saisies à l'ouverture de l'OR
            $vehicle = ! empty($data['vehicle_id']) ? Vehicle::find($data['vehicle_id']) : null;
            if ($vehicle) {
                $vehUpdates = [];
                if (array_key_exists('vehicle_brand', $data)) {
                    $brandVal = trim((string) ($data['vehicle_brand'] ?? ''));
                    if ($brandVal !== '') {
                        $vehUpdates['brand'] = $brandVal;
                    }
                }
                if (! empty($data['vehicle_vin'])) {
                    $vehUpdates['vin'] = strtoupper(trim($data['vehicle_vin']));
                }
                if (! empty($data['vehicle_license_plate'])) {
                    $vehUpdates['license_plate'] = strtoupper(trim($data['vehicle_license_plate']));
                }
                if (isset($data['vehicle_mileage']) && $data['vehicle_mileage'] !== null && $data['vehicle_mileage'] !== '') {
                    $vehUpdates['mileage'] = (int) $data['vehicle_mileage'];
                }
                if (! empty($data['vehicle_first_registration_date'])) {
                    $vehUpdates['first_registration_date'] = $data['vehicle_first_registration_date'];
                }
                if (! empty($vehUpdates)) {
                    $vehicle->update($vehUpdates);
                }
            } elseif (! empty($data['vehicle_vin']) || ! empty($data['vehicle_license_plate'])) {
                $vinClean = ! empty($data['vehicle_vin']) ? strtoupper(trim((string) $data['vehicle_vin'])) : null;
                $plateClean = ! empty($data['vehicle_license_plate']) ? strtoupper(trim((string) $data['vehicle_license_plate'])) : null;

                $existingVehicle = $vinClean
                    ? Vehicle::where('tenant_id', $tenantId)->where('vin', $vinClean)->first()
                    : null;

                if ($existingVehicle) {
                    $vehicle = $existingVehicle;
                } else {
                    $vehicle = Vehicle::create([
                        'tenant_id' => $tenantId,
                        'customer_id' => $data['customer_id'],
                        'vin' => $vinClean,
                        'license_plate' => $plateClean ?: ($vinClean ?: 'SANS-IMMAT'),
                        'brand' => trim((string) ($data['vehicle_brand'] ?? '')) ?: 'Non précisée',
                        'model' => trim((string) ($data['vehicle_model'] ?? '')) ?: 'Non précisé',
                        'mileage' => (isset($data['vehicle_mileage']) && $data['vehicle_mileage'] !== null && $data['vehicle_mileage'] !== '') ? (int) $data['vehicle_mileage'] : null,
                        'first_registration_date' => ! empty($data['vehicle_first_registration_date']) ? $data['vehicle_first_registration_date'] : null,
                    ]);
                }
            }

            $orderType = $data['order_type'] ?? RepairOrder::TYPE_ATELIER;
            $extraPayload = [];
            if (Schema::hasColumn('repair_orders', 'owner_customer_id')) {
                $extraPayload['owner_customer_id'] = ! empty($data['owner_customer_id']) ? (int) $data['owner_customer_id'] : null;
            }
            if (Schema::hasColumn('repair_orders', 'owner_name')) {
                $ownerName = trim((string) ($data['owner_name'] ?? ''));
                if ($ownerName === '' && ! empty($data['owner_customer_id'])) {
                    $ownerName = (string) (Customer::where('id', (int) $data['owner_customer_id'])->value('name') ?? '');
                }
                $extraPayload['owner_name'] = $ownerName !== '' ? $ownerName : null;
            }
            if (Schema::hasColumn('repair_orders', 'work_description')) {
                $extraPayload['work_description'] = trim((string) ($data['work_description'] ?? '')) ?: null;
            }
            if (array_key_exists('vat_rate', $data) && $data['vat_rate'] !== null && Schema::hasColumn('repair_orders', 'vat_rate')) {
                $extraPayload['vat_rate'] = round((float) $data['vat_rate'], 2);
            }

            $order = RepairOrder::create([
                'agency_id' => $data['agency_id'],
                'customer_id' => $data['customer_id'],
                ...$extraPayload,
                'vehicle_id' => $orderType === RepairOrder::TYPE_COMPTOIR ? null : ($vehicle?->id ?? ($data['vehicle_id'] ?? null)),
                'reception_id' => $orderType === RepairOrder::TYPE_COMPTOIR ? null : ($data['reception_id'] ?? null),
                'assigned_mechanic_id' => $data['assigned_mechanic_id'] ?? null,
                'tenant_id' => $tenantId,
                'order_number' => $sequences->nextRepairOrderNumber($tenantId, $agencyCode),
                'order_type' => $orderType,
                'status' => $status,
                'priority' => $data['priority'] ?? 'normale',
                'customer_complaint' => $data['customer_complaint'] ?? null,
                'fault_codes' => ! empty($data['fault_codes']) ? $data['fault_codes'] : null,
                'diagnostic_notes' => $data['diagnostic_notes'] ?? null,
                'diagnostic_started_at' => $diagnosticStartedAt,
                'diagnostic_ended_at' => $diagnosticEndedAt,
            ]);

            if (! empty($data['opened_at'])) {
                $order->created_at = \Illuminate\Support\Carbon::parse($data['opened_at']);
                $order->saveQuietly();
            }

            foreach ($data['tasks'] ?? [] as $task) {
                RepairTask::create([
                    'tenant_id' => $tenantId,
                    'repair_order_id' => $order->id,
                    'title' => $task['title'],
                    'assigned_mechanic_id' => $task['assigned_mechanic_id'] ?? ($data['assigned_mechanic_id'] ?? null),
                    'bay_name' => $task['bay_name'] ?? null,
                    'estimated_minutes' => $task['estimated_minutes'],
                    'priority' => $task['priority'] ?? 'normale',
                    'status' => 'a_faire',
                ]);
            }

            return $order;
        });

        AuditLog::record('repair_order.created', subject: $order, actor: $request->user('web'), tenantId: $tenantId, request: $request);

        return back()->with('success', "Ordre de réparation {$order->order_number} créé.");
    }

    public function saveDiagnostic(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['start', 'finish'])],
            'diagnostic_checklist' => ['nullable', 'array'],
            'fault_codes' => ['nullable', 'array'],
            'diagnostic_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $updates = [
            'status' => RepairOrder::STATUS_DIAGNOSTIC,
            'diagnostic_checklist' => $validated['diagnostic_checklist'] ?? $repairOrder->diagnostic_checklist,
            'fault_codes' => $validated['fault_codes'] ?? $repairOrder->fault_codes,
            'diagnostic_notes' => $validated['diagnostic_notes'] ?? $repairOrder->diagnostic_notes,
        ];

        if ($validated['action'] === 'start' && $repairOrder->diagnostic_started_at === null) {
            $updates['diagnostic_started_at'] = now();
        }

        if ($validated['action'] === 'finish') {
            $updates['diagnostic_started_at'] = $repairOrder->diagnostic_started_at ?? now();
            $updates['diagnostic_ended_at'] = now();
        }

        $repairOrder->update($updates);

        return back()->with('success', 'Diagnostic enregistré.');
    }

    public function addTask(Request $request, RepairOrder $repairOrder, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'assigned_mechanic_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenantContext->id())],
            'bay_name' => ['nullable', 'string', 'max:60'],
            'subcontractor_name' => ['nullable', 'string', 'max:120'],
            'subcontractor_type' => ['nullable', Rule::in(['tolerie', 'peinture', 'electricite', 'rectification'])],
            'priority' => ['nullable', Rule::in(['normale', 'haute', 'urgente'])],
            'estimated_minutes' => ['required', 'integer', 'min:10', 'max:2400'],
            'scheduled_start_at' => ['nullable', 'date'],
            'scheduled_end_at' => ['nullable', 'date', 'after_or_equal:scheduled_start_at'],
        ]);

        RepairTask::create([
            ...$validated,
            'tenant_id' => $tenantContext->id(),
            'repair_order_id' => $repairOrder->id,
            'priority' => $validated['priority'] ?? 'normale',
            'status' => 'a_faire',
        ]);

        return back()->with('success', 'Tâche planifiée sur l\'ordre de réparation.');
    }

    public function addLaborLine(Request $request, RepairOrder $repairOrder, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        if ($this->isOrderLocked($repairOrder)) {
            return back()->with('error', 'Cet OR est clôturé ou déjà facturé. Remettez-le en cours avant de modifier la main-d\'œuvre.');
        }

        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_price' => ['required', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($repairOrder, $validated, $tenantContext): void {
            $locked = RepairOrder::where('id', $repairOrder->id)->lockForUpdate()->firstOrFail();
            $lines = is_array($locked->labor_lines) ? $locked->labor_lines : [];
            $lines[] = [
                'description' => trim($validated['description']),
                'quantity' => (int) $validated['quantity'],
                'unit_price' => (int) $validated['unit_price'],
                'total_price' => (int) $validated['quantity'] * (int) $validated['unit_price'],
            ];

            $this->recalculateOrderTotals($locked, $lines, null, $tenantContext);
        });

        return back()->with('success', 'Ligne de main-d\'œuvre ajoutée à l\'OR (PF 10% recalculée automatiquement).');
    }

    public function removeLaborLine(RepairOrder $repairOrder, int $index, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        if ($this->isOrderLocked($repairOrder)) {
            return back()->with('error', 'Cet OR est clôturé ou déjà facturé. Remettez-le en cours avant de modifier la main-d\'œuvre.');
        }

        DB::transaction(function () use ($repairOrder, $index, $tenantContext): void {
            $locked = RepairOrder::where('id', $repairOrder->id)->lockForUpdate()->firstOrFail();
            $lines = is_array($locked->labor_lines) ? array_values($locked->labor_lines) : [];
            if (array_key_exists($index, $lines)) {
                array_splice($lines, $index, 1);
            }

            $this->recalculateOrderTotals($locked, $lines, null, $tenantContext);
        });

        return back()->with('success', 'Ligne de main-d\'œuvre retirée.');
    }

    public function addTstLine(Request $request, RepairOrder $repairOrder, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        if ($this->isOrderLocked($repairOrder)) {
            return back()->with('error', 'Cet OR est clôturé ou déjà facturé. Remettez-le en cours avant de modifier les TST.');
        }

        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'subcontractor_name' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($repairOrder, $validated, $tenantContext): void {
            $locked = RepairOrder::where('id', $repairOrder->id)->lockForUpdate()->firstOrFail();
            $tstLines = is_array($locked->tst_lines) ? $locked->tst_lines : [];
            $tstLines[] = [
                'description' => trim($validated['description']),
                'subcontractor_name' => trim((string) ($validated['subcontractor_name'] ?? '')),
                'amount' => (int) $validated['amount'],
            ];

            $this->recalculateOrderTotals($locked, null, $tstLines, $tenantContext);
        });

        return back()->with('success', 'Travail sous-traité (TST) ajouté à l\'OR.');
    }

    public function removeTstLine(RepairOrder $repairOrder, int $index, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        if ($this->isOrderLocked($repairOrder)) {
            return back()->with('error', 'Cet OR est clôturé ou déjà facturé. Remettez-le en cours avant de modifier les TST.');
        }

        DB::transaction(function () use ($repairOrder, $index, $tenantContext): void {
            $locked = RepairOrder::where('id', $repairOrder->id)->lockForUpdate()->firstOrFail();
            $tstLines = is_array($locked->tst_lines) ? array_values($locked->tst_lines) : [];
            if (array_key_exists($index, $tstLines)) {
                array_splice($tstLines, $index, 1);
            }

            $this->recalculateOrderTotals($locked, null, $tstLines, $tenantContext);
        });

        return back()->with('success', 'Ligne TST retirée.');
    }

    public function addAstLine(Request $request, RepairOrder $repairOrder, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        if ($this->isOrderLocked($repairOrder)) {
            return back()->with('error', 'Cet OR est clôturé ou déjà facturé. Remettez-le en cours avant de modifier les achats sur place (AST).');
        }

        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_price' => ['required', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($repairOrder, $validated, $tenantContext): void {
            $locked = RepairOrder::where('id', $repairOrder->id)->lockForUpdate()->firstOrFail();
            $astLines = is_array($locked->ast_lines) ? $locked->ast_lines : [];
            $qty = (int) $validated['quantity'];
            $unitPrice = (int) $validated['unit_price'];
            $astLines[] = [
                'description' => trim($validated['description']),
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'total_price' => $qty * $unitPrice,
            ];

            $this->recalculateOrderTotals($locked, null, null, $tenantContext, $astLines);
        });

        return back()->with('success', 'Achat sur place (AST) ajouté à l\'OR.');
    }

    public function removeAstLine(RepairOrder $repairOrder, int $index, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        if ($this->isOrderLocked($repairOrder)) {
            return back()->with('error', 'Cet OR est clôturé ou déjà facturé. Remettez-le en cours avant de modifier les AST.');
        }

        DB::transaction(function () use ($repairOrder, $index, $tenantContext): void {
            $locked = RepairOrder::where('id', $repairOrder->id)->lockForUpdate()->firstOrFail();
            $astLines = is_array($locked->ast_lines) ? array_values($locked->ast_lines) : [];
            if (array_key_exists($index, $astLines)) {
                array_splice($astLines, $index, 1);
            }

            $this->recalculateOrderTotals($locked, null, null, $tenantContext, $astLines);
        });

        return back()->with('success', 'Ligne AST retirée.');
    }

    public function updateVatRate(Request $request, RepairOrder $repairOrder, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        if ($this->isOrderLocked($repairOrder)) {
            return back()->with('error', 'Cet OR est clôturé ou déjà facturé. Remettez-le en cours pour modifier la TVA.');
        }

        $validated = $request->validate([
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        DB::transaction(function () use ($repairOrder, $validated, $tenantContext): void {
            $locked = RepairOrder::where('id', $repairOrder->id)->lockForUpdate()->firstOrFail();
            if (Schema::hasColumn('repair_orders', 'vat_rate')) {
                $locked->vat_rate = round((float) $validated['vat_rate'], 2);
                $locked->save();
            }
            $this->recalculateOrderTotals($locked, null, null, $tenantContext);
        });

        return back()->with('success', 'Taux de TVA mis à jour.');
    }

    public function closeOrder(Request $request, RepairOrder $repairOrder, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        if ($this->hasActiveInvoice($repairOrder)) {
            return back()->with('error', 'Cet OR est déjà facturé.');
        }

        $validated = $request->validate([
            'work_description' => ['nullable', 'string', 'max:5000'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        DB::transaction(function () use ($repairOrder, $request, $validated, $tenantContext): void {
            $locked = RepairOrder::where('id', $repairOrder->id)->lockForUpdate()->firstOrFail();
            if ($request->has('work_description') && Schema::hasColumn('repair_orders', 'work_description')) {
                $workDesc = trim((string) ($validated['work_description'] ?? ''));
                if ($workDesc !== '') {
                    $locked->work_description = $workDesc;
                }
            }
            if ($request->has('vat_rate') && $validated['vat_rate'] !== null && Schema::hasColumn('repair_orders', 'vat_rate')) {
                $locked->vat_rate = round((float) $validated['vat_rate'], 2);
            }
            $this->recalculateOrderTotals($locked, null, null, $tenantContext);
            $locked->update([
                'status' => RepairOrder::STATUS_CLOSED,
                'closed_at' => now(),
                'closed_by' => $request->user('web')?->id,
            ]);
        });

        AuditLog::record('repair_order.closed', subject: $repairOrder, actor: $request->user('web'), tenantId: $tenantContext->id(), request: $request);

        return back()->with('success', "OR {$repairOrder->order_number} clôturé. Vous pouvez contrôler l'aperçu ou l'imprimer.");
    }

    public function reopenOrder(Request $request, RepairOrder $repairOrder, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('update', $repairOrder);

        if ($this->hasActiveInvoice($repairOrder)) {
            return back()->with('error', 'Impossible de rouvrir cet OR : une facture a déjà été émise. Veuillez passer par un avoir comptable.');
        }

        $repairOrder->update([
            'status' => RepairOrder::STATUS_IN_PROGRESS,
            'closed_at' => null,
            'closed_by' => null,
        ]);

        AuditLog::record('repair_order.reopened', subject: $repairOrder, actor: $request->user('web'), tenantId: $tenantContext->id(), request: $request);

        return back()->with('success', "OR {$repairOrder->order_number} remis en cours pour correction.");
    }

    private function hasActiveInvoice(RepairOrder $order): bool
    {
        return $order->invoices()
            ->where('type', 'facture')
            ->where('status', '!=', 'annulee')
            ->exists();
    }

    private function isOrderLocked(RepairOrder $order): bool
    {
        return $order->status === RepairOrder::STATUS_CLOSED || $this->hasActiveInvoice($order);
    }

    public function storeFromReception(
        Request $request,
        VehicleReception $reception,
        TenantContext $tenantContext,
        NumberSequenceService $sequences
    ): RedirectResponse {
        $this->authorize('create', RepairOrder::class);
        $tenantId = $tenantContext->id();

        if ((int) $reception->tenant_id !== (int) $tenantId) {
            abort(403);
        }

        $existing = RepairOrder::where('tenant_id', $tenantId)
            ->where('reception_id', $reception->id)
            ->first();

        if ($existing) {
            return redirect()->route('tenant.repair_orders.index')
                ->with('success', "L'OR {$existing->order_number} est déjà généré pour cette réception.");
        }

        $agency = Agency::find($reception->agency_id);
        $agencyCode = trim((string) ($agency?->code ?? ''));
        if ($agencyCode === '' && $agency) {
            $agencyCode = 'AG'.str_pad((string) $agency->id, 2, '0', STR_PAD_LEFT);
        }

        $ownerPayload = [];
        if (Schema::hasColumn('repair_orders', 'owner_customer_id') && $reception->owner_customer_id) {
            $ownerPayload['owner_customer_id'] = $reception->owner_customer_id;
        }
        if (Schema::hasColumn('repair_orders', 'owner_name') && $reception->owner_name) {
            $ownerPayload['owner_name'] = $reception->owner_name;
        }

        $order = RepairOrder::create([
            'tenant_id' => $tenantId,
            'agency_id' => $reception->agency_id,
            'customer_id' => $reception->customer_id,
            ...$ownerPayload,
            'vehicle_id' => $reception->vehicle_id,
            'reception_id' => $reception->id,
            'order_number' => $sequences->nextRepairOrderNumber($tenantId, $agencyCode),
            'status' => RepairOrder::STATUS_PENDING,
            'priority' => 'normale',
            'customer_complaint' => $reception->notes,
        ]);

        AuditLog::record('repair_order.created_from_reception', subject: $order, actor: $request->user('web'), tenantId: $tenantId, request: $request);

        return redirect()->route('tenant.repair_orders.index')
            ->with('success', "Ordre de réparation {$order->order_number} généré depuis la réception.");
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $laborLines
     * @param  array<int, array<string, mixed>>|null  $tstLines
     * @param  array<int, array<string, mixed>>|null  $astLines
     */
    private function recalculateOrderTotals(
        RepairOrder $order,
        ?array $laborLines,
        ?array $tstLines,
        TenantContext $tenantContext,
        ?array $astLines = null
    ): void {
        $finalLaborLines = $laborLines ?? (is_array($order->labor_lines) ? $order->labor_lines : []);
        $finalTstLines = $tstLines ?? (is_array($order->tst_lines) ? $order->tst_lines : []);
        $finalAstLines = $astLines ?? (is_array($order->ast_lines) ? $order->ast_lines : []);

        $partsTotal = (int) $order->stockMovements()
            ->where('type', 'sortie_or')
            ->with('part:id,selling_price')
            ->get()
            ->sum(fn ($mv) => abs((int) $mv->quantity) * (int) ($mv->part?->selling_price ?? 0));

        $laborTotal = (int) collect($finalLaborLines)->sum(
            fn ($line) => (int) ($line['quantity'] ?? 1) * (int) ($line['unit_price'] ?? 0)
        );

        $petiteFourniture = (int) round($laborTotal * 0.10);

        $tstTotal = (int) collect($finalTstLines)->sum(
            fn ($line) => (int) ($line['amount'] ?? 0)
        );

        $astTotal = (int) collect($finalAstLines)->sum(
            fn ($line) => (int) ($line['quantity'] ?? 1) * (int) ($line['unit_price'] ?? 0)
        );

        $subtotal = $partsTotal + $laborTotal + $petiteFourniture + $tstTotal + $astTotal;
        $discount = (int) ($order->discount_amount ?? 0);
        $netHt = max(0, $subtotal - $discount);
        $vatRate = ($order->vat_rate !== null)
            ? (float) $order->vat_rate
            : (float) ($tenantContext->getTenant()?->vat_rate ?? 0);
        $vat = (int) round(($netHt * $vatRate) / 100);

        $updatePayload = [
            'labor_lines' => $finalLaborLines,
            'tst_lines' => $finalTstLines,
            'petite_fourniture_amount' => $petiteFourniture,
            'subtotal_ht' => $subtotal,
            'vat_amount' => $vat,
            'total_ttc' => $netHt + $vat,
        ];

        if (Schema::hasColumn('repair_orders', 'ast_lines')) {
            $updatePayload['ast_lines'] = $finalAstLines;
        }

        $order->update($updatePayload);
    }
}
