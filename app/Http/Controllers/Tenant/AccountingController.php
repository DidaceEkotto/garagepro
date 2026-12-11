<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AccountingAccount;
use App\Models\AccountingJournal;
use App\Models\Agency;
use App\Models\AuditLog;
use App\Models\CashRegisterClosure;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\RepairOrder;
use App\Services\AccountingService;
use App\Services\NumberSequenceService;
use App\Services\SyscohadaSeederService;
use App\Services\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccountingController extends Controller
{
    public function index(
        Request $request,
        TenantContext $tenantContext,
        AccountingService $accounting,
        SyscohadaSeederService $seeder
    ): Response {
        if (! $request->user('web')->can('accounting.view')) {
            abort(403, 'Accès réservé à la comptabilité.');
        }

        $tenant = $tenantContext->getTenant();
        $seeder->provisionForTenant($tenant);

        $agencyId = $request->query('agency_id') ? (int) $request->query('agency_id') : null;
        $agencies = Agency::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        $today = now()->toDateString();

        // Sessions de caisse journalière par agence (Ouverture / Clôture Z)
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
            $lastClosed = CashRegisterClosure::where('agency_id', $agency->id)
                ->where('status', CashRegisterClosure::STATUS_CLOSED)
                ->whereDate('closure_date', '<', $today)
                ->latest('closure_date')
                ->first();
            $previousClosingBalance = (int) ($lastClosed?->counted_cash ?? $lastClosed?->expected_cash ?? 0);

            $agencyPayments = $todayPaymentsAll->where('agency_id', $agency->id);
            $cashIn = (int) $agencyPayments->where('payment_method', 'especes')->sum('amount');
            $momoIn = (int) $agencyPayments->whereIn('payment_method', ['mtn_momo', 'orange_money', 'saspay_softpay', 'saspay_checkout'])->sum('amount');
            $cardIn = (int) $agencyPayments->whereIn('payment_method', ['carte', 'cheque'])->sum('amount');
            $virementIn = (int) $agencyPayments->where('payment_method', 'virement')->sum('amount');
            $expensesCash = (int) $todayExpensesAll->where('agency_id', $agency->id)->sum('amount');
            $openingFloat = (int) ($closure?->opening_float ?? 0);
            $addedFunds = (int) ($closure?->added_funds ?? 0);
            $expectedCash = max(0, $openingFloat + $cashIn - $expensesCash);
            $totalRecipes = $cashIn + $momoIn + $cardIn + $virementIn;

            return [
                'agency_id' => $agency->id,
                'agency_name' => $agency->name,
                'closure_date' => $today,
                'status' => $closure?->status ?? 'not_opened',
                'previous_closing_balance' => $previousClosingBalance,
                'opening_float' => $openingFloat,
                'added_funds' => $addedFunds,
                'added_funds_origin' => $closure?->added_funds_origin,
                'cash_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->cash_total : $cashIn,
                'mobile_money_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->mobile_money_total : $momoIn,
                'card_bank_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->card_bank_total : $cardIn,
                'virement_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->virement_total : $virementIn,
                'expenses_cash_total' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->expenses_cash_total : $expensesCash,
                'expected_cash' => $closure && $closure->status === CashRegisterClosure::STATUS_CLOSED ? $closure->expected_cash : $expectedCash,
                'counted_cash' => $closure?->counted_cash,
                'cash_discrepancy' => (int) ($closure?->cash_discrepancy ?? 0),
                'total_amount' => $totalRecipes,
                'opened_at' => $closure?->opened_at?->format('H:i'),
                'closed_at' => $closure?->closed_at?->format('H:i'),
                'reopen_count' => (int) ($closure?->reopen_count ?? 0),
                'vacation_history' => $closure?->vacation_history ?? [],
                'notes' => $closure?->notes,
            ];
        })->values();

        $cashClosuresHistory = CashRegisterClosure::with(['agency:id,name', 'closer:id,name'])
            ->where('status', CashRegisterClosure::STATUS_CLOSED)
            ->latest('closure_date')
            ->take(20)
            ->get();

        // OR disponibles pour Nouvelle écriture (encaissement) et Avoir facture
        $roAdvancesMap = Payment::where('payable_type', RepairOrder::class)
            ->where('status', Payment::STATUS_SUCCESS)
            ->selectRaw('payable_id, SUM(amount) as total_adv')
            ->groupBy('payable_id')
            ->pluck('total_adv', 'payable_id');

        $repairOrders = RepairOrder::with([
            'customer:id,name,phone,billing_code',
            'vehicle:id,license_plate,brand,model',
            'invoices:id,repair_order_id,invoice_number,type,status,total_ttc,deposit_deducted,paid_amount',
        ])
            ->latest('id')
            ->take(150)
            ->get(['id', 'order_number', 'order_type', 'agency_id', 'customer_id', 'vehicle_id', 'status', 'total_ttc'])
            ->map(function (RepairOrder $ro) use ($roAdvancesMap) {
                $activeInv = $ro->invoices->first(fn ($i) => $i->type === Invoice::TYPE_INVOICE && $i->status !== Invoice::STATUS_CANCELLED);
                $roAdvances = (int) ($roAdvancesMap->get($ro->id) ?? 0);
                $totalDueBase = $activeInv ? (int) $activeInv->total_ttc : (int) $ro->total_ttc;
                $alreadyPaid = $activeInv
                    ? ((int) $activeInv->deposit_deducted + (int) $activeInv->paid_amount)
                    : $roAdvances;

                return [
                    'id' => $ro->id,
                    'order_number' => $ro->order_number,
                    'order_type' => $ro->order_type ?? 'atelier',
                    'agency_id' => $ro->agency_id,
                    'status' => $ro->status,
                    'customer' => $ro->customer,
                    'vehicle' => $ro->vehicle,
                    'active_invoice_number' => $activeInv?->invoice_number,
                    'has_active_invoice' => (bool) $activeInv,
                    'total_ttc' => $totalDueBase,
                    'already_paid' => $alreadyPaid,
                    'remaining_due' => max(0, $totalDueBase - $alreadyPaid),
                ];
            })
            ->values();

        // Balance âgée / Compte client Débit (Factures) vs Crédit (Paiements & Avances)
        $invoicesAll = Invoice::with('customer:id,name,phone,billing_code')
            ->where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_CANCELLED)
            ->get();

        $customerIds = $invoicesAll->pluck('customer_id')
            ->merge(RepairOrder::whereIn('id', $roAdvancesMap->keys())->pluck('customer_id'))
            ->unique()
            ->filter()
            ->values();

        $customersMap = Customer::whereIn('id', $customerIds)
            ->get(['id', 'name', 'phone', 'billing_code'])
            ->keyBy('id');

        $roCustomerMap = RepairOrder::whereIn('id', $roAdvancesMap->keys())
            ->pluck('customer_id', 'id');

        $advancesByCustomer = [];
        foreach ($roAdvancesMap as $roId => $sum) {
            $cid = $roCustomerMap->get($roId);
            if ($cid) {
                $advancesByCustomer[$cid] = ($advancesByCustomer[$cid] ?? 0) + (int) $sum;
            }
        }

        $agedCustomerBalance = $customerIds->map(function ($cid) use ($customersMap, $invoicesAll, $advancesByCustomer) {
            $cust = $customersMap->get($cid);
            $custInvoices = $invoicesAll->where('customer_id', $cid);
            $totalDebit = (int) $custInvoices->sum('total_ttc');
            $paidOnInvoices = (int) $custInvoices->sum(fn ($i) => (int) $i->paid_amount + (int) $i->deposit_deducted);
            $directAdvances = (int) ($advancesByCustomer[$cid] ?? 0);
            // Eviter double comptage : si deposit_deducted a déjà déduit les avances OR, on prend le max
            $totalCredit = max($paidOnInvoices, $directAdvances + (int) $custInvoices->sum('paid_amount'));

            return [
                'customer_id' => $cid,
                'customer_name' => $cust?->name ?? 'Client',
                'billing_code' => $cust?->billing_code,
                'phone' => $cust?->phone,
                'invoices_count' => $custInvoices->count(),
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'balance_due' => max(0, $totalDebit - $totalCredit),
            ];
        })->sortByDesc('balance_due')->values();

        $recentCashPayments = Payment::with(['agency:id,name'])
            ->where('status', Payment::STATUS_SUCCESS)
            ->whereIn('payable_type', [Invoice::class, RepairOrder::class])
            ->latest('paid_at')
            ->latest('id')
            ->take(30)
            ->get()
            ->map(function (Payment $p) {
                $meta = is_array($p->raw_response) ? $p->raw_response : [];

                return [
                    'id' => $p->id,
                    'paid_at' => $p->paid_at?->format('d/m/Y H:i') ?? $p->created_at?->format('d/m/Y H:i'),
                    'is_today' => $p->paid_at?->isToday() ?? false,
                    'agency_name' => $p->agency?->name ?? '—',
                    'reference_code' => $p->reference_code ?? '—',
                    'customer_name' => $meta['customer_name'] ?? null,
                    'billing_code' => $meta['billing_code'] ?? null,
                    'label' => $meta['label'] ?? 'Encaissement',
                    'payment_nature' => $meta['payment_nature'] ?? null,
                    'payment_method' => $p->payment_method,
                    'check_number' => $meta['check_number'] ?? null,
                    'check_bank' => $meta['check_bank'] ?? null,
                    'amount' => (int) $p->amount,
                    'receipt_url' => "/paiements/{$p->id}/recu-pdf",
                ];
            })
            ->values();

        return Inertia::render('Tenant/Accounting/Index', [
            'balance' => $accounting->generalBalance($tenant, $agencyId),
            'incomeStatement' => $accounting->incomeStatement($tenant, $agencyId),
            'vatSummary' => $accounting->vatSummary($tenant),
            'entries' => JournalEntry::with(['journal', 'lines.account'])->latest('id')->take(30)->get(),
            'fiscalYears' => FiscalYear::orderByDesc('label')->get(),
            'accounts' => AccountingAccount::orderBy('code')->get(['id', 'code', 'name']),
            'journals' => AccountingJournal::orderBy('code')->get(['id', 'code', 'name']),
            'agencies' => $agencies,
            'liveCashSessions' => $liveCashSessions,
            'cashClosuresHistory' => $cashClosuresHistory,
            'recentCashPayments' => $recentCashPayments,
            'repairOrders' => $repairOrders,
            'agedCustomerBalance' => $agedCustomerBalance,
        ]);
    }

    public function storeOrPayment(
        Request $request,
        TenantContext $tenantContext,
        AccountingService $accounting
    ): RedirectResponse {
        $user = $request->user('web');
        if (! $user->can('accounting.manage') && ! $user->can('cash_register.manage') && ! $user->can('payments.manage')) {
            abort(403);
        }

        $tenantId = $tenantContext->id();

        $validated = $request->validate([
            'repair_order_id' => ['required', 'integer', Rule::exists('repair_orders', 'id')->where('tenant_id', $tenantId)],
            'payment_date' => ['required', 'date'],
            'label' => ['required', 'string', 'max:255'],
            'payment_nature' => ['required', Rule::in(['paiement_global', 'avance', 'reliquat'])],
            'amount' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::in(['especes', 'orange_money', 'mtn_momo', 'cheque', 'virement'])],
            'check_number' => ['nullable', 'required_if:payment_method,cheque', 'string', 'max:80'],
            'check_bank' => ['nullable', 'required_if:payment_method,cheque', 'string', 'max:120'],
        ], [
            'check_number.required_if' => 'Le numéro de chèque est obligatoire pour un paiement par chèque.',
            'check_bank.required_if' => 'Le nom de la banque est obligatoire pour un paiement par chèque.',
        ]);

        $order = RepairOrder::with(['customer', 'invoices'])->findOrFail($validated['repair_order_id']);
        $activeInvoice = $order->invoices
            ->first(fn (Invoice $i) => $i->type === Invoice::TYPE_INVOICE && $i->status !== Invoice::STATUS_CANCELLED);

        $tenant = $tenantContext->getTenant();
        $amount = (int) $validated['amount'];
        $method = $validated['payment_method'];

        $payment = DB::transaction(function () use ($order, $activeInvoice, $tenantId, $validated, $amount, $method): Payment {
            $payableType = $activeInvoice ? Invoice::class : RepairOrder::class;
            $payableId = $activeInvoice ? $activeInvoice->id : $order->id;

            $payment = Payment::create([
                'tenant_id' => $tenantId,
                'agency_id' => $order->agency_id,
                'payable_type' => $payableType,
                'payable_id' => $payableId,
                'payment_method' => $method,
                'amount' => $amount,
                'currency' => 'XAF',
                'status' => Payment::STATUS_SUCCESS,
                'idempotency_key' => (string) Str::uuid(),
                'reference_code' => $order->order_number,
                'paid_at' => Carbon::parse($validated['payment_date'])->setTimeFrom(now()),
                'raw_response' => [
                    'source' => 'comptabilite_caisse',
                    'label' => $validated['label'],
                    'payment_nature' => $validated['payment_nature'],
                    'check_number' => $validated['check_number'] ?? null,
                    'check_bank' => $validated['check_bank'] ?? null,
                    'billing_code' => $order->customer?->billing_code,
                    'customer_name' => $order->customer?->name,
                ],
            ]);

            if ($activeInvoice) {
                $newPaid = (int) $activeInvoice->paid_amount + $amount;
                $netDue = max(0, (int) $activeInvoice->total_ttc - (int) $activeInvoice->deposit_deducted);
                $activeInvoice->update([
                    'paid_amount' => $newPaid,
                    'status' => $newPaid >= $netDue ? Invoice::STATUS_PAID : Invoice::STATUS_PARTIAL,
                ]);
            }

            return $payment;
        });

        $billingCode = $order->customer?->billing_code;
        $customerLabel = trim(($billingCode ? "{$billingCode} - " : '').($order->customer?->name ?? 'Client'));
        $journalCode = match ($method) {
            'especes' => 'CA',
            'orange_money', 'mtn_momo' => 'MM',
            default => 'BQ',
        };
        $debitAccount = match ($method) {
            'especes' => '571',
            'orange_money', 'mtn_momo' => '522',
            default => '521',
        };
        $checkMeta = $method === 'cheque'
            ? " [Chèque N° {$validated['check_number']} — {$validated['check_bank']}]"
            : '';

        if ($tenant) {
            try {
                $accounting->postEntry(
                    tenant: $tenant,
                    journalCode: $journalCode,
                    label: "{$validated['label']} ({$order->order_number} · {$customerLabel}){$checkMeta}",
                    lines: [
                        ['account_code' => $debitAccount, 'debit' => $amount, 'credit' => 0],
                        ['account_code' => '411', 'debit' => 0, 'credit' => $amount, 'auxiliary_label' => $customerLabel],
                    ],
                    agencyId: $order->agency_id,
                    entryDate: $validated['payment_date'],
                    sourceType: Payment::class,
                    sourceId: $payment->id,
                    createdBy: $user->id,
                );
            } catch (\Throwable $e) {
                Log::warning('OR payment accounting entry failed (non-blocking)', ['error' => $e->getMessage()]);
            }
        }

        AuditLog::record('accounting.or_payment_recorded', subject: $payment, actor: $user, tenantId: $tenantId, request: $request);

        return back()->with('success', "Règlement de ".number_format($amount, 0, ',', ' ')." FCFA enregistré sur l'OR {$order->order_number} ({$customerLabel}).");
    }

    public function createCreditNoteByOr(
        Request $request,
        TenantContext $tenantContext,
        NumberSequenceService $sequences
    ): RedirectResponse {
        $user = $request->user('web');
        if (! $user->can('accounting.manage') && ! $user->isAccountOwner() && ! $user->hasAnyRole(['comptable', 'gerant'])) {
            abort(403, 'Seul le service comptable ou le gérant peut émettre un avoir.');
        }

        $tenantId = $tenantContext->id();
        $validated = $request->validate([
            'repair_order_id' => ['required', 'integer', Rule::exists('repair_orders', 'id')->where('tenant_id', $tenantId)],
            'credit_note_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'credit_note_reason.required' => 'Le justificatif de l\'avoir est obligatoire.',
            'credit_note_reason.min' => 'Le justificatif doit contenir au moins 5 caractères.',
        ]);

        $order = RepairOrder::with('invoices')->findOrFail($validated['repair_order_id']);
        $invoice = $order->invoices
            ->where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_CANCELLED)
            ->sortByDesc('id')
            ->first();

        if (! $invoice) {
            return back()->withErrors([
                'repair_order_id' => "Aucune facture active trouvée pour l'OR {$order->order_number}.",
            ]);
        }

        $reason = trim($validated['credit_note_reason']);
        $creditNote = DB::transaction(function () use ($invoice, $order, $tenantId, $sequences, $reason): Invoice {
            $creditNote = Invoice::create([
                'tenant_id' => $tenantId,
                'agency_id' => $invoice->agency_id,
                'customer_id' => $invoice->customer_id,
                'billing_code' => $invoice->billing_code,
                'vehicle_id' => $invoice->vehicle_id,
                'repair_order_id' => $order->id,
                'parent_invoice_id' => $invoice->id,
                'invoice_number' => $sequences->nextInvoiceNumber($tenantId, Invoice::TYPE_CREDIT_NOTE),
                'label' => $invoice->label,
                'type' => Invoice::TYPE_CREDIT_NOTE,
                'status' => Invoice::STATUS_PAID,
                'vat_rate' => $invoice->vat_rate,
                'subtotal_ht' => $invoice->subtotal_ht,
                'discount_amount' => $invoice->discount_amount,
                'vat_amount' => $invoice->vat_amount,
                'deposit_deducted' => 0,
                'total_ttc' => $invoice->total_ttc,
                'paid_amount' => $invoice->total_ttc,
                'issued_at' => now(),
                'credit_note_reason' => $reason,
                'notes' => "Avoir sur facture {$invoice->invoice_number} (OR {$order->order_number}) — Motif : {$reason}",
            ]);

            $invoice->update(['status' => Invoice::STATUS_CANCELLED]);

            // Remet l'OR en cours pour correction et refacturation
            $order->update([
                'status' => RepairOrder::STATUS_IN_PROGRESS,
                'closed_at' => null,
                'closed_by' => null,
            ]);

            return $creditNote;
        });

        AuditLog::record('accounting.credit_note_by_or', subject: $creditNote, actor: $user, tenantId: $tenantId, request: $request);

        return back()->with('success', "Avoir {$creditNote->invoice_number} émis. L'OR {$order->order_number} a été remis en cours pour correction.");
    }

    public function storeEntry(Request $request, TenantContext $tenantContext, AccountingService $accounting): RedirectResponse
    {
        if (! $request->user('web')->can('accounting.manage')) {
            abort(403);
        }

        $validated = $request->validate([
            'journal_code' => ['required', 'string', 'max:10'],
            'entry_date' => ['required', 'date'],
            'label' => ['required', 'string', 'max:255'],
            'agency_id' => ['nullable', 'integer'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_code' => ['required', 'string', 'max:20'],
            'lines.*.debit' => ['required', 'integer', 'min:0'],
            'lines.*.credit' => ['required', 'integer', 'min:0'],
        ]);

        try {
            $entry = $accounting->postEntry(
                tenant: $tenantContext->getTenant(),
                journalCode: $validated['journal_code'],
                label: $validated['label'],
                lines: $validated['lines'],
                agencyId: $validated['agency_id'] ?? null,
                entryDate: $validated['entry_date'],
                createdBy: $request->user('web')->id
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['entry' => $e->getMessage()]);
        }

        return back()->with('success', "Écriture comptable {$entry->entry_number} enregistrée.");
    }

    public function reverse(Request $request, JournalEntry $journalEntry, AccountingService $accounting): RedirectResponse
    {
        if (! $request->user('web')->can('accounting.manage')) {
            abort(403);
        }

        $accounting->reverseEntry($journalEntry, $request->user('web'));

        return back()->with('success', "Écriture {$journalEntry->entry_number} contre-passée.");
    }

    public function closeFiscalYear(Request $request, FiscalYear $fiscalYear, AccountingService $accounting): RedirectResponse
    {
        if (! $request->user('web')->can('accounting.manage')) {
            abort(403);
        }

        $accounting->closeFiscalYear($fiscalYear, $request->user('web'));

        return back()->with('success', "Exercice {$fiscalYear->label} clôturé.");
    }

    public function balancePdf(Request $request, TenantContext $tenantContext, AccountingService $accounting): HttpResponse
    {
        if (! $request->user('web')->can('accounting.view')) {
            abort(403);
        }

        $tenant = $tenantContext->getTenant();
        $pdf = Pdf::loadView('pdf.balance', [
            'tenant' => $tenant,
            'balance' => $accounting->generalBalance($tenant),
            'incomeStatement' => $accounting->incomeStatement($tenant),
            'vatSummary' => $accounting->vatSummary($tenant),
        ]);

        return $pdf->download('balance-syscohada.pdf');
    }
}
