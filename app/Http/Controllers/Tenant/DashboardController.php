<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\Invoice;
use App\Models\MarketplaceOrderItem;
use App\Models\Part;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RepairOrder;
use App\Models\TechnicalInspection;
use App\Models\Tenant;
use App\Models\VehicleReception;
use App\Services\TenantContext;
use App\Services\WorkshopAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, TenantContext $tenantContext): Response
    {
        $tenant = $tenantContext->getTenant();
        $tenantType = $tenant?->type ?? 'garage';

        $monthBilled = (int) Invoice::where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_CANCELLED)
            ->whereYear('issued_at', now()->year)
            ->whereMonth('issued_at', now()->month)
            ->sum('total_ttc');

        $monthCollected = (int) Payment::where('status', Payment::STATUS_SUCCESS)
            ->whereYear('paid_at', now()->year)
            ->whereMonth('paid_at', now()->month)
            ->sum('amount');

        $monthRevenue = max($monthBilled, $monthCollected);

        $unpaidTotal = (int) Invoice::whereIn('status', [Invoice::STATUS_ISSUED, Invoice::STATUS_PARTIAL])
            ->get()
            ->sum(fn (Invoice $inv) => $inv->balanceDue());

        $activeOrdersCount = RepairOrder::whereNotIn('status', [
            RepairOrder::STATUS_COMPLETED,
            RepairOrder::STATUS_DELIVERED,
            'cloture',
        ])
            ->whereDoesntHave('invoices', function ($q) {
                $q->where('type', Invoice::TYPE_INVOICE)->where('status', '!=', Invoice::STATUS_CANCELLED);
            })
            ->count();

        $closedUnbilledCount = RepairOrder::whereIn('status', ['cloture', RepairOrder::STATUS_COMPLETED])
            ->whereDoesntHave('invoices', function ($q) {
                $q->where('type', '!=', Invoice::TYPE_CREDIT_NOTE)->where('status', '!=', Invoice::STATUS_CANCELLED);
            })
            ->count();

        $receptionsMonth = VehicleReception::whereYear('received_at', now()->year)
            ->whereMonth('received_at', now()->month)
            ->count();

        $lowStockCount = Part::whereColumn('quantity_on_hand', '<=', 'min_threshold')->count();
        $customersCount = Customer::count();

        // Série CA des 6 derniers mois pour le graphique en barres
        $revenueSeries = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $billedM = (int) Invoice::where('type', Invoice::TYPE_INVOICE)
                ->where('status', '!=', Invoice::STATUS_CANCELLED)
                ->whereYear('issued_at', $date->year)
                ->whereMonth('issued_at', $date->month)
                ->sum('total_ttc');
            $paidM = (int) Payment::where('status', Payment::STATUS_SUCCESS)
                ->whereYear('paid_at', $date->year)
                ->whereMonth('paid_at', $date->month)
                ->sum('amount');

            $revenueSeries[] = [
                'label' => ucfirst($date->translatedFormat('M Y')),
                'amount' => max($billedM, $paidM),
            ];
        }

        // Répartition des OR par statut
        $statusLabels = [
            RepairOrder::STATUS_PENDING => 'En attente',
            RepairOrder::STATUS_DIAGNOSTIC => 'Diagnostic',
            RepairOrder::STATUS_IN_PROGRESS => 'En cours',
            RepairOrder::STATUS_WAITING_PARTS => 'Attente pièce',
            RepairOrder::STATUS_QUALITY_CHECK => 'Contrôle qualité',
            RepairOrder::STATUS_COMPLETED => 'Terminé',
            RepairOrder::STATUS_DELIVERED => 'Livré',
        ];

        $ordersByStatus = [];
        foreach ($statusLabels as $code => $label) {
            $ordersByStatus[] = [
                'status' => $code,
                'label' => $label,
                'count' => RepairOrder::where('status', $code)->count(),
            ];
        }

        $recentOrders = RepairOrder::with(['customer', 'vehicle'])
            ->latest()
            ->take(5)
            ->get();

        $technicalKpis = $tenantType === 'centre_technique' ? [
            'totalPvs' => TechnicalInspection::count(),
            'favorableCount' => TechnicalInspection::where('verdict', 'favorable')->count(),
            'counterVisitCount' => TechnicalInspection::where('verdict', 'contre_visite')->count(),
            'immobilizedCount' => TechnicalInspection::where('verdict', 'immobilisation')->count(),
        ] : null;

        $insuranceKpis = $tenantType === 'assurance' ? [
            'activePolicies' => InsurancePolicy::where('status', 'active')
                ->whereDate('expires_at', '>=', now()->toDateString())
                ->count(),
            'openClaims' => InsuranceClaim::withoutTenantScope()
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id)->orWhere('insurance_tenant_id', $tenant->id))
                ->whereIn('status', ['declare', 'expertise'])
                ->count(),
            'approvedClaims' => InsuranceClaim::withoutTenantScope()
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id)->orWhere('insurance_tenant_id', $tenant->id))
                ->whereIn('status', ['accord_prise_en_charge', 'en_reparation', 'cloture'])
                ->count(),
            'approvedTotal' => (int) InsuranceClaim::withoutTenantScope()
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id)->orWhere('insurance_tenant_id', $tenant->id))
                ->sum('approved_amount'),
        ] : null;

        $isMarketplaceSeller = in_array($tenantType, [
            Tenant::TYPE_PARTS_SHOP,
            Tenant::TYPE_GARAGE,
            Tenant::TYPE_TECHNICAL_CENTER,
        ], true);

        $partsShopKpis = $isMarketplaceSeller ? [
            'publishedProducts' => Product::where('tenant_id', $tenant->id)->where('is_published', true)->count(),
            'totalProducts' => Product::where('tenant_id', $tenant->id)->count(),
            'lowStockProducts' => Product::where('tenant_id', $tenant->id)->where('stock_quantity', '<=', 2)->count(),
            'pendingOrders' => MarketplaceOrderItem::where('tenant_id', $tenant->id)
                ->whereIn('seller_status', ['nouvelle', 'confirmee', 'expediee'])
                ->count(),
            'deliveredOrders' => MarketplaceOrderItem::where('tenant_id', $tenant->id)
                ->where('seller_status', 'livree')
                ->count(),
            'soldUnits' => (int) MarketplaceOrderItem::where('tenant_id', $tenant->id)
                ->where('seller_status', 'livree')
                ->sum('quantity'),
            'marketplaceRevenue' => (int) MarketplaceOrderItem::where('tenant_id', $tenant->id)
                ->where('seller_status', 'livree')
                ->sum('subtotal'),
        ] : null;

        $user = Auth::guard('web')->user();
        $canViewFinancials = $user && ($user->isAccountOwner() || $user->hasAnyRole(['gerant', 'comptable']));

        $isWorkshop = in_array($tenantType, [Tenant::TYPE_GARAGE, Tenant::TYPE_TECHNICAL_CENTER], true);
        $mechanicWorkspace = ($isWorkshop && $user)
            ? app(WorkshopAssignmentService::class)->mechanicWorkspaceData($user->id)
            : null;

        $workshopLiveTracker = $isWorkshop
            ? Appointment::with(['mechanic:id,name', 'vehicle:id,license_plate,brand,model', 'customer:id,name'])
                ->whereNotNull('assigned_mechanic_id')
                ->whereNotIn('status', [Appointment::STATUS_CANCELLED])
                ->where(function ($q) {
                    $q->whereIn('workshop_status', ['sur_pont', 'en_pause'])
                        ->orWhereDate('scheduled_at', now()->toDateString());
                })
                ->orderByRaw("CASE WHEN workshop_status = 'sur_pont' THEN 0 WHEN workshop_status = 'en_pause' THEN 1 ELSE 2 END")
                ->take(10)
                ->get()
                ->map(fn (Appointment $a) => [
                    'id' => $a->id,
                    'bay_name' => $a->bay_name ?: 'Non affecté',
                    'workshop_status' => $a->workshop_status ?: 'planifie',
                    'mechanic_name' => $a->mechanic?->name ?? 'Mécanicien',
                    'vehicle_label' => trim(($a->vehicle?->license_plate ?? '').' '.($a->vehicle?->brand ?? '')),
                    'work_started_at' => $a->work_started_at?->format('H:i'),
                    'mechanic_note' => $a->mechanic_note,
                    'acknowledged' => $a->mechanic_acknowledged_at !== null,
                ])
                ->values()
            : [];

        $productsCount = Product::count();
        $servicesCount = \App\Models\TenantService::count();
        $isPartsShop = $tenantType === Tenant::TYPE_PARTS_SHOP;

        $onboardingSteps = [
            [
                'key' => 'profile',
                'title' => 'Compléter votre localisation & téléphone',
                'subtitle' => 'Indispensable pour apparaître dans les recherches locales',
                'href' => '/parametres-espace',
                'icon' => 'bi-geo-alt-fill',
                'done' => ! empty($tenant->phone) && ! empty($tenant->city),
            ],
            $isPartsShop
                ? [
                    'key' => 'catalog',
                    'title' => 'Publier votre 1ère pièce ou voiture',
                    'subtitle' => 'Rendez vos articles visibles sur le Marketplace public',
                    'href' => '/marketplace-gestion/produits/creer',
                    'icon' => 'bi-shop',
                    'done' => $productsCount > 0,
                ]
                : [
                    'key' => 'sos_services',
                    'title' => 'Activer le SOS Dépannage ou ajouter une prestation',
                    'subtitle' => 'Recevez des demandes clients et alertes de proximité',
                    'href' => '/parametres-espace',
                    'icon' => 'bi-broadcast-pin',
                    'done' => (bool) $tenant->sos_enabled || $servicesCount > 0,
                ],
            [
                'key' => 'customer',
                'title' => $isPartsShop ? 'Gérer vos commandes Marketplace' : 'Enregistrer votre 1er client',
                'subtitle' => $isPartsShop ? 'Suivez vos ventes et échanges acheteurs' : 'Créez une fiche client et son véhicule',
                'href' => $isPartsShop ? '/marketplace-gestion/commandes' : '/clients',
                'icon' => $isPartsShop ? 'bi-bag-check-fill' : 'bi-person-plus-fill',
                'done' => $isPartsShop ? (MarketplaceOrderItem::where('tenant_id', $tenant->id)->count() > 0) : ($customersCount > 0),
            ],
            [
                'key' => 'marketplace',
                'title' => $isPartsShop ? 'Publier un 2e article ou véhicule' : 'Publier une pièce ou voiture sur le Marketplace',
                'subtitle' => 'Générez des revenus supplémentaires en ligne',
                'href' => '/marketplace-gestion/produits/creer',
                'icon' => 'bi-car-front-fill',
                'done' => $isPartsShop ? ($productsCount >= 2) : ($productsCount > 0),
            ],
        ];
        $onboardingCompleted = collect($onboardingSteps)->where('done', true)->count();

        return Inertia::render('Tenant/Dashboard', [
            'tenantType' => $tenantType,
            'canViewFinancials' => $canViewFinancials,
            'technicalKpis' => $technicalKpis,
            'insuranceKpis' => $canViewFinancials ? $insuranceKpis : null,
            'partsShopKpis' => $canViewFinancials ? $partsShopKpis : null,
            'mechanicWorkspace' => $mechanicWorkspace,
            'workshopLiveTracker' => $workshopLiveTracker,
            'onboarding' => [
                'steps' => $onboardingSteps,
                'completed' => $onboardingCompleted,
                'total' => count($onboardingSteps),
                'all_done' => $onboardingCompleted >= count($onboardingSteps),
            ],
            'kpis' => [
                'monthRevenue' => $canViewFinancials ? $monthRevenue : null,
                'monthCollected' => $canViewFinancials ? $monthCollected : null,
                'unpaidTotal' => $canViewFinancials ? $unpaidTotal : null,
                'activeOrdersCount' => $activeOrdersCount,
                'closedUnbilledCount' => $closedUnbilledCount,
                'receptionsMonth' => $receptionsMonth,
                'lowStockCount' => $lowStockCount,
                'customersCount' => $customersCount,
            ],
            'revenueSeries' => $canViewFinancials ? $revenueSeries : [],
            'ordersByStatus' => $ordersByStatus,
            'recentOrders' => $recentOrders,
        ]);
    }
}
