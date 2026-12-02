<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Agency;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\InsuranceClaim;
use App\Models\Invoice;
use App\Models\MarketplaceOrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quote;
use App\Models\RepairOrder;
use App\Models\RoadsideSosOffer;
use App\Models\TechnicalInspection;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminTenantHistoryController extends Controller
{
    private function authorizeTenants(): Admin
    {
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin && $admin->canAccessSection('tenants'), 403, 'Accès non autorisé.');

        return $admin;
    }

    public function show(Request $request, Tenant $tenant): View
    {
        $this->authorizeTenants();

        $category = (string) $request->query('category', 'all');
        $period = (string) $request->query('period', '30d');
        $search = trim((string) $request->query('q', ''));
        $tab = (string) $request->query('tab', 'timeline');

        if (! in_array($category, ['all', 'security', 'workshop', 'billing', 'marketplace_sos', 'subscription'], true)) {
            $category = 'all';
        }
        if (! in_array($period, ['7d', '30d', 'all'], true)) {
            $period = '30d';
        }

        $stats = $this->buildStats($tenant);
        $team = $this->buildTeam($tenant);
        $allEvents = $this->buildTimeline($tenant, $period);

        $categoryCounts = [
            'all' => $allEvents->count(),
            'security' => $allEvents->where('category', 'security')->count(),
            'workshop' => $allEvents->where('category', 'workshop')->count(),
            'billing' => $allEvents->where('category', 'billing')->count(),
            'marketplace_sos' => $allEvents->where('category', 'marketplace_sos')->count(),
            'subscription' => $allEvents->where('category', 'subscription')->count(),
        ];

        $filteredEvents = $this->filterTimeline($allEvents, $category, $search);

        // Détermine le dernier événement absolu pour le badge de santé
        $lastActivityAt = $this->resolveLastActivityAt($tenant, $allEvents);
        $health = $this->resolveHealthBadge($lastActivityAt);

        return view('admin.tenant-history', [
            'tenant' => $tenant,
            'stats' => $stats,
            'team' => $team,
            'events' => $filteredEvents->take(250),
            'totalFiltered' => $filteredEvents->count(),
            'categoryCounts' => $categoryCounts,
            'category' => $category,
            'period' => $period,
            'search' => $search,
            'tab' => $tab,
            'health' => $health,
            'lastActivityAt' => $lastActivityAt,
            'refreshedAt' => now(),
        ]);
    }

    public function exportCsv(Request $request, Tenant $tenant): StreamedResponse
    {
        $this->authorizeTenants();

        $category = (string) $request->query('category', 'all');
        $period = (string) $request->query('period', 'all');
        $search = trim((string) $request->query('q', ''));

        $events = $this->filterTimeline($this->buildTimeline($tenant, $period), $category, $search);
        $filename = 'historique-'.$tenant->slug.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($events) {
            $out = fopen('php://output', 'w');
            // BOM UTF-8 pour Excel
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Catégorie', 'Acteur', 'Action', 'Détails', 'Adresse IP'], ';');

            foreach ($events as $ev) {
                fputcsv($out, [
                    $ev['occurred_at']?->format('d/m/Y H:i:s') ?? '',
                    $ev['category_label'],
                    $ev['actor'],
                    $ev['title'],
                    $ev['details'],
                    $ev['ip'] ?? '',
                ], ';');
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function toggleSuspend(Request $request, Tenant $tenant): RedirectResponse
    {
        $admin = $this->authorizeTenants();

        if ($tenant->status === Tenant::STATUS_SUSPENDED) {
            $tenant->update(['status' => Tenant::STATUS_ACTIVE]);
            AuditLog::record('admin.tenant_reactivated', subject: $tenant, actor: $admin, tenantId: $tenant->id, request: $request);
            $msg = "Établissement « {$tenant->name} » réactivé.";
        } else {
            $tenant->update(['status' => Tenant::STATUS_SUSPENDED]);
            AuditLog::record('admin.tenant_suspended', subject: $tenant, actor: $admin, tenantId: $tenant->id, request: $request);
            $msg = "Établissement « {$tenant->name} » suspendu : masqué du site public (annuaire, SOS, Marketplace) et comptes pros bloqués.";
        }

        return redirect()
            ->route('admin.tenants.history', ['tenant' => $tenant->id])
            ->with('success', $msg);
    }

    private function buildStats(Tenant $tenant): array
    {
        $tid = $tenant->id;

        return [
            'users' => User::withoutTenantScope()->where('tenant_id', $tid)->count(),
            'agencies' => Agency::withoutTenantScope()->where('tenant_id', $tid)->count(),
            'customers' => Customer::withoutTenantScope()->where('tenant_id', $tid)->count(),
            'vehicles' => Vehicle::withoutTenantScope()->where('tenant_id', $tid)->count(),
            'appointments' => Appointment::withoutTenantScope()->where('tenant_id', $tid)->count(),
            'quotes' => Quote::withoutTenantScope()->where('tenant_id', $tid)->count(),
            'repair_orders' => RepairOrder::withoutTenantScope()->where('tenant_id', $tid)->count(),
            'invoices' => Invoice::withoutTenantScope()->where('tenant_id', $tid)->count(),
            'invoices_total' => (int) Invoice::withoutTenantScope()->where('tenant_id', $tid)->where('status', '!=', Invoice::STATUS_CANCELLED)->sum('total_ttc'),
            'products_parts' => Product::withoutTenantScope()->where('tenant_id', $tid)->where(fn ($q) => $q->where('listing_type', Product::TYPE_PART)->orWhereNull('listing_type'))->count(),
            'products_vehicles' => Product::withoutTenantScope()->where('tenant_id', $tid)->where('listing_type', Product::TYPE_VEHICLE)->count(),
            'marketplace_orders' => MarketplaceOrderItem::where('tenant_id', $tid)->count(),
            'sos_offers' => RoadsideSosOffer::where('tenant_id', $tid)->count(),
            'technical_inspections' => TechnicalInspection::withoutTenantScope()->where('tenant_id', $tid)->count(),
            'insurance_claims' => InsuranceClaim::withoutTenantScope()->where(fn ($q) => $q->where('tenant_id', $tid)->orWhere('insurance_tenant_id', $tid)->orWhere('garage_tenant_id', $tid))->count(),
            'logins_count' => AuditLog::where('tenant_id', $tid)->where('action', 'auth.login_success')->count(),
        ];
    }

    private function buildTeam(Tenant $tenant): Collection
    {
        $users = User::withoutTenantScope()
            ->where('tenant_id', $tenant->id)
            ->orderBy('id')
            ->get();

        $lastLogins = AuditLog::where('tenant_id', $tenant->id)
            ->where('action', 'auth.login_success')
            ->where('actor_type', User::class)
            ->selectRaw('actor_id, MAX(created_at) as last_login_at, COUNT(*) as logins_count')
            ->groupBy('actor_id')
            ->get()
            ->keyBy('actor_id');

        return $users->map(function (User $u) use ($lastLogins) {
            $loginRow = $lastLogins->get($u->id);

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'is_active' => (bool) $u->is_active,
                'created_at' => $u->created_at,
                'last_login_at' => $loginRow?->last_login_at ? Carbon::parse($loginRow->last_login_at) : null,
                'logins_count' => (int) ($loginRow?->logins_count ?? 0),
            ];
        });
    }

    private function buildTimeline(Tenant $tenant, string $period): Collection
    {
        $tid = $tenant->id;
        $since = match ($period) {
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => null,
        };

        $userNames = User::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->pluck('name', 'id')
            ->all();

        $adminNames = Admin::pluck('name', 'id')->all();

        $events = collect();

        // 1. AuditLog (Connexions, Sécurité, Actions Admin)
        $auditLogs = AuditLog::where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(120)
            ->get();

        foreach ($auditLogs as $log) {
            $isAdminAction = str_starts_with((string) $log->action, 'admin.');
            $actorLabel = 'Système';
            if ($log->actor_type === User::class && $log->actor_id) {
                $actorLabel = $userNames[$log->actor_id] ?? "Utilisateur #{$log->actor_id}";
            } elseif ($log->actor_type === Admin::class && $log->actor_id) {
                $actorLabel = 'Admin : '.($adminNames[$log->actor_id] ?? "#{$log->actor_id}");
            }

            $metaParts = [];
            if (is_array($log->metadata)) {
                foreach ($log->metadata as $k => $v) {
                    if (is_scalar($v) && $v !== '') {
                        $metaParts[] = "{$k}: {$v}";
                    }
                }
            }

            $events->push([
                'occurred_at' => $log->created_at,
                'category' => $isAdminAction ? 'subscription' : 'security',
                'category_label' => $isAdminAction ? 'Admin & Abonnement' : 'Connexions & Sécurité',
                'badge_class' => $isAdminAction ? 'bg-warning text-dark' : 'bg-dark text-white',
                'icon' => $isAdminAction ? 'bi-shield-check' : 'bi-key-fill',
                'actor' => $actorLabel,
                'title' => $this->humanizeAuditAction((string) $log->action),
                'details' => implode(' · ', $metaParts),
                'ip' => $log->ip_address,
            ]);
        }

        // 2. Clients créés
        $customers = Customer::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(60)
            ->get(['id', 'name', 'phone', 'city', 'created_at']);

        foreach ($customers as $c) {
            $events->push([
                'occurred_at' => $c->created_at,
                'category' => 'workshop',
                'category_label' => 'Atelier & Clients',
                'badge_class' => 'bg-primary',
                'icon' => 'bi-person-plus-fill',
                'actor' => $tenant->name,
                'title' => "Nouveau client enregistré : {$c->name}",
                'details' => trim(implode(' · ', array_filter([$c->phone, $c->city]))),
                'ip' => null,
            ]);
        }

        // 3. Véhicules enregistrés
        $vehicles = Vehicle::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(60)
            ->get(['id', 'brand', 'model', 'license_plate', 'year', 'created_at']);

        foreach ($vehicles as $v) {
            $events->push([
                'occurred_at' => $v->created_at,
                'category' => 'workshop',
                'category_label' => 'Atelier & Clients',
                'badge_class' => 'bg-primary',
                'icon' => 'bi-car-front-fill',
                'actor' => $tenant->name,
                'title' => trim("Véhicule ajouté : {$v->brand} {$v->model}"),
                'details' => trim(implode(' · ', array_filter([$v->license_plate, $v->year ? "Année {$v->year}" : null]))),
                'ip' => null,
            ]);
        }

        // 4. Rendez-vous
        $appointments = Appointment::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(60)
            ->get(['id', 'reason', 'status', 'scheduled_at', 'created_at']);

        foreach ($appointments as $a) {
            $events->push([
                'occurred_at' => $a->created_at,
                'category' => 'workshop',
                'category_label' => 'Atelier & Clients',
                'badge_class' => 'bg-primary',
                'icon' => 'bi-calendar-event-fill',
                'actor' => $tenant->name,
                'title' => 'Rendez-vous : '.($a->reason ?: 'Atelier'),
                'details' => trim(implode(' · ', array_filter([
                    $a->scheduled_at ? 'Prévu le '.$a->scheduled_at->format('d/m/Y H:i') : null,
                    'Statut : '.$a->status,
                ]))),
                'ip' => null,
            ]);
        }

        // 5. Ordres de réparation
        $orders = RepairOrder::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(60)
            ->get(['id', 'order_number', 'status', 'total_ttc', 'created_at']);

        foreach ($orders as $o) {
            $events->push([
                'occurred_at' => $o->created_at,
                'category' => 'workshop',
                'category_label' => 'Atelier & Clients',
                'badge_class' => 'bg-primary',
                'icon' => 'bi-wrench-adjustable-circle-fill',
                'actor' => $tenant->name,
                'title' => "Ordre de réparation {$o->order_number}",
                'details' => 'Statut : '.$o->status.' · Total : '.number_format((int) $o->total_ttc, 0, ',', ' ').' FCFA',
                'ip' => null,
            ]);
        }

        // 6. Visites techniques (PV)
        $inspections = TechnicalInspection::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(40)
            ->get(['id', 'pv_number', 'verdict', 'created_at']);

        foreach ($inspections as $insp) {
            $events->push([
                'occurred_at' => $insp->created_at,
                'category' => 'workshop',
                'category_label' => 'Atelier & Clients',
                'badge_class' => 'bg-primary',
                'icon' => 'bi-clipboard2-check-fill',
                'actor' => $tenant->name,
                'title' => "PV Contrôle technique {$insp->pv_number}",
                'details' => 'Verdict : '.($insp->verdict ?: 'En cours'),
                'ip' => null,
            ]);
        }

        // 7. Sinistres Assurance
        $claims = InsuranceClaim::withoutTenantScope()
            ->where(fn ($q) => $q->where('tenant_id', $tid)->orWhere('insurance_tenant_id', $tid)->orWhere('garage_tenant_id', $tid))
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(40)
            ->get(['id', 'claim_number', 'status', 'estimated_amount', 'created_at']);

        foreach ($claims as $cl) {
            $events->push([
                'occurred_at' => $cl->created_at,
                'category' => 'workshop',
                'category_label' => 'Atelier & Clients',
                'badge_class' => 'bg-primary',
                'icon' => 'bi-file-earmark-medical-fill',
                'actor' => $tenant->name,
                'title' => "Dossier sinistre {$cl->claim_number}",
                'details' => 'Statut : '.$cl->status.($cl->estimated_amount ? ' · Estimé : '.number_format((int) $cl->estimated_amount, 0, ',', ' ').' FCFA' : ''),
                'ip' => null,
            ]);
        }

        // 8. Devis
        $quotes = Quote::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(60)
            ->get(['id', 'quote_number', 'status', 'total_ttc', 'created_at']);

        foreach ($quotes as $q) {
            $events->push([
                'occurred_at' => $q->created_at,
                'category' => 'billing',
                'category_label' => 'Factures & Devis',
                'badge_class' => 'bg-info text-dark',
                'icon' => 'bi-file-earmark-text-fill',
                'actor' => $tenant->name,
                'title' => "Devis {$q->quote_number} créé",
                'details' => 'Statut : '.$q->status.' · Montant : '.number_format((int) $q->total_ttc, 0, ',', ' ').' FCFA',
                'ip' => null,
            ]);
        }

        // 9. Factures
        $invoices = Invoice::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(60)
            ->get(['id', 'invoice_number', 'status', 'total_ttc', 'paid_amount', 'created_at']);

        foreach ($invoices as $inv) {
            $events->push([
                'occurred_at' => $inv->created_at,
                'category' => 'billing',
                'category_label' => 'Factures & Devis',
                'badge_class' => 'bg-info text-dark',
                'icon' => 'bi-receipt-cutoff',
                'actor' => $tenant->name,
                'title' => "Facture {$inv->invoice_number}",
                'details' => 'Statut : '.$inv->status.' · Total : '.number_format((int) $inv->total_ttc, 0, ',', ' ').' FCFA · Payé : '.number_format((int) $inv->paid_amount, 0, ',', ' ').' FCFA',
                'ip' => null,
            ]);
        }

        // 10. Dépenses
        $expenses = Expense::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(40)
            ->get(['id', 'description', 'amount', 'category', 'created_by', 'created_at']);

        foreach ($expenses as $exp) {
            $events->push([
                'occurred_at' => $exp->created_at,
                'category' => 'billing',
                'category_label' => 'Factures & Devis',
                'badge_class' => 'bg-info text-dark',
                'icon' => 'bi-cash-stack',
                'actor' => $exp->created_by ? ($userNames[$exp->created_by] ?? $tenant->name) : $tenant->name,
                'title' => 'Dépense enregistrée : '.($exp->description ?: 'Charge atelier'),
                'details' => number_format((int) $exp->amount, 0, ',', ' ').' FCFA'.($exp->category ? " · {$exp->category}" : ''),
                'ip' => null,
            ]);
        }

        // 11. Annonces Marketplace (Pièces & Voitures)
        $products = Product::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(60)
            ->get(['id', 'title', 'listing_type', 'price', 'stock_quantity', 'is_published', 'created_at']);

        foreach ($products as $p) {
            $isVeh = $p->listing_type === Product::TYPE_VEHICLE;
            $events->push([
                'occurred_at' => $p->created_at,
                'category' => 'marketplace_sos',
                'category_label' => 'Marketplace & SOS',
                'badge_class' => 'bg-success',
                'icon' => $isVeh ? 'bi-car-front-fill' : 'bi-shop',
                'actor' => $tenant->name,
                'title' => ($isVeh ? 'Voiture publiée' : 'Pièce auto publiée')." : {$p->title}",
                'details' => number_format((int) $p->price, 0, ',', ' ').' FCFA · Stock : '.$p->stock_quantity.' · '.($p->is_published ? 'En ligne' : 'Hors ligne / Vendu'),
                'ip' => null,
            ]);
        }

        // 12. Offres SOS Dépannage
        $sosOffers = RoadsideSosOffer::where('tenant_id', $tid)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(40)
            ->get(['id', 'price', 'eta_minutes', 'status', 'user_id', 'created_at']);

        foreach ($sosOffers as $offer) {
            $events->push([
                'occurred_at' => $offer->created_at,
                'category' => 'marketplace_sos',
                'category_label' => 'Marketplace & SOS',
                'badge_class' => 'bg-success',
                'icon' => 'bi-broadcast-pin',
                'actor' => $offer->user_id ? ($userNames[$offer->user_id] ?? $tenant->name) : $tenant->name,
                'title' => 'Offre SOS Dépannage envoyée',
                'details' => 'Tarif : '.number_format((int) $offer->price, 0, ',', ' ').' FCFA · ETA : '.$offer->eta_minutes.' min · Statut : '.$offer->status,
                'ip' => null,
            ]);
        }

        // 13. Paiements d'abonnement
        $payments = Payment::withoutTenantScope()
            ->where('tenant_id', $tid)
            ->where('payable_type', Tenant::class)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('created_at')
            ->take(30)
            ->get(['id', 'amount', 'currency', 'status', 'payment_method', 'created_at']);

        foreach ($payments as $pay) {
            $events->push([
                'occurred_at' => $pay->created_at,
                'category' => 'subscription',
                'category_label' => 'Admin & Abonnement',
                'badge_class' => 'bg-warning text-dark',
                'icon' => 'bi-credit-card-fill',
                'actor' => $tenant->name,
                'title' => 'Paiement abonnement MboaCar',
                'details' => number_format((int) $pay->amount, 0, ',', ' ').' '.($pay->currency ?: 'XAF').' · '.$pay->payment_method.' · Statut : '.$pay->status,
                'ip' => null,
            ]);
        }

        return $events
            ->sortByDesc(fn (array $e) => $e['occurred_at']?->getTimestamp() ?? 0)
            ->values();
    }

    private function filterTimeline(Collection $events, string $category, string $search): Collection
    {
        return $events->filter(function (array $e) use ($category, $search) {
            if ($category !== 'all' && $e['category'] !== $category) {
                return false;
            }
            if ($search !== '') {
                $haystack = mb_strtolower($e['title'].' '.$e['details'].' '.$e['actor'].' '.($e['ip'] ?? ''));

                return str_contains($haystack, mb_strtolower($search));
            }

            return true;
        })->values();
    }

    private function resolveLastActivityAt(Tenant $tenant, Collection $currentEvents): ?Carbon
    {
        $first = $currentEvents->first();
        if ($first && $first['occurred_at'] instanceof Carbon) {
            return $first['occurred_at'];
        }

        $latestAudit = AuditLog::where('tenant_id', $tenant->id)->max('created_at');

        return $latestAudit ? Carbon::parse($latestAudit) : null;
    }

    private function resolveHealthBadge(?Carbon $lastActivityAt): array
    {
        if (! $lastActivityAt) {
            return [
                'label' => 'Aucune activité enregistrée',
                'class' => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
                'icon' => 'bi-dash-circle',
            ];
        }

        $days = (int) $lastActivityAt->diffInDays(now());
        if ($days === 0) {
            return [
                'label' => 'Actif aujourd\'hui',
                'class' => 'bg-success-subtle text-success border border-success-subtle',
                'icon' => 'bi-activity',
            ];
        }
        if ($days <= 7) {
            return [
                'label' => "Actif il y a {$days} jour(s)",
                'class' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                'icon' => 'bi-clock-history',
            ];
        }

        return [
            'label' => "Inactif depuis {$days} jours",
            'class' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'icon' => 'bi-exclamation-triangle',
        ];
    }

    private function humanizeAuditAction(string $action): string
    {
        return match ($action) {
            'auth.login_success' => 'Connexion réussie à l\'espace professionnel',
            'auth.login_failed' => 'Tentative de connexion échouée (mot de passe incorrect)',
            'auth.login_suspended_tenant_blocked' => 'Tentative de connexion bloquée (établissement suspendu)',
            'auth.login_inactive_blocked' => 'Tentative de connexion bloquée (compte désactivé)',
            'auth.logout' => 'Déconnexion de l\'espace professionnel',
            'auth.sso_login' => 'Connexion SSO automatique',
            'admin.tenant_suspended' => 'Établissement suspendu par l\'administration',
            'admin.tenant_reactivated' => 'Établissement réactivé par l\'administration',
            'admin.trial_extended' => 'Période d\'essai prolongée par l\'administration',
            'admin.ambassador_updated' => 'Jours gratuits / Statut Ambassadeur mis à jour par l\'administration',
            'admin.tenant_phone_verified_manually' => 'Numéro WhatsApp validé manuellement par l\'administration',
            'admin.impersonate_started' => 'Session support démarrée par l\'administration',
            default => str_replace(['_', '.'], [' ', ' · '], ucfirst($action)),
        };
    }
}
