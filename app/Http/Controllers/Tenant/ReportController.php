<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\AuditLog;
use App\Models\CashRegisterClosure;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\RepairOrder;
use App\Models\StockMovement;
use App\Models\SubcontractIntervention;
use App\Models\VehicleReception;
use App\Services\AccountingService;
use App\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        if (! $request->user('web')->can('reports.view')) {
            abort(403);
        }

        $todayRevenue = (int) Payment::where('status', Payment::STATUS_SUCCESS)
            ->whereDate('paid_at', now()->toDateString())
            ->sum('amount');

        $monthRevenue = (int) Payment::where('status', Payment::STATUS_SUCCESS)
            ->whereYear('paid_at', now()->year)
            ->whereMonth('paid_at', now()->month)
            ->sum('amount');

        $unpaidTotal = (int) Invoice::whereIn('status', [Invoice::STATUS_ISSUED, Invoice::STATUS_PARTIAL])
            ->get()
            ->sum(fn (Invoice $inv) => $inv->balanceDue());

        $vehiclesReceivedMonth = VehicleReception::whereYear('received_at', now()->year)
            ->whereMonth('received_at', now()->month)
            ->count();

        // Analyse mensuelle sur les 6 derniers mois (du plus ancien au mois en cours)
        $monthlyComparison = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthDate = Carbon::now()->startOfMonth()->subMonths($i);
            $start = $monthDate->copy()->startOfMonth();
            $end = $monthDate->copy()->endOfMonth();

            $revenue = (int) Payment::where('status', Payment::STATUS_SUCCESS)
                ->whereBetween('paid_at', [$start, $end])
                ->sum('amount');

            $purchaseExpenses = (int) PurchaseOrder::whereIn('status', ['commandee', 'partiellement_recue', 'recue'])
                ->whereBetween('created_at', [$start, $end])
                ->sum('total_amount');

            $payrollExpenses = (int) Employee::where('is_active', true)
                ->where('created_at', '<=', $end)
                ->sum('base_salary');

            $manualExpenses = (int) Expense::whereBetween('expense_date', [$start->toDateString(), $end->toDateString()])
                ->sum('amount');

            $totalExpenses = $purchaseExpenses + $payrollExpenses + $manualExpenses;
            $netProfit = $revenue - $totalExpenses;

            $monthlyComparison[] = [
                'monthKey' => $monthDate->format('Y-m'),
                'label' => ucfirst($monthDate->translatedFormat('M Y')),
                'isCompleted' => $i > 0,
                'revenue' => $revenue,
                'purchaseExpenses' => $purchaseExpenses,
                'payrollExpenses' => $payrollExpenses,
                'manualExpenses' => $manualExpenses,
                'totalExpenses' => $totalExpenses,
                'netProfit' => $netProfit,
                'isDeficit' => $netProfit < 0,
            ];
        }

        // Comparaison mois passé (index 4) vs mois précédent (index 3)
        $lastCompleted = $monthlyComparison[4];
        $twoMonthsAgo = $monthlyComparison[3];
        $currentMonth = $monthlyComparison[5];

        $revenueDiff = $lastCompleted['revenue'] - $twoMonthsAgo['revenue'];
        $revenueChangePct = $twoMonthsAgo['revenue'] > 0
            ? round(($revenueDiff / $twoMonthsAgo['revenue']) * 100, 1)
            : ($lastCompleted['revenue'] > 0 ? 100.0 : 0.0);

        $isRevenueDecline = $lastCompleted['revenue'] < $twoMonthsAgo['revenue'];
        $isDeficitAlert = $lastCompleted['isDeficit'] || $isRevenueDecline;

        $agencies = Agency::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $today = now()->toDateString();

        // État en temps réel de la caisse journalière par agence (Clôture Z)
        $todayClosures = CashRegisterClosure::with(['agency', 'opener', 'closer'])
            ->whereDate('closure_date', $today)
            ->get()
            ->keyBy('agency_id');

        $todayPaymentsAll = Payment::where('status', Payment::STATUS_SUCCESS)
            ->whereDate('paid_at', $today)
            ->get(['agency_id', 'payment_method', 'amount']);

        $todayExpensesAll = Expense::whereDate('expense_date', $today)
            ->get(['agency_id', 'amount']);

        $liveCashSessions = $agencies->map(function (Agency $agency) use ($todayClosures, $todayPaymentsAll, $todayExpensesAll, $today) {
            $closure = $todayClosures->get($agency->id);
            $agencyPayments = $todayPaymentsAll->where('agency_id', $agency->id);
            $cashIn = (int) $agencyPayments->where('payment_method', 'especes')->sum('amount');
            $momoIn = (int) $agencyPayments->whereIn('payment_method', ['mtn_momo', 'orange_money', 'saspay_softpay', 'saspay_checkout'])->sum('amount');
            $cardIn = (int) $agencyPayments->whereIn('payment_method', ['carte', 'cheque'])->sum('amount');
            $virementIn = (int) $agencyPayments->where('payment_method', 'virement')->sum('amount');
            $expensesCash = (int) $todayExpensesAll->where('agency_id', $agency->id)->sum('amount');
            $openingFloat = (int) ($closure?->opening_float ?? 0);
            $expectedCash = max(0, $openingFloat + $cashIn - $expensesCash);

            return [
                'agency_id' => $agency->id,
                'agency_name' => $agency->name,
                'closure_date' => $today,
                'status' => $closure?->status ?? 'not_opened',
                'opening_float' => $openingFloat,
                'cash_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->cash_total : $cashIn,
                'mobile_money_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->mobile_money_total : $momoIn,
                'card_bank_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->card_bank_total : $cardIn,
                'virement_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->virement_total : $virementIn,
                'expenses_cash_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->expenses_cash_total : $expensesCash,
                'expected_cash' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->expected_cash : $expectedCash,
                'counted_cash' => $closure?->counted_cash,
                'cash_discrepancy' => (int) ($closure?->cash_discrepancy ?? 0),
                'total_amount' => $cashIn + $momoIn + $cardIn + $virementIn,
                'opened_at' => $closure?->opened_at?->format('H:i'),
                'closed_at' => $closure?->closed_at?->format('H:i'),
                'notes' => $closure?->notes,
            ];
        })->values();

        $cashClosuresHistory = CashRegisterClosure::with(['agency', 'closer'])
            ->where('status', CashRegisterClosure::STATUS_CLOSED)
            ->latest('closure_date')
            ->take(20)
            ->get();

        // Marge nette réelle par Ordre de Réparation (20 derniers OR facturés)
        $recentInvoicedOrders = RepairOrder::with(['customer', 'vehicle', 'invoices.items'])
            ->whereHas('invoices', fn ($q) => $q->where('type', Invoice::TYPE_INVOICE)->where('status', '!=', Invoice::STATUS_CANCELLED))
            ->latest('id')
            ->take(20)
            ->get();

        $roIds = $recentInvoicedOrders->pluck('id')->all();

        $partsCostByRo = StockMovement::with('part:id,purchase_price')
            ->whereIn('repair_order_id', $roIds)
            ->where('type', 'sortie')
            ->get()
            ->groupBy('repair_order_id')
            ->map(fn ($moves) => (int) $moves->sum(fn ($m) => (int) abs($m->quantity) * (int) ($m->part?->purchase_price ?? 0)));

        $subcontractCostByRo = SubcontractIntervention::whereIn('repair_order_id', $roIds)
            ->get(['repair_order_id', 'cost_amount'])
            ->groupBy('repair_order_id')
            ->map(fn ($items) => (int) $items->sum('cost_amount'));

        $repairOrderMargins = $recentInvoicedOrders->map(function (RepairOrder $ro) use ($partsCostByRo, $subcontractCostByRo) {
            $validInvoices = $ro->invoices->where('type', Invoice::TYPE_INVOICE)->where('status', '!=', Invoice::STATUS_CANCELLED);
            $billedRevenue = (int) $validInvoices->sum('subtotal_ht');
            $laborRevenue = (int) $validInvoices->flatMap->items->where('type', 'main_oeuvre')->sum('total_price');
            $partsRevenue = (int) $validInvoices->flatMap->items->whereIn('type', ['piece', 'consommable'])->sum('total_price');
            $partsCost = (int) ($partsCostByRo->get($ro->id, 0));
            $subcontractCost = (int) ($subcontractCostByRo->get($ro->id, 0));
            $totalCost = $partsCost + $subcontractCost;
            $netMargin = $billedRevenue - $totalCost;
            $marginRate = $billedRevenue > 0 ? round(($netMargin / $billedRevenue) * 100, 1) : 0.0;

            return [
                'id' => $ro->id,
                'order_number' => $ro->order_number,
                'customer_name' => $ro->customer?->name ?? 'Client',
                'vehicle_label' => trim(($ro->vehicle?->brand ?? '').' '.($ro->vehicle?->model ?? '').' '.($ro->vehicle?->license_plate ? "({$ro->vehicle->license_plate})" : '')),
                'billed_revenue' => $billedRevenue,
                'labor_revenue' => $laborRevenue,
                'parts_revenue' => $partsRevenue,
                'parts_cost' => $partsCost,
                'subcontract_cost' => $subcontractCost,
                'net_margin' => $netMargin,
                'margin_rate' => $marginRate,
            ];
        })->values();

        // Extraction CA personnalisable (période libre + par client) & Balance Âgée Clients
        $fromDate = trim((string) $request->query('from', now()->startOfMonth()->toDateString()));
        $toDate = trim((string) $request->query('to', now()->toDateString()));
        $filterCustomerId = $request->query('customer_id') ? (int) $request->query('customer_id') : null;
        $paymentStatusFilter = (string) $request->query('payment_status', 'all');

        $agedData = $this->buildCaAndAgedBalance($fromDate, $toDate, $filterCustomerId, $paymentStatusFilter);
        $customersList = Customer::orderBy('name')->get(['id', 'name', 'phone']);

        $repairOrdersList = RepairOrder::with(['customer:id,name,billing_code', 'vehicle:id,license_plate'])
            ->latest('id')
            ->take(100)
            ->get(['id', 'order_number', 'customer_id', 'vehicle_id', 'agency_id', 'status']);

        $clientAdvances = Payment::with(['agency:id,name', 'payable'])
            ->where('payable_type', RepairOrder::class)
            ->where('status', Payment::STATUS_SUCCESS)
            ->latest('paid_at')
            ->take(25)
            ->get()
            ->map(function (Payment $p) {
                $ro = $p->payable instanceof RepairOrder ? $p->payable->loadMissing('customer:id,name,billing_code') : null;

                return [
                    'id' => $p->id,
                    'paid_at' => $p->paid_at?->toDateString() ?? $p->created_at?->toDateString(),
                    'order_number' => $ro?->order_number ?? $p->reference_code,
                    'customer_name' => $ro?->customer?->name ?? 'Client',
                    'billing_code' => $ro?->customer?->billing_code,
                    'description' => $p->raw_response['description'] ?? 'Avance / Paiement client',
                    'amount' => $p->amount,
                ];
            })
            ->values();

        $caAtelier = (int) Invoice::where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_CANCELLED)
            ->where(function ($q) {
                $q->whereNull('repair_order_id')
                    ->orWhereHas('repairOrder', fn ($ro) => $ro->where('order_type', '!=', RepairOrder::TYPE_COMPTOIR));
            })
            ->sum('total_ttc');

        $caComptoir = (int) Invoice::where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_CANCELLED)
            ->whereHas('repairOrder', fn ($ro) => $ro->where('order_type', RepairOrder::TYPE_COMPTOIR))
            ->sum('total_ttc');

        return Inertia::render('Tenant/Reports/Index', [
            'stats' => [
                'todayRevenue' => $todayRevenue,
                'monthRevenue' => $monthRevenue,
                'caAtelier' => $caAtelier,
                'caComptoir' => $caComptoir,
                'unpaidTotal' => $unpaidTotal,
                'vehiclesReceivedMonth' => $vehiclesReceivedMonth,
                'lastCompleted' => $lastCompleted,
                'currentMonth' => $currentMonth,
                'revenueDiff' => $revenueDiff,
                'revenueChangePct' => $revenueChangePct,
                'isRevenueDecline' => $isRevenueDecline,
                'isDeficitAlert' => $isDeficitAlert,
            ],
            'monthlyComparison' => $monthlyComparison,
            'expenses' => Expense::with('agency')->latest('expense_date')->take(25)->get(),
            'clientAdvances' => $clientAdvances,
            'repairOrders' => $repairOrdersList,
            'agencies' => $agencies,
            'customers' => $customersList,
            'caFilters' => [
                'from' => $fromDate,
                'to' => $toDate,
                'customer_id' => $filterCustomerId ?? '',
                'payment_status' => $paymentStatusFilter,
            ],
            'caSummary' => $agedData['summary'],
            'caByCustomer' => $agedData['byCustomer'],
            'agedBalance' => $agedData['agedInvoices'],
            'agedBuckets' => $agedData['buckets'],
            'liveCashSessions' => $liveCashSessions,
            'cashClosuresHistory' => $cashClosuresHistory,
            'repairOrderMargins' => $repairOrderMargins,
        ]);
    }

    public function exportAgedBalanceCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        if (! $request->user('web')->can('reports.view')) {
            abort(403);
        }

        $fromDate = trim((string) $request->query('from', now()->startOfMonth()->toDateString()));
        $toDate = trim((string) $request->query('to', now()->toDateString()));
        $filterCustomerId = $request->query('customer_id') ? (int) $request->query('customer_id') : null;
        $paymentStatusFilter = (string) $request->query('payment_status', 'all');

        $data = $this->buildCaAndAgedBalance($fromDate, $toDate, $filterCustomerId, $paymentStatusFilter);
        $filename = "balance-agee-ca-{$fromDate}-au-{$toDate}.csv";

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['N° Facture', 'Date', 'Client', 'Statut Paiement', 'Total TTC (FCFA)', 'Montant Payé (FCFA)', 'Solde Dû (FCFA)', 'Âge (jours)', 'Tranche Balance Âgée'], ';');
            foreach ($data['agedInvoices'] as $row) {
                fputcsv($out, [
                    $row['invoice_number'],
                    $row['issued_at'],
                    $row['customer_name'],
                    $row['status_label'],
                    $row['total_ttc'],
                    $row['paid_amount'],
                    $row['balance_due'],
                    $row['age_days'],
                    $row['bucket_label'],
                ], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function buildCaAndAgedBalance(string $fromDate, string $toDate, ?int $customerId, string $paymentStatusFilter): array
    {
        $start = Carbon::parse($fromDate ?: now()->startOfMonth()->toDateString())->startOfDay();
        $end = Carbon::parse($toDate ?: now()->toDateString())->endOfDay();

        $invoices = Invoice::with(['customer:id,name,phone'])
            ->where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_CANCELLED)
            ->whereBetween('created_at', [$start, $end])
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->latest('created_at')
            ->get();

        $buckets = [
            '0_30' => 0,
            '31_60' => 0,
            '61_90' => 0,
            'over_90' => 0,
        ];

        $totalBilled = 0;
        $totalPaid = 0;
        $totalDue = 0;
        $byCustomerMap = [];
        $agedInvoices = [];

        foreach ($invoices as $inv) {
            $due = $inv->balanceDue();
            $isPaid = $due === 0 || $inv->status === Invoice::STATUS_PAID;
            $isPartial = ! $isPaid && (int) $inv->paid_amount > 0;
            $statusKey = $isPaid ? 'paid' : ($isPartial ? 'partial' : 'unpaid');

            if ($paymentStatusFilter !== 'all' && $paymentStatusFilter !== $statusKey) {
                continue;
            }

            $totalBilled += (int) $inv->total_ttc;
            $totalPaid += (int) $inv->paid_amount;
            $totalDue += $due;

            $refDate = $inv->issued_at ?? $inv->created_at ?? now();
            $ageDays = $isPaid ? 0 : max(0, (int) Carbon::parse($refDate)->diffInDays(now()));

            if ($isPaid) {
                $bucketLabel = 'Soldée';
            } elseif ($ageDays <= 30) {
                $buckets['0_30'] += $due;
                $bucketLabel = '0 - 30 jours';
            } elseif ($ageDays <= 60) {
                $buckets['31_60'] += $due;
                $bucketLabel = '31 - 60 jours';
            } elseif ($ageDays <= 90) {
                $buckets['61_90'] += $due;
                $bucketLabel = '61 - 90 jours';
            } else {
                $buckets['over_90'] += $due;
                $bucketLabel = '+ 90 jours';
            }

            $cid = (int) $inv->customer_id;
            $cname = $inv->customer?->name ?? 'Client';
            if (! isset($byCustomerMap[$cid])) {
                $byCustomerMap[$cid] = [
                    'customer_id' => $cid,
                    'customer_name' => $cname,
                    'invoices_count' => 0,
                    'total_billed' => 0,
                    'total_paid' => 0,
                    'total_due' => 0,
                ];
            }
            $byCustomerMap[$cid]['invoices_count']++;
            $byCustomerMap[$cid]['total_billed'] += (int) $inv->total_ttc;
            $byCustomerMap[$cid]['total_paid'] += (int) $inv->paid_amount;
            $byCustomerMap[$cid]['total_due'] += $due;

            $agedInvoices[] = [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'issued_at' => Carbon::parse($refDate)->format('d/m/Y'),
                'customer_id' => $cid,
                'customer_name' => $cname,
                'total_ttc' => (int) $inv->total_ttc,
                'paid_amount' => (int) $inv->paid_amount,
                'balance_due' => $due,
                'status_key' => $statusKey,
                'status_label' => match ($statusKey) {
                    'paid' => 'Payée',
                    'partial' => 'Partiellement payée',
                    default => 'Impayée',
                },
                'age_days' => $ageDays,
                'bucket_label' => $bucketLabel,
            ];
        }

        usort($byCustomerMap, fn ($a, $b) => $b['total_billed'] <=> $a['total_billed']);

        return [
            'summary' => [
                'invoices_count' => count($agedInvoices),
                'total_billed' => $totalBilled,
                'total_paid' => $totalPaid,
                'total_due' => $totalDue,
            ],
            'byCustomer' => array_values($byCustomerMap),
            'agedInvoices' => $agedInvoices,
            'buckets' => $buckets,
        ];
    }

    public function storeExpense(Request $request, TenantContext $tenantContext, AccountingService $accounting): RedirectResponse
    {
        if (! $request->user('web')->can('reports.view')) {
            abort(403);
        }

        $tenantId = $tenantContext->id();

        $data = $request->validate([
            'agency_id' => ['nullable', 'integer'],
            'category' => ['required', 'string', 'max:80'],
            'repair_order_id' => ['nullable', 'integer', Rule::exists('repair_orders', 'id')->where('tenant_id', $tenantId)],
            'order_number' => ['nullable', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1'],
            'expense_date' => ['required', 'date'],
        ]);

        if ($data['category'] === 'avance_client') {
            $order = null;
            if (! empty($data['repair_order_id'])) {
                $order = RepairOrder::with('customer')->find($data['repair_order_id']);
            } elseif (! empty($data['order_number'])) {
                $ordNum = strtoupper(trim((string) $data['order_number']));
                $order = RepairOrder::with('customer')
                    ->where('tenant_id', $tenantId)
                    ->whereRaw('UPPER(order_number) = ?', [$ordNum])
                    ->first();
            }

            if (! $order) {
                return back()->withErrors([
                    'repair_order_id' => 'Veuillez sélectionner un N° d\'OR valide pour enregistrer une avance ou un paiement client.',
                ]);
            }

            $payment = Payment::create([
                'tenant_id' => $tenantId,
                'agency_id' => $order->agency_id ?? $data['agency_id'] ?? null,
                'payable_type' => RepairOrder::class,
                'payable_id' => $order->id,
                'payment_method' => 'especes',
                'amount' => (int) $data['amount'],
                'currency' => 'XAF',
                'status' => Payment::STATUS_SUCCESS,
                'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
                'reference_code' => $order->order_number,
                'paid_at' => Carbon::parse($data['expense_date'])->setTimeFrom(now()),
                'raw_response' => [
                    'source' => 'rapports_avance',
                    'description' => $data['description'],
                    'billing_code' => $order->customer?->billing_code,
                    'customer_name' => $order->customer?->name,
                ],
            ]);

            $tenant = $tenantContext->getTenant();
            $billingCode = $order->customer?->billing_code;
            $customerLabel = trim(($billingCode ? "{$billingCode} - " : '').($order->customer?->name ?? 'Client'));

            if ($tenant) {
                try {
                    $accounting->postEntry(
                        tenant: $tenant,
                        journalCode: 'CA',
                        label: "Avance / Paiement {$order->order_number} ({$customerLabel}) — {$data['description']}",
                        lines: [
                            ['account_code' => '571', 'debit' => (int) $data['amount'], 'credit' => 0],
                            ['account_code' => '411', 'debit' => 0, 'credit' => (int) $data['amount'], 'auxiliary_label' => $customerLabel],
                        ],
                        agencyId: $order->agency_id ?? $data['agency_id'] ?? null,
                        entryDate: $data['expense_date'],
                        sourceType: Payment::class,
                        sourceId: $payment->id,
                        createdBy: $request->user('web')?->id,
                    );
                } catch (\Throwable $e) {
                    Log::warning('Advance accounting entry failed (non-blocking)', ['error' => $e->getMessage()]);
                }
            }

            AuditLog::record('repair_order.advance_recorded', subject: $payment, actor: $request->user('web'), tenantId: $tenantId, request: $request);

            $codeInfo = $billingCode ? " (Compte {$billingCode})" : '';

            return back()->with('success', "Avance / paiement enregistré sur l'OR {$order->order_number}{$codeInfo}.");
        }

        $expense = Expense::create([
            'tenant_id' => $tenantId,
            'agency_id' => $data['agency_id'] ?? null,
            'created_by' => $request->user('web')->id,
            'category' => $data['category'],
            'description' => $data['description'],
            'amount' => $data['amount'],
            'expense_date' => $data['expense_date'],
        ]);

        AuditLog::record('expense.created', subject: $expense, actor: $request->user('web'), tenantId: $tenantId, request: $request);

        return back()->with('success', 'Dépense enregistrée et intégrée au calcul du bénéfice mensuel.');
    }
}
