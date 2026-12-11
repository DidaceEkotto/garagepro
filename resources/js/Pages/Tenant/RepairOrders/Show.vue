<script setup>
import SearchableSelectAutocomplete from '@/Components/SearchableSelectAutocomplete.vue';
import StaticModal from '@/Components/StaticModal.vue';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { useConfirm } from '@/composables/useConfirm';
import { usePersistentTab } from '@/composables/usePersistentTab';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps({
    repairOrder: { type: Object, required: true },
    vatRate: { type: Number, default: 0 },
    defaultTenantVatRate: { type: Number, default: 19.25 },
    parts: { type: Array, default: () => [] },
    mechanics: { type: Array, default: () => [] },
});

const { askConfirm } = useConfirm();
const activeTab = usePersistentTab('tab', 'parts_labor', ['parts_labor', 'diagnostic', 'task']);
const showAddPartPanel = ref(false);
const localVatRate = ref(Number(props.vatRate ?? 0));

watch(
    () => props.vatRate,
    (v) => {
        localVatRate.value = Number(v ?? 0);
    }
);

function saveVatRate(rateOverride = null) {
    if (isOrderLocked.value) return;
    if (rateOverride !== null) {
        localVatRate.value = Number(rateOverride);
    }
    const val = Math.max(0, Math.min(100, Number(localVatRate.value || 0)));
    localVatRate.value = val;
    router.patch(`/ordres-reparation/${props.repairOrder.id}/tva`, { vat_rate: val }, { preserveScroll: true });
}

const activeInvoice = computed(() =>
    (props.repairOrder?.invoices ?? []).find((i) => i.type === 'facture' && i.status !== 'annulee') ?? null
);
const hasActiveInvoice = computed(() => Boolean(activeInvoice.value));
const isOrderLocked = computed(() => props.repairOrder?.status === 'cloture' || hasActiveInvoice.value);

const partsTotal = computed(() =>
    (props.repairOrder?.stock_movements ?? []).reduce(
        (acc, mv) => acc + Math.abs(Number(mv.quantity || 0)) * Number(mv.part?.selling_price || 0),
        0
    )
);
const laborTotal = computed(() =>
    (props.repairOrder?.labor_lines ?? []).reduce(
        (acc, l) => acc + Number(l.quantity || 1) * Number(l.unit_price || 0),
        0
    )
);
const pfAmount = computed(() => Math.round(laborTotal.value * 0.1));
const tstTotal = computed(() =>
    (props.repairOrder?.tst_lines ?? []).reduce((acc, t) => acc + Number(t.amount || 0), 0)
);
const astTotal = computed(() =>
    (props.repairOrder?.ast_lines ?? []).reduce(
        (acc, a) => acc + Math.max(1, Number(a.quantity || 1)) * Number(a.unit_price || 0),
        0
    )
);
const previewTotals = computed(() => {
    const ht = partsTotal.value + tstTotal.value + astTotal.value + laborTotal.value + pfAmount.value;
    const discount = Number(props.repairOrder?.discount_amount || 0);
    const netHt = Math.max(0, ht - discount);
    const vat = Math.round((netHt * Number(localVatRate.value || 0)) / 100);
    return { ht, discount, netHt, vat, ttc: netHt + vat };
});

function fmtMoney(val) {
    return new Intl.NumberFormat('fr-FR').format(Math.round(Number(val || 0))) + ' FCFA';
}

const partForm = useForm({
    part_id: '',
    sku: '',
    quantity: 1,
});

const selectedStockPart = computed(() =>
    (props.parts ?? []).find((p) => Number(p.id) === Number(partForm.part_id)) ?? null
);

function submitAddPart() {
    if (!partForm.part_id && !String(partForm.sku || '').trim()) return;
    partForm.post(`/ordres-reparation/${props.repairOrder.id}/pieces`, {
        preserveScroll: true,
        onSuccess: () => {
            partForm.reset('part_id', 'sku');
            partForm.quantity = 1;
            showAddPartPanel.value = false;
        },
    });
}

const laborForm = useForm({
    description: '',
    quantity: 1,
    unit_price: 0,
});

function submitLaborLine() {
    laborForm.post(`/ordres-reparation/${props.repairOrder.id}/main-doeuvre`, {
        preserveScroll: true,
        onSuccess: () => laborForm.reset('description', 'quantity', 'unit_price'),
    });
}

function removeLaborLine(index) {
    router.delete(`/ordres-reparation/${props.repairOrder.id}/main-doeuvre/${index}`, {
        preserveScroll: true,
    });
}

const tstForm = useForm({
    description: '',
    subcontractor_name: '',
    amount: 0,
});

function submitTstLine() {
    tstForm.post(`/ordres-reparation/${props.repairOrder.id}/tst`, {
        preserveScroll: true,
        onSuccess: () => tstForm.reset('description', 'subcontractor_name', 'amount'),
    });
}

function removeTstLine(index) {
    router.delete(`/ordres-reparation/${props.repairOrder.id}/tst/${index}`, {
        preserveScroll: true,
    });
}

const astForm = useForm({
    description: '',
    quantity: 1,
    unit_price: 0,
});

function submitAstLine() {
    astForm.post(`/ordres-reparation/${props.repairOrder.id}/ast`, {
        preserveScroll: true,
        onSuccess: () => {
            astForm.reset('description', 'unit_price');
            astForm.quantity = 1;
        },
    });
}

function removeAstLine(index) {
    router.delete(`/ordres-reparation/${props.repairOrder.id}/ast/${index}`, {
        preserveScroll: true,
    });
}

const diagForm = useForm({
    action: 'finish',
    fault_codes_text: '',
    diagnostic_notes: '',
});

function submitDiagnostic() {
    const codes = diagForm.fault_codes_text.split(',').map((c) => c.trim()).filter(Boolean);
    diagForm.transform((data) => ({
        action: data.action,
        fault_codes: codes,
        diagnostic_notes: data.diagnostic_notes,
    })).post(`/ordres-reparation/${props.repairOrder.id}/diagnostic`, {
        preserveScroll: true,
        onSuccess: () => diagForm.reset('fault_codes_text', 'diagnostic_notes'),
    });
}

const taskForm = useForm({
    title: '',
    assigned_mechanic_id: '',
    bay_name: 'Piste 1',
    subcontractor_name: '',
    subcontractor_type: '',
    priority: 'normale',
    estimated_minutes: 60,
});

function submitTask() {
    taskForm.post(`/ordres-reparation/${props.repairOrder.id}/taches`, {
        preserveScroll: true,
        onSuccess: () => taskForm.reset('title', 'subcontractor_name', 'subcontractor_type'),
    });
}

const workForm = useForm({
    work_description: props.repairOrder?.work_description ?? '',
});

watch(
    () => props.repairOrder?.work_description,
    (val) => {
        workForm.work_description = val ?? '';
    }
);

function submitWorkDescription() {
    workForm.patch(`/ordres-reparation/${props.repairOrder.id}/libelle-travaux`, {
        preserveScroll: true,
    });
}

function autoSaveWorkDescriptionOnBlur() {
    if (isOrderLocked.value) return;
    if ((workForm.work_description ?? '') !== (props.repairOrder?.work_description ?? '')) {
        submitWorkDescription();
    }
}

function closeOrderAction() {
    askConfirm({
        title: `Clôturer l'OR ${props.repairOrder.order_number}`,
        message: 'Confirmez-vous la clôture de cet Ordre de Réparation ? L\'aperçu de l\'OR clôturé s\'affichera automatiquement pour contrôle et impression avant facturation.',
        confirmLabel: 'Clôturer l\'OR',
        confirmClass: 'btn-warning',
        onConfirm: () => router.post(`/ordres-reparation/${props.repairOrder.id}/cloturer`, {
            work_description: workForm.work_description,
            vat_rate: localVatRate.value,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setTimeout(() => openPreviewModal(), 320);
            },
        }),
    });
}

function reopenOrderAction() {
    askConfirm({
        title: `Remettre en cours (${props.repairOrder.order_number})`,
        message: 'Voulez-vous rouvrir cet OR pour corriger des pièces, la main-d\'œuvre, les AST ou les TST ?',
        confirmLabel: 'Remettre en cours',
        confirmClass: 'btn-primary',
        onConfirm: () => router.post(`/ordres-reparation/${props.repairOrder.id}/reouvrir`, {}, { preserveScroll: true }),
    });
}

function openPreviewModal() {
    if (!isOrderLocked.value && (workForm.work_description ?? '') !== (props.repairOrder?.work_description ?? '')) {
        workForm.patch(`/ordres-reparation/${props.repairOrder.id}/libelle-travaux`, {
            preserveScroll: true,
        });
    }
    nextTick(() => {
        window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalShowInvoicePreview'))?.show();
    });
}
</script>

<template>
    <Head :title="`OR ${repairOrder.order_number}`" />
    <TenantLayout>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="d-flex align-items-center gap-2">
                <Link href="/ordres-reparation" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i>Retour aux OR
                </Link>
                <div>
                    <h1 class="h4 fw-bold mb-0">
                        {{ repairOrder.order_number }}
                        <span class="badge ms-1 align-middle" :class="repairOrder.order_type === 'comptoir' ? 'bg-info-subtle text-info-emphasis border border-info-subtle' : 'bg-light text-secondary border'" style="font-size: 0.72rem;">
                            {{ repairOrder.order_type === 'comptoir' ? 'Comptoir (Vente externe)' : 'Atelier' }}
                        </span>
                    </h1>
                    <p class="text-muted small mb-0">
                        {{ repairOrder.customer?.name }}
                        <span v-if="repairOrder.customer?.billing_code" class="badge bg-primary-subtle text-primary ms-1">{{ repairOrder.customer.billing_code }}</span>
                        <span v-if="repairOrder.owner_name || repairOrder.owner_customer?.name" class="ms-1 text-primary">
                            · Propriétaire : <strong>{{ repairOrder.owner_name || repairOrder.owner_customer?.name }}</strong>
                        </span>
                        <span v-if="repairOrder.vehicle"> · {{ repairOrder.vehicle.license_plate }} {{ repairOrder.vehicle.brand }}</span>
                    </p>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge fs-6" :class="repairOrder.status === 'cloture' ? 'bg-warning text-dark' : (hasActiveInvoice ? 'bg-success' : 'bg-primary')">
                    {{ repairOrder.status === 'cloture' ? 'Clôturé (non facturé)' : repairOrder.status }}
                </span>
                <button type="button" class="btn btn-outline-dark btn-sm" @click="openPreviewModal">
                    <i class="bi bi-file-earmark-text me-1"></i>Aperçu OR
                </button>
                <a :href="`/ordres-reparation/${repairOrder.id}/pdf`" target="_blank" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-printer me-1"></i>Imprimer OR
                </a>
                <button v-if="!isOrderLocked" type="button" class="btn btn-warning btn-sm text-dark" @click="closeOrderAction">
                    <i class="bi bi-check2-square me-1"></i>Clôturer l'OR
                </button>
                <button v-if="repairOrder.status === 'cloture' && !hasActiveInvoice" type="button" class="btn btn-outline-secondary btn-sm" @click="reopenOrderAction">
                    <i class="bi bi-arrow-counterclockwise me-1"></i>Remettre en cours
                </button>
                <Link v-if="!hasActiveInvoice" :href="`/factures?repair_order_id=${repairOrder.id}`" class="btn btn-success btn-sm">
                    <i class="bi bi-receipt me-1"></i>Facturer
                </Link>
                <span v-else class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                    <i class="bi bi-lock-fill me-1"></i>Facturé ({{ activeInvoice.invoice_number }})
                </span>
            </div>
        </div>

        <div v-if="repairOrder.customer_complaint" class="alert alert-light border small mb-3">
            <strong><i class="bi bi-chat-left-text text-primary me-1"></i>Ressenti / Plainte client :</strong>
            {{ repairOrder.customer_complaint }}
        </div>

        <!-- Cadre dédié : Libellé des travaux (sous les informations véhicule) -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                <span class="fw-bold small"><i class="bi bi-card-text text-primary me-1"></i>Libellé des travaux</span>
                <span v-if="isOrderLocked" class="badge bg-light text-muted border">Lecture seule</span>
            </div>
            <div class="card-body py-3">
                <form v-if="!isOrderLocked" @submit.prevent="submitWorkDescription">
                    <textarea
                        v-model="workForm.work_description"
                        rows="3"
                        class="form-control form-control-sm mb-2"
                        placeholder="Ex: Remplacement du pare-chocs avant et de la calandre, remise en état aile droite, préparation et mise en peinture..."
                        @blur="autoSaveWorkDescriptionOnBlur"
                    ></textarea>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span class="text-muted" style="font-size: 0.74rem;">Enregistré automatiquement à la saisie ou lors de la clôture.</span>
                        <button type="submit" class="btn btn-primary btn-sm" :disabled="workForm.processing">
                            <i class="bi bi-save me-1"></i>Enregistrer le libellé des travaux
                        </button>
                    </div>
                </form>
                <div v-else class="small text-dark" style="white-space: pre-line;">
                    {{ repairOrder.work_description || 'Aucun libellé de travaux renseigné.' }}
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn" :class="activeTab === 'parts_labor' ? 'btn-primary' : 'btn-outline-primary'" @click="activeTab = 'parts_labor'">
                        <i class="bi bi-box-seam me-1"></i>Pièces &amp; Main-d'œuvre
                    </button>
                    <button type="button" class="btn" :class="activeTab === 'diagnostic' ? 'btn-primary' : 'btn-outline-primary'" @click="activeTab = 'diagnostic'">
                        Diagnostic
                    </button>
                    <button type="button" class="btn" :class="activeTab === 'task' ? 'btn-primary' : 'btn-outline-primary'" @click="activeTab = 'task'">
                        Tâches
                    </button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div v-if="!isOrderLocked" class="d-flex align-items-center gap-1 small">
                        <span class="text-muted">TVA (%) :</span>
                        <input
                            v-model.number="localVatRate"
                            type="number"
                            min="0"
                            max="100"
                            step="0.25"
                            class="form-control form-control-sm text-end"
                            style="width: 78px;"
                        />
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" @click="saveVatRate(0)">0%</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" @click="saveVatRate(defaultTenantVatRate || 19.25)">{{ defaultTenantVatRate || 19.25 }}%</button>
                        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" @click="saveVatRate()">OK</button>
                    </div>
                    <div v-else class="small text-muted">TVA : <strong>{{ localVatRate }}%</strong></div>
                    <div class="fw-bold text-primary small">
                        Total TTC estimé : {{ fmtMoney(previewTotals.ttc) }}
                    </div>
                </div>
            </div>

            <div class="card-body p-4">
                <div v-if="activeTab === 'parts_labor'">
                    <!-- Section Pièces -->
                    <div class="mb-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <h2 class="h6 fw-bold mb-0"><i class="bi bi-box-seam text-primary me-1"></i>Pièces facturées sur cet OR</h2>
                            <div v-if="!isOrderLocked" class="d-flex gap-2">
                                <button type="button" class="btn btn-primary btn-sm" @click="showAddPartPanel = !showAddPartPanel">
                                    <i class="bi bi-plus-circle me-1"></i>Ajouter une pièce
                                </button>
                                <Link :href="`/stock?order_number=${encodeURIComponent(repairOrder.order_number)}`" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-box-arrow-up-right me-1"></i>Aller dans le stock
                                </Link>
                            </div>
                        </div>

                        <div v-if="showAddPartPanel && !isOrderLocked" class="border rounded p-3 mb-3 bg-light">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-bold text-primary">Ajouter une pièce par référence (SKU) depuis le stock</span>
                                <Link :href="`/stock?order_number=${encodeURIComponent(repairOrder.order_number)}`" class="small text-decoration-none">
                                    Ou ouvrir le module Stock complet &rarr;
                                </Link>
                            </div>
                            <form class="row g-2 align-items-end" @submit.prevent="submitAddPart">
                                <div class="col-md-5">
                                    <label class="form-label small mb-1">Rechercher par référence (SKU) ou nom</label>
                                    <SearchableSelectAutocomplete
                                        v-model="partForm.part_id"
                                        :options="parts"
                                        :format-option="(p) => `${p.sku} — ${p.name} (Stock: ${p.quantity_on_hand} · ${new Intl.NumberFormat('fr-FR').format(p.selling_price)} FCFA)`"
                                        placeholder="Taper la référence SKU ou le nom..."
                                        empty-text="Aucune pièce disponible."
                                    />
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-1">Ou saisir Réf. SKU exacte</label>
                                    <input
                                        v-model="partForm.sku"
                                        type="text"
                                        class="form-control form-control-sm text-uppercase"
                                        :class="{ 'is-invalid': partForm.errors.sku }"
                                        placeholder="Ex: ALT-001"
                                        :disabled="Boolean(partForm.part_id)"
                                    />
                                    <div v-if="partForm.errors.sku" class="invalid-feedback">{{ partForm.errors.sku }}</div>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small mb-1">Quantité</label>
                                    <input
                                        v-model.number="partForm.quantity"
                                        type="number"
                                        min="1"
                                        class="form-control form-control-sm"
                                        :class="{ 'is-invalid': partForm.errors.quantity }"
                                        required
                                    />
                                    <div v-if="partForm.errors.quantity" class="invalid-feedback">{{ partForm.errors.quantity }}</div>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-success btn-sm w-100" :disabled="partForm.processing || (!partForm.part_id && !partForm.sku)">
                                        Valider
                                    </button>
                                </div>
                            </form>
                            <div v-if="selectedStockPart" class="small text-muted mt-2">
                                Sélectionné : <strong>{{ selectedStockPart.name }}</strong> · PU : {{ fmtMoney(selectedStockPart.selling_price) }} · Stock dispo : {{ selectedStockPart.quantity_on_hand }}
                            </div>
                        </div>

                        <div v-if="repairOrder.stock_movements?.length" class="table-responsive border rounded">
                            <table class="table table-sm mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Pièce / Lubrifiant</th>
                                        <th class="text-center">Qté</th>
                                        <th class="text-end">Prix unitaire</th>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="mv in repairOrder.stock_movements" :key="`mv-${mv.id}`">
                                        <td>
                                            <span class="fw-semibold">{{ mv.part?.name ?? 'Pièce' }}</span>
                                            <span v-if="mv.part?.sku" class="text-muted small ms-1">({{ mv.part.sku }})</span>
                                        </td>
                                        <td class="text-center">{{ Math.abs(mv.quantity) }}</td>
                                        <td class="text-end">{{ fmtMoney(mv.part?.selling_price ?? 0) }}</td>
                                        <td class="text-end fw-semibold">{{ fmtMoney(Math.abs(mv.quantity) * (mv.part?.selling_price ?? 0)) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="text-muted small border rounded p-2 bg-light">
                            Aucune pièce facturée sur cet OR pour le moment. Cliquez sur <strong>Ajouter une pièce</strong> ci-dessus pour saisir la référence ou aller dans le stock.
                        </div>
                    </div>

                    <!-- Section Main-d'œuvre & PF 10% -->
                    <div class="mb-4">
                        <h2 class="h6 fw-bold mb-2"><i class="bi bi-tools text-primary me-1"></i>Main-d'œuvre &amp; Petite Fourniture (PF 10%)</h2>
                        <div v-if="repairOrder.labor_lines?.length" class="table-responsive border rounded mb-3">
                            <table class="table table-sm mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Désignation</th>
                                        <th class="text-center">Qté / Heures</th>
                                        <th class="text-end">Tarif unitaire</th>
                                        <th class="text-end">Total</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(line, lIdx) in repairOrder.labor_lines" :key="`lab-${lIdx}`">
                                        <td class="fw-semibold">{{ line.description }}</td>
                                        <td class="text-center">{{ line.quantity }}</td>
                                        <td class="text-end">{{ fmtMoney(line.unit_price) }}</td>
                                        <td class="text-end fw-semibold">{{ fmtMoney(line.quantity * line.unit_price) }}</td>
                                        <td class="text-end">
                                            <button v-if="!isOrderLocked" type="button" class="btn btn-outline-danger btn-sm py-0 px-2" @click="removeLaborLine(lIdx)">&times;</button>
                                        </td>
                                    </tr>
                                    <tr class="table-info">
                                        <td class="fw-bold">PF (Petite Fourniture — 10% de la Main-d'œuvre)</td>
                                        <td class="text-center">1</td>
                                        <td class="text-end">{{ fmtMoney(pfAmount) }}</td>
                                        <td class="text-end fw-bold">{{ fmtMoney(pfAmount) }}</td>
                                        <td class="text-end small text-muted">Auto</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <form v-if="!isOrderLocked" class="row g-2 align-items-end border rounded p-3 bg-light" @submit.prevent="submitLaborLine">
                            <div class="col-md-5">
                                <label class="form-label small mb-1">Désignation main-d'œuvre <span class="text-danger">*</span></label>
                                <input v-model="laborForm.description" type="text" class="form-control form-control-sm" placeholder="Ex: Remplacement alternateur / Vidange" required />
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Qté / H</label>
                                <input v-model.number="laborForm.quantity" type="number" min="1" class="form-control form-control-sm" required />
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Montant unitaire (FCFA)</label>
                                <input v-model.number="laborForm.unit_price" type="number" min="0" class="form-control form-control-sm" required />
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary btn-sm w-100" :disabled="laborForm.processing">+ Ajouter</button>
                            </div>
                        </form>
                    </div>

                    <!-- Section TST -->
                    <div>
                        <h2 class="h6 fw-bold mb-2"><i class="bi bi-briefcase text-primary me-1"></i>TST — Travaux Sous-Traités (Forfait)</h2>
                        <div v-if="repairOrder.tst_lines?.length" class="table-responsive border rounded mb-3">
                            <table class="table table-sm mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Désignation TST</th>
                                        <th>Sous-traitant</th>
                                        <th class="text-end">Montant forfaitaire</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(tst, tIdx) in repairOrder.tst_lines" :key="`tst-${tIdx}`">
                                        <td class="fw-semibold">{{ tst.description }}</td>
                                        <td class="text-muted">{{ tst.subcontractor_name || '—' }}</td>
                                        <td class="text-end fw-semibold">{{ fmtMoney(tst.amount) }}</td>
                                        <td class="text-end">
                                            <button v-if="!isOrderLocked" type="button" class="btn btn-outline-danger btn-sm py-0 px-2" @click="removeTstLine(tIdx)">&times;</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <form v-if="!isOrderLocked" class="row g-2 align-items-end border rounded p-3 bg-light" @submit.prevent="submitTstLine">
                            <div class="col-md-5">
                                <label class="form-label small mb-1">Libellé du travail sous-traité <span class="text-danger">*</span></label>
                                <input v-model="tstForm.description" type="text" class="form-control form-control-sm" placeholder="Ex: Réparation radiateur / Rectification culasse" required />
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Prestataire (optionnel)</label>
                                <input v-model="tstForm.subcontractor_name" type="text" class="form-control form-control-sm" placeholder="Nom atelier externe" />
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Montant (FCFA)</label>
                                <input v-model.number="tstForm.amount" type="number" min="0" class="form-control form-control-sm" required />
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-outline-primary btn-sm w-100" :disabled="tstForm.processing">+ Ajouter TST</button>
                            </div>
                        </form>
                    </div>

                    <!-- Section AST : Achats Sur Place -->
                    <div class="mt-4">
                        <h2 class="h6 fw-bold mb-2"><i class="bi bi-cart-plus text-primary me-1"></i>AST — Achats Sur Place (Ingrédients / Forfait manuel)</h2>
                        <div v-if="repairOrder.ast_lines?.length" class="table-responsive border rounded mb-3">
                            <table class="table table-sm mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Libellé de l'achat sur place</th>
                                        <th class="text-center">Qté</th>
                                        <th class="text-end">Prix unitaire</th>
                                        <th class="text-end">Total</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(ast, aIdx) in repairOrder.ast_lines" :key="`ast-${aIdx}`">
                                        <td class="fw-semibold">{{ ast.description }}</td>
                                        <td class="text-center">{{ ast.quantity }}</td>
                                        <td class="text-end">{{ fmtMoney(ast.unit_price) }}</td>
                                        <td class="text-end fw-semibold">{{ fmtMoney((ast.quantity || 1) * (ast.unit_price || 0)) }}</td>
                                        <td class="text-end">
                                            <button v-if="!isOrderLocked" type="button" class="btn btn-outline-danger btn-sm py-0 px-2" @click="removeAstLine(aIdx)">&times;</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <form v-if="!isOrderLocked" class="row g-2 align-items-end border rounded p-3 bg-light" @submit.prevent="submitAstLine">
                            <div class="col-md-5">
                                <label class="form-label small mb-1">Libellé AST (ex: Ingrédients peinture) <span class="text-danger">*</span></label>
                                <input v-model="astForm.description" type="text" class="form-control form-control-sm" placeholder="Ex: Peinture + vernis + mastic (forfait)" required />
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Qté</label>
                                <input v-model.number="astForm.quantity" type="number" min="1" class="form-control form-control-sm" required />
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Prix unitaire (FCFA)</label>
                                <input v-model.number="astForm.unit_price" type="number" min="0" class="form-control form-control-sm" required />
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-outline-primary btn-sm w-100" :disabled="astForm.processing">+ Ajouter AST</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div v-else-if="activeTab === 'diagnostic'">
                    <div v-if="repairOrder.diagnostic_notes || (repairOrder.fault_codes && repairOrder.fault_codes.length)" class="alert alert-light border small mb-3">
                        <div v-if="repairOrder.fault_codes?.length"><strong>Codes défauts :</strong> {{ repairOrder.fault_codes.join(', ') }}</div>
                        <div v-if="repairOrder.diagnostic_notes"><strong>Notes :</strong> {{ repairOrder.diagnostic_notes }}</div>
                    </div>
                    <form @submit.prevent="submitDiagnostic">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small">Codes défauts (séparés par virgule)</label>
                                <input v-model="diagForm.fault_codes_text" type="text" class="form-control" placeholder="P0300, C1201" />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Chrono diagnostic</label>
                                <select v-model="diagForm.action" class="form-select">
                                    <option value="start">Démarrer diagnostic</option>
                                    <option value="finish">Terminer diagnostic</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Notes d'inspection</label>
                            <textarea v-model="diagForm.diagnostic_notes" rows="2" class="form-control"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm" :disabled="diagForm.processing">Enregistrer le diagnostic</button>
                    </form>
                </div>

                <div v-else>
                    <div v-if="repairOrder.tasks?.length" class="mb-3">
                        <div class="small fw-semibold text-muted mb-2">Tâches planifiées ({{ repairOrder.tasks.length }})</div>
                        <ul class="list-group list-group-flush border rounded small">
                            <li v-for="t in repairOrder.tasks" :key="t.id" class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <span>{{ t.title }} <span v-if="t.bay_name" class="text-muted">({{ t.bay_name }})</span></span>
                                <span class="badge bg-secondary">{{ t.status }}</span>
                            </li>
                        </ul>
                    </div>
                    <form class="row g-2 align-items-end border rounded p-3 bg-light" @submit.prevent="submitTask">
                        <div class="col-md-4">
                            <label class="form-label small mb-1">Tâche <span class="text-danger">*</span></label>
                            <input v-model="taskForm.title" type="text" class="form-control form-control-sm" required />
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Technicien</label>
                            <select v-model="taskForm.assigned_mechanic_id" class="form-select form-select-sm">
                                <option value="">-- Non affecté --</option>
                                <option v-for="m in mechanics" :key="m.id" :value="m.id">{{ m.name }}</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Piste</label>
                            <input v-model="taskForm.bay_name" type="text" class="form-control form-control-sm" />
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary btn-sm w-100" :disabled="taskForm.processing">+ Ajouter</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Aperçu de l'OR -->
        <StaticModal id="modalShowInvoicePreview" :title="`Aperçu de l'OR — ${repairOrder.order_number}`" size="modal-lg">
            <div class="border rounded p-3 bg-light mb-3 small">
                <div class="row g-2">
                    <div class="col-md-6">
                        <div><strong>DOIT :</strong> {{ repairOrder.customer?.name }}</div>
                        <div v-if="repairOrder.customer?.billing_code"><strong>Code comptable :</strong> {{ repairOrder.customer.billing_code }}</div>
                        <div v-if="repairOrder.owner_name || repairOrder.owner_customer?.name"><strong>Propriétaire :</strong> {{ repairOrder.owner_name || repairOrder.owner_customer?.name }}</div>
                        <div><strong>Date :</strong> {{ repairOrder.created_at ? new Date(repairOrder.created_at).toLocaleDateString('fr-FR') : '—' }}</div>
                        <div><strong>N° Tél :</strong> {{ repairOrder.customer?.whatsapp_phone || repairOrder.customer?.phone || '—' }}</div>
                        <div><strong>Kilométrage :</strong> {{ repairOrder.vehicle?.mileage ? `${new Intl.NumberFormat('fr-FR').format(repairOrder.vehicle.mileage)} km` : '—' }}</div>
                    </div>
                    <div class="col-md-6">
                        <div><strong>Agence :</strong> {{ repairOrder.agency?.name }} <span v-if="repairOrder.agency?.code">({{ repairOrder.agency.code }})</span></div>
                        <div><strong>Désignation (Marque) :</strong> {{ repairOrder.vehicle?.brand || '—' }}</div>
                        <div><strong>Type (Modèle) :</strong> {{ repairOrder.vehicle?.model || '—' }}</div>
                        <div><strong>Châssis (VIN) :</strong> {{ repairOrder.vehicle?.vin || '—' }}</div>
                        <div><strong>Immatriculation :</strong> {{ repairOrder.vehicle?.license_plate || '—' }}</div>
                    </div>
                </div>
                <div v-if="workForm.work_description || repairOrder.work_description || repairOrder.customer_complaint" class="mt-2 pt-2 border-top" style="white-space: pre-line;">
                    <strong>LIBELLÉ DES TRAVAUX :</strong> {{ workForm.work_description || repairOrder.work_description || repairOrder.customer_complaint }}
                </div>
            </div>

            <div class="table-responsive border rounded mb-3">
                <table class="table table-sm mb-0 align-middle small">
                    <thead class="table-light">
                        <tr>
                            <th>N°</th>
                            <th>DÉSIGNATION</th>
                            <th class="text-center">QTÉ</th>
                            <th class="text-end">P.U</th>
                            <th class="text-end">TOTAL</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(mv, i) in (repairOrder.stock_movements ?? [])" :key="`pv-p-${i}`">
                            <td>P{{ i + 1 }}</td>
                            <td>{{ mv.part?.name ?? 'Pièce' }}</td>
                            <td class="text-center">{{ Math.abs(mv.quantity || 1) }}</td>
                            <td class="text-end">{{ fmtMoney(mv.part?.selling_price ?? 0) }}</td>
                            <td class="text-end fw-semibold">{{ fmtMoney(Math.abs(mv.quantity || 1) * (mv.part?.selling_price ?? 0)) }}</td>
                        </tr>
                        <tr v-for="(tst, i) in (repairOrder.tst_lines ?? [])" :key="`pv-t-${i}`">
                            <td>TST{{ i + 1 }}</td>
                            <td>{{ tst.description }}</td>
                            <td class="text-center">1</td>
                            <td class="text-end">{{ fmtMoney(tst.amount) }}</td>
                            <td class="text-end fw-semibold">{{ fmtMoney(tst.amount) }}</td>
                        </tr>
                        <tr v-for="(ast, i) in (repairOrder.ast_lines ?? [])" :key="`pv-a-${i}`">
                            <td>AST{{ i + 1 }}</td>
                            <td>{{ ast.description }}</td>
                            <td class="text-center">{{ ast.quantity }}</td>
                            <td class="text-end">{{ fmtMoney(ast.unit_price) }}</td>
                            <td class="text-end fw-semibold">{{ fmtMoney((ast.quantity || 1) * (ast.unit_price || 0)) }}</td>
                        </tr>
                        <tr v-for="(lab, i) in (repairOrder.labor_lines ?? [])" :key="`pv-l-${i}`">
                            <td>MO{{ i + 1 }}</td>
                            <td>{{ lab.description }}</td>
                            <td class="text-center">{{ lab.quantity }}</td>
                            <td class="text-end">{{ fmtMoney(lab.unit_price) }}</td>
                            <td class="text-end fw-semibold">{{ fmtMoney(lab.quantity * lab.unit_price) }}</td>
                        </tr>
                        <tr v-if="pfAmount > 0" class="table-info">
                            <td>PF</td>
                            <td class="fw-bold">PF (Petite Fourniture — 10% M.O.)</td>
                            <td class="text-center">1</td>
                            <td class="text-end">{{ fmtMoney(pfAmount) }}</td>
                            <td class="text-end fw-bold">{{ fmtMoney(pfAmount) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="text-end small mb-3">
                <div><strong>MONTANT TOTAL HORS TAXES :</strong> {{ fmtMoney(previewTotals.ht) }}</div>
                <div><strong>TVA ({{ localVatRate }}%) :</strong> {{ fmtMoney(previewTotals.vat) }}</div>
                <div class="fs-6 fw-bold text-primary mt-1">TOTAL TTC : {{ fmtMoney(previewTotals.ttc) }}</div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <a :href="`/ordres-reparation/${repairOrder.id}/pdf`" target="_blank" class="btn btn-primary">
                    <i class="bi bi-printer me-1"></i>Imprimer / PDF l'OR
                </a>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fermer</button>
            </div>
        </StaticModal>
    </TenantLayout>
</template>
