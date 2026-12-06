<script setup>
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';

const props = defineProps({
    tenantType: { type: String, default: 'garage' },
    canViewFinancials: { type: Boolean, default: false },
    technicalKpis: { type: Object, default: null },
    insuranceKpis: { type: Object, default: null },
    partsShopKpis: { type: Object, default: null },
    mechanicWorkspace: { type: Object, default: null },
    workshopLiveTracker: { type: Array, default: () => [] },
    onboarding: { type: Object, default: null },
    kpis: Object,
    revenueSeries: Array,
    ordersByStatus: Array,
    recentOrders: Array,
});

const onboardingDismissed = ref(false);
onMounted(() => {
    try {
        onboardingDismissed.value = window.localStorage.getItem('mboacar_onboarding_dismissed') === '1';
    } catch {
        onboardingDismissed.value = false;
    }
});

function dismissOnboarding() {
    onboardingDismissed.value = true;
    try {
        window.localStorage.setItem('mboacar_onboarding_dismissed', '1');
    } catch {
        // ignore storage restrictions
    }
}

const showOnboarding = computed(() => Boolean(props.onboarding && !props.onboarding.all_done && !onboardingDismissed.value));
const onboardingPercent = computed(() => {
    if (!props.onboarding || !props.onboarding.total) return 0;
    return Math.round((props.onboarding.completed / props.onboarding.total) * 100);
});

const bayNotes = reactive({});

function acknowledgeMyAssignments() {
    router.post('/mon-poste/acquitter', {}, { preserveScroll: true });
}

function updateAppointmentProgress(apptId, workshopStatus) {
    router.patch(`/mon-poste/rdv/${apptId}/progression`, {
        workshop_status: workshopStatus,
        mechanic_note: bayNotes[apptId] ?? undefined,
    }, { preserveScroll: true });
}

function workshopStatusBadge(status) {
    return {
        sur_pont: { label: 'Sur le pont', cls: 'bg-success text-white' },
        en_pause: { label: 'En pause', cls: 'bg-warning text-dark' },
        termine: { label: 'Terminé', cls: 'bg-secondary text-white' },
        planifie: { label: 'Planifié', cls: 'bg-light text-dark border' },
    }[status] || { label: status || 'Planifié', cls: 'bg-light text-dark border' };
}

function fmt(n) {
    return new Intl.NumberFormat('fr-FR').format(n ?? 0) + ' FCFA';
}

const maxRevenue = computed(() => {
    const vals = (props.revenueSeries ?? []).map((r) => r.amount);
    return Math.max(1, ...vals);
});

const totalOrdersCount = computed(() => {
    const sum = (props.ordersByStatus ?? []).reduce((acc, s) => acc + s.count, 0);
    return Math.max(1, sum);
});

const statusColors = [
    'bg-secondary',
    'bg-info',
    'bg-primary',
    'bg-warning',
    'bg-dark',
    'bg-success',
    'bg-success bg-opacity-75',
];
</script>

<template>
    <Head title="Tableau de bord" />

    <TenantLayout>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h4 fw-bold mb-0">
                    {{
                        tenantType === 'boutique_pieces'
                            ? 'Tableau de bord — Boutique Pièces Détachées'
                            : (tenantType === 'centre_technique'
                                ? 'Tableau de bord — Centre Technique'
                                : (tenantType === 'assurance' ? 'Tableau de bord — Assurance Auto' : 'Tableau de bord récapitulatif'))
                    }}
                </h1>
                <p class="text-muted small mb-0">
                    {{
                        tenantType === 'boutique_pieces'
                            ? 'Gérez votre catalogue de pièces publiées sur le Marketplace, vos commandes et vos ventes'
                            : (tenantType === 'centre_technique'
                                ? 'Suivi des visites techniques, contre-visites et encaissements'
                                : (tenantType === 'assurance' ? 'Suivi des polices, dossiers sinistres et accords de prise en charge' : 'Vue d\'ensemble de l\'activité atelier, stock et finances'))
                    }}
                </p>
            </div>
            <div v-if="tenantType === 'boutique_pieces'" class="d-flex flex-wrap gap-2">
                <a href="/marketplace" target="_blank" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-shop me-1"></i>Voir le Marketplace
                </a>
                <Link href="/marketplace-gestion/commandes" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-bag-check me-1"></i>Commandes reçues
                </Link>
                <Link href="/marketplace-gestion/produits" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-circle me-1"></i>Ajouter une pièce
                </Link>
            </div>
            <div v-else-if="tenantType === 'centre_technique'" class="d-flex gap-2">
                <Link href="/visite-technique" class="btn btn-primary btn-sm">
                    <i class="bi bi-clipboard2-check me-1"></i>Nouveau PV Visite
                </Link>
            </div>
            <div v-else-if="tenantType === 'assurance'" class="d-flex gap-2">
                <Link href="/assurances" class="btn btn-primary btn-sm">
                    <i class="bi bi-shield-check me-1"></i>Polices &amp; Sinistres
                </Link>
            </div>
        </div>

        <!-- Checklist Bien démarrer (disparaît automatiquement une fois complétée ou masquée) -->
        <div v-if="showOnboarding" class="card border-0 shadow-sm mb-4" style="background: linear-gradient(135deg, #f0f9ff 0%, #ffffff 100%); border-left: 4px solid #0ea5e9 !important;">
            <div class="card-body p-3 p-md-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="h6 fw-bold mb-1 text-dark">
                            <i class="bi bi-rocket-takeoff-fill text-primary me-2"></i>Bien démarrer sur MboaCar
                            <span class="badge bg-primary-subtle text-primary ms-2">{{ onboarding.completed }} / {{ onboarding.total }} étapes</span>
                        </h2>
                        <p class="text-muted small mb-0">Complétez ces étapes rapides pour tirer le meilleur de votre espace professionnel.</p>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="dismissOnboarding">
                        <i class="bi bi-x-lg me-1"></i>Masquer
                    </button>
                </div>

                <div class="progress mb-3" style="height: 7px;">
                    <div class="progress-bar bg-primary" role="progressbar" :style="{ width: onboardingPercent + '%' }"></div>
                </div>

                <div class="row g-2">
                    <div v-for="step in onboarding.steps" :key="step.key" class="col-12 col-md-6 col-xl-3">
                        <Link
                            :href="step.href"
                            class="d-flex align-items-start gap-2 p-2 rounded-3 border text-decoration-none h-100"
                            :class="step.done ? 'bg-success-subtle border-success-subtle text-success-emphasis' : 'bg-white border-light-subtle text-dark'"
                        >
                            <i
                                class="bi fs-5 mt-1 flex-shrink-0"
                                :class="step.done ? 'bi-check-circle-fill text-success' : step.icon + ' text-primary'"
                            ></i>
                            <div class="small">
                                <div class="fw-semibold" :class="step.done ? 'text-decoration-line-through' : ''">{{ step.title }}</div>
                                <div class="text-muted" style="font-size: 0.74rem;">{{ step.subtitle }}</div>
                            </div>
                        </Link>
                    </div>
                </div>
            </div>
        </div>

        <!-- KPIs Boutique Pièces Détachées -->
        <div v-if="tenantType === 'boutique_pieces' && partsShopKpis" class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                    <div class="small text-muted">Pièces publiées (Marketplace)</div>
                    <div class="h4 fw-bold text-primary mb-0">{{ partsShopKpis.publishedProducts }} <span class="fs-6 fw-normal text-muted">/ {{ partsShopKpis.totalProducts }}</span></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                    <div class="small text-muted">Commandes à traiter</div>
                    <div class="h4 fw-bold text-warning mb-0">{{ partsShopKpis.pendingOrders }}</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                    <div class="small text-muted">Stock bas / Rupture</div>
                    <div class="h4 fw-bold text-danger mb-0">{{ partsShopKpis.lowStockProducts }}</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                    <div class="small text-muted">Ventes Marketplace (livrées)</div>
                    <div class="h4 fw-bold text-success mb-0">{{ fmt(partsShopKpis.marketplaceRevenue) }}</div>
                    <div class="small text-muted">{{ partsShopKpis.deliveredOrders ?? 0 }} livrée(s) • {{ partsShopKpis.soldUnits ?? 0 }} article(s)</div>
                </div>
            </div>
        </div>

        <!-- Résumé Boutique Marketplace pour Garage Auto & Centre Technique -->
        <div
            v-if="(tenantType === 'garage' || tenantType === 'centre_technique') && partsShopKpis && (partsShopKpis.totalProducts > 0 || partsShopKpis.pendingOrders > 0 || partsShopKpis.deliveredOrders > 0)"
            class="card border-0 shadow-sm rounded-4 p-3 mb-4"
        >
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="fw-bold small text-dark">
                    <i class="bi bi-shop text-primary me-2"></i>Statistiques Boutique Marketplace
                </div>
                <div class="d-flex gap-2">
                    <Link href="/marketplace-gestion/produits" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Mes produits</Link>
                    <Link href="/marketplace-gestion/commandes" class="btn btn-outline-primary btn-sm rounded-pill px-3">Commandes</Link>
                </div>
            </div>
            <div class="row g-2 small">
                <div class="col-6 col-md-3">
                    <div class="p-2 bg-light rounded-3">
                        <div class="text-muted">Produits publiés</div>
                        <div class="fw-bold text-primary fs-6">{{ partsShopKpis.publishedProducts }} / {{ partsShopKpis.totalProducts }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 bg-light rounded-3">
                        <div class="text-muted">Commandes en cours</div>
                        <div class="fw-bold text-warning fs-6">{{ partsShopKpis.pendingOrders }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 bg-light rounded-3">
                        <div class="text-muted">Livrées &amp; vendues</div>
                        <div class="fw-bold text-success fs-6">{{ partsShopKpis.deliveredOrders ?? 0 }} ({{ partsShopKpis.soldUnits ?? 0 }} u.)</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 bg-light rounded-3">
                        <div class="text-muted">CA Marketplace encaissé</div>
                        <div class="fw-bold text-success fs-6">{{ fmt(partsShopKpis.marketplaceRevenue) }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- KPIs Centre Technique -->
        <div v-if="tenantType === 'centre_technique' && technicalKpis" class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3">
                    <div class="small text-muted">PV Établis</div>
                    <div class="h4 fw-bold mb-0">{{ technicalKpis.totalPvs }}</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3">
                    <div class="small text-muted">Favorables (Aptes)</div>
                    <div class="h4 fw-bold text-success mb-0">{{ technicalKpis.favorableCount }}</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3">
                    <div class="small text-muted">Contre-visites</div>
                    <div class="h4 fw-bold text-warning mb-0">{{ technicalKpis.counterVisitCount }}</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3">
                    <div class="small text-muted">Immobilisations</div>
                    <div class="h4 fw-bold text-danger mb-0">{{ technicalKpis.immobilizedCount }}</div>
                </div>
            </div>
        </div>

        <!-- KPIs Assurance -->
        <div v-if="tenantType === 'assurance' && insuranceKpis" class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3">
                    <div class="small text-muted">Polices Actives</div>
                    <div class="h4 fw-bold text-primary mb-0">{{ insuranceKpis.activePolicies }}</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3">
                    <div class="small text-muted">Sinistres à traiter</div>
                    <div class="h4 fw-bold text-warning mb-0">{{ insuranceKpis.openClaims }}</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3">
                    <div class="small text-muted">Prises en charge accordées</div>
                    <div class="h4 fw-bold text-success mb-0">{{ insuranceKpis.approvedClaims }}</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm p-3">
                    <div class="small text-muted">Montant total approuvé</div>
                    <div class="h4 fw-bold mb-0">{{ fmt(insuranceKpis.approvedTotal) }}</div>
                </div>
            </div>
        </div>

        <!-- Mon Poste Atelier (Mécanicien / Professionnel affecté sur un pont) -->
        <div
            v-if="mechanicWorkspace && (mechanicWorkspace.appointments?.length || mechanicWorkspace.repairOrders?.length)"
            class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden"
        >
            <div class="card-header bg-white py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
                <div class="fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-wrench-adjustable-circle-fill text-primary fs-5"></i>
                    <span>Mon Poste Atelier &amp; Mes Ponts Affectés</span>
                    <span v-if="mechanicWorkspace.unacknowledgedCount > 0" class="badge bg-danger rounded-pill">
                        {{ mechanicWorkspace.unacknowledgedCount }} nouvelle(s)
                    </span>
                </div>
                <button
                    v-if="mechanicWorkspace.unacknowledgedCount > 0"
                    type="button"
                    class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold"
                    @click="acknowledgeMyAssignments"
                >
                    <i class="bi bi-check2-all me-1"></i>J'ai pris connaissance
                </button>
            </div>
            <div class="card-body p-3">
                <div v-if="mechanicWorkspace.appointments?.length" class="row g-3 mb-2">
                    <div v-for="a in mechanicWorkspace.appointments" :key="a.id" class="col-md-6">
                        <div class="border rounded-4 p-3 h-100" :class="a.is_new_alert ? 'border-primary bg-primary-subtle bg-opacity-10' : 'bg-light'">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                <span class="badge bg-primary fs-6 px-3 py-2">{{ a.bay_name }}</span>
                                <span class="badge rounded-pill px-2 py-1" :class="workshopStatusBadge(a.workshop_status).cls">
                                    {{ workshopStatusBadge(a.workshop_status).label }}
                                </span>
                            </div>
                            <div class="fw-bold text-dark">
                                {{ a.vehicle?.license_plate || 'Véhicule' }}
                                <span v-if="a.vehicle?.brand" class="fw-normal text-muted">— {{ a.vehicle.brand }} {{ a.vehicle.model }}</span>
                            </div>
                            <div class="small text-muted mb-2">
                                Client : {{ a.customer?.name }} • Prévu : {{ a.scheduled_at_formatted }}
                                <span v-if="a.work_started_label"> • Démarré à {{ a.work_started_label }}</span>
                            </div>
                            <div class="input-group input-group-sm mb-2">
                                <input
                                    v-model="bayNotes[a.id]"
                                    type="text"
                                    class="form-control"
                                    :placeholder="a.mechanic_note || 'Note rapide pour le responsable (ex: Vidange en cours...)'"
                                />
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                <button
                                    type="button"
                                    class="btn btn-success btn-sm"
                                    :disabled="a.workshop_status === 'sur_pont'"
                                    @click="updateAppointmentProgress(a.id, 'sur_pont')"
                                >
                                    <i class="bi bi-play-fill me-1"></i>Démarrer sur le pont
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-warning btn-sm"
                                    :disabled="a.workshop_status === 'en_pause'"
                                    @click="updateAppointmentProgress(a.id, 'en_pause')"
                                >
                                    <i class="bi bi-pause-fill me-1"></i>Pause
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary btn-sm"
                                    @click="updateAppointmentProgress(a.id, 'termine')"
                                >
                                    <i class="bi bi-check2-circle me-1"></i>Terminer
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="mechanicWorkspace.repairOrders?.length" class="mt-2 pt-2 border-top small">
                    <div class="fw-bold text-muted mb-2">Mes Ordres de Réparation assignés :</div>
                    <div class="d-flex flex-wrap gap-2">
                        <Link
                            v-for="ro in mechanicWorkspace.repairOrders"
                            :key="ro.id"
                            href="/ordres-reparation"
                            class="btn btn-outline-dark btn-sm rounded-pill px-3"
                        >
                            <strong>{{ ro.order_number }}</strong> • {{ ro.bay_name }} ({{ ro.vehicle?.license_plate }})
                        </Link>
                    </div>
                </div>
            </div>
        </div>

        <!-- Suivi en direct des mécaniciens sur piste (Propriétaire / Responsable) -->
        <div v-if="workshopLiveTracker && workshopLiveTracker.length" class="card border-0 shadow-sm rounded-4 mb-4 p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold small text-dark">
                    <i class="bi bi-activity text-success me-2"></i>Suivi en direct de l'atelier (Pistes &amp; Mécaniciens)
                </div>
                <Link href="/planning-atelier" class="btn btn-outline-primary btn-sm rounded-pill px-3">Ouvrir le planning</Link>
            </div>
            <div class="row g-2 small">
                <div v-for="t in workshopLiveTracker" :key="t.id" class="col-md-4 col-lg-3">
                    <div class="p-2 bg-light rounded-3 border h-100">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <strong class="text-primary">{{ t.bay_name }}</strong>
                            <span class="badge rounded-pill" :class="workshopStatusBadge(t.workshop_status).cls">{{ workshopStatusBadge(t.workshop_status).label }}</span>
                        </div>
                        <div class="fw-semibold text-dark text-truncate">{{ t.mechanic_name }}</div>
                        <div class="text-muted text-truncate">{{ t.vehicle_label }}</div>
                        <div v-if="t.mechanic_note" class="text-dark mt-1 text-truncate" :title="t.mechanic_note">
                            <i class="bi bi-chat-left-text me-1 text-primary"></i>{{ t.mechanic_note }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- KPIs -->
        <div class="row g-3 mb-4">
            <div v-if="canViewFinancials" class="col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-muted">CA du mois</span>
                            <i class="bi bi-cash-coin text-success fs-5"></i>
                        </div>
                        <div class="h5 fw-bold text-success mb-1">{{ fmt(kpis?.monthRevenue) }}</div>
                        <Link href="/rapports#ca-extraction" class="small text-decoration-none fw-semibold">
                            Extraire CA <i class="bi bi-arrow-right"></i>
                        </Link>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-muted">OR en cours</span>
                            <i class="bi bi-wrench-adjustable text-primary fs-5"></i>
                        </div>
                        <div class="h5 fw-bold mb-1">{{ kpis?.activeOrdersCount ?? 0 }}</div>
                        <Link href="/ordres-reparation" class="small text-decoration-none fw-semibold">
                            Voir les OR <i class="bi bi-arrow-right"></i>
                        </Link>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100 border-start border-warning border-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-muted">OR clôturés non facturés</span>
                            <i class="bi bi-exclamation-circle text-warning fs-5"></i>
                        </div>
                        <div class="h5 fw-bold text-warning-emphasis mb-1">{{ kpis?.closedUnbilledCount ?? 0 }}</div>
                        <Link href="/ordres-reparation?status=cloture" class="small text-decoration-none fw-semibold text-warning-emphasis">
                            Contrôler &amp; facturer <i class="bi bi-arrow-right"></i>
                        </Link>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-muted">Pièces / Stock</span>
                            <i class="bi bi-box-seam text-info fs-5"></i>
                        </div>
                        <div class="h5 fw-bold mb-1">{{ kpis?.lowStockCount ?? 0 }} alerte(s)</div>
                        <Link href="/stock" class="small text-decoration-none fw-semibold">
                            Ouvrir le stock <i class="bi bi-arrow-right"></i>
                        </Link>
                    </div>
                </div>
            </div>
        </div>

        <!-- Graphiques -->
        <div class="row g-4 mb-4">
            <!-- Graphique en barres CA 6 mois (uniquement Propriétaire, Gérant, Comptable) -->
            <div v-if="canViewFinancials" class="col-lg-7">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                        <span>Chiffre d'affaires (6 derniers mois)</span>
                        <Link href="/rapports" class="small text-decoration-none">Voir rapports</Link>
                    </div>
                    <div class="card-body d-flex align-items-end gap-3 pt-4" style="min-height: 240px;">
                        <div
                            v-for="bar in revenueSeries"
                            :key="bar.label"
                            class="flex-fill d-flex flex-column align-items-center justify-content-end h-100"
                        >
                            <div class="small text-muted mb-1" style="font-size: 0.7rem;">
                                {{ bar.amount > 0 ? new Intl.NumberFormat('fr-FR').format(bar.amount) : '0' }}
                            </div>
                            <div
                                class="w-100 bg-primary rounded-top"
                                :style="{
                                    height: Math.max(6, Math.round((bar.amount / maxRevenue) * 150)) + 'px',
                                    transition: 'height 0.3s ease',
                                }"
                            ></div>
                            <div class="small text-muted mt-2 text-center" style="font-size: 0.75rem;">
                                {{ bar.label }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Répartition des OR par statut -->
            <div :class="canViewFinancials ? 'col-lg-5' : 'col-12'">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                        <span>Activité Atelier par statut</span>
                        <Link href="/ordres-reparation" class="small text-decoration-none">Tous les OR</Link>
                    </div>
                    <div class="card-body">
                        <div v-for="(item, idx) in ordersByStatus" :key="item.status" class="mb-2">
                            <div class="d-flex justify-content-between small mb-1">
                                <span>{{ item.label }}</span>
                                <span class="fw-semibold">{{ item.count }}</span>
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div
                                    class="progress-bar"
                                    :class="statusColors[idx % statusColors.length]"
                                    :style="{ width: Math.round((item.count / totalOrdersCount) * 100) + '%' }"
                                ></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Derniers OR -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Derniers Ordres de Réparation</span>
                <Link href="/ordres-reparation" class="small text-decoration-none">Gérer</Link>
            </div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Numéro OR</th>
                            <th>Client</th>
                            <th>Véhicule</th>
                            <th>Statut</th>
                            <th v-if="canViewFinancials" class="text-end">Total TTC</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!recentOrders?.length">
                            <td :colspan="canViewFinancials ? 5 : 4" class="text-center text-muted py-4 small">Aucun ordre de réparation pour le moment.</td>
                        </tr>
                        <tr v-for="o in recentOrders" :key="o.id">
                            <td class="fw-bold">{{ o.order_number }}</td>
                            <td>{{ o.customer?.name }}</td>
                            <td>{{ o.vehicle?.license_plate }}</td>
                            <td><span class="badge bg-primary">{{ o.status }}</span></td>
                            <td v-if="canViewFinancials" class="text-end">{{ fmt(o.total_ttc) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </TenantLayout>
</template>
