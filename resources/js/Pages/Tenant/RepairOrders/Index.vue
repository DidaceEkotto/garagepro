<script setup>
import SearchableSelectAutocomplete from '@/Components/SearchableSelectAutocomplete.vue';
import StaticModal from '@/Components/StaticModal.vue';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { useConfirm } from '@/composables/useConfirm';
import { usePersistentTab } from '@/composables/usePersistentTab';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps({
    repairOrders: Object,
    statusFilter: { type: String, default: '' },
    closedUnbilledCount: { type: Number, default: 0 },
    vatRate: { type: Number, default: 0 },
    agencies: Array,
    customers: Array,
    vehicles: Array,
    receptions: { type: Array, default: () => [] },
    requireReceptionBeforeOr: { type: Boolean, default: false },
    mechanics: Array,
});

const { askConfirm } = useConfirm();
const previewOrder = ref(null);
const vinDropdownOpen = ref(false);

const matchingVinVehicles = computed(() => {
    const q = String(createForm.vehicle_vin || '').trim().toLowerCase();
    const list = (props.vehicles ?? []).filter((v) => v.vin || v.license_plate);
    if (!q) return list.slice(0, 15);
    return list
        .filter((v) => {
            const vin = String(v.vin || '').toLowerCase();
            const plate = String(v.license_plate || '').toLowerCase();
            const brand = String(v.brand || '').toLowerCase();
            return vin.includes(q) || plate.includes(q) || brand.includes(q);
        })
        .slice(0, 15);
});

function customerNameById(customerId) {
    const c = (props.customers ?? []).find((item) => Number(item.id) === Number(customerId));
    return c?.name || '';
}

function selectVinVehicle(v) {
    createForm.customer_id = v.customer_id ?? createForm.customer_id;
    nextTick(() => {
        createForm.vehicle_id = v.id;
        createForm.vehicle_brand = v.brand ?? '';
        createForm.vehicle_vin = v.vin ?? '';
        createForm.vehicle_license_plate = v.license_plate ?? '';
        createForm.vehicle_mileage = v.mileage ?? '';
        createForm.vehicle_first_registration_date = v.first_registration_date ? String(v.first_registration_date).slice(0, 10) : '';
        syncVehicleSelect2();
    });
    vinDropdownOpen.value = false;
}

function onVinInput(e) {
    createForm.vehicle_vin = e.target.value;
    vinDropdownOpen.value = true;
}

function onVinBlur() {
    setTimeout(() => {
        vinDropdownOpen.value = false;
    }, 160);
}

const selectedOrderId = ref(null);
const activeTab = usePersistentTab('tab', 'parts_labor', ['parts_labor', 'diagnostic', 'task']);

const selectedOrder = computed(() =>
    (props.repairOrders?.data ?? []).find((o) => o.id === selectedOrderId.value) ?? null
);

function toggleOrderPanel(orderId) {
    selectedOrderId.value = selectedOrderId.value === orderId ? null : orderId;
}

function trackingUrl(order) {
    return order?.tracking_token ? `${window.location.origin}/suivi/${order.tracking_token}` : '';
}

function whatsappShareUrl(order) {
    const url = trackingUrl(order);
    const plate = order?.vehicle?.license_plate || '';
    const msg = `Bonjour ${order?.customer?.name ?? ''}, suivez l'intervention sur votre véhicule ${plate} (${order.order_number}) et validez votre devis en direct ici :\n${url}`;
    return `https://wa.me/?text=${encodeURIComponent(msg)}`;
}

const createForm = useForm({
    agency_id: props.agencies?.[0]?.id ?? '',
    order_type: 'atelier',
    reception_id: '',
    customer_id: '',
    owner_customer_id: '',
    owner_name: '',
    vehicle_id: '',
    assigned_mechanic_id: '',
    customer_complaint: '',
    work_description: '',
    vat_rate: 0,
    opened_at: new Date().toISOString().slice(0, 10),
    vehicle_brand: '',
    vehicle_vin: '',
    vehicle_license_plate: '',
    vehicle_mileage: '',
    vehicle_first_registration_date: '',
});

watch(
    () => createForm.reception_id,
    (recId) => {
        const r = (props.receptions ?? []).find((item) => Number(item.id) === Number(recId));
        if (r) {
            createForm.agency_id = r.agency_id ?? createForm.agency_id;
            createForm.customer_id = r.customer_id ?? '';
            createForm.vehicle_id = r.vehicle_id ?? '';
            syncVehicleSelect2();
        }
    }
);

const selectedAgencyCode = computed(() => {
    const ag = (props.agencies ?? []).find((a) => Number(a.id) === Number(createForm.agency_id));
    return ag?.code ? String(ag.code).toUpperCase() : '';
});

watch(
    () => createForm.vehicle_id,
    (vehId) => {
        const v = (props.vehicles ?? []).find((item) => Number(item.id) === Number(vehId));
        if (v) {
            createForm.vehicle_brand = v.brand ?? '';
            createForm.vehicle_vin = v.vin ?? '';
            createForm.vehicle_license_plate = v.license_plate ?? '';
            createForm.vehicle_mileage = v.mileage ?? '';
            createForm.vehicle_first_registration_date = v.first_registration_date ? String(v.first_registration_date).slice(0, 10) : '';
        }
    }
);

const diagForm = useForm({
    action: 'finish',
    fault_codes_text: '',
    diagnostic_notes: '',
});

const taskForm = useForm({
    title: '',
    assigned_mechanic_id: '',
    bay_name: 'Pont 1',
    subcontractor_name: '',
    subcontractor_type: '',
    priority: 'normale',
    estimated_minutes: 60,
});

const filteredVehicles = computed(() => {
    if (!createForm.customer_id) return props.vehicles ?? [];
    return (props.vehicles ?? []).filter((v) => Number(v.customer_id) === Number(createForm.customer_id));
});

function syncVehicleSelect2() {
    nextTick(() => {
        if (window.$ && window.$.fn?.select2) {
            window.$('#repairOrderVehicleSelect').trigger('change.select2');
        }
    });
}

watch(
    () => createForm.customer_id,
    (customerId) => {
        if (!customerId) {
            createForm.vehicle_id = '';
            syncVehicleSelect2();
            return;
        }
        const list = (props.vehicles ?? []).filter((v) => Number(v.customer_id) === Number(customerId));
        if (list.length === 1) {
            createForm.vehicle_id = list[0].id;
        } else if (!list.some((v) => Number(v.id) === Number(createForm.vehicle_id))) {
            createForm.vehicle_id = '';
        }
        syncVehicleSelect2();
    }
);

function createOrder() {
    createForm.transform((data) => ({
        agency_id: data.agency_id,
        reception_id: data.reception_id || null,
        customer_id: data.customer_id,
        vehicle_id: data.vehicle_id || null,
        assigned_mechanic_id: data.assigned_mechanic_id || null,
        customer_complaint: data.customer_complaint || null,
        opened_at: data.opened_at || null,
        vehicle_brand: data.vehicle_brand || null,
        vehicle_vin: data.vehicle_vin || null,
        vehicle_license_plate: data.vehicle_license_plate || null,
        vehicle_mileage: data.vehicle_mileage === '' || data.vehicle_mileage === null ? null : Number(data.vehicle_mileage),
        vehicle_first_registration_date: data.vehicle_first_registration_date || null,
    })).post('/ordres-reparation', {
        onSuccess: () => {
            createForm.reset(
                'reception_id',
                'customer_id',
                'vehicle_id',
                'assigned_mechanic_id',
                'customer_complaint',
                'vehicle_brand',
                'vehicle_vin',
                'vehicle_license_plate',
                'vehicle_mileage',
                'vehicle_first_registration_date'
            );
            syncVehicleSelect2();
            window.bootstrap?.Modal.getInstance(document.getElementById('modalAddOrder'))?.hide();
        },
    });
}

const laborForm = useForm({
    description: '',
    quantity: 1,
    unit_price: 0,
});

function submitLaborLine() {
    if (!selectedOrderId.value) return;
    laborForm.post(`/ordres-reparation/${selectedOrderId.value}/main-doeuvre`, {
        preserveScroll: true,
        onSuccess: () => laborForm.reset('description', 'quantity', 'unit_price'),
    });
}

function removeLaborLine(index) {
    if (!selectedOrderId.value) return;
    router.delete(`/ordres-reparation/${selectedOrderId.value}/main-doeuvre/${index}`, {
        preserveScroll: true,
    });
}

const tstForm = useForm({
    description: '',
    subcontractor_name: '',
    amount: 0,
});

function submitTstLine() {
    if (!selectedOrderId.value) return;
    tstForm.post(`/ordres-reparation/${selectedOrderId.value}/tst`, {
        preserveScroll: true,
        onSuccess: () => tstForm.reset('description', 'subcontractor_name', 'amount'),
    });
}

function removeTstLine(index) {
    if (!selectedOrderId.value) return;
    router.delete(`/ordres-reparation/${selectedOrderId.value}/tst/${index}`, {
        preserveScroll: true,
    });
}

function activeInvoice(order) {
    return (order?.invoices ?? []).find((i) => i.type === 'facture' && i.status !== 'annulee') ?? null;
}

function hasActiveInvoice(order) {
    return Boolean(activeInvoice(order));
}

function isOrderLocked(order) {
    return order?.status === 'cloture' || hasActiveInvoice(order);
}

function partsTotal(order) {
    return (order?.stock_movements ?? []).reduce(
        (acc, mv) => acc + Math.abs(Number(mv.quantity || 0)) * Number(mv.part?.selling_price || 0),
        0
    );
}

function laborTotal(order) {
    return (order?.labor_lines ?? []).reduce(
        (acc, l) => acc + Number(l.quantity || 1) * Number(l.unit_price || 0),
        0
    );
}

function pfAmount(order) {
    return Math.round(laborTotal(order) * 0.1);
}

function tstTotal(order) {
    return (order?.tst_lines ?? []).reduce((acc, t) => acc + Number(t.amount || 0), 0);
}

function astTotal(order) {
    return (order?.ast_lines ?? []).reduce(
        (acc, a) => acc + Math.max(1, Number(a.quantity || 1)) * Number(a.unit_price || 0),
        0
    );
}

function effectiveOrderVatRate(order) {
    if (order?.vat_rate !== null && order?.vat_rate !== undefined && order?.vat_rate !== '') {
        return Number(order.vat_rate);
    }
    return Number(props.vatRate || 0);
}

function orderPreviewTotals(order) {
    const ht = partsTotal(order) + tstTotal(order) + astTotal(order) + laborTotal(order) + pfAmount(order);
    const discount = Number(order?.discount_amount || 0);
    const netHt = Math.max(0, ht - discount);
    const vat = Math.round((netHt * effectiveOrderVatRate(order)) / 100);
    return { ht, discount, netHt, vat, ttc: netHt + vat };
}

function fmtMoney(val) {
    return new Intl.NumberFormat('fr-FR').format(Math.round(Number(val || 0))) + ' FCFA';
}

function filterByStatus(status) {
    router.get('/ordres-reparation', status ? { status } : {}, { preserveState: true, preserveScroll: true });
}

function openPreviewModal(order) {
    previewOrder.value = order;
    nextTick(() => {
        window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalInvoicePreview'))?.show();
    });
}

function closeOrderAction(order) {
    askConfirm({
        title: `Clôturer l'OR ${order.order_number}`,
        message: 'Confirmez-vous la clôture de cet Ordre de Réparation ? L\'aperçu de l\'OR clôturé s\'affichera automatiquement pour contrôle et impression avant facturation.',
        confirmLabel: 'Clôturer l\'OR',
        confirmClass: 'btn-warning',
        onConfirm: () => router.post(`/ordres-reparation/${order.id}/cloturer`, {}, {
            preserveScroll: true,
            onSuccess: () => {
                setTimeout(() => {
                    const refreshed = (props.repairOrders?.data ?? []).find((x) => x.id === order.id) || { ...order, status: 'cloture' };
                    openPreviewModal(refreshed);
                }, 320);
            },
        }),
    });
}

function reopenOrderAction(order) {
    askConfirm({
        title: `Remettre en cours (${order.order_number})`,
        message: 'Voulez-vous rouvrir cet OR pour corriger des pièces, la main-d\'œuvre ou les TST ?',
        confirmLabel: 'Remettre en cours',
        confirmClass: 'btn-primary',
        onConfirm: () => router.post(`/ordres-reparation/${order.id}/reouvrir`, {}, { preserveScroll: true }),
    });
}

function submitDiagnostic() {
    if (!selectedOrderId.value) return;
    const codes = diagForm.fault_codes_text.split(',').map((c) => c.trim()).filter(Boolean);
    diagForm.transform((data) => ({
        action: data.action,
        fault_codes: codes,
        diagnostic_notes: data.diagnostic_notes,
    })).post(`/ordres-reparation/${selectedOrderId.value}/diagnostic`, {
        onSuccess: () => diagForm.reset('fault_codes_text', 'diagnostic_notes'),
    });
}

function submitTask() {
    if (!selectedOrderId.value) return;
    taskForm.post(`/ordres-reparation/${selectedOrderId.value}/taches`, {
        onSuccess: () => taskForm.reset('title', 'subcontractor_name', 'subcontractor_type'),
    });
}
</script>

<template>
    <Head title="Ordres de réparation" />
    <TenantLayout>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h1 class="h4 fw-bold mb-0">Ordres de réparation (OR)</h1>
                <p class="text-muted small mb-0">Création d'OR, pièces, main-d'œuvre, PF 10%, TST, clôture et prévisualisation avant facturation</p>
            </div>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalAddOrder">
                <i class="bi bi-plus-circle me-1"></i>Nouvel OR
            </button>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <button
                type="button"
                class="btn btn-sm"
                :class="!statusFilter ? 'btn-dark' : 'btn-outline-secondary'"
                @click="filterByStatus('')"
            >
                Tous les OR
            </button>
            <button
                type="button"
                class="btn btn-sm"
                :class="statusFilter === 'cloture' ? 'btn-warning fw-bold' : 'btn-outline-warning text-dark'"
                @click="filterByStatus('cloture')"
            >
                <i class="bi bi-exclamation-circle me-1"></i>OR clôturés non facturés ({{ closedUnbilledCount }})
            </button>
            <button
                type="button"
                class="btn btn-sm"
                :class="statusFilter === 'en_cours' ? 'btn-primary' : 'btn-outline-primary'"
                @click="filterByStatus('en_cours')"
            >
                En cours
            </button>
            <button
                type="button"
                class="btn btn-sm"
                :class="statusFilter === 'en_attente' ? 'btn-secondary' : 'btn-outline-secondary'"
                @click="filterByStatus('en_attente')"
            >
                En attente
            </button>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Numéro OR</th>
                                <th>Client / Véhicule</th>
                                <th>Mécanicien</th>
                                <th>Statut</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="o in repairOrders.data" :key="o.id">
                                <td class="fw-bold">
                                    <Link :href="`/ordres-reparation/${o.id}`" class="text-decoration-none text-primary d-block">
                                        {{ o.order_number }}
                                    </Link>
                                    <span class="badge mt-1" :class="o.order_type === 'comptoir' ? 'bg-info-subtle text-info-emphasis border border-info-subtle' : 'bg-light text-secondary border'">
                                        {{ o.order_type === 'comptoir' ? 'Comptoir (Vente externe)' : 'Atelier' }}
                                    </span>
                                </td>
                                <td>
                                    <Link :href="`/ordres-reparation/${o.id}`" class="text-decoration-none text-dark d-block">
                                        <div class="fw-semibold">
                                            {{ o.customer?.name }}
                                            <span v-if="o.customer?.billing_code" class="badge bg-primary-subtle text-primary ms-1">{{ o.customer.billing_code }}</span>
                                        </div>
                                        <div v-if="o.owner_name || o.owner_customer?.name" class="small text-primary">
                                            Propriétaire : <strong>{{ o.owner_name || o.owner_customer?.name }}</strong>
                                        </div>
                                        <div v-if="o.order_type === 'comptoir'" class="small text-muted">
                                            Vente de pièces comptoir (sans véhicule)
                                        </div>
                                        <div v-else-if="o.vehicle" class="small text-muted">
                                            {{ o.vehicle?.license_plate }}
                                            <span v-if="o.vehicle?.brand || o.vehicle?.model">· {{ [o.vehicle?.brand, o.vehicle?.model].filter(Boolean).join(' ') }}</span>
                                        </div>
                                        <div v-else class="small text-muted fst-italic">Véhicule à définir</div>
                                        <div v-if="o.work_description || o.customer_complaint" class="small text-info-emphasis mt-1">
                                            <i class="bi bi-card-text me-1"></i>{{ o.work_description || o.customer_complaint }}
                                        </div>
                                    </Link>
                                </td>
                                <td>{{ o.mechanic?.name ?? 'Non affecté' }}</td>
                                <td>
                                    <span class="badge" :class="o.status === 'cloture' ? 'bg-warning text-dark' : (hasActiveInvoice(o) ? 'bg-success' : 'bg-primary')">
                                        {{ o.status === 'cloture' ? 'Clôturé (non facturé)' : o.status }}
                                    </span>
                                    <div v-if="activeInvoice(o)" class="small text-success fw-semibold mt-1">
                                        <i class="bi bi-lock-fill me-1"></i>{{ activeInvoice(o).invoice_number }}
                                    </div>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <button
                                            type="button"
                                            class="btn btn-outline-dark btn-sm"
                                            title="Aperçu de la facture"
                                            @click="openPreviewModal(o)"
                                        >
                                            <i class="bi bi-file-earmark-text me-1"></i>Aperçu
                                        </button>
                                        <button
                                            v-if="!isOrderLocked(o)"
                                            type="button"
                                            class="btn btn-outline-warning btn-sm text-dark"
                                            title="Clôturer l'OR avant facturation"
                                            @click="closeOrderAction(o)"
                                        >
                                            <i class="bi bi-check2-square me-1"></i>Clôturer
                                        </button>
                                        <button
                                            v-if="o.status === 'cloture' && !hasActiveInvoice(o)"
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm"
                                            title="Remettre en cours pour corriger"
                                            @click="reopenOrderAction(o)"
                                        >
                                            <i class="bi bi-arrow-counterclockwise me-1"></i>Remettre en cours
                                        </button>
                                        <Link
                                            v-if="!hasActiveInvoice(o)"
                                            :href="`/factures?repair_order_id=${o.id}`"
                                            class="btn btn-success btn-sm"
                                            title="Facturer cet OR"
                                        >
                                            <i class="bi bi-receipt me-1"></i>Facturer
                                        </Link>
                                        <Link
                                            :href="`/assistant-ia?repair_order=${o.id}`"
                                            class="btn btn-outline-primary btn-sm"
                                            title="Diagnostic IA Auto pour cet OR"
                                        >
                                            <i class="bi bi-stars me-1"></i>IA
                                        </Link>
                                        <a
                                            v-if="o.tracking_token"
                                            :href="`/suivi/${o.tracking_token}`"
                                            target="_blank"
                                            class="btn btn-outline-secondary btn-sm"
                                            title="Suivi client en direct"
                                        >
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a
                                            v-if="o.tracking_token"
                                            :href="whatsappShareUrl(o)"
                                            target="_blank"
                                            rel="noopener"
                                            class="btn btn-outline-success btn-sm"
                                            title="Envoyer le suivi sur WhatsApp"
                                        >
                                            <i class="bi bi-whatsapp"></i>
                                        </a>
                                        <Link
                                            :href="`/ordres-reparation/${o.id}`"
                                            class="btn btn-outline-primary btn-sm"
                                        >
                                            <i class="bi bi-tools me-1"></i>Pièces &amp; Main-d'œuvre
                                        </Link>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div v-if="selectedOrder" class="card border-0 shadow-sm border-start border-4 border-primary">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <span class="fw-bold">{{ selectedOrder.order_number }} — Pièces facturées &amp; Main-d'œuvre</span>
                <div class="d-flex align-items-center gap-2">
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn" :class="activeTab === 'parts_labor' ? 'btn-primary' : 'btn-outline-primary'" @click="activeTab = 'parts_labor'">Pièces &amp; Main-d'œuvre</button>
                        <button type="button" class="btn" :class="activeTab === 'diagnostic' ? 'btn-primary' : 'btn-outline-primary'" @click="activeTab = 'diagnostic'">Diagnostic</button>
                        <button type="button" class="btn" :class="activeTab === 'task' ? 'btn-primary' : 'btn-outline-primary'" @click="activeTab = 'task'">Ajouter tâche</button>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm" title="Fermer le panneau" @click="selectedOrderId = null">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            </div>
            <div class="card-body p-4">
                <div v-if="activeTab === 'parts_labor'">
                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h3 class="h6 fw-bold mb-0"><i class="bi bi-box-seam text-primary me-1"></i>Pièces facturées sur cet OR</h3>
                            <Link href="/stock" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-plus-circle me-1"></i>Facturer une pièce depuis le stock
                            </Link>
                        </div>
                        <div v-if="selectedOrder.stock_movements?.length" class="table-responsive border rounded">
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
                                    <tr v-for="mv in selectedOrder.stock_movements" :key="`mv-${mv.id}`">
                                        <td>
                                            <span class="fw-semibold">{{ mv.part?.name ?? 'Pièce' }}</span>
                                            <span v-if="mv.part?.sku" class="text-muted small ms-1">({{ mv.part.sku }})</span>
                                        </td>
                                        <td class="text-center">{{ Math.abs(mv.quantity) }}</td>
                                        <td class="text-end">{{ new Intl.NumberFormat('fr-FR').format(mv.part?.selling_price ?? 0) }} FCFA</td>
                                        <td class="text-end fw-semibold">
                                            {{ new Intl.NumberFormat('fr-FR').format(Math.abs(mv.quantity) * (mv.part?.selling_price ?? 0)) }} FCFA
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="text-muted small border rounded p-2 bg-light">
                            Aucune pièce facturée sur cet OR pour le moment. Utilisez le module <strong>Stock &amp; Pièces</strong> avec le numéro <strong>{{ selectedOrder.order_number }}</strong>.
                        </div>
                    </div>

                    <div>
                        <h3 class="h6 fw-bold mb-2"><i class="bi bi-tools text-primary me-1"></i>Main-d'œuvre &amp; Petite Fourniture (PF 10%)</h3>
                        <div v-if="selectedOrder.labor_lines?.length" class="table-responsive border rounded mb-3">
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
                                    <tr v-for="(line, lIdx) in selectedOrder.labor_lines" :key="`lab-${lIdx}`">
                                        <td class="fw-semibold">{{ line.description }}</td>
                                        <td class="text-center">{{ line.quantity }}</td>
                                        <td class="text-end">{{ new Intl.NumberFormat('fr-FR').format(line.unit_price) }} FCFA</td>
                                        <td class="text-end fw-semibold">{{ new Intl.NumberFormat('fr-FR').format(line.quantity * line.unit_price) }} FCFA</td>
                                        <td class="text-end">
                                            <button v-if="!isOrderLocked(selectedOrder)" type="button" class="btn btn-outline-danger btn-sm py-0 px-2" @click="removeLaborLine(lIdx)">&times;</button>
                                        </td>
                                    </tr>
                                    <tr class="table-info">
                                        <td class="fw-bold">PF (Petite Fourniture — 10% de la Main-d'œuvre)</td>
                                        <td class="text-center">1</td>
                                        <td class="text-end">{{ fmtMoney(pfAmount(selectedOrder)) }}</td>
                                        <td class="text-end fw-bold">{{ fmtMoney(pfAmount(selectedOrder)) }}</td>
                                        <td class="text-end small text-muted">Auto</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <form v-if="!isOrderLocked(selectedOrder)" class="row g-2 align-items-end border rounded p-3 bg-light mb-4" @submit.prevent="submitLaborLine">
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
                                <button type="submit" class="btn btn-primary btn-sm w-100" :disabled="laborForm.processing">
                                    + Ajouter
                                </button>
                            </div>
                        </form>

                        <h3 class="h6 fw-bold mb-2"><i class="bi bi-briefcase text-primary me-1"></i>TST — Travaux Sous-Traités (Forfait)</h3>
                        <div v-if="selectedOrder.tst_lines?.length" class="table-responsive border rounded mb-3">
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
                                    <tr v-for="(tst, tIdx) in selectedOrder.tst_lines" :key="`tst-${tIdx}`">
                                        <td class="fw-semibold">{{ tst.description }}</td>
                                        <td class="text-muted">{{ tst.subcontractor_name || '—' }}</td>
                                        <td class="text-end fw-semibold">{{ fmtMoney(tst.amount) }}</td>
                                        <td class="text-end">
                                            <button v-if="!isOrderLocked(selectedOrder)" type="button" class="btn btn-outline-danger btn-sm py-0 px-2" @click="removeTstLine(tIdx)">&times;</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <form v-if="!isOrderLocked(selectedOrder)" class="row g-2 align-items-end border rounded p-3 bg-light" @submit.prevent="submitTstLine">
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
                                <button type="submit" class="btn btn-outline-primary btn-sm w-100" :disabled="tstForm.processing">
                                    + Ajouter TST
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div v-else-if="activeTab === 'diagnostic'">
                    <div v-if="selectedOrder.diagnostic_notes || (selectedOrder.fault_codes && selectedOrder.fault_codes.length)" class="alert alert-light border small mb-3">
                        <div v-if="selectedOrder.fault_codes?.length"><strong>Codes défauts :</strong> {{ selectedOrder.fault_codes.join(', ') }}</div>
                        <div v-if="selectedOrder.diagnostic_notes"><strong>Notes :</strong> {{ selectedOrder.diagnostic_notes }}</div>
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
                    <div v-if="selectedOrder.tasks?.length" class="mb-3">
                        <div class="small fw-semibold text-muted mb-2">Tâches planifiées ({{ selectedOrder.tasks.length }})</div>
                        <ul class="list-group list-group-flush border rounded small">
                            <li v-for="t in selectedOrder.tasks" :key="t.id" class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <span>{{ t.title }} <span v-if="t.bay_name" class="text-muted">({{ t.bay_name }})</span></span>
                                <span class="badge bg-light text-dark border">{{ t.estimated_minutes }} min · {{ t.status }}</span>
                            </li>
                        </ul>
                    </div>
                    <form @submit.prevent="submitTask">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small">Intitulé de la tâche</label>
                                <input v-model="taskForm.title" type="text" class="form-control" required />
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Pont / Baie</label>
                                <input v-model="taskForm.bay_name" type="text" class="form-control" />
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Durée (min)</label>
                                <input v-model.number="taskForm.estimated_minutes" type="number" min="10" class="form-control" required />
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm" :disabled="taskForm.processing">Planifier la tâche</button>
                    </form>
                </div>
            </div>
        </div>

        <StaticModal id="modalAddOrder" title="Nouvel Ordre de Réparation" size="modal-lg">
            <form @submit.prevent="createOrder">
                <div v-if="requireReceptionBeforeOr" class="alert alert-info small py-2 mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span><i class="bi bi-clipboard-check me-1"></i>La réception préalable du véhicule est exigée avant d'ouvrir un OR.</span>
                    <Link href="/receptions" class="btn btn-outline-primary btn-sm">Aller aux Réceptions</Link>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Type d'Ordre de Réparation</label>
                    <div class="btn-group btn-group-sm w-100" role="group">
                        <button
                            type="button"
                            class="btn"
                            :class="createForm.order_type === 'atelier' ? 'btn-primary' : 'btn-outline-primary'"
                            @click="createForm.order_type = 'atelier'"
                        >
                            <i class="bi bi-wrench-adjustable me-1"></i>OR Atelier (Véhicule)
                        </button>
                        <button
                            type="button"
                            class="btn"
                            :class="createForm.order_type === 'comptoir' ? 'btn-info text-white' : 'btn-outline-info'"
                            @click="createForm.order_type = 'comptoir'; createForm.vehicle_id = ''; createForm.reception_id = '';"
                        >
                            <i class="bi bi-bag-check me-1"></i>OR Comptoir (Vente externe de pièces)
                        </button>
                    </div>
                </div>
                <div v-if="receptions.length && createForm.order_type === 'atelier'" class="mb-3">
                    <label class="form-label small">
                        Fiche de réception <span v-if="requireReceptionBeforeOr" class="text-danger">*</span><span v-else class="text-muted">(optionnel)</span>
                    </label>
                    <select
                        v-model="createForm.reception_id"
                        class="form-select"
                        :class="{ 'is-invalid': createForm.errors.reception_id }"
                        :required="requireReceptionBeforeOr"
                    >
                        <option value="">-- Sélectionner une réception --</option>
                        <option v-for="r in receptions" :key="`rec-${r.id}`" :value="r.id">
                            #{{ r.id }} — {{ r.customer?.name }} ({{ r.vehicle?.license_plate ?? 'Sans plaque' }} · {{ r.visit_reason }})
                        </option>
                    </select>
                    <div v-if="createForm.errors.reception_id" class="invalid-feedback">{{ createForm.errors.reception_id }}</div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small">Agence <span v-if="selectedAgencyCode" class="badge bg-primary-subtle text-primary ms-1">OR-{{ selectedAgencyCode }}-{{ new Date().getFullYear() }}-...</span></label>
                        <select v-model="createForm.agency_id" class="form-select" required>
                            <option v-for="ag in agencies" :key="ag.id" :value="ag.id">{{ ag.name }} {{ ag.code ? `(${ag.code})` : '' }}</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Client</label>
                        <SearchableSelectAutocomplete
                            v-model="createForm.customer_id"
                            :options="customers"
                            :format-option="(c) => [c.name, [c.phone, c.billing_code].filter(Boolean).join(' · ')].filter(Boolean).join(' — ')"
                            placeholder="Commencer à saisir le nom du client..."
                            empty-text="Aucun client trouvé."
                            required
                        />
                    </div>
                    <div v-if="createForm.order_type === 'atelier'" class="col-md-4">
                        <label class="form-label small">Véhicule (facultatif)</label>
                        <select id="repairOrderVehicleSelect" v-model="createForm.vehicle_id" class="form-select">
                            <option value="">-- Aucun / À définir plus tard --</option>
                            <option v-for="v in filteredVehicles" :key="v.id" :value="v.id">
                                {{ v.license_plate }}{{ v.brand ? ` (${v.brand})` : '' }}
                            </option>
                        </select>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small">Mécanicien (facultatif)</label>
                        <select v-model="createForm.assigned_mechanic_id" class="form-select">
                            <option value="">-- À affecter plus tard --</option>
                            <option v-for="m in mechanics" :key="m.id" :value="m.id">{{ m.name }}</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Date de l'OR</label>
                        <input v-model="createForm.opened_at" type="date" class="form-control" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">TVA (%) <button type="button" class="btn btn-link btn-sm p-0 ms-1" @click="createForm.vat_rate = createForm.vat_rate === 0 ? (vatRate || 19.25) : 0">{{ createForm.vat_rate === 0 ? '+ TVA' : '0%' }}</button></label>
                        <input v-model.number="createForm.vat_rate" type="number" min="0" max="100" step="0.25" class="form-control" />
                    </div>
                </div>

                <!-- Informations véhicule à l'ouverture de l'OR -->
                <div v-if="createForm.order_type === 'atelier'" class="border rounded p-3 mb-3 bg-light">
                    <div class="fw-semibold small mb-2 text-primary">
                        <i class="bi bi-car-front-fill me-1"></i>Informations véhicule &amp; date d'ouverture de l'OR
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6 position-relative">
                            <label class="form-label small">N° de Châssis (VIN) <span v-if="createForm.vehicle_id" class="text-danger">*</span></label>
                            <input
                                :value="createForm.vehicle_vin"
                                type="text"
                                class="form-control form-control-sm text-uppercase"
                                placeholder="Saisir le VIN (autocomplétion ou libre)..."
                                :required="Boolean(createForm.vehicle_id)"
                                autocomplete="off"
                                @focus="vinDropdownOpen = true"
                                @blur="onVinBlur"
                                @input="onVinInput"
                            />
                            <div
                                v-if="vinDropdownOpen && matchingVinVehicles.length"
                                class="dropdown-menu show w-100 shadow-sm border mt-1 p-0"
                                style="max-height: 200px; overflow-y: auto; z-index: 1065;"
                            >
                                <button
                                    v-for="v in matchingVinVehicles"
                                    :key="`vin-${v.id}`"
                                    type="button"
                                    class="dropdown-item py-2 small"
                                    @mousedown.prevent="selectVinVehicle(v)"
                                >
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="fw-bold text-primary">{{ v.vin || 'Sans VIN' }}</span>
                                        <span class="badge bg-light text-dark border">{{ v.license_plate }}</span>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.74rem;">
                                        {{ [v.brand, v.model].filter(Boolean).join(' ') }}
                                        <span v-if="customerNameById(v.customer_id)"> · Client : <strong>{{ customerNameById(v.customer_id) }}</strong></span>
                                    </div>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Marque (optionnel)</label>
                            <input v-model="createForm.vehicle_brand" type="text" class="form-control form-control-sm" placeholder="Saisie libre..." />
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Immatriculation</label>
                            <input v-model="createForm.vehicle_license_plate" type="text" class="form-control form-control-sm" placeholder="LT 123 AB" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Kilométrage actuel (km)</label>
                            <input v-model.number="createForm.vehicle_mileage" type="number" min="0" class="form-control form-control-sm" placeholder="Ex: 85000" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">1ère mise en circulation</label>
                            <input v-model="createForm.vehicle_first_registration_date" type="date" class="form-control form-control-sm" />
                        </div>
                    </div>
                </div>

                <div class="border rounded p-3 mb-3 bg-white">
                    <label class="form-label fw-semibold small mb-2">
                        <i class="bi bi-card-text text-primary me-1"></i>Libellé des travaux (description détaillée des interventions)
                    </label>
                    <textarea
                        v-model="createForm.work_description"
                        rows="3"
                        class="form-control form-control-sm"
                        placeholder="Ex: Remplacement du pare-chocs avant et de la calandre, remise en état, préparation et mise en peinture..."
                    ></textarea>
                </div>

                <div class="border rounded p-3 mb-4 bg-light">
                    <label class="form-label fw-semibold small mb-2">
                        <i class="bi bi-chat-left-text text-primary me-1"></i>Ressenti client / Problèmes signalés par le client
                    </label>
                    <textarea
                        v-model="createForm.customer_complaint"
                        rows="3"
                        class="form-control form-control-sm"
                        placeholder="Ex: Bruit à l'avant droit au freinage, voyant moteur allumé, climatisation faible..."
                    ></textarea>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="createForm.processing">Ouvrir l'OR</button>
                </div>
            </form>
        </StaticModal>

        <!-- Aperçu de l'OR (avant facturation, imprimable) -->
        <StaticModal id="modalInvoicePreview" :title="previewOrder ? `Aperçu de l'OR — ${previewOrder.order_number}` : 'Aperçu de l\'OR'" size="modal-lg">
            <div v-if="previewOrder">
                <div class="border rounded p-3 bg-light mb-3 small">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <div><strong>DOIT :</strong> {{ previewOrder.customer?.name }}</div>
                            <div v-if="previewOrder.customer?.billing_code"><strong>Code comptable :</strong> {{ previewOrder.customer.billing_code }}</div>
                            <div v-if="previewOrder.owner_name || previewOrder.owner_customer?.name"><strong>Propriétaire :</strong> {{ previewOrder.owner_name || previewOrder.owner_customer?.name }}</div>
                            <div><strong>Date :</strong> {{ previewOrder.created_at ? new Date(previewOrder.created_at).toLocaleDateString('fr-FR') : '—' }}</div>
                            <div><strong>N° Tél :</strong> {{ previewOrder.customer?.whatsapp_phone || previewOrder.customer?.phone || '—' }}</div>
                            <div><strong>Kilométrage :</strong> {{ previewOrder.vehicle?.mileage ? `${new Intl.NumberFormat('fr-FR').format(previewOrder.vehicle.mileage)} km` : '—' }}</div>
                        </div>
                        <div class="col-md-6">
                            <div><strong>Agence :</strong> {{ previewOrder.agency?.name }} <span v-if="previewOrder.agency?.code">({{ previewOrder.agency.code }})</span></div>
                            <div><strong>Désignation (Marque) :</strong> {{ previewOrder.vehicle?.brand || '—' }}</div>
                            <div><strong>Type (Modèle) :</strong> {{ previewOrder.vehicle?.model || '—' }}</div>
                            <div><strong>Châssis (VIN) :</strong> {{ previewOrder.vehicle?.vin || '—' }}</div>
                            <div><strong>Immatriculation :</strong> {{ previewOrder.vehicle?.license_plate || '—' }}</div>
                        </div>
                    </div>
                    <div v-if="previewOrder.work_description || previewOrder.customer_complaint" class="mt-2 pt-2 border-top" style="white-space: pre-line;">
                        <strong>LIBELLÉ DES TRAVAUX :</strong> {{ previewOrder.work_description || previewOrder.customer_complaint }}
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
                            <tr v-for="(mv, i) in (previewOrder.stock_movements ?? [])" :key="`p-${i}`">
                                <td>P{{ i + 1 }}</td>
                                <td>{{ mv.part?.name ?? 'Pièce' }}</td>
                                <td class="text-center">{{ Math.abs(mv.quantity || 1) }}</td>
                                <td class="text-end">{{ fmtMoney(mv.part?.selling_price ?? 0) }}</td>
                                <td class="text-end fw-semibold">{{ fmtMoney(Math.abs(mv.quantity || 1) * (mv.part?.selling_price ?? 0)) }}</td>
                            </tr>
                            <tr v-for="(tst, i) in (previewOrder.tst_lines ?? [])" :key="`t-${i}`">
                                <td>TST{{ i + 1 }}</td>
                                <td>{{ tst.description }} <span v-if="tst.subcontractor_name" class="text-muted">({{ tst.subcontractor_name }})</span></td>
                                <td class="text-center">1</td>
                                <td class="text-end">{{ fmtMoney(tst.amount) }}</td>
                                <td class="text-end fw-semibold">{{ fmtMoney(tst.amount) }}</td>
                            </tr>
                            <tr v-for="(ast, i) in (previewOrder.ast_lines ?? [])" :key="`a-${i}`">
                                <td>AST{{ i + 1 }}</td>
                                <td>{{ ast.description }}</td>
                                <td class="text-center">{{ ast.quantity }}</td>
                                <td class="text-end">{{ fmtMoney(ast.unit_price) }}</td>
                                <td class="text-end fw-semibold">{{ fmtMoney((ast.quantity || 1) * (ast.unit_price || 0)) }}</td>
                            </tr>
                            <tr v-for="(lab, i) in (previewOrder.labor_lines ?? [])" :key="`l-${i}`">
                                <td>MO{{ i + 1 }}</td>
                                <td>{{ lab.description }}</td>
                                <td class="text-center">{{ lab.quantity }}</td>
                                <td class="text-end">{{ fmtMoney(lab.unit_price) }}</td>
                                <td class="text-end fw-semibold">{{ fmtMoney(lab.quantity * lab.unit_price) }}</td>
                            </tr>
                            <tr v-if="pfAmount(previewOrder) > 0" class="table-info">
                                <td>PF</td>
                                <td class="fw-bold">PF (Petite Fourniture — 10% M.O.)</td>
                                <td class="text-center">1</td>
                                <td class="text-end">{{ fmtMoney(pfAmount(previewOrder)) }}</td>
                                <td class="text-end fw-bold">{{ fmtMoney(pfAmount(previewOrder)) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="text-end small mb-3">
                    <div><strong>MONTANT TOTAL HORS TAXES :</strong> {{ fmtMoney(orderPreviewTotals(previewOrder).ht) }}</div>
                    <div v-if="orderPreviewTotals(previewOrder).discount > 0"><strong>REMISE :</strong> -{{ fmtMoney(orderPreviewTotals(previewOrder).discount) }}</div>
                    <div><strong>TVA ({{ effectiveOrderVatRate(previewOrder) }}%) :</strong> {{ fmtMoney(orderPreviewTotals(previewOrder).vat) }}</div>
                    <div class="fs-6 fw-bold text-primary mt-1">TOTAL TTC : {{ fmtMoney(orderPreviewTotals(previewOrder).ttc) }}</div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button
                        v-if="previewOrder.status === 'cloture' && !hasActiveInvoice(previewOrder)"
                        type="button"
                        class="btn btn-outline-warning text-dark"
                        data-bs-dismiss="modal"
                        @click="reopenOrderAction(previewOrder)"
                    >
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Remettre en cours
                    </button>
                    <a
                        :href="`/ordres-reparation/${previewOrder.id}/pdf`"
                        target="_blank"
                        class="btn btn-primary"
                    >
                        <i class="bi bi-printer me-1"></i>Imprimer / PDF l'OR
                    </a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fermer</button>
                </div>
            </div>
        </StaticModal>
    </TenantLayout>
</template>
