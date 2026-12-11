<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\Employee;
use App\Models\Part;
use App\Models\Product;
use App\Models\RepairOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\StockService;
use App\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Part::class);

        $parts = Part::with('agency')->orderBy('name')->paginate(25);
        $lowStockParts = Part::whereColumn('quantity_on_hand', '<=', 'min_threshold')
            ->orderBy('quantity_on_hand')
            ->take(15)
            ->get(['id', 'sku', 'name', 'quantity_on_hand', 'min_threshold', 'purchase_price']);

        $lowStockCount = Part::whereColumn('quantity_on_hand', '<=', 'min_threshold')->count();

        // Suggestions de réapprovisionnement 1-clic sur la Marketplace partenaire
        $lowStockRestockSuggestions = $lowStockParts->map(function (Part $part) {
            $keywords = collect(preg_split('/[\s\-\/]+/', mb_strtolower($part->name)))
                ->filter(fn ($w) => mb_strlen($w) >= 3)
                ->take(3)
                ->values();

            $matches = Product::withoutGlobalScopes()
                ->with('tenant:id,name')
                ->where('is_published', true)
                ->where('stock_quantity', '>', 0)
                ->where(function ($q) use ($part, $keywords) {
                    $q->where('sku', 'like', "%{$part->sku}%");
                    foreach ($keywords as $kw) {
                        $q->orWhere('title', 'like', "%{$kw}%");
                    }
                })
                ->orderBy('price')
                ->take(3)
                ->get(['id', 'tenant_id', 'title', 'sku', 'price', 'stock_quantity']);

            return [
                'part_id' => $part->id,
                'sku' => $part->sku,
                'name' => $part->name,
                'quantity_on_hand' => $part->quantity_on_hand,
                'min_threshold' => $part->min_threshold,
                'offers' => $matches->map(fn ($p) => [
                    'product_id' => $p->id,
                    'name' => $p->title,
                    'price' => $p->price,
                    'stock' => $p->stock_quantity,
                    'seller_name' => $p->tenant?->name ?? 'Vendeur Marketplace',
                ])->values(),
            ];
        })->values();

        return Inertia::render('Tenant/Inventory/Index', [
            'parts' => $parts,
            'catalogParts' => Part::with('agency:id,name')
                ->orderBy('name')
                ->get(['id', 'agency_id', 'sku', 'name', 'category', 'condition', 'location', 'quantity_on_hand', 'min_threshold', 'selling_price']),
            'lowStockCount' => $lowStockCount,
            'lowStockRestockSuggestions' => $lowStockRestockSuggestions,
            'agencies' => Agency::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name', 'phone', 'city']),
            'repairOrders' => RepairOrder::with(['vehicle:id,license_plate', 'customer:id,name'])
                ->whereNotIn('status', [RepairOrder::STATUS_DELIVERED])
                ->orderByDesc('id')
                ->get(['id', 'order_number', 'vehicle_id', 'customer_id']),
            'mechanics' => Employee::where('is_active', true)->orderBy('full_name')->get(['id', 'full_name', 'role_title']),
            'recentMovements' => StockMovement::with(['part', 'requestedBy', 'user:id,name'])->latest('id')->take(15)->get(),
        ]);
    }

    public function storePart(Request $request, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('create', Part::class);

        $tenantId = $tenantContext->id();
        $rawCoef = str_replace(',', '.', trim((string) $request->input('margin_coefficient', '')));
        $coefValue = ($rawCoef !== '' && is_numeric($rawCoef) && (float) $rawCoef >= 0) ? round((float) $rawCoef, 3) : null;

        $validated = $request->validate([
            'agency_id' => ['required', 'integer', Rule::exists('agencies', 'id')->where('tenant_id', $tenantId)],
            'sku' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:180'],
            'category' => ['required', Rule::in(['piece', 'consommable', 'lubrifiant', 'accessoire'])],
            'condition' => ['required', Rule::in(['neuve', 'occasion', 'adaptable'])],
            'location' => ['nullable', 'string', 'max:80'],
            'quantity_on_hand' => ['required', 'integer', 'min:0'],
            'min_threshold' => ['required', 'integer', 'min:0'],
            'purchase_price' => ['required', 'integer', 'min:0'],
            'selling_price' => ['nullable', 'integer', 'min:0'],
        ]);

        $sellingPrice = isset($validated['selling_price'])
            ? (int) $validated['selling_price']
            : ($coefValue !== null ? (int) round((int) $validated['purchase_price'] * $coefValue) : 0);

        if ($coefValue !== null && $coefValue > 0 && $sellingPrice === 0 && (int) $validated['purchase_price'] > 0) {
            $sellingPrice = (int) round((int) $validated['purchase_price'] * $coefValue);
        }

        Part::create([
            ...$validated,
            'margin_coefficient' => $coefValue,
            'selling_price' => $sellingPrice,
            'tenant_id' => $tenantId,
            'quantity_reserved' => 0,
        ]);

        return back()->with('success', 'Pièce ajoutée au stock.');
    }

    public function storeSupplier(Request $request, TenantContext $tenantContext): RedirectResponse
    {
        $this->authorize('create', Part::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'tax_id' => ['nullable', 'string', 'max:80'],
            'lead_time_days' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        Supplier::create([
            ...$validated,
            'tenant_id' => $tenantContext->id(),
        ]);

        return back()->with('success', 'Fournisseur enregistré.');
    }

    public function reserve(Request $request, Part $part, StockService $stockService): RedirectResponse
    {
        $this->authorize('update', $part);

        $validated = $request->validate([
            'repair_order_id' => ['required', 'integer', Rule::exists('repair_orders', 'id')->where('tenant_id', $part->tenant_id)],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $order = RepairOrder::findOrFail($validated['repair_order_id']);
        $stockService->reserveForRepairOrder($part, $validated['quantity'], $order, $request->user('web'));

        return back()->with('success', 'Pièce réservée pour l\'ordre de réparation.');
    }

    public function issue(Request $request, Part $part, StockService $stockService): RedirectResponse
    {
        $this->authorize('update', $part);

        $isExternalSale = $request->boolean('external_sale');

        $validated = $request->validate([
            'repair_order_id' => ['nullable', 'integer', Rule::exists('repair_orders', 'id')->where('tenant_id', $part->tenant_id)],
            'order_number' => ['nullable', 'string', 'max:60'],
            'external_sale' => ['nullable', 'boolean'],
            'external_customer_name' => ['nullable', 'string', 'max:120'],
            'requested_by_employee_id' => [
                Rule::requiredIf(! $isExternalSale && ! $request->filled('order_number') && ! $request->boolean('bill_to_order')),
                'nullable',
                'integer',
                Rule::exists('employees', 'id')->where('tenant_id', $part->tenant_id),
            ],
            'quantity' => ['required', 'integer', 'min:1'],
            'from_reservation' => ['nullable', 'boolean'],
            'bill_to_order' => ['nullable', 'boolean'],
        ]);

        if ($isExternalSale) {
            $stockService->issueExternalSale(
                $part,
                (int) $validated['quantity'],
                $request->user('web'),
                $validated['external_customer_name'] ?? null
            );

            return back()->with('success', "Vente comptoir enregistrée : « {$part->name} » (×{$validated['quantity']}).");
        }

        $order = null;
        if (! empty($validated['repair_order_id'])) {
            $order = RepairOrder::findOrFail($validated['repair_order_id']);
        } elseif (! empty($validated['order_number'])) {
            $orderNumber = strtoupper(trim((string) $validated['order_number']));
            $order = RepairOrder::where('tenant_id', $part->tenant_id)
                ->whereRaw('UPPER(order_number) = ?', [$orderNumber])
                ->first();
            if (! $order) {
                return back()->withErrors([
                    'order_number' => "Aucun ordre de réparation trouvé avec le numéro « {$orderNumber} ».",
                ]);
            }
        } else {
            return back()->withErrors([
                'order_number' => 'Veuillez saisir ou sélectionner un numéro d\'OR.',
            ]);
        }

        $mechanic = ! empty($validated['requested_by_employee_id'])
            ? Employee::find($validated['requested_by_employee_id'])
            : null;

        $billToOrder = $request->has('bill_to_order') ? $request->boolean('bill_to_order') : true;

        $stockService->issueToRepairOrder(
            $part,
            (int) $validated['quantity'],
            $order,
            $request->user('web'),
            (bool) ($validated['from_reservation'] ?? false),
            $mechanic,
            $billToOrder
        );

        $msg = "Pièce « {$part->name} » (×{$validated['quantity']}) facturée sur l'OR {$order->order_number}.";
        if ($mechanic) {
            $msg .= " (Demandée par {$mechanic->full_name})";
        }

        return back()->with('success', $msg);
    }

    public function transfer(Request $request, Part $part, StockService $stockService): RedirectResponse
    {
        $this->authorize('transfer', $part);

        $validated = $request->validate([
            'target_agency_id' => ['required', 'integer', Rule::exists('agencies', 'id')->where('tenant_id', $part->tenant_id)],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $targetAgency = Agency::findOrFail($validated['target_agency_id']);
        $stockService->transferBetweenAgencies($part, $targetAgency, $validated['quantity'], $request->user('web'));

        return back()->with('success', 'Transfert inter-agences effectué.');
    }
}
