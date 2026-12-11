<script setup>
import PhoneInput from '@/Components/PhoneInput.vue';
import RepairOrderAutocomplete from '@/Components/RepairOrderAutocomplete.vue';
import StaticModal from '@/Components/StaticModal.vue';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({
    parts: Object,
    catalogParts: { type: Array, default: () => [] },
    lowStockCount: Number,
    lowStockRestockSuggestions: { type: Array, default: () => [] },
    agencies: Array,
    suppliers: Array,
    repairOrders: Array,
    mechanics: { type: Array, default: () => [] },
    recentMovements: { type: Array, default: () => [] },
});

const partLookupQuery = ref('');
const lookupCatalog = computed(() => {
    const base = props.catalogParts?.length ? props.catalogParts : (props.parts?.data ?? []);
    const q = String(partLookupQuery.value || '').trim().toLowerCase();
    if (!q) return base.slice(0, 30);
    return base
        .filter((p) => [p.sku, p.name, p.location, p.agency?.name].filter(Boolean).join(' ').toLowerCase().includes(q))
        .slice(0, 40);
});

function orderFromMarketplace(productId) {
    router.post(`/panier/ajouter/${productId}`, { quantity: 1 });
}

const selectedPart = ref(null);
const b2bResults = ref([]);
const b2bQuery = ref('');
const b2bLoading = ref(false);

async function searchB2B(query) {
    if (!query || query.trim().length < 2) return;
    b2bQuery.value = query.trim();
    b2bLoading.value = true;
    try {
        const res = await fetch(`/marketplace-b2b/rechercher?q=${encodeURIComponent(b2bQuery.value)}`, {
            headers: { Accept: 'application/json' },
        });
        const data = await res.json();
        b2bResults.value = data.items || [];
    } finally {
        b2bLoading.value = false;
    }
}

const partForm = useForm({
    agency_id: props.agencies?.[0]?.id ?? '',
    sku: '',
    name: '',
    category: 'piece',
    condition: 'neuve',
    location: '',
    quantity_on_hand: 10,
    min_threshold: 2,
    purchase_price: 0,
    margin_coefficient: '',
    selling_price: 0,
});

function normalizeDecimalInput(val) {
    return String(val ?? '').replace(/,/g, '.');
}

function handleCoefficientInput(event) {
    const normalized = normalizeDecimalInput(event?.target?.value ?? partForm.margin_coefficient);
    partForm.margin_coefficient = normalized;
    const coef = parseFloat(normalized);
    if (!Number.isNaN(coef) && coef > 0 && Number(partForm.purchase_price) >= 0) {
        partForm.selling_price = Math.round(Number(partForm.purchase_price) * coef);
    }
}

watch(
    () => partForm.purchase_price,
    (newPurchase) => {
        const coef = parseFloat(normalizeDecimalInput(partForm.margin_coefficient));
        if (!Number.isNaN(coef) && coef > 0 && Number(newPurchase) >= 0) {
            partForm.selling_price = Math.round(Number(newPurchase) * coef);
        }
    }
);

const supplierForm = useForm({
    name: '',
    email: '',
    phone: '',
    address: '',
    city: '',
    tax_id: '',
    lead_time_days: 3,
    notes: '',
});

const moveForm = useForm({
    action: 'issue',
    order_number: props.repairOrders?.[0]?.order_number ?? '',
    repair_order_id: props.repairOrders?.[0]?.id ?? '',
    requested_by_employee_id: '',
    target_agency_id: props.agencies?.[0]?.id ?? '',
    quantity: 1,
    bill_to_order: true,
});

const quickOrForm = useForm({
    order_number: '',
    external_sale: false,
    external_customer_name: '',
    part_id: props.parts?.data?.[0]?.id ?? '',
    quantity: 1,
    bill_to_order: true,
});

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const ord = params.get('order_number');
    if (ord) {
        quickOrForm.order_number = ord;
    }
});

const selectedQuickPart = computed(() =>
    (props.parts?.data ?? []).find((p) => Number(p.id) === Number(quickOrForm.part_id)) ?? null
);

const quickOrTotalPreview = computed(() => {
    if (!selectedQuickPart.value) return 0;
    return Number(quickOrForm.quantity || 0) * Number(selectedQuickPart.value.selling_price || 0);
});

function submitQuickOrBilling() {
    if (!quickOrForm.part_id) return;
    if (!quickOrForm.external_sale && !quickOrForm.order_number?.trim()) return;
    quickOrForm.post(`/stock/pieces/${quickOrForm.part_id}/sortie`, {
        preserveScroll: true,
        onSuccess: () => {
            quickOrForm.reset('quantity', 'external_customer_name');
            quickOrForm.quantity = 1;
        },
    });
}

function createPart() {
    partForm.margin_coefficient = normalizeDecimalInput(partForm.margin_coefficient);
    partForm.post('/stock/pieces', {
        onSuccess: () => {
            partForm.reset('sku', 'name', 'location', 'purchase_price', 'margin_coefficient', 'selling_price');
            window.bootstrap?.Modal.getInstance(document.getElementById('modalAddPart'))?.hide();
        },
    });
}

function createSupplier() {
    supplierForm.post('/stock/fournisseurs', {
        onSuccess: () => {
            supplierForm.reset('name', 'phone', 'city');
            window.bootstrap?.Modal.getInstance(document.getElementById('modalAddSupplier'))?.hide();
        },
    });
}

function submitMovement() {
    if (!selectedPart.value) return;
    const id = selectedPart.value.id;

    if (moveForm.action === 'reserve') {
        moveForm.post(`/stock/pieces/${id}/reserver`, { onSuccess: () => (selectedPart.value = null) });
    } else if (moveForm.action === 'issue') {
        moveForm.post(`/stock/pieces/${id}/sortie`, { onSuccess: () => (selectedPart.value = null) });
    } else {
        moveForm.post(`/stock/pieces/${id}/transfert`, { onSuccess: () => (selectedPart.value = null) });
    }
}
</script>

<template>
    <Head title="Stock & Pièces" />
    <TenantLayout>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h4 fw-bold mb-0">Stock &amp; Pièces détachées</h1>
                <p class="text-muted small mb-0">Entrées, sorties vers OR, réservations, transferts inter-agences et alertes</p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span v-if="lowStockCount > 0" class="badge bg-danger px-3 py-2">
                    <i class="bi bi-exclamation-triangle me-1"></i>{{ lowStockCount }} alerte(s)
                </span>
                <a href="/export-excel/stock" class="btn btn-outline-success btn-sm">
                    <i class="bi bi-file-earmark-excel me-1"></i>Exporter Excel
                </a>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#modalLookupPartPrice">
                    <i class="bi bi-search me-1"></i>Consulter prix &amp; dispo
                </button>
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAddSupplier">
                    <i class="bi bi-truck me-1"></i>Nouveau fournisseur
                </button>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAddPart">
                    <i class="bi bi-plus-circle me-1"></i>Nouvelle pièce
                </button>
            </div>
        </div>

        <!-- Facturation / Sortie directe de pièce par N° d'OR (sans avoir besoin du client) -->
        <div class="card border-0 shadow-sm border-start border-4 border-primary mb-4">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h6 fw-bold text-primary mb-0">
                        <i class="bi bi-wrench-adjustable-circle me-2"></i>Facturer une pièce directement sur un N° d'OR
                    </h2>
                    <p class="text-muted small mb-0">Entrez d'abord le numéro d'OR (sans avoir besoin du client), choisissez la pièce et facturez directement dans l'OR.</p>
                </div>
                <span v-if="quickOrTotalPreview > 0" class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">
                    Montant OR : {{ new Intl.NumberFormat('fr-FR').format(quickOrTotalPreview) }} FCFA
                </span>
            </div>
            <div class="card-body py-3">
                <div class="form-check form-switch mb-2">
                    <input id="externalSaleSwitch" v-model="quickOrForm.external_sale" type="checkbox" class="form-check-input" />
                    <label for="externalSaleSwitch" class="form-check-label small fw-semibold">
                        Vente externe / comptoir (sans N° d'OR)
                    </label>
                </div>
                <form class="row g-2 align-items-end" @submit.prevent="submitQuickOrBilling">
                    <div v-if="!quickOrForm.external_sale" class="col-md-4">
                        <label class="form-label small fw-semibold">1. Numéro d'OR <span class="text-danger">*</span></label>
                        <RepairOrderAutocomplete
                            v-model="quickOrForm.order_number"
                            :repair-orders="repairOrders"
                            value-field="order_number"
                            placeholder="Rechercher un N° d'OR..."
                            :is-invalid="Boolean(quickOrForm.errors.order_number)"
                            :required="!quickOrForm.external_sale"
                        />
                        <div v-if="quickOrForm.errors.order_number" class="text-danger small mt-1">{{ quickOrForm.errors.order_number }}</div>
                    </div>
                    <div v-else class="col-md-4">
                        <label class="form-label small fw-semibold">1. Client comptoir (optionnel)</label>
                        <input v-model="quickOrForm.external_customer_name" type="text" class="form-control" placeholder="Ex: Client passage / Comptoir" />
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">2. Pièce / Lubrifiant <span class="text-danger">*</span></label>
                        <select v-model="quickOrForm.part_id" class="form-select" required>
                            <option value="">-- Choisir une pièce --</option>
                            <option v-for="p in parts.data" :key="`qp-${p.id}`" :value="p.id">
                                {{ p.sku }} — {{ p.name }} (Stock: {{ p.quantity_on_hand }} · {{ new Intl.NumberFormat('fr-FR').format(p.selling_price) }} FCFA)
                            </option>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small fw-semibold">Qté</label>
                        <input v-model.number="quickOrForm.quantity" type="number" min="1" class="form-control" required />
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100" :disabled="quickOrForm.processing">
                            <i class="bi bi-receipt me-1"></i>{{ quickOrForm.external_sale ? 'Vendre' : 'Facturer OR' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Alertes seuil de stock (signalement simple si stock > 0, Marketplace uniquement si rupture = 0) -->
        <div v-if="lowStockRestockSuggestions.length" class="card border-0 shadow-sm border-start border-4 border-warning mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="h6 fw-bold text-warning-emphasis mb-0">
                        <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Alertes Seuil de Stock
                    </h2>
                    <p class="text-muted small mb-0">Signalement des pièces ayant atteint le seuil minimum (facturation toujours possible tant que le stock &gt; 0 ; recherche Marketplace uniquement en rupture de stock).</p>
                </div>
            </div>
            <div class="card-body py-2">
                <div v-for="item in lowStockRestockSuggestions" :key="item.part_id" class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-bottom">
                    <div class="small">
                        <strong>{{ item.name }}</strong> <span class="text-muted">({{ item.sku }})</span>
                        <span class="badge ms-2" :class="item.quantity_on_hand <= 0 ? 'bg-danger' : 'bg-warning text-dark'">
                            Stock : {{ item.quantity_on_hand }} / Seuil : {{ item.min_threshold }}
                        </span>
                        <span v-if="item.quantity_on_hand > 0" class="text-success small ms-2 fw-semibold">
                            <i class="bi bi-check-circle me-1"></i>Disponible pour facturation
                        </span>
                        <span v-else class="text-danger small ms-2 fw-semibold">
                            <i class="bi bi-x-circle me-1"></i>Rupture de stock
                        </span>
                    </div>
                    <div v-if="item.quantity_on_hand <= 0" class="d-flex flex-wrap align-items-center gap-2">
                        <template v-if="item.offers?.length">
                            <button
                                v-for="offer in item.offers.slice(0, 2)"
                                :key="offer.product_id"
                                type="button"
                                class="btn btn-success btn-sm"
                                @click="orderFromMarketplace(offer.product_id)"
                            >
                                <i class="bi bi-cart-plus me-1"></i>{{ offer.seller_name }} — {{ new Intl.NumberFormat('fr-FR').format(offer.price) }} FCFA
                            </button>
                        </template>
                        <a v-else :href="`/marketplace?q=${encodeURIComponent(item.name)}`" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-search me-1"></i>Chercher sur Marketplace
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Réf / Désignation</th>
                                <th>Agence</th>
                                <th>Stock</th>
                                <th>Réservé</th>
                                <th class="text-end">Prix vente</th>
                                <th class="text-end">Mouvement</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in parts.data" :key="p.id">
                                <td>
                                    <div class="fw-bold">{{ p.name }}</div>
                                    <div class="small text-muted">{{ p.sku }} • {{ p.location ?? 'Sans casier' }}</div>
                                </td>
                                <td class="small">{{ p.agency?.name }}</td>
                                <td>
                                    <span class="badge" :class="p.quantity_on_hand <= 0 ? 'bg-danger' : (p.quantity_on_hand <= p.min_threshold ? 'bg-warning text-dark' : 'bg-success')">
                                        {{ p.quantity_on_hand }}
                                    </span>
                                    <span v-if="p.quantity_on_hand <= 0" class="small text-danger ms-1">Rupture</span>
                                    <span v-else-if="p.quantity_on_hand <= p.min_threshold" class="small text-warning-emphasis ms-1">Seuil bas</span>
                                </td>
                                <td>{{ p.quantity_reserved }}</td>
                                <td class="text-end">{{ new Intl.NumberFormat('fr-FR').format(p.selling_price) }} FCFA</td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <button
                                            v-if="p.quantity_on_hand <= 0"
                                            type="button"
                                            class="btn btn-outline-warning btn-sm"
                                            title="Rupture : chercher cette pièce à l'extérieur (Marketplace B2B)"
                                            @click="searchB2B(p.name)"
                                        >
                                            <i class="bi bi-shop me-1"></i>B2B
                                        </button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" @click="selectedPart = p">
                                            Sortie / Transfert
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div v-if="b2bQuery" class="card border-0 shadow-sm border-start border-4 border-warning mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <span class="fw-bold"><i class="bi bi-shop text-warning me-2"></i>Approvisionnement Marketplace B2B pour « {{ b2bQuery }} »</span>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="b2bQuery = ''; b2bResults = []">&times;</button>
            </div>
            <div class="card-body p-3">
                <div v-if="b2bLoading" class="small text-muted">Recherche chez les autres garages...</div>
                <div v-else-if="!b2bResults.length" class="small text-muted">Aucun autre garage n'a cette pièce en stock pour le moment.</div>
                <div v-else class="row g-2">
                    <div v-for="item in b2bResults" :key="item.id" class="col-md-4">
                        <div class="border rounded p-2 bg-light small h-100 d-flex flex-column justify-content-between">
                            <div>
                                <div class="fw-bold">{{ item.title }}</div>
                                <div class="text-muted">{{ item.garage_name }} ({{ item.garage_city || 'Cameroun' }}) · Stock : {{ item.stock_quantity }}</div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <span class="fw-bold text-primary">{{ new Intl.NumberFormat('fr-FR').format(item.price) }} FCFA</span>
                                <a :href="item.url" target="_blank" class="btn btn-warning btn-sm py-0 px-2">Voir / Commander</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="selectedPart" class="card border-0 shadow-sm border-start border-4 border-primary mb-4">
            <div class="card-header bg-white fw-bold py-3">Mouvement sur « {{ selectedPart.name }} » ({{ selectedPart.sku }})</div>
            <div class="card-body p-4">
                <form class="row g-3 align-items-end" @submit.prevent="submitMovement">
                    <div class="col-md-3">
                        <label class="form-label small">Opération</label>
                        <select v-model="moveForm.action" class="form-select">
                            <option value="issue">Sortie vers OR</option>
                            <option value="reserve">Réserver pour OR</option>
                            <option value="transfer">Transfert inter-agences</option>
                        </select>
                    </div>
                    <div v-if="moveForm.action !== 'transfer'" class="col-md-3">
                        <label class="form-label small">Numéro d'OR</label>
                        <RepairOrderAutocomplete
                            v-if="moveForm.action === 'issue'"
                            v-model="moveForm.order_number"
                            :repair-orders="repairOrders"
                            value-field="order_number"
                            placeholder="Rechercher un N° d'OR..."
                            required
                        />
                        <RepairOrderAutocomplete
                            v-else
                            v-model="moveForm.repair_order_id"
                            :repair-orders="repairOrders"
                            value-field="id"
                            placeholder="Rechercher un N° d'OR..."
                            required
                        />
                    </div>
                    <div v-if="moveForm.action === 'issue'" class="col-md-3">
                        <label class="form-label small">Garagiste demandeur (optionnel)</label>
                        <select v-model="moveForm.requested_by_employee_id" class="form-select">
                            <option value="">-- Optionnel --</option>
                            <option v-for="m in mechanics" :key="m.id" :value="m.id">{{ m.full_name }} ({{ m.role_title }})</option>
                        </select>
                        <div v-if="moveForm.errors.requested_by_employee_id" class="text-danger small">{{ moveForm.errors.requested_by_employee_id }}</div>
                    </div>
                    <div v-if="moveForm.action === 'transfer'" class="col-md-3">
                        <label class="form-label small">Agence cible</label>
                        <select v-model="moveForm.target_agency_id" class="form-select" required>
                            <option v-for="ag in agencies" :key="ag.id" :value="ag.id">{{ ag.name }}</option>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small">Qté</label>
                        <input v-model.number="moveForm.quantity" type="number" min="1" class="form-control" required />
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100" :disabled="moveForm.processing">Valider</button>
                    </div>
                </form>
            </div>
        </div>

        <div v-if="recentMovements.length" class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Historique récent des sorties &amp; mouvements</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light">
                        <tr><th>Réf. Pièce (SKU)</th><th>Opération</th><th>Qté</th><th>Opérateur / Demandeur</th><th>N° OR / Réf</th><th>Date</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="mv in recentMovements" :key="mv.id">
                            <td>
                                <div class="fw-semibold">{{ mv.part?.name }}</div>
                                <div v-if="mv.part?.sku" class="small text-muted">SKU : {{ mv.part.sku }}</div>
                            </td>
                            <td><span class="badge bg-light text-dark border">{{ mv.type }}</span></td>
                            <td :class="mv.quantity < 0 ? 'text-danger fw-bold' : 'text-success fw-bold'">{{ mv.quantity }}</td>
                            <td>{{ mv.requested_by?.full_name || mv.user?.name || '-' }}</td>
                            <td class="small fw-semibold">{{ mv.reference ?? '-' }}</td>
                            <td class="small text-muted">{{ new Date(mv.created_at).toLocaleString('fr-FR') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <StaticModal id="modalAddPart" title="Ajouter une pièce au stock">
            <form @submit.prevent="createPart">
                <div class="mb-3">
                    <label class="form-label small">Agence</label>
                    <select v-model="partForm.agency_id" class="form-select" required>
                        <option v-for="ag in agencies" :key="ag.id" :value="ag.id">{{ ag.name }}</option>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-5">
                        <label class="form-label small">Référence SKU</label>
                        <input v-model="partForm.sku" type="text" class="form-control" required />
                    </div>
                    <div class="col-7">
                        <label class="form-label small">Désignation</label>
                        <input v-model="partForm.name" type="text" class="form-control" required />
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small">Catégorie</label>
                        <select v-model="partForm.category" class="form-select">
                            <option value="piece">Pièce</option>
                            <option value="consommable">Consommable</option>
                            <option value="lubrifiant">Lubrifiant</option>
                            <option value="accessoire">Accessoire</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Emplacement</label>
                        <input v-model="partForm.location" type="text" class="form-control" placeholder="Rayon B2" />
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small">Stock initial</label>
                        <input v-model.number="partForm.quantity_on_hand" type="number" min="0" class="form-control" required />
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Seuil alerte</label>
                        <input v-model.number="partForm.min_threshold" type="number" min="0" class="form-control" required />
                    </div>
                </div>
                <div class="row g-2 mb-4">
                    <div class="col-4">
                        <label class="form-label small">Prix achat (FCFA)</label>
                        <input v-model.number="partForm.purchase_price" type="number" min="0" class="form-control" required />
                    </div>
                    <div class="col-4">
                        <label class="form-label small">Coefficient</label>
                        <input
                            :value="partForm.margin_coefficient"
                            type="text"
                            inputmode="decimal"
                            class="form-control"
                            placeholder="Ex: 1.2 ou 1,4"
                            @input="handleCoefficientInput"
                        />
                    </div>
                    <div class="col-4">
                        <label class="form-label small">Prix vente (FCFA)</label>
                        <input v-model.number="partForm.selling_price" type="number" min="0" class="form-control" required />
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="partForm.processing">Ajouter</button>
                </div>
            </form>
        </StaticModal>

        <StaticModal id="modalAddSupplier" title="Nouveau fournisseur" size="modal-lg">
            <form @submit.prevent="createSupplier">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small">Nom du fournisseur</label>
                        <input v-model="supplierForm.name" type="text" class="form-control" required />
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">E-mail (facultatif)</label>
                        <input v-model="supplierForm.email" type="email" class="form-control" />
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small">Téléphone</label>
                        <PhoneInput v-model="supplierForm.phone" :is-invalid="!!supplierForm.errors.phone" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Ville</label>
                        <input v-model="supplierForm.city" type="text" class="form-control" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Délai livraison (jours)</label>
                        <input v-model.number="supplierForm.lead_time_days" type="number" min="0" class="form-control" />
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small">Adresse</label>
                        <input v-model="supplierForm.address" type="text" class="form-control" />
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">NIU / RCCM (facultatif)</label>
                        <input v-model="supplierForm.tax_id" type="text" class="form-control" />
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label small">Notes</label>
                    <textarea v-model="supplierForm.notes" rows="2" class="form-control"></textarea>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="supplierForm.processing">Enregistrer</button>
                </div>
            </form>
        </StaticModal>

        <!-- Consultation rapide Prix & Disponibilité (sans N° d'OR) -->
        <StaticModal id="modalLookupPartPrice" title="Consultation rapide Prix & Disponibilité Magasin" size="modal-lg">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Rechercher par référence (SKU) ou désignation</label>
                <input
                    v-model="partLookupQuery"
                    type="search"
                    class="form-control"
                    placeholder="Taper une référence SKU ou le nom de la pièce (aucun N° d'OR requis)..."
                />
            </div>
            <div class="table-responsive border rounded" style="max-height: 360px; overflow-y: auto;">
                <table class="table table-hover table-sm mb-0 align-middle small">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th>Réf. (SKU)</th>
                            <th>Désignation</th>
                            <th>Agence / Emplacement</th>
                            <th class="text-center">Disponibilité</th>
                            <th class="text-end">Prix de vente</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!lookupCatalog.length">
                            <td colspan="5" class="text-center text-muted py-4">Aucune pièce correspondante trouvée dans votre stock.</td>
                        </tr>
                        <tr v-for="p in lookupCatalog" :key="`lk-${p.id}`">
                            <td class="fw-bold text-primary">{{ p.sku }}</td>
                            <td>
                                <div class="fw-semibold">{{ p.name }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ p.condition || 'neuve' }}</div>
                            </td>
                            <td class="text-muted">
                                {{ p.agency?.name || '—' }}
                                <span v-if="p.location"> · {{ p.location }}</span>
                            </td>
                            <td class="text-center">
                                <span
                                    class="badge"
                                    :class="p.quantity_on_hand <= 0 ? 'bg-danger' : (p.quantity_on_hand <= (p.min_threshold || 0) ? 'bg-warning text-dark' : 'bg-success')"
                                >
                                    {{ p.quantity_on_hand <= 0 ? 'Rupture (0)' : `En stock : ${p.quantity_on_hand}` }}
                                </span>
                            </td>
                            <td class="text-end fw-bold text-dark">{{ new Intl.NumberFormat('fr-FR').format(p.selling_price || 0) }} FCFA</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-end mt-3">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Fermer</button>
            </div>
        </StaticModal>
    </TenantLayout>
</template>
