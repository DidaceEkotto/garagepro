@extends('layouts.admin')

@section('title', 'Historique — ' . $tenant->name)

@section('content')
<div class="container-fluid py-4 px-3 px-lg-4">
    {{-- Barre supérieure : Retour, Titre, Badge Santé, Actualiser, Export CSV, Suspendre/Réactiver --}}
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-2">
                <a href="{{ route('admin.tenants') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i>Retour aux établissements
                </a>
                <span class="badge rounded-pill {{ $health['class'] }} px-3 py-2">
                    <i class="bi {{ $health['icon'] }} me-1"></i>{{ $health['label'] }}
                </span>
                @if($tenant->status === 'suspended')
                    <span class="badge bg-danger px-3 py-2"><i class="bi bi-pause-circle me-1"></i>Suspendu</span>
                @elseif($tenant->status === 'active')
                    <span class="badge bg-success px-3 py-2"><i class="bi bi-check-circle me-1"></i>Actif</span>
                @elseif($tenant->status === 'trialing')
                    <span class="badge bg-info text-dark px-3 py-2"><i class="bi bi-hourglass-split me-1"></i>Essai</span>
                @else
                    <span class="badge bg-secondary px-3 py-2">{{ ucfirst($tenant->status) }}</span>
                @endif
                @if($tenant->is_ambassador)
                    <span class="badge bg-warning text-dark px-2 py-2"><i class="bi bi-award-fill me-1"></i>Ambassadeur</span>
                @endif
            </div>
            <h1 class="h4 fw-bold mb-1 text-dark">
                <i class="bi bi-clock-history text-primary me-2"></i>Historique d'activité — {{ $tenant->name }}
            </h1>
            <div class="text-muted small d-flex flex-wrap gap-3">
                <span><i class="bi bi-geo-alt me-1"></i>{{ $tenant->city ?: 'Ville non renseignée' }}{{ $tenant->country ? ' ('.$tenant->country.')' : '' }}</span>
                @if($tenant->phone)
                    <span><i class="bi bi-telephone me-1"></i>{{ $tenant->phone }}</span>
                @endif
                @if($tenant->email)
                    <span><i class="bi bi-envelope me-1"></i>{{ $tenant->email }}</span>
                @endif
                <span><i class="bi bi-calendar-plus me-1"></i>Inscrit le {{ $tenant->created_at?->format('d/m/Y à H:i') }}</span>
                <span><i class="bi bi-arrow-clockwise me-1"></i>Actualisé à {{ $refreshedAt->format('H:i:s') }}</span>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            {{-- Bouton Actualiser (recharge complète à la demande, sans polling) --}}
            <a
                href="{{ route('admin.tenants.history', ['tenant' => $tenant->id, 'category' => $category, 'period' => $period, 'q' => $search, 'tab' => $tab]) }}"
                class="btn btn-primary btn-sm fw-semibold shadow-sm"
                title="Recharger toutes les données et activités récentes"
            >
                <i class="bi bi-arrow-clockwise me-1"></i>Actualiser
            </a>

            {{-- Export CSV --}}
            <a
                href="{{ route('admin.tenants.history.export', ['tenant' => $tenant->id, 'category' => $category, 'period' => $period, 'q' => $search]) }}"
                class="btn btn-outline-success btn-sm fw-semibold"
                title="Télécharger l'historique filtré au format CSV"
            >
                <i class="bi bi-file-earmark-spreadsheet me-1"></i>Exporter CSV
            </a>

            {{-- Suspendre / Réactiver sans supprimer --}}
            <form method="POST" action="{{ route('admin.tenants.history.toggle_suspend', ['tenant' => $tenant->id]) }}" class="d-inline"
                @if($tenant->status !== 'suspended')
                    onsubmit="return confirm('Suspendre « {{ addslashes($tenant->name) }} » ? Il ne sera pas supprimé mais disparaîtra du site public (annuaire, SOS, Marketplace) et ses comptes pros seront bloqués.');"
                @endif
            >
                @csrf
                @if($tenant->status === 'suspended')
                    <button type="submit" class="btn btn-success btn-sm fw-semibold">
                        <i class="bi bi-check-circle me-1"></i>Réactiver
                    </button>
                @else
                    <button type="submit" class="btn btn-outline-danger btn-sm fw-semibold">
                        <i class="bi bi-pause-circle me-1"></i>Suspendre
                    </button>
                @endif
            </form>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm border-0" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
        </div>
    @endif

    {{-- Cartes de résumé 360° --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small mb-1"><i class="bi bi-people text-primary me-1"></i>Équipe / Agences</div>
                    <div class="fs-5 fw-bold text-dark">{{ $stats['users'] }} <span class="fs-6 fw-normal text-muted">/ {{ $stats['agencies'] }} ag.</span></div>
                    <div class="text-muted" style="font-size: 0.72rem;">{{ $stats['logins_count'] }} connexion(s)</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small mb-1"><i class="bi bi-person-vcard text-info me-1"></i>Clients & Véhicules</div>
                    <div class="fs-5 fw-bold text-dark">{{ $stats['customers'] }} <span class="fs-6 fw-normal text-muted">/ {{ $stats['vehicles'] }} véh.</span></div>
                    <div class="text-muted" style="font-size: 0.72rem;">{{ $stats['appointments'] }} rendez-vous</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small mb-1"><i class="bi bi-wrench-adjustable text-warning me-1"></i>Atelier (OR / Devis)</div>
                    <div class="fs-5 fw-bold text-dark">{{ $stats['repair_orders'] }} <span class="fs-6 fw-normal text-muted">/ {{ $stats['quotes'] }} dev.</span></div>
                    <div class="text-muted" style="font-size: 0.72rem;">{{ $stats['technical_inspections'] }} PV · {{ $stats['insurance_claims'] }} sinistres</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small mb-1"><i class="bi bi-receipt text-success me-1"></i>Factures émises</div>
                    <div class="fs-5 fw-bold text-dark">{{ $stats['invoices'] }}</div>
                    <div class="text-success fw-semibold" style="font-size: 0.72rem;">{{ number_format($stats['invoices_total'], 0, ',', ' ') }} FCFA</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small mb-1"><i class="bi bi-shop text-primary me-1"></i>Marketplace</div>
                    <div class="fs-5 fw-bold text-dark">{{ $stats['products_parts'] }} <span class="fs-6 fw-normal text-muted">p. / {{ $stats['products_vehicles'] }} voit.</span></div>
                    <div class="text-muted" style="font-size: 0.72rem;">{{ $stats['marketplace_orders'] }} vente(s)</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="text-muted small mb-1"><i class="bi bi-broadcast-pin text-danger me-1"></i>SOS Dépannage</div>
                    <div class="fs-5 fw-bold text-dark">{{ $stats['sos_offers'] }}</div>
                    <div class="text-muted" style="font-size: 0.72rem;">{{ $tenant->sos_enabled ? 'SOS activé' : 'SOS désactivé' }}</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Onglets principaux : Historique chronologique vs Équipe du garage --}}
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link {{ $tab !== 'team' ? 'active fw-semibold' : '' }}"
               href="{{ route('admin.tenants.history', ['tenant' => $tenant->id, 'tab' => 'timeline', 'category' => $category, 'period' => $period, 'q' => $search]) }}">
                <i class="bi bi-list-ul me-1"></i>Fil chronologique complet ({{ $totalFiltered }})
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'team' ? 'active fw-semibold' : '' }}"
               href="{{ route('admin.tenants.history', ['tenant' => $tenant->id, 'tab' => 'team', 'category' => $category, 'period' => $period, 'q' => $search]) }}">
                <i class="bi bi-people-fill me-1"></i>Équipe du garage ({{ $team->count() }})
            </a>
        </li>
    </ul>

    @if($tab === 'team')
        {{-- Onglet Équipe --}}
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0">Comptes professionnels associés à {{ $tenant->name }}</h2>
                <span class="badge bg-light text-dark border">{{ $team->count() }} compte(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Nom</th>
                            <th>E-mail</th>
                            <th>Téléphone</th>
                            <th>Statut</th>
                            <th>Connexions</th>
                            <th>Dernière connexion</th>
                            <th>Créé le</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($team as $member)
                            <tr>
                                <td class="fw-semibold text-dark">{{ $member['name'] }}</td>
                                <td>{{ $member['email'] }}</td>
                                <td>{{ $member['phone'] ?: '—' }}</td>
                                <td>
                                    @if($member['is_active'])
                                        <span class="badge bg-success-subtle text-success">Actif</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary">Désactivé</span>
                                    @endif
                                </td>
                                <td><span class="badge bg-light text-dark border">{{ $member['logins_count'] }}</span></td>
                                <td>
                                    @if($member['last_login_at'])
                                        {{ $member['last_login_at']->format('d/m/Y H:i') }}
                                        <span class="text-muted">({{ $member['last_login_at']->diffForHumans() }})</span>
                                    @else
                                        <span class="text-muted">Jamais connecté</span>
                                    @endif
                                </td>
                                <td class="text-muted">{{ $member['created_at']?->format('d/m/Y H:i') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">Aucun compte utilisateur associé.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        {{-- Onglet Fil chronologique complet --}}
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('admin.tenants.history', ['tenant' => $tenant->id]) }}" class="row g-2 align-items-center">
                    <input type="hidden" name="tab" value="timeline">
                    <input type="hidden" name="category" value="{{ $category }}">

                    <div class="col-12 col-lg-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input
                                type="text"
                                name="q"
                                value="{{ $search }}"
                                class="form-control"
                                placeholder="Rechercher une action, un client, une facture, un produit, une IP…"
                            >
                        </div>
                    </div>

                    <div class="col-6 col-lg-3">
                        <select name="period" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="7d" @selected($period === '7d')>7 derniers jours</option>
                            <option value="30d" @selected($period === '30d')>30 derniers jours</option>
                            <option value="all" @selected($period === 'all')>Tout l'historique</option>
                        </select>
                    </div>

                    <div class="col-6 col-lg-4 d-flex gap-2 justify-content-lg-end">
                        <button type="submit" class="btn btn-dark btn-sm px-3">Filtrer</button>
                        @if($search !== '' || $category !== 'all' || $period !== '30d')
                            <a href="{{ route('admin.tenants.history', ['tenant' => $tenant->id]) }}" class="btn btn-outline-secondary btn-sm">Réinitialiser</a>
                        @endif
                    </div>
                </form>

                {{-- Pilules de catégories --}}
                <div class="d-flex flex-wrap gap-2 mt-3">
                    @php
                        $catPills = [
                            'all' => ['label' => 'Tout', 'icon' => 'bi-grid'],
                            'security' => ['label' => 'Connexions & Sécurité', 'icon' => 'bi-key'],
                            'workshop' => ['label' => 'Atelier & Clients', 'icon' => 'bi-wrench'],
                            'billing' => ['label' => 'Factures & Devis', 'icon' => 'bi-receipt'],
                            'marketplace_sos' => ['label' => 'Marketplace & SOS', 'icon' => 'bi-shop'],
                            'subscription' => ['label' => 'Admin & Abonnement', 'icon' => 'bi-shield-check'],
                        ];
                    @endphp
                    @foreach($catPills as $key => $pill)
                        <a
                            href="{{ route('admin.tenants.history', ['tenant' => $tenant->id, 'tab' => 'timeline', 'category' => $key, 'period' => $period, 'q' => $search]) }}"
                            class="btn btn-sm {{ $category === $key ? 'btn-primary fw-semibold' : 'btn-outline-secondary' }}"
                        >
                            <i class="bi {{ $pill['icon'] }} me-1"></i>{{ $pill['label'] }}
                            <span class="badge {{ $category === $key ? 'bg-white text-primary' : 'bg-light text-dark' }} ms-1">{{ $categoryCounts[$key] ?? 0 }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 155px;">Date & Heure</th>
                            <th style="width: 175px;">Catégorie</th>
                            <th style="width: 170px;">Acteur</th>
                            <th>Action & Détails</th>
                            <th style="width: 120px;">IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($events as $ev)
                            <tr>
                                <td class="text-nowrap">
                                    <div class="fw-semibold text-dark">{{ $ev['occurred_at']?->format('d/m/Y H:i') ?? '—' }}</div>
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $ev['occurred_at']?->diffForHumans() }}</div>
                                </td>
                                <td>
                                    <span class="badge {{ $ev['badge_class'] }}">
                                        <i class="bi {{ $ev['icon'] }} me-1"></i>{{ $ev['category_label'] }}
                                    </span>
                                </td>
                                <td class="fw-medium text-dark">{{ $ev['actor'] }}</td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $ev['title'] }}</div>
                                    @if(!empty($ev['details']))
                                        <div class="text-muted" style="font-size: 0.78rem;">{{ $ev['details'] }}</div>
                                    @endif
                                </td>
                                <td class="text-muted font-monospace" style="font-size: 0.76rem;">{{ $ev['ip'] ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-5">
                                    <i class="bi bi-inbox fs-3 d-block mb-2 opacity-50"></i>
                                    Aucune activité trouvée pour cette période ou ce filtre.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($totalFiltered > 250)
                <div class="card-footer bg-white text-muted small">
                    Affichage des 250 événements les plus récents sur {{ $totalFiltered }}. Utilisez le bouton <strong>Exporter CSV</strong> pour obtenir la liste complète.
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
