<div class="d-flex flex-grow-1">
    @php
        $currentAdminUser = auth('admin')->user();
        $navGroups = [
            [
                'title' => 'Pilotage',
                'items' => [
                    ['key' => 'overview', 'route' => 'admin.dashboard', 'label' => "Vue d'ensemble", 'icon' => 'bi-speedometer2'],
                    ['key' => 'tenants', 'route' => 'admin.tenants', 'label' => 'Établissements', 'icon' => 'bi-buildings', 'badge' => $tenantCounts['expiring_7d'] ?? 0],
                    ['key' => 'ai_diagnostics', 'route' => 'admin.ai_diagnostics', 'label' => 'Modération IA Auto', 'icon' => 'bi-stars'],
                    ['key' => 'messages', 'route' => 'admin.messages', 'label' => 'Messagerie', 'icon' => 'bi-chat-dots', 'badge' => $unreadAdminMessages],
                ],
            ],
            [
                'title' => 'Croissance & Marketplace',
                'items' => [
                    ['key' => 'affiliation', 'route' => 'admin.affiliation', 'label' => 'Affiliation', 'icon' => 'bi-ticket-perforated'],
                    ['key' => 'categories', 'route' => 'admin.categories', 'label' => 'Catégories', 'icon' => 'bi-tags'],
                    ['key' => 'banners', 'route' => 'admin.banners', 'label' => 'Bannières Publicitaires', 'icon' => 'bi-megaphone'],
                    ['key' => 'testimonials', 'route' => 'admin.testimonials', 'label' => 'Témoignages', 'icon' => 'bi-star'],
                    ['key' => 'partners', 'route' => 'admin.partners', 'label' => 'Partenaires', 'icon' => 'bi-award'],
                    ['key' => 'countries', 'route' => 'admin.countries', 'label' => 'Pays & Indicatifs', 'icon' => 'bi-globe-europe-africa'],
                    ['key' => 'terms', 'route' => 'admin.terms', 'label' => "Conditions d'utilisation", 'icon' => 'bi-file-earmark-text'],
                    ['key' => 'privacy', 'route' => 'admin.privacy', 'label' => 'Politique de confidentialité', 'icon' => 'bi-shield-check'],
                ],
            ],
            [
                'title' => 'Système & Sécurité',
                'items' => [
                    ['key' => 'security', 'route' => 'admin.security', 'label' => 'Sécurité & Blocage IP', 'icon' => 'bi-shield-lock'],
                    ['key' => 'admins', 'route' => 'admin.admins', 'label' => 'Administrateurs', 'icon' => 'bi-people-fill'],
                    ['key' => 'settings', 'route' => 'admin.settings', 'label' => 'Paramètres & SEO', 'icon' => 'bi-gear'],
                    ['key' => 'profile', 'route' => 'admin.profile', 'label' => 'Mon Profil', 'icon' => 'bi-person-gear'],
                ],
            ],
        ];
        $navGroups = collect($navGroups)->map(function ($group) use ($currentAdminUser) {
            $group['items'] = collect($group['items'])
                ->filter(fn ($it) => ! $currentAdminUser || $currentAdminUser->canAccessSection($it['key']))
                ->values()
                ->all();

            return $group;
        })->filter(fn ($g) => count($g['items']) > 0)->all();
    @endphp

    {{-- Sidebar verticale (Desktop) --}}
    <aside class="d-none d-lg-flex flex-column bg-white border-end p-3 flex-shrink-0" style="width: 265px;">
        @foreach($navGroups as $group)
            <div class="mb-3">
                <div class="text-uppercase text-muted fw-bold px-2 mb-1" style="font-size: 0.7rem; letter-spacing: 0.04em;">
                    {{ $group['title'] }}
                </div>
                <ul class="nav nav-pills flex-column gap-1">
                    @foreach($group['items'] as $item)
                        <li class="nav-item">
                            <a
                                href="{{ route($item['route']) }}"
                                class="nav-link sidebar-link w-100 text-start d-flex align-items-center justify-content-between py-2 px-3 small {{ $activeSection === $item['key'] ? 'active' : '' }}"
                            >
                                <span class="d-flex align-items-center gap-2">
                                    <i class="bi {{ $item['icon'] }}"></i>
                                    <span>{{ $item['label'] }}</span>
                                </span>
                                @if(!empty($item['badge']) && $item['badge'] > 0)
                                    <span class="badge bg-danger rounded-pill">{{ $item['badge'] }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </aside>

    {{-- Sidebar mobile (Offcanvas) --}}
    <div id="adminMobileSidebar" class="offcanvas offcanvas-start" tabindex="-1">
        <div class="offcanvas-header border-bottom">
            <h5 class="offcanvas-title fw-bold">
                <i class="bi bi-shield-check text-primary me-2"></i>Menu Admin
            </h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body">
            @foreach($navGroups as $group)
                <div class="mb-3">
                    <div class="text-uppercase text-muted fw-bold px-2 mb-1" style="font-size: 0.7rem;">
                        {{ $group['title'] }}
                    </div>
                    <ul class="nav nav-pills flex-column gap-1">
                        @foreach($group['items'] as $item)
                            <li class="nav-item">
                                <a
                                    href="{{ route($item['route']) }}"
                                    class="nav-link sidebar-link w-100 text-start d-flex align-items-center justify-content-between py-2 px-3 small {{ $activeSection === $item['key'] ? 'active' : '' }}"
                                >
                                    <span class="d-flex align-items-center gap-2">
                                        <i class="bi {{ $item['icon'] }}"></i>
                                        <span>{{ $item['label'] }}</span>
                                    </span>
                                    @if(!empty($item['badge']) && $item['badge'] > 0)
                                        <span class="badge bg-danger rounded-pill">{{ $item['badge'] }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Contenu principal --}}
    <div class="flex-grow-1 p-3 p-md-4 overflow-auto">
        @if($feedbackMessage || session('admin_success'))
            <div class="alert alert-success border-0 shadow-sm alert-dismissible fade show mb-4">
                <i class="bi bi-check-circle-fill me-2"></i>{{ $feedbackMessage ?: session('admin_success') }}
            </div>
        @endif

        @if($feedbackError)
            <div class="alert alert-danger border-0 shadow-sm alert-dismissible fade show mb-4">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $feedbackError }}
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger border-0 shadow-sm mb-4 small">
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- 1. VUE D'ENSEMBLE --}}
        @if($activeSection === 'overview')
            @php
                $renderTrend = function (array $trend) {
                    $dir = $trend['direction'] ?? 'stable';
                    $pct = $trend['percent'] ?? 0;
                    if ($dir === 'up') {
                        return '<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-graph-up-arrow me-1"></i>En hausse (+'.$pct.'%)</span>';
                    }
                    if ($dir === 'down') {
                        return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="bi bi-graph-down-arrow me-1"></i>En baisse ('.$pct.'%)</span>';
                    }
                    return '<span class="badge bg-secondary-subtle text-secondary border"><i class="bi bi-dash-lg me-1"></i>Stable (0%)</span>';
                };
            @endphp

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-0">Vue d'ensemble Financière & Abonnements</h1>
                    <p class="text-muted small mb-0">Chiffre d'affaires, comparatifs mensuels (hausse/baisse), abonnés payants et essais gratuits</p>
                </div>
                <div class="btn-group btn-group-sm" role="group">
                    <button type="button" wire:click="setAnalyticsMonths(6)" class="btn {{ $analyticsMonths === 6 ? 'btn-primary' : 'btn-outline-secondary' }}">6 mois</button>
                    <button type="button" wire:click="setAnalyticsMonths(12)" class="btn {{ $analyticsMonths === 12 ? 'btn-primary' : 'btn-outline-secondary' }}">12 mois</button>
                </div>
            </div>

            @if(($kpis['expiringSoonCount'] ?? 0) > 0)
                <div class="alert alert-warning border-0 shadow-sm rounded-4 d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                    <div class="small">
                        <i class="bi bi-bell-fill text-warning me-2"></i>
                        <strong>{{ $kpis['expiringSoonCount'] }} établissement(s)</strong> arrive(nt) à échéance dans <strong>7 jours ou moins</strong> (ou est/sont expiré(s)).
                    </div>
                    <a href="{{ route('admin.tenants') }}" class="btn btn-warning btn-sm fw-semibold text-dark">
                        <i class="bi bi-send-check me-1"></i>Relancer par WhatsApp / E-mail
                    </a>
                </div>
            @endif

            {{-- Ligne 1 : Chiffre d'affaires & Revenus --}}
            <div class="row g-3 mb-3">
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <span class="small text-muted">CA Total Encaissé</span>
                            <i class="bi bi-cash-stack text-success fs-5"></i>
                        </div>
                        <div class="h4 fw-bold text-dark mb-1">{{ number_format($analytics['total_revenue'], 0, ',', ' ') }} FCFA</div>
                        <div class="small text-muted">{{ $analytics['total_payments_count'] }} paiement(s) validé(s)</div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <span class="small text-muted">CA Mois en cours</span>
                            <i class="bi bi-bar-chart-line text-primary fs-5"></i>
                        </div>
                        <div class="h4 fw-bold text-primary mb-1">{{ number_format($analytics['current_month_revenue'], 0, ',', ' ') }} FCFA</div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                            {!! $renderTrend($analytics['revenue_trend']) !!}
                            <span class="text-muted" style="font-size: 0.72rem;">vs {{ number_format($analytics['previous_month_revenue'], 0, ',', ' ') }} FCFA mois dernier</span>
                        </div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <span class="small text-muted">MRR Estimé</span>
                            <i class="bi bi-repeat text-info fs-5"></i>
                        </div>
                        <div class="h4 fw-bold mb-1">{{ number_format($kpis['mrr'], 0, ',', ' ') }} FCFA</div>
                        <div class="small text-muted">{{ $kpis['activeTenants'] }} payant(s) × {{ number_format($subscriptionPrice, 0, ',', ' ') }} FCFA</div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <span class="small text-muted">Taux de Conversion</span>
                            <i class="bi bi-percent text-warning fs-5"></i>
                        </div>
                        <div class="h4 fw-bold text-dark mb-1">{{ $analytics['conversion_rate'] }} %</div>
                        <div class="small text-muted">{{ $kpis['activeTenants'] }} payant(s) sur {{ $kpis['totalTenants'] }} compte(s)</div>
                    </div></div>
                </div>
            </div>

            {{-- Ligne 2 : Abonnés payants vs Essais gratuits & Nouveaux abonnés --}}
            <div class="row g-3 mb-4">
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                        <div class="small text-muted mb-1">Abonnés Payants (Actifs)</div>
                        <div class="h3 fw-bold text-success mb-1">{{ $kpis['activeTenants'] }}</div>
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            {!! $renderTrend($analytics['paid_trend']) !!}
                            <span class="text-muted" style="font-size: 0.72rem;">{{ $analytics['current_month_paid'] }} payé(s) ce mois vs {{ $analytics['previous_month_paid'] }}</span>
                        </div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                        <div class="small text-muted mb-1">Essais Gratuits en cours</div>
                        <div class="h3 fw-bold text-primary mb-1">{{ $kpis['trialTenants'] }}</div>
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            {!! $renderTrend($analytics['trial_trend']) !!}
                            <span class="text-muted" style="font-size: 0.72rem;">{{ $analytics['current_month_trials'] }} ce mois vs {{ $analytics['previous_month_trials'] }}</span>
                        </div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                        <div class="small text-muted mb-1">Nouveaux Abonnés (Ce mois)</div>
                        <div class="h3 fw-bold text-dark mb-1">{{ $analytics['current_month_new_tenants'] }}</div>
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            {!! $renderTrend($analytics['new_tenants_trend']) !!}
                            <span class="text-muted" style="font-size: 0.72rem;">vs {{ $analytics['previous_month_new_tenants'] }} le mois dernier</span>
                        </div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                        <div class="small text-muted mb-1">Impayés / Échéances ≤ 7j</div>
                        <div class="h3 fw-bold text-danger mb-1">{{ $kpis['pastDueTenants'] }} <span class="fs-6 fw-normal text-muted">/ {{ $kpis['expiringSoonCount'] }} à relancer</span></div>
                        <div class="small text-muted">
                            <span class="me-2"><i class="bi bi-wrench-adjustable text-primary"></i> {{ $tenantCounts['garage'] }} Garages</span>
                            <span class="me-2"><i class="bi bi-clipboard2-check text-info"></i> {{ $tenantCounts['centre_technique'] }} CT</span>
                            <span><i class="bi bi-shield-check text-success"></i> {{ $tenantCounts['assurance'] }} Assur.</span>
                        </div>
                    </div></div>
                </div>
            </div>

            {{-- Comparatif Mensuel (Graphique + Tableau) --}}
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="fw-bold"><i class="bi bi-calendar3 text-primary me-2"></i>Comparatif Mensuel ({{ $analyticsMonths }} derniers mois)</span>
                        <div class="small text-muted">Évolution du chiffre d'affaires, des abonnés payants, des essais gratuits et des nouveaux inscrits</div>
                    </div>
                </div>
                <div class="card-body border-bottom bg-light-subtle">
                    <div class="d-flex align-items-end justify-content-between gap-2" style="height: 150px;">
                        @foreach($analytics['monthly_chart'] as $mc)
                            <div class="flex-fill d-flex flex-column align-items-center justify-content-end h-100">
                                <div class="text-muted fw-semibold mb-1" style="font-size: 0.68rem;">
                                    {{ $mc['revenue'] > 0 ? number_format($mc['revenue'], 0, ',', ' ') : '0' }}
                                </div>
                                <div
                                    class="w-100 rounded-top {{ ($mc['revenue_trend']['direction'] ?? 'stable') === 'down' ? 'bg-danger' : 'bg-primary' }}"
                                    style="max-width: 48px; height: {{ max(4, $mc['bar_percent']) }}%; opacity: {{ $mc['revenue'] > 0 ? '0.9' : '0.2' }}; transition: height 0.3s;"
                                    title="{{ $mc['label'] }} : {{ number_format($mc['revenue'], 0, ',', ' ') }} FCFA"
                                ></div>
                                <div class="small text-muted mt-1 text-nowrap" style="font-size: 0.7rem;">{{ $mc['short_label'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Mois</th>
                                <th>Chiffre d'affaires</th>
                                <th>Tendance CA</th>
                                <th>Abonnés payants</th>
                                <th>Essais gratuits</th>
                                <th>Nouveaux inscrits</th>
                                <th class="pe-3">Tendance Inscrits</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($analytics['monthly_comparison'] as $row)
                                <tr>
                                    <td class="ps-3 fw-semibold">{{ $row['label'] }}</td>
                                    <td class="fw-bold text-dark">
                                        {{ number_format($row['revenue'], 0, ',', ' ') }} FCFA
                                        <span class="text-muted fw-normal small">({{ $row['transactions_count'] }} paiem.)</span>
                                    </td>
                                    <td>{!! $renderTrend($row['revenue_trend']) !!}</td>
                                    <td>
                                        <span class="fw-semibold text-success">{{ $row['paid_subscribers'] }}</span>
                                        <span class="ms-1">{!! $renderTrend($row['paid_trend']) !!}</span>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-primary">{{ $row['trial_signups'] }}</span>
                                    </td>
                                    <td class="fw-semibold">{{ $row['new_tenants'] }}</td>
                                    <td class="pe-3">{!! $renderTrend($row['new_tenants_trend']) !!}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <div class="card-header bg-white fw-bold py-3">Paiements récents</div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 align-middle">
                                <thead class="table-light">
                                    <tr><th>Établissement</th><th>Référence</th><th>Montant</th><th>Statut</th><th>Date</th></tr>
                                </thead>
                                <tbody>
                                    @forelse($recentPayments as $p)
                                    <tr>
                                        <td class="small fw-semibold">{{ $p->tenant?->name ?? '—' }}</td>
                                        <td><code>{{ $p->reference_code }}</code></td>
                                        <td class="fw-semibold">{{ number_format($p->amount, 0, ',', ' ') }} {{ $p->currency }}</td>
                                        <td><span class="badge {{ $p->status === 'success' ? 'bg-success' : 'bg-warning text-dark' }}">{{ $p->status }}</span></td>
                                        <td class="small text-muted">{{ $p->created_at?->format('d/m H:i') }}</td>
                                    </tr>
                                    @empty
                                    <tr><td colspan="5" class="text-center text-muted py-3">Aucun paiement.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <div class="card-header bg-white fw-bold py-3">Derniers événements d'audit</div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 align-middle">
                                <thead class="table-light">
                                    <tr><th>Action</th><th>IP</th><th>Date</th></tr>
                                </thead>
                                <tbody>
                                    @forelse($auditLogs as $log)
                                    <tr>
                                        <td><code>{{ $log->action }}</code></td>
                                        <td class="small text-muted">{{ $log->ip_address }}</td>
                                        <td class="small text-muted">{{ $log->created_at?->format('d/m H:i') }}</td>
                                    </tr>
                                    @empty
                                    <tr><td colspan="3" class="text-center text-muted py-3">Aucun log.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- 2. ÉTABLISSEMENTS (GARAGES, CENTRES TECHNIQUES, ASSURANCES AUTO) --}}
        @if($activeSection === 'tenants')
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-0">Gestion des Établissements ({{ $tenantCounts['total'] }})</h1>
                    <p class="text-muted small mb-0">Garages, Centres Techniques et Assurances Auto — Suivi des abonnements et relances WhatsApp / E-mail à J-7</p>
                </div>
                @if($tenantCounts['expiring_7d'] > 0)
                    <button
                        type="button"
                        wire:click="remindAllExpiringTenants"
                        wire:loading.attr="disabled"
                        wire:confirm="Envoyer une relance E-mail + WhatsApp à tous les {{ $tenantCounts['expiring_7d'] }} établissement(s) à 7 jours ou moins de leur échéance ?"
                        class="btn btn-warning btn-sm fw-semibold text-dark"
                    >
                        <i class="bi bi-megaphone-fill me-1"></i>Relancer tous les comptes ≤ 7j ({{ $tenantCounts['expiring_7d'] }})
                    </button>
                @endif
            </div>

            {{-- Cartes filtres rapides --}}
            <div class="row g-2 mb-3">
                <div class="col-6 col-md">
                    <button type="button" wire:click="resetTenantFilters" class="card border-0 shadow-sm rounded-3 w-100 text-start p-2 {{ $tenantTypeFilter === 'all' && $tenantStatusFilter === 'all' ? 'border border-primary bg-primary-subtle' : 'bg-white' }}">
                        <div class="small text-muted">Total</div>
                        <div class="h5 fw-bold mb-0">{{ $tenantCounts['total'] }}</div>
                    </button>
                </div>
                <div class="col-6 col-md">
                    <button type="button" wire:click="$set('tenantTypeFilter', 'garage')" class="card border-0 shadow-sm rounded-3 w-100 text-start p-2 {{ $tenantTypeFilter === 'garage' ? 'border border-primary bg-primary-subtle' : 'bg-white' }}">
                        <div class="small text-muted"><i class="bi bi-wrench-adjustable text-primary me-1"></i>Garages</div>
                        <div class="h5 fw-bold mb-0">{{ $tenantCounts['garage'] }}</div>
                    </button>
                </div>
                <div class="col-6 col-md">
                    <button type="button" wire:click="$set('tenantTypeFilter', 'centre_technique')" class="card border-0 shadow-sm rounded-3 w-100 text-start p-2 {{ $tenantTypeFilter === 'centre_technique' ? 'border border-info bg-info-subtle' : 'bg-white' }}">
                        <div class="small text-muted"><i class="bi bi-clipboard2-check text-info me-1"></i>Centres Techniques</div>
                        <div class="h5 fw-bold mb-0">{{ $tenantCounts['centre_technique'] }}</div>
                    </button>
                </div>
                <div class="col-6 col-md">
                    <button type="button" wire:click="$set('tenantTypeFilter', 'assurance')" class="card border-0 shadow-sm rounded-3 w-100 text-start p-2 {{ $tenantTypeFilter === 'assurance' ? 'border border-success bg-success-subtle' : 'bg-white' }}">
                        <div class="small text-muted"><i class="bi bi-shield-check text-success me-1"></i>Assurances Auto</div>
                        <div class="h5 fw-bold mb-0">{{ $tenantCounts['assurance'] }}</div>
                    </button>
                </div>
                <div class="col-6 col-md">
                    <button type="button" wire:click="$set('tenantStatusFilter', 'ambassador')" class="card border-0 shadow-sm rounded-3 w-100 text-start p-2 {{ $tenantStatusFilter === 'ambassador' ? 'border border-warning bg-warning-subtle' : 'bg-white' }}">
                        <div class="small text-muted"><i class="bi bi-award-fill text-warning me-1"></i>Ambassadeurs</div>
                        <div class="h5 fw-bold text-warning-emphasis mb-0">{{ $tenantCounts['ambassadors'] ?? 0 }}</div>
                    </button>
                </div>
                <div class="col-6 col-md">
                    <button type="button" wire:click="$set('tenantStatusFilter', 'expiring_7d')" class="card border-0 shadow-sm rounded-3 w-100 text-start p-2 {{ $tenantStatusFilter === 'expiring_7d' ? 'border border-danger bg-danger-subtle' : 'bg-white' }}">
                        <div class="small text-muted"><i class="bi bi-alarm text-danger me-1"></i>Échéance ≤ 7 jours</div>
                        <div class="h5 fw-bold text-danger mb-0">{{ $tenantCounts['expiring_7d'] }}</div>
                    </button>
                </div>
                <div class="col-6 col-md">
                    <button type="button" wire:click="$set('tenantStatusFilter', 'inactive_7d')" class="card border-0 shadow-sm rounded-3 w-100 text-start p-2 {{ $tenantStatusFilter === 'inactive_7d' ? 'border border-secondary bg-secondary-subtle' : 'bg-white' }}">
                        <div class="small text-muted"><i class="bi bi-person-exclamation text-secondary me-1"></i>À accompagner (7j+)</div>
                        <div class="h5 fw-bold text-secondary mb-0">{{ $tenantCounts['inactive_7d'] ?? 0 }}</div>
                    </button>
                </div>
            </div>

            {{-- Barre de recherche & filtres --}}
            <div class="card border-0 shadow-sm rounded-4 mb-3">
                <div class="card-body py-2 px-3">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <input wire:model.live.debounce.300ms="tenantSearch" type="text" class="form-control form-control-sm" placeholder="Rechercher par nom, sous-domaine, email, téléphone ou ville...">
                        </div>
                        <div class="col-md-3">
                            <select wire:model.live="tenantTypeFilter" class="form-select form-select-sm no-select2">
                                <option value="all">Tous les types</option>
                                <option value="garage">Garage / Atelier</option>
                                <option value="centre_technique">Centre Technique</option>
                                <option value="assurance">Assurance Auto</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <select wire:model.live="tenantStatusFilter" class="form-select form-select-sm no-select2">
                                <option value="all">Tous les statuts</option>
                                <option value="ambassador">Partenaires Ambassadeurs</option>
                                <option value="expiring_7d">Échéance ≤ 7 jours (À relancer)</option>
                                <option value="inactive_7d">À accompagner (inactifs 7j+ / jamais connectés)</option>
                                <option value="active">Payants actifs</option>
                                <option value="trialing">Essais gratuits</option>
                                <option value="past_due">Impayés (délai de grâce)</option>
                                <option value="expired">Expirés</option>
                                <option value="suspended">Suspendus</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Établissement</th>
                                <th>Type</th>
                                <th>Contact</th>
                                <th>Statut</th>
                                <th>Échéance / Relance</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($filteredTenants as $t)
                                @php
                                    $meta = $tenantMeta[$t->id] ?? [];
                                    $type = $t->type ?: 'garage';
                                    $typeBadge = match ($type) {
                                        'centre_technique' => ['label' => 'Centre Technique', 'class' => 'bg-info-subtle text-info-emphasis border border-info-subtle', 'icon' => 'bi-clipboard2-check'],
                                        'assurance' => ['label' => 'Assurance Auto', 'class' => 'bg-success-subtle text-success border border-success-subtle', 'icon' => 'bi-shield-check'],
                                        default => ['label' => 'Garage', 'class' => 'bg-primary-subtle text-primary border border-primary-subtle', 'icon' => 'bi-wrench-adjustable'],
                                    };
                                    $statusBadge = match ($t->status) {
                                        'active' => ['label' => 'Payant actif', 'class' => 'bg-success'],
                                        'trialing' => ['label' => 'Essai gratuit', 'class' => 'bg-primary'],
                                        'past_due' => ['label' => 'Impayé (grâce)', 'class' => 'bg-warning text-dark'],
                                        'expired' => ['label' => 'Expiré', 'class' => 'bg-danger'],
                                        'suspended' => ['label' => 'Suspendu', 'class' => 'bg-dark'],
                                        default => ['label' => $t->status, 'class' => 'bg-secondary'],
                                    };
                                    $daysLeft = $meta['days_remaining'] ?? null;
                                    $canRemind = ! empty($meta['can_remind']);
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold d-flex flex-wrap align-items-center gap-1">
                                            <span>{{ $t->name }}</span>
                                            @if($t->is_ambassador)
                                                <span class="badge bg-warning text-dark" title="{{ $t->ambassador_note ?: 'Partenaire Ambassadeur' }}">
                                                    <i class="bi bi-award-fill me-1"></i>Ambassadeur
                                                </span>
                                            @endif
                                            @if($t->isPhoneVerificationPending())
                                                <span class="badge {{ $t->isPhoneVerificationExpired() ? 'bg-danger' : 'bg-secondary' }}" title="Numéro WhatsApp en attente de validation OTP">
                                                    <i class="bi bi-whatsapp me-1"></i>{{ $t->isPhoneVerificationExpired() ? 'WhatsApp expiré' : 'WhatsApp non vérifié ('.$t->phoneVerificationDaysRemaining().'j)' }}
                                                </span>
                                            @endif
                                        </div>
                                        @if($t->ambassador_note)
                                            <div class="text-warning-emphasis" style="font-size: 0.72rem;">
                                                <i class="bi bi-sticky me-1"></i>{{ $t->ambassador_note }}
                                            </div>
                                        @endif
                                        <div class="small text-muted">
                                            <code>{{ $t->slug }}</code>
                                            @if($t->city)
                                                · {{ $t->city }}
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $typeBadge['class'] }}">
                                            <i class="bi {{ $typeBadge['icon'] }} me-1"></i>{{ $typeBadge['label'] }}
                                        </span>
                                    </td>
                                    <td class="small">
                                        <div><i class="bi bi-envelope text-muted me-1"></i>{{ $meta['email'] ?: '—' }}</div>
                                        <div class="text-muted"><i class="bi bi-whatsapp text-success me-1"></i>{{ $meta['phone'] ?: 'Non renseigné' }}</div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $statusBadge['class'] }}">{{ $statusBadge['label'] }}</span>
                                        @if(!empty($meta['activity_badge']))
                                            <div class="mt-1">
                                                <span class="badge {{ $meta['activity_badge']['class'] }}" style="font-size: 0.7rem;">
                                                    <i class="bi bi-activity me-1"></i>{{ $meta['activity_badge']['label'] }}
                                                </span>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="small">
                                        @if(!empty($meta['expires_at']))
                                            <div class="fw-semibold">{{ $meta['expires_at']->format('d/m/Y') }}</div>
                                            @if($daysLeft !== null && $daysLeft > 7)
                                                <span class="text-muted">Dans {{ $daysLeft }} jour(s)</span>
                                            @elseif($daysLeft !== null && $daysLeft > 0)
                                                <span class="badge bg-warning text-dark">Expire dans {{ $daysLeft }}j</span>
                                            @elseif($daysLeft === 0)
                                                <span class="badge bg-danger">Expire aujourd'hui</span>
                                            @elseif($daysLeft !== null)
                                                <span class="badge bg-danger">Expiré ({{ abs($daysLeft) }}j)</span>
                                            @endif
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                        @if(!empty($meta['last_email_reminder_at']) || !empty($meta['last_whatsapp_reminder_at']))
                                            <div class="text-muted mt-1" style="font-size: 0.7rem;">
                                                @if(!empty($meta['last_email_reminder_at']))
                                                    <span class="me-1" title="Dernière relance E-mail"><i class="bi bi-envelope-check text-primary"></i> {{ \Illuminate\Support\Carbon::parse($meta['last_email_reminder_at'])->format('d/m H:i') }}</span>
                                                @endif
                                                @if(!empty($meta['last_whatsapp_reminder_at']))
                                                    <span title="Dernière relance WhatsApp"><i class="bi bi-whatsapp text-success"></i> {{ \Illuminate\Support\Carbon::parse($meta['last_whatsapp_reminder_at'])->format('d/m H:i') }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                            @if($canRemind)
                                                <button
                                                    type="button"
                                                    wire:click="remindTenantWhatsapp({{ $t->id }})"
                                                    wire:loading.attr="disabled"
                                                    class="btn btn-success btn-sm py-0 px-2"
                                                    title="Relancer par WhatsApp (≤ 7 jours)"
                                                >
                                                    <i class="bi bi-whatsapp me-1"></i>WhatsApp
                                                </button>
                                                <button
                                                    type="button"
                                                    wire:click="remindTenantEmail({{ $t->id }})"
                                                    wire:loading.attr="disabled"
                                                    class="btn btn-primary btn-sm py-0 px-2"
                                                    title="Relancer par E-mail (≤ 7 jours)"
                                                >
                                                    <i class="bi bi-envelope-fill me-1"></i>E-mail
                                                </button>
                                                <button
                                                    type="button"
                                                    wire:click="remindTenantBoth({{ $t->id }})"
                                                    wire:loading.attr="disabled"
                                                    class="btn btn-warning btn-sm py-0 px-2 text-dark fw-semibold"
                                                    title="Relancer par WhatsApp + E-mail"
                                                >
                                                    <i class="bi bi-send-check me-1"></i>Les 2
                                                </button>
                                            @endif
                                            @if($t->isPhoneVerificationPending())
                                                <button type="button" wire:click="verifyTenantPhoneManually({{ $t->id }})" class="btn btn-outline-success btn-sm py-0 px-2" title="Valider manuellement le numéro WhatsApp">
                                                    <i class="bi bi-whatsapp me-1"></i>Valider WhatsApp
                                                </button>
                                            @endif
                                            <a
                                                href="{{ route('admin.tenants.history', ['tenant' => $t->id]) }}"
                                                class="btn btn-outline-primary btn-sm py-0 px-2 fw-semibold"
                                                title="Voir tout l'historique d'activité de cet établissement"
                                            >
                                                <i class="bi bi-clock-history me-1"></i>Historique
                                            </a>
                                            <button type="button" wire:click="openAmbassadorModal({{ $t->id }})" class="btn btn-outline-warning text-dark btn-sm py-0 px-2 fw-semibold" title="Offrir des jours gratuits ou gérer le statut Ambassadeur">
                                                <i class="bi bi-award-fill text-warning me-1"></i>Jours / Ambassadeur
                                            </button>
                                            @if($t->status === 'suspended')
                                                <button
                                                    type="button"
                                                    wire:click="reactivateTenant({{ $t->id }})"
                                                    class="btn btn-success btn-sm py-0 px-2 fw-semibold"
                                                    title="Réactiver l'établissement et rétablir l'accès de ses comptes"
                                                >
                                                    <i class="bi bi-check-circle me-1"></i>Réactiver
                                                </button>
                                            @else
                                                <button
                                                    type="button"
                                                    wire:click="suspendTenant({{ $t->id }})"
                                                    wire:confirm="Suspendre « {{ $t->name }} » ? L'établissement ne sera PAS supprimé, mais il disparaîtra immédiatement du site (annuaire, SOS, Marketplace) et aucun de ses comptes pro ne pourra se connecter."
                                                    class="btn btn-outline-danger btn-sm py-0 px-2 fw-semibold"
                                                    title="Suspendre sans supprimer (masque du site/SOS/Marketplace et bloque les connexions)"
                                                >
                                                    <i class="bi bi-pause-circle me-1"></i>Suspendre
                                                </button>
                                            @endif
                                            <button type="button" wire:click="toggleFleetsModule({{ $t->id }})" class="btn btn-sm py-0 px-2 fw-semibold {{ ($t->settings['show_fleets_module'] ?? false) ? 'btn-success' : 'btn-outline-secondary' }}" title="Activer ou masquer le module Flottes B2B pour cet établissement">
                                                <i class="bi bi-buildings me-1"></i>Flottes: {{ ($t->settings['show_fleets_module'] ?? false) ? 'ON' : 'OFF' }}
                                            </button>
                                            <button type="button" wire:click="impersonateTenant({{ $t->id }})" class="btn btn-dark btn-sm py-0 px-2">Support</button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        Aucun établissement trouvé pour les filtres sélectionnés.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Modale Jours Gratuits Personnalisés & Statut Ambassadeur --}}
            @if($ambassadorModalTenantId)
                <div class="modal fade show d-block" tabindex="-1" style="background: rgba(15, 23, 42, 0.55); z-index: 1060;" role="dialog" aria-modal="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content border-0 shadow-lg rounded-4">
                            <div class="modal-header border-bottom">
                                <div>
                                    <h5 class="modal-title fw-bold mb-0 d-flex align-items-center gap-2">
                                        <i class="bi bi-award-fill text-warning"></i>
                                        Jours gratuits &amp; Ambassadeur
                                    </h5>
                                    <div class="small text-muted">{{ $ambassadorModalTenantName }} — n'affecte aucun autre compte</div>
                                </div>
                                <button type="button" class="btn-close" wire:click="closeAmbassadorModal" aria-label="Fermer"></button>
                            </div>

                            <form wire:submit.prevent="saveAmbassadorAccess">
                                <div class="modal-body">
                                    {{-- Mode de calcul --}}
                                    <div class="btn-group w-100 mb-3" role="group">
                                        <button
                                            type="button"
                                            wire:click="$set('ambassadorModalMode', 'add_days')"
                                            class="btn btn-sm {{ $ambassadorModalMode === 'add_days' ? 'btn-primary' : 'btn-outline-secondary' }}"
                                        >
                                            <i class="bi bi-plus-circle me-1"></i>Ajouter / Ajuster des jours
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="$set('ambassadorModalMode', 'set_date')"
                                            class="btn btn-sm {{ $ambassadorModalMode === 'set_date' ? 'btn-primary' : 'btn-outline-secondary' }}"
                                        >
                                            <i class="bi bi-calendar-event me-1"></i>Date de fin exacte
                                        </button>
                                    </div>

                                    @if($ambassadorModalMode === 'add_days')
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold mb-1">Raccourcis rapides</label>
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach([15 => '+15j', 30 => '+30j (1 mois)', 60 => '+60j (2 mois)', 90 => '+90j (3 mois)', 180 => '+180j (6 mois)', 365 => '+365j (1 an)'] as $dVal => $dLabel)
                                                    <button
                                                        type="button"
                                                        wire:click="setAmbassadorQuickDays({{ $dVal }})"
                                                        class="btn btn-sm {{ $ambassadorDays === $dVal ? 'btn-warning text-dark fw-bold' : 'btn-outline-secondary' }}"
                                                    >
                                                        {{ $dLabel }}
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label small fw-semibold">Nombre de jours à ajouter (ou valeur négative pour réduire, 0 pour garder la date)</label>
                                            <input type="number" wire:model="ambassadorDays" min="-365" max="1825" class="form-control" required>
                                            @error('ambassadorDays')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    @else
                                        <div class="mb-3">
                                            <label class="form-label small fw-semibold">Date exacte de fin d'accès gratuit</label>
                                            <input type="date" wire:model="ambassadorEndDate" class="form-control" required>
                                            @error('ambassadorEndDate')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    @endif

                                    <div class="form-check form-switch mb-3 p-2 ps-5 rounded-3 bg-warning-subtle border border-warning-subtle">
                                        <input id="ambassadorFlagSwitch" type="checkbox" wire:model="ambassadorFlag" class="form-check-input">
                                        <label for="ambassadorFlagSwitch" class="form-check-label small fw-semibold text-dark">
                                            <i class="bi bi-award-fill text-warning me-1"></i>Marquer comme Partenaire Ambassadeur
                                        </label>
                                        <div class="text-muted" style="font-size: 0.74rem;">
                                            Affiche un badge doré dans `/admin` et un statut Partenaire Ambassadeur dans l'espace du garage.
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-semibold">Note / Motif interne (optionnel)</label>
                                        <input type="text" wire:model="ambassadorNote" maxlength="255" class="form-control form-control-sm" placeholder="Ex : Garage pilote Douala — Ambassadeur lancement">
                                        @error('ambassadorNote')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="form-check">
                                        <input id="ambassadorNotifyCheck" type="checkbox" wire:model="ambassadorNotifyOwner" class="form-check-input">
                                        <label for="ambassadorNotifyCheck" class="form-check-label small">
                                            Prévenir automatiquement le gérant par E-mail &amp; WhatsApp
                                        </label>
                                    </div>
                                </div>

                                <div class="modal-footer border-top">
                                    <button type="button" class="btn btn-light btn-sm" wire:click="closeAmbassadorModal">Annuler</button>
                                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold" wire:loading.attr="disabled">
                                        <i class="bi bi-check-lg me-1"></i>Appliquer à ce compte
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
        @endif

        {{-- 3. MESSAGERIE --}}
        @if($activeSection === 'messages')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Messagerie Plateforme ({{ $unreadAdminMessages }} non lu(s))</h1>
                <p class="text-muted small mb-0">Communiquez directement avec les garages inscrits</p>
            </div>

            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm rounded-4 p-4">
                        <h2 class="h6 fw-bold mb-3">Envoyer un message à un garage</h2>
                        <form wire:submit="sendAdminMessage" class="vstack gap-3">
                            <div>
                                <label class="form-label small fw-semibold mb-1">Garage destinataire</label>
                                <select wire:model="adminMsgTenantId" class="form-select form-select-sm">
                                    <option value="">Choisir un garage...</option>
                                    @foreach($tenants as $t)
                                        <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->slug }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-semibold mb-1">Objet</label>
                                <input wire:model="adminMsgSubject" type="text" class="form-control form-control-sm" placeholder="Sujet du message">
                            </div>
                            <div>
                                <label class="form-label small fw-semibold mb-1">Message</label>
                                <textarea wire:model="adminMsgBody" rows="4" class="form-control form-control-sm" placeholder="Votre message..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm fw-semibold">Envoyer le message</button>
                        </form>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <div class="card-header bg-white fw-bold py-3">Derniers échanges</div>
                        <div class="list-group list-group-flush">
                            @forelse($adminMessages as $msg)
                                <div class="list-group-item p-3">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="fw-bold small">
                                            {{ $msg->sender_name }}
                                            @if($msg->tenant)
                                                <span class="badge bg-light text-dark border ms-1">{{ $msg->tenant->name }}</span>
                                            @endif
                                        </span>
                                        <span class="small text-muted">{{ $msg->created_at?->format('d/m/Y H:i') }}</span>
                                    </div>
                                    <div class="small fw-semibold text-primary mb-1">{{ $msg->subject }}</div>
                                    <div class="small text-muted mb-2">{{ $msg->body }}</div>

                                    @if($replyingMsgId === $msg->id)
                                        <form wire:submit="submitAdminReply" class="d-flex gap-2">
                                            <input wire:model="adminReplyBody" type="text" class="form-control form-control-sm" placeholder="Votre réponse...">
                                            <button type="submit" class="btn btn-primary btn-sm">Envoyer</button>
                                            <button type="button" wire:click="$set('replyingMsgId', null)" class="btn btn-outline-secondary btn-sm">Annuler</button>
                                        </form>
                                    @else
                                        <button type="button" wire:click="startAdminReply({{ $msg->id }})" class="btn btn-outline-primary btn-sm py-0 px-2">
                                            Répondre
                                        </button>
                                    @endif
                                </div>
                            @empty
                                <div class="p-4 text-center text-muted small">Aucun message pour le moment.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- 4. AFFILIATION --}}
        @if($activeSection === 'affiliation')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Gestion des Liens d'Affiliation ({{ $affiliateLinks->count() }})</h1>
                <p class="text-muted small mb-0">Contrôlez les codes promo, bloquez les abus et consultez les profils inscrits</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                    <span>Liens d'affiliation actifs et bloqués</span>
                    <div style="min-width: 280px;">
                        <input wire:model="affiliateBlockReason" type="text" class="form-control form-control-sm" placeholder="Motif optionnel avant blocage...">
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Code</th>
                                <th>Garage / Propriétaire</th>
                                <th>Inscrits</th>
                                <th>Solde</th>
                                <th>Total gagné</th>
                                <th>Statut</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($affiliateLinks as $aff)
                            <tr>
                                <td><code>{{ $aff->code }}</code></td>
                                <td>
                                    <div class="fw-semibold">{{ $aff->tenant?->name }}</div>
                                    <div class="small text-muted">{{ $aff->user?->email }}</div>
                                </td>
                                <td><span class="badge bg-primary">{{ $aff->referrals_count }}</span></td>
                                <td class="fw-semibold text-success">{{ number_format($aff->balance, 0, ',', ' ') }} FCFA</td>
                                <td>{{ number_format($aff->total_earned, 0, ',', ' ') }} FCFA</td>
                                <td>
                                    <span class="badge {{ $aff->is_blocked ? 'bg-danger' : 'bg-success' }}">
                                        {{ $aff->is_blocked ? 'Bloqué' : 'Actif' }}
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button wire:click="inspectAffiliateReferrals({{ $aff->id }})" class="btn btn-outline-primary btn-sm">
                                        {{ $selectedAffiliateLinkId === $aff->id ? 'Masquer inscrits' : 'Voir inscrits & profils' }}
                                    </button>
                                    <button wire:click="toggleAffiliateBlock({{ $aff->id }})" class="btn btn-sm {{ $aff->is_blocked ? 'btn-outline-success' : 'btn-outline-danger' }}">
                                        {{ $aff->is_blocked ? 'Débloquer' : 'Bloquer' }}
                                    </button>
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Aucun lien d'affiliation créé.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($selectedAffiliateLink)
                    <div class="p-3 bg-light border-top">
                        <div class="fw-bold small mb-2">
                            Profils inscrits via le code <code>{{ $selectedAffiliateLink->code }}</code> ({{ $selectedAffiliateLink->tenant?->name }})
                        </div>
                        @if($selectedAffiliateLink->referrals->isEmpty())
                            <div class="small text-muted">Aucune inscription enregistrée pour ce lien.</div>
                        @else
                            <div class="table-responsive bg-white rounded border">
                                <table class="table table-sm mb-0 align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Garage</th>
                                            <th>Gérant / Contact</th>
                                            <th>Ville / Pays</th>
                                            <th>Statut</th>
                                            <th>IP</th>
                                            <th>Inscrit le</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($selectedAffiliateLink->referrals as $ref)
                                        <tr>
                                            <td class="fw-semibold">
                                                {{ $ref->referredTenant?->name }}
                                                <div class="small text-muted">Slug : {{ $ref->referredTenant?->slug }}</div>
                                            </td>
                                            <td class="small">
                                                <div>{{ $ref->referredUser?->name }}</div>
                                                <div class="text-muted">{{ $ref->referredUser?->email }} • {{ $ref->referredUser?->phone ?: ($ref->referredTenant?->phone ?: '-') }}</div>
                                            </td>
                                            <td class="small">{{ $ref->referredTenant?->city ?: '-' }} ({{ $ref->referredTenant?->country ?: '-' }})</td>
                                            <td><span class="badge bg-info text-dark">{{ $ref->referredTenant?->status }}</span></td>
                                            <td class="small"><code>{{ $ref->ip_address }}</code></td>
                                            <td class="small text-muted">{{ $ref->created_at?->format('d/m/Y H:i') }}</td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        @endif

        {{-- 5. CATÉGORIES --}}
        @if($activeSection === 'categories')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Catégories &amp; Sous-catégories Marketplace</h1>
                <p class="text-muted small mb-0">Gérez les catégories globales de pièces automobiles</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <form wire:submit="addMarketplaceCategory" class="d-flex gap-2">
                            <input wire:model="mpCatName" type="text" class="form-control form-control-sm" placeholder="Nouvelle catégorie (ex: Freinage)">
                            <button type="submit" class="btn btn-primary btn-sm text-nowrap">Ajouter catégorie</button>
                        </form>
                    </div>
                    <div class="col-md-6">
                        <form wire:submit="addMarketplaceSubCategory" class="d-flex gap-2">
                            <select wire:model="mpSubParentId" class="form-select form-select-sm">
                                <option value="">Catégorie parente...</option>
                                @foreach($mpCategories as $cat)
                                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                @endforeach
                            </select>
                            <input wire:model="mpSubName" type="text" class="form-control form-control-sm" placeholder="Sous-catégorie">
                            <button type="submit" class="btn btn-outline-primary btn-sm text-nowrap">Ajouter</button>
                        </form>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @foreach($mpCategories as $cat)
                        <div class="badge bg-light text-dark border p-2 d-inline-flex align-items-center gap-2">
                            <span class="fw-bold">{{ $cat->name }}</span>
                            <span class="text-muted">({{ $cat->subCategories->count() }})</span>
                            <button type="button" wire:click="deleteMarketplaceCategory({{ $cat->id }})" class="btn-close" style="font-size: 0.6rem;"></button>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- 6. BANNIÈRES PUBLICITAIRES --}}
        @if($activeSection === 'banners')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Bannières Publicitaires Marketplace</h1>
                <p class="text-muted small mb-0">Créez et personnalisez les bannières promotionnelles du Marketplace</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4">
                <h2 class="h6 fw-bold mb-3">Bannières publicitaires Marketplace</h2>
                <form wire:submit="saveBanner" class="row g-2 mb-4">
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Titre *</label>
                        <input wire:model="bannerTitle" type="text" class="form-control form-control-sm" placeholder="Titre de la bannière">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Sous-titre</label>
                        <input wire:model="bannerSubtitle" type="text" class="form-control form-control-sm" placeholder="Description courte...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Emplacement</label>
                        <select wire:model="bannerPlacement" class="form-select form-select-sm">
                            <option value="top">Haut de page (Sous le header)</option>
                            <option value="row_1">Après ligne 1 (Plus vendus)</option>
                            <option value="row_2">Après ligne 2 (Nouveaux)</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Dégradé début</label>
                        <input wire:model="bannerGradientFrom" type="color" class="form-control form-control-color form-control-sm w-100">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Dégradé fin</label>
                        <input wire:model="bannerGradientTo" type="color" class="form-control form-control-color form-control-sm w-100">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Texte bouton</label>
                        <input wire:model="bannerButtonText" type="text" class="form-control form-control-sm" placeholder="Découvrir">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Lien bouton (URL)</label>
                        <input wire:model="bannerButtonUrl" type="text" class="form-control form-control-sm" placeholder="/marketplace/bons-plans ou https://...">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Image fond</label>
                        <input wire:model="bannerImage" type="file" accept="image/*" class="form-control form-control-sm">
                    </div>
                    <div class="col-12 d-flex gap-2 mt-2">
                        <button type="submit" class="btn btn-primary btn-sm px-4">
                            {{ $editingBannerId ? 'Mettre à jour la bannière' : 'Ajouter la bannière' }}
                        </button>
                        @if($editingBannerId)
                            <button type="button" wire:click="$set('editingBannerId', null)" class="btn btn-outline-secondary btn-sm">Annuler</button>
                        @endif
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light">
                            <tr><th>Titre</th><th>Emplacement</th><th>Bouton / Lien</th><th>Statut</th><th class="text-end">Actions</th></tr>
                        </thead>
                        <tbody>
                            @foreach($mpBanners as $b)
                            <tr>
                                <td class="fw-semibold">{{ $b->title }}</td>
                                <td><span class="badge bg-light text-dark border">{{ $b->placement === 'top' ? 'Haut de page' : ($b->placement === 'row_1' ? 'Après Ligne 1' : 'Après Ligne 2') }}</span></td>
                                <td class="small">
                                    @if($b->button_url)
                                        <span class="badge bg-info text-dark">{{ $b->button_text ?: 'Bouton' }}</span>
                                        <code class="ms-1">{{ $b->button_url }}</code>
                                    @else
                                        <span class="text-muted">Aucun bouton</span>
                                    @endif
                                </td>
                                <td><span class="badge {{ $b->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $b->is_active ? 'Actif' : 'Masqué' }}</span></td>
                                <td class="text-end text-nowrap">
                                    <button wire:click="editBanner({{ $b->id }})" class="btn btn-outline-primary btn-sm">Modifier</button>
                                    <button wire:click="toggleBanner({{ $b->id }})" class="btn btn-outline-secondary btn-sm">{{ $b->is_active ? 'Masquer' : 'Activer' }}</button>
                                    <button wire:click="deleteBanner({{ $b->id }})" class="btn btn-outline-danger btn-sm">Supprimer</button>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- 7. TÉMOIGNAGES --}}
        @if($activeSection === 'testimonials')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Témoignages Clients</h1>
                <p class="text-muted small mb-0">Gérez les avis clients affichés sur la page d'accueil</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4">
                <form wire:submit="addTestimonial" class="row g-2 mb-4">
                    <div class="col-md-3"><input wire:model="testiAuthor" type="text" class="form-control form-control-sm" placeholder="Auteur"></div>
                    <div class="col-md-3"><input wire:model="testiGarage" type="text" class="form-control form-control-sm" placeholder="Garage"></div>
                    <div class="col-md-3"><input wire:model="testiCity" type="text" class="form-control form-control-sm" placeholder="Ville"></div>
                    <div class="col-md-3"><input wire:model="testiRating" type="number" min="1" max="5" class="form-control form-control-sm" placeholder="Note /5"></div>
                    <div class="col-12"><textarea wire:model="testiQuote" rows="2" class="form-control form-control-sm" placeholder="Citation..."></textarea></div>
                    <div class="col-12"><button type="submit" class="btn btn-primary btn-sm">Ajouter témoignage</button></div>
                </form>
                <ul class="list-group list-group-flush small">
                    @foreach($testimonials as $testi)
                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ $testi->author_name }}</strong> ({{ $testi->garage_name }})
                            <div class="text-muted">{{ $testi->quote }}</div>
                        </div>
                        <div class="d-flex gap-1">
                            <button wire:click="toggleTestimonial({{ $testi->id }})" class="btn btn-outline-secondary btn-sm">{{ $testi->is_active ? 'Masquer' : 'Afficher' }}</button>
                            <button wire:click="deleteTestimonial({{ $testi->id }})" class="btn btn-outline-danger btn-sm">Suppr.</button>
                        </div>
                    </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- 7b. PARTENAIRES (BANDEAU DÉFILANT LANDING PAGE) --}}
        @if($activeSection === 'partners')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Gestion des Partenaires ({{ $partners->count() }})</h1>
                <p class="text-muted small mb-0">Ajoutez les logos de vos partenaires. Ils défileront automatiquement sur la page d'accueil (la section reste masquée s'il n'y a aucun partenaire actif).</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                <h2 class="h6 fw-bold mb-3">Ajouter un partenaire</h2>
                <form wire:submit="addPartner" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1">Nom du partenaire *</label>
                        <input wire:model="partnerName" type="text" class="form-control form-control-sm" placeholder="Ex: TotalEnergies, Activa Assurances..." required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1">Logo (PNG, JPG, WEBP, SVG) *</label>
                        <input wire:model="partnerLogoFile" type="file" accept="image/*" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold mb-1">Site web (optionnel)</label>
                        <input wire:model="partnerWebsiteUrl" type="url" class="form-control form-control-sm" placeholder="https://...">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small fw-semibold mb-1">Ordre</label>
                        <input wire:model="partnerSortOrder" type="number" min="0" class="form-control form-control-sm" placeholder="0">
                    </div>
                    <div class="col-12">
                        <button type="submit" wire:loading.attr="disabled" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-plus-circle me-1"></i>Ajouter ce partenaire
                        </button>
                    </div>
                </form>
            </div>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Logo</th>
                                <th>Nom</th>
                                <th>Site web</th>
                                <th>Ordre</th>
                                <th>Statut</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($partners as $partner)
                                <tr>
                                    <td>
                                        <div class="bg-light border rounded-3 d-inline-flex align-items-center justify-content-center p-2" style="width: 110px; height: 52px;">
                                            <img src="{{ $partner->logo_url }}" alt="{{ $partner->name }}" style="max-height: 38px; max-width: 94px; object-fit: contain;">
                                        </div>
                                    </td>
                                    <td class="fw-semibold">{{ $partner->name }}</td>
                                    <td class="small">
                                        @if($partner->website_url)
                                            <a href="{{ $partner->website_url }}" target="_blank" rel="noopener noreferrer">{{ $partner->website_url }}</a>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="small text-muted">{{ $partner->sort_order }}</td>
                                    <td>
                                        <span class="badge {{ $partner->is_active ? 'bg-success' : 'bg-secondary' }}">
                                            {{ $partner->is_active ? 'Actif' : 'Masqué' }}
                                        </span>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" wire:click="togglePartner({{ $partner->id }})" class="btn btn-outline-secondary btn-sm">
                                            {{ $partner->is_active ? 'Masquer' : 'Afficher' }}
                                        </button>
                                        <button type="button" wire:click="deletePartner({{ $partner->id }})" wire:confirm="Supprimer ce partenaire ?" class="btn btn-outline-danger btn-sm">
                                            Suppr.
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        Aucun partenaire enregistré. La section « Nos partenaires » est automatiquement masquée sur la page d'accueil tant qu'aucun partenaire actif n'est ajouté.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- 8. PAYS & INDICATIFS --}}
        @if($activeSection === 'countries')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Pays &amp; Indicatifs Téléphoniques</h1>
                <p class="text-muted small mb-0">Configurez les pays actifs sur la plateforme et le Marketplace</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4">
                <form wire:submit="addCountry" class="row g-2 mb-4">
                    <div class="col-md-2"><input wire:model="newCountryCode" type="text" maxlength="2" class="form-control form-control-sm text-uppercase" placeholder="Code (CM)"></div>
                    <div class="col-md-5"><input wire:model="newCountryName" type="text" class="form-control form-control-sm" placeholder="Nom du pays"></div>
                    <div class="col-md-3"><input wire:model="newCountryDialCode" type="text" class="form-control form-control-sm" placeholder="+237"></div>
                    <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100">Ajouter pays</button></div>
                </form>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>Code</th><th>Pays</th><th>Indicatif</th><th class="text-end">Statut</th></tr></thead>
                        <tbody>
                            @foreach($countries as $c)
                            <tr>
                                <td><code>{{ $c->code }}</code></td>
                                <td>{{ $c->name }}</td>
                                <td>{{ $c->dial_code }}</td>
                                <td class="text-end">
                                    <button wire:click="toggleCountry({{ $c->id }})" class="btn btn-sm {{ $c->is_active ? 'btn-outline-success' : 'btn-outline-secondary' }}">
                                        {{ $c->is_active ? 'Actif' : 'Inactif' }}
                                    </button>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- 7. SÉCURITÉ & BLOCAGE IP --}}
        @if($activeSection === 'security')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Sécurité &amp; Surveillance des IP suspectes</h1>
                <p class="text-muted small mb-0">
                    Les requêtes suspectes sont consignées dans le rapport ci-dessous sans blocage automatique. Vous décidez de bloquer une IP (1 à 10 jours) ou de la bannir définitivement.
                </p>
            </div>

            {{-- Sauvegarde sécurisée de la base de données (réservée au Super-Admin) --}}
            @if(auth('admin')->user()?->role === \App\Models\Admin::ROLE_SUPER_ADMIN)
                <div class="card border-0 shadow-sm rounded-4 mb-4" style="border-left: 4px solid #059669 !important;">
                    <div class="card-body p-3 p-md-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                    <i class="bi bi-database-lock me-1"></i>Super-Admin uniquement
                                </span>
                                <h2 class="h6 fw-bold mb-0 text-dark">Sauvegarde sécurisée de la base de données</h2>
                            </div>
                            <p class="text-muted small mb-2">
                                Télécharge un dump SQL complet compressé (<code>.sql.gz</code>) en direct sans jamais écrire de fichier dans <code>public/</code>. Chaque téléchargement est journalisé dans l'AuditLog.
                            </p>
                            <div class="small text-muted">
                                <i class="bi bi-terminal me-1"></i>Tâche Cron quotidienne LWS (rotation 14 jours hors webroot) :
                                <code class="bg-light px-2 py-1 rounded border text-dark">php artisan mboacar:backup-db --keep=14</code>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('admin.security.backup_download') }}" class="flex-shrink-0">
                            @csrf
                            <button type="submit" class="btn btn-success fw-semibold shadow-sm px-3">
                                <i class="bi bi-cloud-arrow-down-fill me-2"></i>Télécharger la sauvegarde (.sql.gz)
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            {{-- KPIs sécurité --}}
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                        <div class="small text-muted">IP suspectes en surveillance</div>
                        <div class="h4 fw-bold text-warning mb-0">{{ $suspiciousIps->count() }}</div>
                        <div class="small text-muted">Non bloquées (rapport actif)</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                        <div class="small text-muted">IP bloquées temporairement</div>
                        <div class="h4 fw-bold text-primary mb-0">{{ $blockedIps->where('permanent', false)->count() }}</div>
                        <div class="small text-muted">Blocage de 1 à 10 jours</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                        <div class="small text-muted">IP bannies définitivement</div>
                        <div class="h4 fw-bold text-danger mb-0">{{ $blockedIps->where('permanent', true)->count() }}</div>
                        <div class="small text-muted">Accès au site totalement interdit</div>
                    </div>
                </div>
            </div>

            {{-- Rapport des IP suspectes --}}
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="fw-bold">Rapport des IP suspectes</span>
                        <span class="badge bg-warning-subtle text-warning-emphasis ms-2">{{ $suspiciousIps->count() }}</span>
                    </div>
                    <span class="small text-muted">Classées par nombre de requêtes suspectes</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Adresse IP</th>
                                <th class="text-center">Requêtes suspectes</th>
                                <th>Motif &amp; dernier chemin</th>
                                <th>Dernière activité</th>
                                <th class="text-end" style="min-width: 340px;">Décision administrateur</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($suspiciousIps as $item)
                            <tr wire:key="suspicious-ip-{{ $item->id }}">
                                <td>
                                    <code class="fw-semibold">{{ $item->ip_address }}</code>
                                    @if($item->user_agent)
                                        <div class="text-muted text-truncate" style="max-width: 190px; font-size: 11px;" title="{{ $item->user_agent }}">
                                            {{ $item->user_agent }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @php
                                        $badgeClass = $item->attempts_count >= 10
                                            ? 'bg-danger'
                                            : ($item->attempts_count >= 3 ? 'bg-warning text-dark' : 'bg-secondary');
                                    @endphp
                                    <span class="badge {{ $badgeClass }} rounded-pill">{{ $item->attempts_count }}</span>
                                </td>
                                <td>
                                    <div class="small fw-medium">{{ $item->reason }}</div>
                                    @if($item->last_path)
                                        <code class="text-muted" style="font-size: 11px;">{{ $item->last_path }}</code>
                                    @endif
                                </td>
                                <td class="small text-muted">
                                    {{ ($item->last_seen_at ?? $item->updated_at)?->format('d/m/Y H:i') }}
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap align-items-center justify-content-end gap-1">
                                        <select wire:model="suspiciousBlockDays.{{ $item->id }}" class="form-select form-select-sm" style="width: auto; min-width: 105px;">
                                            @for($d = 1; $d <= 10; $d++)
                                                <option value="{{ $d }}">{{ $d }} {{ $d > 1 ? 'jours' : 'jour' }}</option>
                                            @endfor
                                        </select>
                                        <button type="button" wire:click="blockSuspiciousIp({{ $item->id }})" class="btn btn-warning btn-sm fw-semibold">
                                            Bloquer
                                        </button>
                                        <button type="button" wire:click="banSuspiciousIp({{ $item->id }})" class="btn btn-danger btn-sm fw-semibold">
                                            Bannir
                                        </button>
                                        <button type="button" wire:click="dismissSuspiciousIp({{ $item->id }})" class="btn btn-outline-secondary btn-sm" title="Supprimer du rapport">
                                            Ignorer
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">
                                    Aucune adresse IP suspecte signalée pour le moment.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm rounded-4 p-4">
                        <h2 class="h6 fw-bold mb-3">Blocage / Bannissement manuel d'IP</h2>
                        <form wire:submit="blockIpManual" class="vstack gap-2 mb-3">
                            <input wire:model="newIp" type="text" class="form-control form-control-sm" placeholder="Adresse IP (ex: 192.168.1.50)">
                            <input wire:model="newIpReason" type="text" class="form-control form-control-sm" placeholder="Motif (ex: Requêtes suspectes répétées)">
                            <select wire:model="newIpDuration" class="form-select form-select-sm">
                                @for($d = 1; $d <= 10; $d++)
                                    <option value="{{ $d }}">Bloquer pour {{ $d }} {{ $d > 1 ? 'jours' : 'jour' }}</option>
                                @endfor
                                <option value="permanent">Bannir définitivement (accès interdit)</option>
                            </select>
                            <button type="submit" class="btn btn-danger btn-sm">Appliquer la sanction</button>
                        </form>

                        <h3 class="h6 fw-bold mt-3 mb-2">IP actuellement bloquées / bannies</h3>
                        <ul class="list-group list-group-flush small">
                            @forelse($blockedIps as $ip)
                            <li wire:key="blocked-ip-{{ $ip->id }}" class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div>
                                        <code class="fw-semibold">{{ $ip->ip_address }}</code>
                                        @if($ip->permanent)
                                            <span class="badge bg-danger ms-1">Bannie définitivement</span>
                                        @elseif($ip->blocked_until)
                                            <span class="badge bg-warning text-dark ms-1">Jusqu'au {{ $ip->blocked_until->format('d/m/Y H:i') }}</span>
                                        @endif
                                    </div>
                                    <div class="text-muted">{{ $ip->reason }}</div>
                                </div>
                                <button type="button" wire:click="unblockIp({{ $ip->id }})" class="btn btn-outline-secondary btn-sm flex-shrink-0">Débloquer</button>
                            </li>
                            @empty
                            <li class="list-group-item px-0 text-muted">Aucune IP bloquée ou bannie actuellement.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <div class="card-header bg-white fw-bold py-3">Journal d'audit récent</div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 align-middle">
                                <thead class="table-light"><tr><th>Action</th><th>IP</th><th>Date</th></tr></thead>
                                <tbody>
                                    @foreach($auditLogs as $log)
                                    <tr>
                                        <td><code>{{ $log->action }}</code></td>
                                        <td class="small">{{ $log->ip_address }}</td>
                                        <td class="small text-muted">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- 9. ADMINISTRATEURS & RÔLES --}}
        @if($activeSection === 'admins')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Gestion des Administrateurs &amp; Rôles</h1>
                <p class="text-muted small mb-0">Créez et modifiez les administrateurs ; l'accès aux menus s'adapte automatiquement à leur rôle</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                <h2 class="h6 fw-bold mb-3">{{ $editingAdminId ? 'Modifier un administrateur' : 'Créer un administrateur' }}</h2>
                <form wire:submit="saveAdminUser" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Nom complet *</label>
                        <input wire:model="newAdminName" type="text" class="form-control form-control-sm" placeholder="Ex: Sarah Support" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Email *</label>
                        <input wire:model="newAdminEmail" type="email" class="form-control form-control-sm" placeholder="sarah@admin.test" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Rôle *</label>
                        <select wire:model="newAdminRole" class="form-select form-select-sm">
                            @foreach($adminRoles as $roleKey => $roleDesc)
                                <option value="{{ $roleKey }}">{{ $roleDesc }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Sexe</label>
                        <select wire:model="newAdminGender" class="form-select form-select-sm">
                            <option value="">Non précisé</option>
                            <option value="homme">Homme</option>
                            <option value="femme">Femme</option>
                            <option value="autre">Autre</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Poste</label>
                        <input wire:model="newAdminJobTitle" type="text" class="form-control form-control-sm" placeholder="Ex: Responsable Support">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Téléphone</label>
                        <input wire:model="newAdminPhone" type="text" class="form-control form-control-sm" placeholder="+237 6...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Date de naissance (facultatif)</label>
                        <input
                            id="newAdminBirthDatePicker"
                            wire:model="newAdminBirthDate"
                            type="text"
                            class="form-control form-control-sm admin-datepicker"
                            placeholder="YYYY-MM-DD"
                            autocomplete="off"
                            onchange="@this.set('newAdminBirthDate', this.value)"
                        >
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Photo (stockée dans storage/images)</label>
                        <input wire:model="newAdminAvatarFile" type="file" accept="image/*" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Mot de passe {{ $editingAdminId ? '(optionnel)' : '*' }}</label>
                        <div class="input-group input-group-sm">
                            <input id="newAdminPwdInput" wire:model="newAdminPassword" type="password" class="form-control" {{ $editingAdminId ? '' : 'required' }}>
                            <button type="button" class="btn btn-outline-secondary" onclick="toggleAdminPwd('newAdminPwdInput', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Description (Bio)</label>
                        <textarea wire:model="newAdminBio" rows="1" class="form-control form-control-sm" placeholder="Courte biographie..."></textarea>
                    </div>

                    <div class="col-12 d-flex align-items-center gap-3">
                        <div class="form-check form-switch">
                            <input id="adminActiveSwitch" wire:model="newAdminActive" class="form-check-input" type="checkbox">
                            <label class="form-check-label small" for="adminActiveSwitch">Compte actif</label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm px-4">
                            {{ $editingAdminId ? 'Mettre à jour' : 'Créer l\'administrateur' }}
                        </button>
                        @if($editingAdminId)
                            <button type="button" wire:click="$set('editingAdminId', null)" class="btn btn-outline-secondary btn-sm">Annuler</button>
                        @endif
                    </div>
                </form>
            </div>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr><th>Administrateur</th><th>Poste &amp; Contact</th><th>Rôle &amp; Permissions</th><th>Statut</th><th class="text-end">Actions</th></tr>
                        </thead>
                        <tbody>
                            @foreach($admins as $adm)
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @if($adm->avatarUrl())
                                            <img src="{{ $adm->avatarUrl() }}" alt="{{ $adm->name }}" class="rounded-circle border" style="width: 36px; height: 36px; object-fit: cover;">
                                        @else
                                            <span class="rounded-circle bg-primary text-white fw-bold d-inline-flex align-items-center justify-content-center" style="width: 36px; height: 36px; font-size: 0.8rem;">
                                                {{ strtoupper(substr($adm->name, 0, 1)) }}
                                            </span>
                                        @endif
                                        <div>
                                            <div class="fw-semibold">{{ $adm->name }}</div>
                                            <div class="small text-muted">{{ $adm->email }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="small">
                                    <div>{{ $adm->job_title ?: '-' }} {{ $adm->gender ? '('.ucfirst($adm->gender).')' : '' }}</div>
                                    <div class="text-muted">{{ $adm->phone ?: '-' }}</div>
                                </td>
                                <td class="small"><span class="badge bg-primary-subtle text-primary">{{ $adm->roleLabel() }}</span></td>
                                <td><span class="badge {{ $adm->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $adm->is_active ? 'Actif' : 'Inactif' }}</span></td>
                                <td class="text-end text-nowrap">
                                    <button wire:click="editAdminUser({{ $adm->id }})" class="btn btn-outline-primary btn-sm">Modifier</button>
                                    @if(auth('admin')->id() !== $adm->id)
                                        <button wire:click="toggleAdminUser({{ $adm->id }})" class="btn btn-outline-secondary btn-sm">{{ $adm->is_active ? 'Désactiver' : 'Activer' }}</button>
                                        <button wire:click="deleteAdminUser({{ $adm->id }})" class="btn btn-outline-danger btn-sm">Supprimer</button>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- 10. PARAMÈTRES & SEO + MAINTENANCE --}}
        @if($activeSection === 'settings')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Paramètres Globaux, Abonnements &amp; SEO</h1>
                <p class="text-muted small mb-0">Pilotez la durée d'essai, les tarifs, les commissions d'affiliation et l'identité du site</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-stars text-primary me-1"></i>Suivi MboaCar IA Auto (Consommation &amp; Quotas)</h6>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                        Quota actif : {{ $aiDailyQuota > 0 ? $aiDailyQuota.' / garage / jour' : 'Illimité' }}
                    </span>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="text-muted small">Diagnostics IA aujourd'hui</div>
                            <div class="h4 fw-bold text-primary mb-0">{{ number_format($aiStats['todayDiagnostics'] ?? 0, 0, ',', ' ') }}</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="text-muted small">Total diagnostics IA</div>
                            <div class="h4 fw-bold text-dark mb-0">{{ number_format($aiStats['totalDiagnostics'] ?? 0, 0, ',', ' ') }}</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="text-muted small">Tokens Gemini consommés</div>
                            <div class="h4 fw-bold text-success mb-0">{{ number_format($aiStats['totalTokens'] ?? 0, 0, ',', ' ') }}</div>
                        </div>
                    </div>
                </div>
                @if(!empty($aiStats['topTenants']))
                    <div class="small">
                        <strong class="text-muted d-block mb-1">Garages les plus actifs :</strong>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($aiStats['topTenants'] as $top)
                                <span class="badge bg-white text-dark border py-1 px-2">
                                    {{ $top['name'] }} : <strong>{{ $top['count'] }}</strong>
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4">
                <form wire:submit="saveSettings" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Prix mensuel Pro (FCFA)</label>
                        <input wire:model="subscriptionPrice" type="number" min="1" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Prix mensuel Vendeurs Pièces (FCFA)</label>
                        <input wire:model="partsShopSubscriptionPrice" type="number" min="1" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Durée essai (1 à 30 jours)</label>
                        <select wire:model="trialDays" class="form-select form-select-sm">
                            @for($d = 1; $d <= 30; $d++)
                                <option value="{{ $d }}">{{ $d }} {{ $d === 1 ? 'jour' : 'jours' }}{{ $d === 7 ? ' (par défaut)' : '' }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Délai de grâce (jours)</label>
                        <input wire:model="gracePeriodDays" type="number" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Commission Affiliation Parrain (FCFA)</label>
                        <input wire:model="affiliateCommission" type="number" min="1" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Réduction Filleul 1er Abonnement (FCFA)</label>
                        <input wire:model="affiliateReferralDiscount" type="number" min="1" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Versement commission parrain</label>
                        <select wire:model="affiliateCommissionTrigger" class="form-select form-select-sm">
                            <option value="first_payment">Au 1er paiement du filleul</option>
                            <option value="signup">Dès l'inscription du filleul</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Quota IA Auto / garage / jour</label>
                        <input wire:model="aiDailyQuota" type="number" min="0" max="10000" class="form-control form-control-sm">
                        <div class="form-text" style="font-size: 0.7rem;">0 = illimité (par défaut : 50)</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Nom du site</label>
                        <input wire:model="siteName" type="text" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Téléphone de la structure</label>
                        <input wire:model="sitePhone" type="text" class="form-control form-control-sm" placeholder="+237 6...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Email de la structure (Contact)</label>
                        <input wire:model="structureEmail" type="email" class="form-control form-control-sm">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Téléphone WhatsApp</label>
                        <input wire:model="siteWhatsapp" type="text" class="form-control form-control-sm" placeholder="+237 6...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Email secondaire (facultatif)</label>
                        <input wire:model="siteSecondaryEmail" type="email" class="form-control form-control-sm" placeholder="support@...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Boîte postale (facultatif)</label>
                        <input wire:model="sitePoBox" type="text" class="form-control form-control-sm" placeholder="BP 1234 Douala">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Lien Facebook (facultatif)</label>
                        <input wire:model="socialFacebook" type="url" class="form-control form-control-sm" placeholder="https://facebook.com/...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Lien LinkedIn (facultatif)</label>
                        <input wire:model="socialLinkedin" type="url" class="form-control form-control-sm" placeholder="https://linkedin.com/company/...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Lien Twitter / X (facultatif)</label>
                        <input wire:model="socialTwitter" type="url" class="form-control form-control-sm" placeholder="https://x.com/...">
                    </div>

                    <div class="col-12 border-top pt-3 mt-2">
                        <div class="p-3 rounded-3 border {{ $maintenanceMode ? 'bg-danger bg-opacity-10 border-danger' : 'bg-light' }}">
                            <div class="form-check form-switch mb-2">
                                <input id="maintenanceSwitch" wire:model="maintenanceMode" class="form-check-input" type="checkbox">
                                <label class="form-check-label fw-bold text-dark" for="maintenanceSwitch">
                                    <i class="bi bi-tools text-danger me-1"></i>Activer le Mode Maintenance sur tout le site (hors Admin)
                                </label>
                            </div>
                            <label class="form-label small text-muted mb-1">Message affiché aux visiteurs pendant la maintenance</label>
                            <textarea wire:model="maintenanceMessage" rows="2" class="form-control form-control-sm"></textarea>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Description SEO</label>
                        <textarea wire:model="siteDescription" rows="2" class="form-control form-control-sm"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Mots-clés SEO</label>
                        <textarea wire:model="siteKeywords" rows="2" class="form-control form-control-sm" placeholder="garage, pièces auto, afrique..."></textarea>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Logo du site</label>
                        <input wire:model="siteLogoFile" type="file" accept="image/*" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Favicon</label>
                        <input wire:model="siteFaviconFile" type="file" accept="image/*" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Image SEO (OpenGraph)</label>
                        <input wire:model="seoImageFile" type="file" accept="image/*" class="form-control form-control-sm">
                    </div>

                    <div class="col-12 pt-2">
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Enregistrer les paramètres
                        </button>
                    </div>
                </form>
            </div>
        @endif

        {{-- 9. MON PROFIL ADMIN --}}
        @if($activeSection === 'profile')
            @php
                $adminUser = auth('admin')->user();
                $avatarPreview = $profileAvatarFile ? $profileAvatarFile->temporaryUrl() : $adminUser?->avatarUrl();
            @endphp
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Modifier mon profil Administrateur</h1>
                <p class="text-muted small mb-0">Mettez à jour votre photo, informations personnelles et mot de passe</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4" style="max-width: 820px;">
                <form wire:submit="saveAdminProfile" class="row g-3">
                    <div class="col-12 d-flex align-items-center gap-3 pb-3 border-bottom">
                        @if($avatarPreview)
                            <img src="{{ $avatarPreview }}" alt="{{ $adminUser->name }}" class="rounded-circle border shadow-sm" style="width: 76px; height: 76px; object-fit: cover;">
                        @else
                            <span class="rounded-circle bg-primary text-white fw-bold d-inline-flex align-items-center justify-content-center shadow-sm" style="width: 76px; height: 76px; font-size: 1.5rem;">
                                {{ strtoupper(substr($adminUser->name ?? 'A', 0, 1)) }}
                            </span>
                        @endif
                        <div class="flex-grow-1">
                            <label class="form-label small fw-semibold mb-1">Photo de profil (storage/images)</label>
                            <input wire:model="profileAvatarFile" type="file" accept="image/*" class="form-control form-control-sm">
                            <div class="form-text small">JPG, PNG ou WebP (max 3 Mo).</div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nom complet *</label>
                        <input wire:model="profileName" type="text" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Adresse e-mail *</label>
                        <input wire:model="profileEmail" type="email" class="form-control form-control-sm" required>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Sexe</label>
                        <select wire:model="profileGender" class="form-select form-select-sm">
                            <option value="">Non précisé</option>
                            <option value="homme">Homme</option>
                            <option value="femme">Femme</option>
                            <option value="autre">Autre</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Poste</label>
                        <input wire:model="profileJobTitle" type="text" class="form-control form-control-sm" placeholder="Ex: Super-Admin">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Téléphone</label>
                        <input wire:model="profilePhone" type="text" class="form-control form-control-sm" placeholder="+237 6...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Date de naissance (facultatif)</label>
                        <input
                            id="profileBirthDatePicker"
                            wire:model="profileBirthDate"
                            type="text"
                            class="form-control form-control-sm admin-datepicker"
                            placeholder="YYYY-MM-DD"
                            autocomplete="off"
                            onchange="@this.set('profileBirthDate', this.value)"
                        >
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold">Description (Bio)</label>
                        <textarea wire:model="profileBio" rows="2" class="form-control form-control-sm" placeholder="Votre biographie..."></textarea>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nouveau mot de passe (optionnel)</label>
                        <div class="input-group input-group-sm">
                            <input id="profilePwdInput" wire:model="profilePassword" type="password" class="form-control" placeholder="Laisser vide pour ne pas changer">
                            <button type="button" class="btn btn-outline-secondary" onclick="toggleAdminPwd('profilePwdInput', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Confirmer le mot de passe</label>
                        <div class="input-group input-group-sm">
                            <input id="profilePwdConfInput" wire:model="profilePasswordConfirmation" type="password" class="form-control">
                            <button type="button" class="btn btn-outline-secondary" onclick="toggleAdminPwd('profilePwdConfInput', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="col-12 pt-2">
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Enregistrer mon profil
                        </button>
                    </div>
                </form>
            </div>
        @endif

        {{-- 10. CONDITIONS D'UTILISATION --}}
        @if($activeSection === 'terms')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Conditions d'utilisation</h1>
                <p class="text-muted small mb-0">Rédigez et mettez en forme les conditions générales affichées dans le pied de page du site</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4">
                <form wire:submit="saveTerms" class="vstack gap-3">
                    @include('admin.partials.wysiwyg', ['field' => 'termsContent', 'value' => $termsContent])
                    <div>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Enregistrer les Conditions d'utilisation
                        </button>
                        <a href="{{ route('legal.terms') }}" target="_blank" class="btn btn-outline-secondary ms-2">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Voir la page publique
                        </a>
                    </div>
                </form>
            </div>
        @endif

        {{-- 11. POLITIQUE DE CONFIDENTIALITÉ --}}
        @if($activeSection === 'privacy')
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-0">Politique de confidentialité</h1>
                <p class="text-muted small mb-0">Rédigez et mettez en forme la politique de confidentialité affichée dans le pied de page du site</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4">
                <form wire:submit="savePrivacy" class="vstack gap-3">
                    @include('admin.partials.wysiwyg', ['field' => 'privacyContent', 'value' => $privacyContent])
                    <div>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Enregistrer la Politique de confidentialité
                        </button>
                        <a href="{{ route('legal.privacy') }}" target="_blank" class="btn btn-outline-secondary ms-2">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Voir la page publique
                        </a>
                    </div>
                </form>
            </div>
        @endif

        {{-- 12. MODÉRATION IA AUTO & BASE DE CONNAISSANCES --}}
        @if($activeSection === 'ai_diagnostics')
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-0"><i class="bi bi-stars text-primary me-2"></i>Modération MboaCar IA Auto &amp; Base de connaissances</h1>
                    <p class="text-muted small mb-0">Consultez toutes les discussions IA (y compris celles supprimées par les garages) et gérez les réponses réutilisables</p>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm rounded-4 p-3">
                        <div class="text-muted small">Diagnostics totaux</div>
                        <div class="h4 fw-bold text-primary mb-0">{{ number_format($aiStats['totalDiagnostics'] ?? 0, 0, ',', ' ') }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm rounded-4 p-3">
                        <div class="text-muted small">Résolus en atelier</div>
                        <div class="h4 fw-bold text-success mb-0">{{ number_format($aiStats['resolvedCount'] ?? 0, 0, ',', ' ') }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm rounded-4 p-3">
                        <div class="text-muted small">Réutilisations BDD IA</div>
                        <div class="h4 fw-bold text-info mb-0">{{ number_format($aiStats['kbReuseCount'] ?? 0, 0, ',', ' ') }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm rounded-4 p-3">
                        <div class="text-muted small">Archivées (suppr. garage)</div>
                        <div class="h4 fw-bold text-danger mb-0">{{ number_format($aiStats['deletedConversationsCount'] ?? 0, 0, ',', ' ') }}</div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <div class="row g-2 align-items-center">
                    <div class="col-md-5">
                        <input
                            wire:model.live.debounce.300ms="aiSearch"
                            type="search"
                            class="form-control form-control-sm"
                            placeholder="Rechercher par garage, titre ou mot-clé..."
                        >
                    </div>
                    <div class="col-md-7 d-flex flex-wrap gap-1 justify-content-md-end">
                        @foreach([
                            'all' => 'Toutes',
                            'deleted' => 'Supprimées par garage',
                            'resolved' => 'Résolues',
                            'unresolved' => 'Non résolues',
                            'off_topic' => 'Hors-sujet',
                        ] as $fKey => $fLabel)
                            <button
                                type="button"
                                wire:click="$set('aiFilter', '{{ $fKey }}')"
                                class="btn btn-sm {{ $aiFilter === $fKey ? 'btn-primary' : 'btn-outline-secondary' }}"
                            >
                                {{ $fLabel }}
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <div class="card-header bg-white py-2 px-3 fw-bold small border-bottom">
                            Conversations ({{ $aiConversations->count() }})
                        </div>
                        <div class="list-group list-group-flush" style="max-height: 640px; overflow-y: auto;">
                            @forelse($aiConversations as $conv)
                                <button
                                    type="button"
                                    wire:click="selectAiConversation({{ $conv->id }})"
                                    class="list-group-item list-group-item-action text-start py-2 px-3 {{ $selectedAiConversation && $selectedAiConversation->id === $conv->id ? 'active' : '' }}"
                                >
                                    <div class="d-flex justify-content-between align-items-center gap-1">
                                        <span class="fw-semibold small text-truncate">{{ $conv->tenant?->name ?? 'Garage #'.$conv->tenant_id }}</span>
                                        @if($conv->deleted_at)
                                            <span class="badge bg-danger" style="font-size: 0.65rem;">Supprimée</span>
                                        @endif
                                    </div>
                                    <div class="small text-truncate {{ $selectedAiConversation && $selectedAiConversation->id === $conv->id ? 'text-white' : 'text-dark' }}">
                                        {{ $conv->title }}
                                    </div>
                                    <div style="font-size: 0.7rem;" class="{{ $selectedAiConversation && $selectedAiConversation->id === $conv->id ? 'text-white-50' : 'text-muted' }}">
                                        {{ $conv->user?->name ?? 'Utilisateur' }} • {{ $conv->messages_count }} msg • {{ optional($conv->last_message_at ?? $conv->updated_at)->format('d/m H:i') }}
                                    </div>
                                </button>
                            @empty
                                <div class="p-4 text-center text-muted small">Aucune conversation IA trouvée.</div>
                            @endforelse
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    @if($selectedAiConversation)
                        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                            <div class="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <div class="fw-bold d-flex align-items-center gap-2">
                                        <span>{{ $selectedAiConversation->title }}</span>
                                        @if($selectedAiConversation->deleted_at)
                                            <span class="badge bg-danger">Supprimée par le garage le {{ $selectedAiConversation->deleted_at->format('d/m/Y H:i') }}</span>
                                        @endif
                                    </div>
                                    <div class="small text-muted">
                                        Garage : <strong>{{ $selectedAiConversation->tenant?->name }}</strong>
                                        • Utilisateur : {{ $selectedAiConversation->user?->name }}
                                        @if($selectedAiConversation->vehicle)
                                            • Véhicule : {{ $selectedAiConversation->vehicle->license_plate }} ({{ $selectedAiConversation->vehicle->brand }} {{ $selectedAiConversation->vehicle->model }})
                                        @endif
                                    </div>
                                </div>
                                <div class="d-flex gap-2">
                                    @if($selectedAiConversation->deleted_at)
                                        <button type="button" wire:click="restoreAiConversation({{ $selectedAiConversation->id }})" class="btn btn-outline-success btn-sm">
                                            <i class="bi bi-arrow-counterclockwise me-1"></i>Restaurer
                                        </button>
                                    @endif
                                    <button
                                        type="button"
                                        wire:click="forceDeleteAiConversation({{ $selectedAiConversation->id }})"
                                        wire:confirm="Supprimer DÉFINITIVEMENT cette conversation de la base de données ?"
                                        class="btn btn-outline-danger btn-sm"
                                    >
                                        <i class="bi bi-trash me-1"></i>Purger
                                    </button>
                                </div>
                            </div>
                            <div class="card-body p-3 vstack gap-3" style="max-height: 600px; overflow-y: auto; background: #f8fafc;">
                                @foreach($selectedAiConversation->messages as $m)
                                    <div class="p-3 rounded-3 border {{ $m->role === 'user' ? 'bg-primary-subtle border-primary-subtle' : ($m->is_off_topic ? 'bg-warning-subtle border-warning' : 'bg-white') }}">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2" style="font-size: 0.75rem;">
                                            <div class="fw-bold">
                                                @if($m->role === 'user')
                                                    <i class="bi bi-person-fill text-primary me-1"></i>{{ $m->user?->name ?? 'Garagiste' }}
                                                @else
                                                    <i class="bi bi-stars text-primary me-1"></i>MboaCar IA Auto ({{ $m->model ?? 'gemini' }})
                                                @endif
                                                <span class="text-muted fw-normal ms-1">{{ $m->created_at?->format('d/m/Y H:i') }}</span>
                                            </div>
                                            <div class="d-flex flex-wrap align-items-center gap-1">
                                                @if($m->is_off_topic)
                                                    <span class="badge bg-warning text-dark">Hors-sujet</span>
                                                @endif
                                                @if($m->matched_from_message_id)
                                                    <span class="badge bg-info text-dark">Réponse BDD (#{{ $m->matched_from_message_id }})</span>
                                                @endif
                                                @if($m->reuse_count > 0)
                                                    <span class="badge bg-primary-subtle text-primary border">Réutilisée {{ $m->reuse_count }}×</span>
                                                @endif
                                                @if($m->role === 'assistant')
                                                    @if($m->is_resolved === true)
                                                        <span class="badge bg-success">Résolu</span>
                                                    @elseif($m->is_resolved === false)
                                                        <span class="badge bg-danger">Non résolu</span>
                                                    @endif
                                                    <span class="badge {{ $m->is_approved_for_knowledge ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary' }}">
                                                        {{ $m->is_approved_for_knowledge ? 'BDD IA : Actif' : 'BDD IA : Exclu' }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>

                                        @if(!empty($m->photo_urls))
                                            <div class="d-flex flex-wrap gap-2 mb-2">
                                                @foreach($m->photo_urls as $url)
                                                    <a href="{{ $url }}" target="_blank" rel="noopener">
                                                        <img src="{{ $url }}" alt="Photo" class="rounded border" style="width: 72px; height: 72px; object-fit: cover;">
                                                    </a>
                                                @endforeach
                                            </div>
                                        @endif

                                        @if($m->audio_url)
                                            <div class="mb-2">
                                                <audio src="{{ $m->audio_url }}" controls style="height: 32px; max-width: 100%;"></audio>
                                            </div>
                                        @endif

                                        @if($editingAiMessageId === $m->id)
                                            <form wire:submit="saveEditAiMessage" class="vstack gap-2">
                                                <textarea wire:model="editingAiMessageContent" rows="5" class="form-control form-control-sm"></textarea>
                                                <div class="d-flex gap-2">
                                                    <button type="submit" class="btn btn-primary btn-sm">Enregistrer la correction</button>
                                                    <button type="button" wire:click="cancelEditAiMessage" class="btn btn-outline-secondary btn-sm">Annuler</button>
                                                </div>
                                            </form>
                                        @else
                                            <div class="small" style="white-space: pre-wrap;">{{ $m->content }}</div>
                                        @endif

                                        @if($m->role === 'assistant' && $editingAiMessageId !== $m->id)
                                            <div class="mt-2 pt-2 border-top d-flex flex-wrap gap-1">
                                                <button type="button" wire:click="toggleAiKnowledgeApproval({{ $m->id }})" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.72rem;">
                                                    <i class="bi bi-database-check me-1"></i>{{ $m->is_approved_for_knowledge ? 'Exclure de la BDD IA' : 'Autoriser dans BDD IA' }}
                                                </button>
                                                <button type="button" wire:click="markAiMessageResolved({{ $m->id }}, {{ $m->is_resolved ? 'false' : 'true' }})" class="btn btn-outline-success btn-sm py-0 px-2" style="font-size: 0.72rem;">
                                                    <i class="bi bi-check-circle me-1"></i>{{ $m->is_resolved ? 'Retirer Résolu' : 'Marquer Résolu' }}
                                                </button>
                                                <button type="button" wire:click="startEditAiMessage({{ $m->id }})" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.72rem;">
                                                    <i class="bi bi-pencil me-1"></i>Modérer / Corriger
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <div class="card border-0 shadow-sm rounded-4 p-5 text-center text-muted small">
                            Sélectionnez une conversation IA à gauche pour l'inspecter et la modérer.
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
