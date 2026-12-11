<script setup>
import SearchableSelectAutocomplete from '@/Components/SearchableSelectAutocomplete.vue';
import StaticModal from '@/Components/StaticModal.vue';
import { useConfirm } from '@/composables/useConfirm';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps({
    quotes: Object,
    defaultVatRate: { type: Number, default: 19.25 },
    agencies: Array,
    customers: Array,
    vehicles: Array,
    repairOrders: Array,
    parts: Array,
});

const ownerSameAsClient = ref(true);
const activePartDropdownIdx = ref(null);

const form = useForm({
    agency_id: props.agencies?.[0]?.id ?? '',
    customer_id: '',
    owner_customer_id: '',
    owner_name: '',
    vehicle_id: '',
    vehicle_mileage: '',
    repair_order_id: '',
    issued_date: new Date().toISOString().slice(0, 10),
    vat_rate: 0,
    label: '',
    discount_amount: 0,
    deposit_required: 0,
    notes: '',
    items: [
        { type: 'main_oeuvre', part_condition: null, urgency: 'urgent', availability_status: 'D', description: '', quantity: 1, unit_price: 15000 },
    ],
});

watch(ownerSameAsClient, (same) => {
    if (same) {
        form.owner_customer_id = '';
        form.owner_name = '';
    }
});

const selectedQuoteCustomer = computed(() =>
    (props.customers ?? []).find((c) => Number(c.id) === Number(form.customer_id)) ?? null
);

const selectedQuoteVehicle = computed(() =>
    (props.vehicles ?? []).find((v) => Number(v.id) === Number(form.vehicle_id)) ?? null
);

watch(selectedQuoteVehicle, (v) => {
    if (v && (v.mileage !== null && v.mileage !== undefined)) {
        form.vehicle_mileage = v.mileage;
    }
});

const filteredVehicles = computed(() => {
    const all = props.vehicles ?? [];
    if (!ownerSameAsClient.value && form.owner_customer_id) {
        const owned = all.filter((v) => Number(v.customer_id) === Number(form.owner_customer_id));
        return owned.length ? owned : all;
    }
    if (!form.customer_id) return all;
    const byCustomer = all.filter((v) => Number(v.customer_id) === Number(form.customer_id));
    return byCustomer.length ? byCustomer : all;
});

watch(
    () => form.customer_id,
    (customerId) => {
        if (!customerId || !ownerSameAsClient.value) {
            return;
        }
        const list = (props.vehicles ?? []).filter((v) => Number(v.customer_id) === Number(customerId));
        if (list.length === 1) {
            form.vehicle_id = list[0].id;
        } else if (!list.some((v) => Number(v.id) === Number(form.vehicle_id))) {
            form.vehicle_id = '';
        }
    }
);

const totalHt = computed(() =>
    form.items.reduce((acc, item) => acc + (Number(item.quantity) || 0) * (Number(item.unit_price) || 0), 0)
);
const quoteVatAmount = computed(() => Math.round((Math.max(0, totalHt.value - Number(form.discount_amount || 0)) * Number(form.vat_rate || 0)) / 100));
const quoteTotalTtc = computed(() => Math.max(0, totalHt.value - Number(form.discount_amount || 0)) + quoteVatAmount.value);

function matchingStockParts(queryText) {
    const q = String(queryText || '').trim().toLowerCase();
    const list = props.parts ?? [];
    if (!q) return list.slice(0, 12);
    return list
        .filter((p) => [p.sku, p.name].filter(Boolean).join(' ').toLowerCase().includes(q))
        .slice(0, 12);
}

function selectStockPartForItem(idx, part) {
    const item = form.items[idx];
    if (!item || !part) return;
    item.description = part.sku ? `${part.name} (${part.sku})` : part.name;
    item.unit_price = Number(part.selling_price || 0);
    item.availability_status = Number(part.quantity_on_hand || 0) > 0 ? 'D' : 'EC';
    activePartDropdownIdx.value = null;
}

function onQuoteDescBlur() {
    setTimeout(() => {
        activePartDropdownIdx.value = null;
    }, 180);
}

function addItem() {
    form.items.push({ type: 'piece', part_condition: 'neuve', urgency: 'urgent', availability_status: 'D', description: '', quantity: 1, unit_price: 0 });
}

function removeItem(idx) {
    if (form.items.length > 1) form.items.splice(idx, 1);
}

const b2bMatches = ref({});
async function lookupB2B(idx, query) {
    if (!query || query.trim().length < 2) return;
    const res = await fetch(`/marketplace-b2b/rechercher?q=${encodeURIComponent(query.trim())}`, {
        headers: { Accept: 'application/json' },
    });
    const data = await res.json();
    b2bMatches.value = { ...b2bMatches.value, [idx]: data.items || [] };
}

function submitQuote() {
    form.post('/devis', {
        onSuccess: () => {
            form.reset('notes');
            window.bootstrap?.Modal.getInstance(document.getElementById('modalAddQuote'))?.hide();
        },
    });
}

const { askConfirm } = useConfirm();

function acceptQuote(id) {
    askConfirm({
        title: 'Valider le devis',
        message: 'Confirmez-vous la validation de ce devis par le client ?',
        confirmLabel: 'Valider le devis',
        confirmClass: 'btn-success',
        onConfirm: () => router.post(`/devis/${id}/valider`),
    });
}

function newVersion(id) {
    askConfirm({
        title: 'Créer une nouvelle version',
        message: 'Voulez-vous créer une nouvelle version modifiable de ce devis ?',
        confirmLabel: 'Créer la version',
        confirmClass: 'btn-primary',
        onConfirm: () => router.post(`/devis/${id}/nouvelle-version`),
    });
}

const remindingQuote = ref(null);
const remindForm = useForm({
    channel: 'auto',
    message: '',
});

const remindHasEmail = computed(() => Boolean(remindingQuote.value?.customer?.email?.trim()));
const remindPhone = computed(() => (remindingQuote.value?.customer?.whatsapp_phone || remindingQuote.value?.customer?.phone || '').trim());
const remindHasWhatsapp = computed(() => Boolean(remindPhone.value));
const remindHasAnyChannel = computed(() => remindHasEmail.value || remindHasWhatsapp.value);

async function openRemindModal(q) {
    remindingQuote.value = q;
    remindForm.clearErrors();
    const hasEmail = Boolean(q.customer?.email?.trim());
    const hasWhatsapp = Boolean((q.customer?.whatsapp_phone || q.customer?.phone || '').trim());
    if (hasEmail && !hasWhatsapp) {
        remindForm.channel = 'email';
    } else if (!hasEmail && hasWhatsapp) {
        remindForm.channel = 'whatsapp';
    } else {
        remindForm.channel = 'whatsapp';
    }
    const total = new Intl.NumberFormat('fr-FR').format(q.total_ttc ?? 0);
    const plate = q.vehicle?.license_plate ? ` (${q.vehicle.license_plate})` : '';
    remindForm.message = `Bonjour ${q.customer?.name ?? ''}, nous vous rappelons que votre devis ${q.quote_number} (v${q.version}) d'un montant de ${total} FCFA pour votre véhicule${plate} est en attente de validation. Merci de nous faire un retour !`;
    await nextTick();
    window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalRemindQuote'))?.show();
}

function submitQuoteRemind() {
    if (!remindingQuote.value || !remindHasAnyChannel.value) return;
    remindForm.post(`/devis/${remindingQuote.value.id}/rappeler`, {
        preserveScroll: true,
        onSuccess: () => {
            remindingQuote.value = null;
            window.bootstrap?.Modal.getInstance(document.getElementById('modalRemindQuote'))?.hide();
        },
    });
}

// Réajustement & Renvoi WhatsApp (boucle illimitée jusqu'à validation client)
const revisingQuote = ref(null);
const copiedQuoteId = ref(null);

const reviseForm = useForm({
    label: '',
    vat_rate: 0,
    discount_amount: 0,
    deposit_required: 0,
    notes: '',
    items: [],
});

const reviseTotalHt = computed(() =>
    reviseForm.items.reduce((acc, item) => acc + (Number(item.quantity) || 0) * (Number(item.unit_price) || 0), 0)
);

async function openReviseModal(q) {
    revisingQuote.value = q;
    reviseForm.clearErrors();
    reviseForm.label = q.label ?? '';
    reviseForm.vat_rate = Number(q.vat_rate ?? 0);
    reviseForm.discount_amount = q.discount_amount ?? 0;
    reviseForm.deposit_required = q.deposit_required ?? 0;
    reviseForm.notes = q.notes ?? '';
    reviseForm.items = (q.items || []).length
        ? q.items.map((it) => ({
              type: it.type || 'main_oeuvre',
              part_condition: it.part_condition || null,
              urgency: it.urgency || 'urgent',
              availability_status: it.availability_status || 'D',
              description: it.description || '',
              quantity: it.quantity || 1,
              unit_price: it.unit_price || 0,
          }))
        : [{ type: 'main_oeuvre', part_condition: null, urgency: 'urgent', availability_status: 'D', description: '', quantity: 1, unit_price: 0 }];
    await nextTick();
    window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalReviseQuote'))?.show();
}

function addReviseItem() {
    reviseForm.items.push({ type: 'piece', part_condition: 'neuve', urgency: 'urgent', availability_status: 'D', description: '', quantity: 1, unit_price: 0 });
}

function removeReviseItem(idx) {
    if (reviseForm.items.length > 1) reviseForm.items.splice(idx, 1);
}

function submitReviseQuote() {
    if (!revisingQuote.value) return;
    reviseForm.put(`/devis/${revisingQuote.value.id}/reajuster`, {
        preserveScroll: true,
        onSuccess: () => {
            revisingQuote.value = null;
            window.bootstrap?.Modal.getInstance(document.getElementById('modalReviseQuote'))?.hide();
        },
    });
}

async function quoteDirectWhatsappUrl(q) {
    const raw = (q.customer?.whatsapp_phone || q.customer?.phone || '').replace(/\D/g, '');
    if (!raw) return null;
    const total = new Intl.NumberFormat('fr-FR').format(q.total_ttc ?? 0);
    const link = q.public_token ? `\nValider en ligne : ${window.location.origin}/devis-public/${q.public_token}` : '';
    const text = `Bonjour ${q.customer?.name || ''}, votre devis ${q.quote_number} (${total} FCFA) est en attente de votre validation.${link}\nMerci de votre retour !`;
    return `https://wa.me/${raw}?text=${encodeURIComponent(text)}`;
}

async function copyPublicLink(q) {
    if (!q.public_token) return;
    const url = `${window.location.origin}/devis-public/${q.public_token}`;
    try {
        await navigator.clipboard.writeText(url);
        copiedQuoteId.value = q.id;
        setTimeout(() => {
            if (copiedQuoteId.value === q.id) copiedQuoteId.value = null;
        }, 2500);
    } catch {
        window.prompt('Lien de validation client :', url);
    }
}

function quoteStatusMeta(status) {
    if (status === 'accepte' || status === 'accepte_partiel') {
        return { label: 'Validé', cls: 'bg-success text-white' };
    }
    if (status === 'refuse') {
        return { label: 'Refusé par le client', cls: 'bg-danger text-white' };
    }
    if (status === 'envoye') {
        return { label: 'Envoyé (en attente)', cls: 'bg-warning text-dark' };
    }
    if (status === 'expire') {
        return { label: 'Expiré', cls: 'bg-secondary text-white' };
    }
    return { label: 'Brouillon', cls: 'bg-light text-dark border' };
}
</script>

<template>
    <Head title="Devis" />
    <TenantLayout>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h4 fw-bold mb-0">Devis clients</h1>
                <p class="text-muted small mb-0">Devis multi-versions, niveaux d'urgence, validation client et conversion en OR</p>
            </div>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalAddQuote">
                <i class="bi bi-file-earmark-plus me-1"></i>Nouveau devis
            </button>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Numéro</th>
                                <th>Client / Véhicule</th>
                                <th>Statut</th>
                                <th class="text-end">Total TTC</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="q in quotes.data" :key="q.id">
                                <td class="fw-bold">{{ q.quote_number }} <span class="text-muted small">v{{ q.version }}</span></td>
                                <td>
                                    <div class="fw-semibold">{{ q.customer?.name }}</div>
                                    <div class="small text-muted">{{ q.vehicle?.license_plate }}</div>
                                </td>
                                <td>
                                    <span class="badge" :class="quoteStatusMeta(q.status).cls">
                                        {{ quoteStatusMeta(q.status).label }}
                                    </span>
                                    <div v-if="q.signed_at" class="small text-success mt-1">
                                        <i class="bi bi-pen-fill me-1"></i>Signé par {{ q.signed_by_name || q.customer?.name }}
                                    </div>
                                    <div v-if="q.status === 'refuse' && q.rejection_reason" class="alert alert-danger py-1 px-2 mt-1 mb-0 small" style="max-width: 280px;">
                                        <strong>Motif :</strong> {{ q.rejection_reason }}
                                    </div>
                                </td>
                                <td class="text-end">{{ new Intl.NumberFormat('fr-FR').format(q.total_ttc) }} FCFA</td>
                                <td class="text-end text-nowrap">
                                    <button
                                        v-if="q.public_token"
                                        type="button"
                                        class="btn btn-outline-secondary btn-sm me-1"
                                        :title="`Copier le lien de validation client`"
                                        @click="copyPublicLink(q)"
                                    >
                                        <i class="bi" :class="copiedQuoteId === q.id ? 'bi-check-lg text-success' : 'bi-link-45deg'"></i>
                                    </button>
                                    <button
                                        v-if="q.status === 'refuse' || q.status === 'envoye' || q.status === 'brouillon'"
                                        type="button"
                                        class="btn btn-sm me-1"
                                        :class="q.status === 'refuse' ? 'btn-danger fw-semibold' : 'btn-outline-primary'"
                                        title="Modifier les prix/lignes et renvoyer automatiquement sur WhatsApp"
                                        @click="openReviseModal(q)"
                                    >
                                        <i class="bi bi-sliders me-1"></i>Réajuster &amp; Renvoyer
                                    </button>
                                    <a
                                        v-if="['brouillon', 'envoye'].includes(q.status) && quoteDirectWhatsappUrl(q)"
                                        :href="quoteDirectWhatsappUrl(q)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="btn btn-success btn-sm me-1"
                                        title="Relancer en 1 clic sur WhatsApp"
                                    >
                                        <i class="bi bi-whatsapp"></i>
                                    </a>
                                    <button type="button" class="btn btn-outline-warning btn-sm me-1 text-dark" title="Envoyer un rappel par E-mail ou WhatsApp" @click="openRemindModal(q)">
                                        <i class="bi bi-bell me-1"></i>Rappel
                                    </button>
                                    <button v-if="q.status === 'brouillon' || q.status === 'envoye'" type="button" class="btn btn-outline-success btn-sm me-1" @click="acceptQuote(q.id)">Valider → OR</button>
                                    <a :href="`/devis/${q.id}/pdf`" class="btn btn-outline-dark btn-sm">PDF</a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <StaticModal id="modalAddQuote" title="Créer un devis client" size="modal-xl">
            <form @submit.prevent="submitQuote">
                <div class="row g-2 mb-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold text-secondary">Agence</label>
                        <select v-model="form.agency_id" class="form-select shadow-sm border-secondary-subtle rounded-3" required>
                            <option v-for="ag in agencies" :key="ag.id" :value="ag.id">{{ ag.name }}</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold text-secondary">Date du devis</label>
                        <input v-model="form.issued_date" type="date" class="form-control shadow-sm border-secondary-subtle rounded-3" required />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-secondary">Client à facturer (DOIT)</label>
                        <SearchableSelectAutocomplete
                            v-model="form.customer_id"
                            :options="customers"
                            :format-option="(c) => [c.name, [c.phone, c.billing_code].filter(Boolean).join(' · ')].filter(Boolean).join(' — ')"
                            placeholder="Commencer à saisir le nom du client..."
                            empty-text="Aucun client trouvé."
                            required
                        />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold text-secondary">Véhicule</label>
                        <select v-model="form.vehicle_id" class="form-select shadow-sm border-secondary-subtle rounded-3 no-select2" required>
                            <option value="">-- Choisir un véhicule --</option>
                            <option v-for="v in filteredVehicles" :key="v.id" :value="v.id">{{ v.license_plate }} ({{ v.brand }})</option>
                        </select>
                    </div>
                </div>

                <!-- Propriétaire distinct (ex: véhicule Camtel facturé à Zénith) + Kilométrage + TVA manuelle -->
                <div class="border rounded-3 p-2 px-3 bg-light mb-3 small">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-4">
                            <div class="form-check form-switch mb-0">
                                <input id="quoteOwnerSameCheck" v-model="ownerSameAsClient" class="form-check-input" type="checkbox" />
                                <label class="form-check-label fw-semibold" for="quoteOwnerSameCheck">
                                    Le propriétaire est le client facturé
                                </label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">Kilométrage</span>
                                <input v-model.number="form.vehicle_mileage" type="number" min="0" class="form-control" placeholder="Ex: 85000" />
                                <span class="input-group-text">km</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">TVA (%)</span>
                                <input v-model.number="form.vat_rate" type="number" min="0" max="100" step="0.25" class="form-control" />
                                <button type="button" class="btn btn-outline-secondary" @click="form.vat_rate = 0">0%</button>
                                <button type="button" class="btn btn-outline-secondary" @click="form.vat_rate = defaultVatRate || 19.25">{{ defaultVatRate || 19.25 }}%</button>
                            </div>
                        </div>
                    </div>

                    <div v-if="!ownerSameAsClient" class="row g-2 mt-2 pt-2 border-top">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Propriétaire du véhicule (ex: Camtel)</label>
                            <SearchableSelectAutocomplete
                                v-model="form.owner_customer_id"
                                :options="customers"
                                :format-option="(c) => [c.name, c.phone].filter(Boolean).join(' · ')"
                                input-class="form-control-sm"
                                placeholder="Rechercher le propriétaire..."
                                empty-text="Aucun client trouvé."
                            />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Ou nom libre du propriétaire</label>
                            <input v-model="form.owner_name" type="text" class="form-control form-control-sm" placeholder="Ex: Camtel" />
                        </div>
                    </div>

                    <div v-if="selectedQuoteCustomer || selectedQuoteVehicle" class="row g-2 mt-2 pt-2 border-top text-muted" style="font-size: 0.78rem;">
                        <div class="col-md-6">
                            <strong>Tél :</strong> {{ selectedQuoteCustomer?.phone || '—' }}
                            <span v-if="selectedQuoteCustomer?.billing_code"> · <strong>Code :</strong> {{ selectedQuoteCustomer.billing_code }}</span>
                        </div>
                        <div class="col-md-6">
                            <strong>Désignation / Type :</strong> {{ selectedQuoteVehicle?.brand || '—' }} {{ selectedQuoteVehicle?.model || '' }}
                            · <strong>Châssis :</strong> {{ selectedQuoteVehicle?.vin || '—' }}
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Libellé des travaux (résumé des interventions)</label>
                    <textarea v-model="form.label" rows="2" class="form-control form-control-sm" placeholder="Ex: Dépose et remplacement des accessoires, redressage, préparation et mise en peinture..."></textarea>
                </div>

                <div class="mb-2 d-flex justify-content-between align-items-center">
                    <div>
                        <span class="form-label small mb-0 fw-semibold">Lignes du devis</span>
                        <span class="text-muted ms-2" style="font-size: 0.72rem;">D=Dispo · EC=Commande · T=Travaux · N=Non dispo (saisie libre ou référence stock)</span>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm" @click="addItem">+ Ajouter une ligne</button>
                </div>

                <div v-for="(item, idx) in form.items" :key="idx" class="border rounded-3 p-3 mb-2 bg-light shadow-sm">
                    <div class="row g-2 mb-2">
                        <div class="col-md-3">
                            <label class="form-label mb-1 text-muted" style="font-size: 0.72rem;">Type de ligne</label>
                            <select v-model="item.type" class="form-select form-select-sm border-secondary-subtle rounded-3 no-select2">
                                <option value="piece">Pièce</option>
                                <option value="consommable">Consommable</option>
                                <option value="achat_sur_place">AST (Achat sur place)</option>
                                <option value="sous_traitance">TST (Sous-traitance)</option>
                                <option value="main_oeuvre">Main-d'œuvre</option>
                                <option value="petite_fourniture">PF (Petite Fourniture)</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label mb-1 text-muted" style="font-size: 0.72rem;">Dispo</label>
                            <select v-model="item.availability_status" class="form-select form-select-sm border-secondary-subtle rounded-3 no-select2" title="Disponibilité pièce/prestation">
                                <option value="D">D (Dispo)</option>
                                <option value="EC">EC (Commande)</option>
                                <option value="T">T (Travaux)</option>
                                <option value="N">N (Indispo)</option>
                            </select>
                        </div>
                        <div class="col-md-7 position-relative">
                            <label class="form-label mb-1 text-muted" style="font-size: 0.72rem;">Référence (SKU) ou Désignation (stock auto + saisie libre hors stock)</label>
                            <div class="input-group input-group-sm">
                                <input
                                    v-model="item.description"
                                    type="text"
                                    class="form-control"
                                    placeholder="Taper une référence SKU du stock ou saisir librement..."
                                    autocomplete="off"
                                    required
                                    @focus="activePartDropdownIdx = idx"
                                    @input="activePartDropdownIdx = idx"
                                    @blur="onQuoteDescBlur"
                                />
                                <button
                                    v-if="item.type === 'piece'"
                                    type="button"
                                    class="btn btn-outline-warning"
                                    title="Rechercher chez d'autres garages (Marketplace B2B)"
                                    @click="lookupB2B(idx, item.description)"
                                >
                                    <i class="bi bi-shop"></i> B2B
                                </button>
                            </div>
                            <div
                                v-if="activePartDropdownIdx === idx && matchingStockParts(item.description).length"
                                class="dropdown-menu show w-100 shadow-sm border mt-1 p-0"
                                style="max-height: 200px; overflow-y: auto; z-index: 1065;"
                            >
                                <button
                                    v-for="sp in matchingStockParts(item.description)"
                                    :key="`sp-${idx}-${sp.id}`"
                                    type="button"
                                    class="dropdown-item py-2 small"
                                    @mousedown.prevent="selectStockPartForItem(idx, sp)"
                                >
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span><strong class="text-primary">{{ sp.sku }}</strong> — {{ sp.name }}</span>
                                        <span class="fw-bold text-success">{{ new Intl.NumberFormat('fr-FR').format(sp.selling_price || 0) }} FCFA</span>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.72rem;">
                                        Stock : {{ sp.quantity_on_hand }} · {{ sp.condition || 'neuve' }}
                                    </div>
                                </button>
                            </div>
                            <div v-if="b2bMatches[idx]?.length" class="mt-1 small">
                                <span v-for="m in b2bMatches[idx].slice(0, 2)" :key="m.id" class="badge bg-warning text-dark me-1">
                                    <a :href="m.url" target="_blank" class="text-dark text-decoration-none">
                                        {{ m.garage_name }} : {{ m.price }} FCFA ({{ m.stock_quantity }} en stock)
                                    </a>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label mb-1 text-muted" style="font-size: 0.72rem;">Quantité</label>
                            <input v-model.number="item.quantity" type="number" min="1" class="form-control form-control-sm" placeholder="Qté" required />
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1 text-muted" style="font-size: 0.72rem;">Prix unitaire (FCFA)</label>
                            <input v-model.number="item.unit_price" type="number" min="0" class="form-control form-control-sm" placeholder="PU FCFA" required />
                        </div>
                        <div class="col-md-3 text-end small fw-bold pb-1">
                            Total : {{ new Intl.NumberFormat('fr-FR').format((Number(item.quantity) || 0) * (Number(item.unit_price) || 0)) }} FCFA
                        </div>
                        <div class="col-md-2 text-end">
                            <button type="button" class="btn btn-outline-danger btn-sm" @click="removeItem(idx)"><i class="bi bi-trash"></i></button>
                        </div>
                    </div>
                </div>

                <div class="text-end small mb-3">
                    <div><strong>Total HT :</strong> {{ new Intl.NumberFormat('fr-FR').format(totalHt) }} FCFA</div>
                    <div><strong>TVA ({{ form.vat_rate || 0 }}%) :</strong> {{ new Intl.NumberFormat('fr-FR').format(quoteVatAmount) }} FCFA</div>
                    <div class="fs-6 fw-bold text-primary">Total TTC : {{ new Intl.NumberFormat('fr-FR').format(quoteTotalTtc) }} FCFA</div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="form.processing">Enregistrer le devis</button>
                </div>
            </form>
        </StaticModal>

        <StaticModal id="modalRemindQuote" title="Envoyer un rappel de devis">
            <form v-if="remindingQuote" @submit.prevent="submitQuoteRemind">
                <div class="p-3 rounded bg-light border mb-3 small">
                    <div class="fw-bold text-dark">{{ remindingQuote.quote_number }} (v{{ remindingQuote.version }}) — {{ remindingQuote.customer?.name }}</div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <span class="badge" :class="remindHasEmail ? 'bg-info-subtle text-info-emphasis border border-info-subtle' : 'bg-secondary-subtle text-muted'">
                            <i class="bi bi-envelope me-1"></i>{{ remindHasEmail ? remindingQuote.customer.email : 'Aucun e-mail' }}
                        </span>
                        <span class="badge" :class="remindHasWhatsapp ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-muted'">
                            <i class="bi bi-whatsapp me-1"></i>{{ remindHasWhatsapp ? remindPhone : 'Aucun WhatsApp' }}
                        </span>
                    </div>
                </div>

                <div v-if="!remindHasAnyChannel" class="alert alert-warning small mb-3">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Ce client n'a ni adresse e-mail ni numéro WhatsApp enregistré. Aucun rappel ne peut être envoyé.
                </div>

                <template v-else>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Canal d'envoi</label>
                        <div class="d-flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="btn btn-sm"
                                :class="remindForm.channel === 'whatsapp' ? 'btn-success' : 'btn-outline-success'"
                                :disabled="!remindHasWhatsapp"
                                @click="remindForm.channel = 'whatsapp'"
                            >
                                <i class="bi bi-whatsapp me-1"></i>WhatsApp
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm"
                                :class="remindForm.channel === 'email' ? 'btn-primary' : 'btn-outline-primary'"
                                :disabled="!remindHasEmail"
                                @click="remindForm.channel = 'email'"
                            >
                                <i class="bi bi-envelope me-1"></i>E-mail
                            </button>
                        </div>
                        <div class="form-text small">
                            Si le canal choisi n'est pas renseigné, le système bascule automatiquement vers l'autre canal disponible.
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Message de rappel</label>
                        <textarea v-model="remindForm.message" rows="4" class="form-control" required></textarea>
                    </div>
                </template>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="remindForm.processing || !remindHasAnyChannel">
                        <i class="bi bi-send me-1"></i>Envoyer le rappel
                    </button>
                </div>
            </form>
        </StaticModal>
        <!-- Modal Réajuster & Renvoyer le devis sur WhatsApp -->
        <StaticModal id="modalReviseQuote" :title="revisingQuote ? `Réajuster ${revisingQuote.quote_number} → v${(revisingQuote.version || 1) + 1}` : 'Réajuster le devis'" size="modal-lg">
            <form v-if="revisingQuote" @submit.prevent="submitReviseQuote">
                <div v-if="revisingQuote.rejection_reason" class="alert alert-danger small mb-3">
                    <strong><i class="bi bi-chat-left-quote me-1"></i>Motif du refus client :</strong>
                    « {{ revisingQuote.rejection_reason }} »
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Libellé (résumé des travaux)</label>
                    <textarea v-model="reviseForm.label" rows="2" class="form-control form-control-sm" placeholder="Résumé des travaux..."></textarea>
                </div>

                <div class="mb-2 d-flex justify-content-between align-items-center">
                    <span class="form-label small fw-bold mb-0">Lignes du devis réajusté</span>
                    <button type="button" class="btn btn-outline-primary btn-sm" @click="addReviseItem">+ Ajouter une ligne</button>
                </div>

                <div v-for="(item, idx) in reviseForm.items" :key="idx" class="border rounded-3 p-3 mb-2 bg-light shadow-sm">
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <select v-model="item.type" class="form-select form-select-sm border-secondary-subtle rounded-3 no-select2">
                                <option value="piece">Pièce</option>
                                <option value="consommable">Consommable</option>
                                <option value="achat_sur_place">AST (Achat sur place)</option>
                                <option value="sous_traitance">TST (Sous-traitance)</option>
                                <option value="main_oeuvre">Main-d'œuvre</option>
                                <option value="petite_fourniture">PF (Petite Fourniture)</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select v-model="item.availability_status" class="form-select form-select-sm border-secondary-subtle rounded-3 no-select2">
                                <option value="D">D (Dispo)</option>
                                <option value="EC">EC (Commande)</option>
                                <option value="T">T (Travaux)</option>
                                <option value="N">N (Indispo)</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <input v-model="item.description" type="text" class="form-control form-control-sm" placeholder="Description..." required />
                        </div>
                    </div>
                    <div class="row g-2 align-items-center">
                        <div class="col-md-3">
                            <input v-model.number="item.quantity" type="number" min="1" class="form-control form-control-sm" placeholder="Qté" required />
                        </div>
                        <div class="col-md-5">
                            <input v-model.number="item.unit_price" type="number" min="0" class="form-control form-control-sm" placeholder="P.U. (FCFA)" required />
                        </div>
                        <div class="col-md-3 text-end small fw-bold">
                            {{ new Intl.NumberFormat('fr-FR').format((item.quantity || 0) * (item.unit_price || 0)) }} FCFA
                        </div>
                        <div class="col-md-1 text-end">
                            <button type="button" class="btn btn-outline-danger btn-sm" @click="removeReviseItem(idx)">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="row g-2 my-3">
                    <div class="col-md-3">
                        <label class="form-label small">TVA (%)</label>
                        <input v-model.number="reviseForm.vat_rate" type="number" min="0" max="100" step="0.25" class="form-control form-control-sm" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Remise (FCFA)</label>
                        <input v-model.number="reviseForm.discount_amount" type="number" min="0" class="form-control form-control-sm" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Acompte demandé (FCFA)</label>
                        <input v-model.number="reviseForm.deposit_required" type="number" min="0" class="form-control form-control-sm" />
                    </div>
                    <div class="col-md-3 text-end d-flex flex-column justify-content-end">
                        <div class="small text-muted">Nouveau sous-total HT</div>
                        <div class="fw-bold text-primary">{{ new Intl.NumberFormat('fr-FR').format(reviseTotalHt) }} FCFA</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small">Note pour le client</label>
                    <textarea v-model="reviseForm.notes" rows="2" class="form-control form-control-sm" placeholder="Ex : Tarif ajusté selon votre budget..."></textarea>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-success btn-sm fw-bold px-3" :disabled="reviseForm.processing">
                        <i class="bi bi-whatsapp me-1"></i>Enregistrer v{{ (revisingQuote.version || 1) + 1 }} &amp; Renvoyer sur WhatsApp
                    </button>
                </div>
            </form>
        </StaticModal>
    </TenantLayout>
</template>
