<script setup>
import RepairOrderAutocomplete from '@/Components/RepairOrderAutocomplete.vue';
import SearchableSelectAutocomplete from '@/Components/SearchableSelectAutocomplete.vue';
import StaticModal from '@/Components/StaticModal.vue';
import { useConfirm } from '@/composables/useConfirm';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({
    invoices: Object,
    overdueCount: { type: Number, default: 0 },
    defaultVatRate: { type: Number, default: 19.25 },
    agencies: Array,
    customers: { type: Array, default: () => [] },
    repairOrders: Array,
});

const payingInvoice = ref(null);
const planInvoice = ref(null);
const installmentForm = useForm({
    installments: [],
});

function openInstallmentPlan(inv) {
    planInvoice.value = inv;
    const remaining = Math.max(0, (inv.total_ttc || 0) - (inv.deposit_deducted || 0) - (inv.paid_amount || 0));
    if (Array.isArray(inv.installment_plan) && inv.installment_plan.length) {
        installmentForm.installments = inv.installment_plan.map((r) => ({ ...r }));
    } else {
        const half = Math.max(100, Math.round(remaining / 2));
        const d1 = new Date();
        d1.setDate(d1.getDate() + 7);
        const d2 = new Date();
        d2.setDate(d2.getDate() + 30);
        installmentForm.installments = [
            { label: 'Acompte 1', amount: half, due_date: d1.toISOString().slice(0, 10), paid: false },
            { label: 'Solde final', amount: Math.max(100, remaining - half), due_date: d2.toISOString().slice(0, 10), paid: false },
        ];
    }
    window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalInstallmentPlan'))?.show();
}

function addInstallmentRow() {
    installmentForm.installments.push({
        label: `Échéance ${installmentForm.installments.length + 1}`,
        amount: 10000,
        due_date: new Date().toISOString().slice(0, 10),
        paid: false,
    });
}

function submitInstallmentPlan() {
    if (!planInvoice.value) return;
    installmentForm.post(`/factures/${planInvoice.value.id}/echeancier`, {
        onSuccess: () => window.bootstrap?.Modal.getInstance(document.getElementById('modalInstallmentPlan'))?.hide(),
    });
}

function runOverdueReminders() {
    router.post('/factures/relancer-echues');
}

function overdueDays(inv) {
    if (!inv?.due_at || inv.status === 'payee' || inv.type !== 'facture') return 0;
    const diff = Math.floor((Date.now() - new Date(inv.due_at).getTime()) / 86400000);
    return diff > 0 ? diff : 0;
}

const invoiceForm = useForm({
    repair_order_id: props.repairOrders?.[0]?.id ?? '',
    type: 'facture',
    issued_date: new Date().toISOString().slice(0, 10),
    vat_rate: 0,
    label: '',
    owner_name: '',
    billing_code: '',
    payer_customer_id: '',
    deposit_deducted: 0,
    discount_amount: 0,
    items: [
        { type: 'main_oeuvre', description: 'Prestation atelier', quantity: 1, unit_price: 50000 },
    ],
});

const selectedInvoiceRo = computed(() =>
    (props.repairOrders ?? []).find((r) => Number(r.id) === Number(invoiceForm.repair_order_id)) ?? null
);

const invoiceSubtotalHt = computed(() =>
    (invoiceForm.items ?? []).reduce((acc, it) => acc + Math.max(1, Number(it.quantity || 1)) * Number(it.unit_price || 0), 0)
);
const invoiceVatAmount = computed(() =>
    Math.round((Math.max(0, invoiceSubtotalHt.value - Number(invoiceForm.discount_amount || 0)) * Number(invoiceForm.vat_rate || 0)) / 100)
);
const invoiceTotalTtc = computed(() =>
    Math.max(0, invoiceSubtotalHt.value - Number(invoiceForm.discount_amount || 0)) + invoiceVatAmount.value
);

const matchedPayerByCode = computed(() => {
    const code = String(invoiceForm.billing_code || '').trim().toUpperCase();
    if (!code) return null;
    return (props.customers ?? []).find((c) => String(c.billing_code || '').trim().toUpperCase() === code) ?? null;
});

watch(
    () => invoiceForm.repair_order_id,
    (roId) => {
        const ro = (props.repairOrders ?? []).find((r) => Number(r.id) === Number(roId));
        if (ro) {
            invoiceForm.vat_rate = (ro.vat_rate !== null && ro.vat_rate !== undefined && ro.vat_rate !== '') ? Number(ro.vat_rate) : 0;
            invoiceForm.label = ro.work_description || ro.customer_complaint || '';
            invoiceForm.owner_name = ro.owner_name || ro.owner_customer?.name || '';
        }
        const movements = ro?.stock_movements ?? [];
        const tstLines = Array.isArray(ro?.tst_lines) ? ro.tst_lines : [];
        const astLines = Array.isArray(ro?.ast_lines) ? ro.ast_lines : [];
        const laborLines = Array.isArray(ro?.labor_lines) ? ro.labor_lines : [];
        const laborSum = laborLines.reduce((acc, l) => acc + Math.max(1, Number(l.quantity || 1)) * Number(l.unit_price || 0), 0);
        const pfAmt = Number(ro?.petite_fourniture_amount || Math.round(laborSum * 0.1));

        const combined = [
            ...movements.map((mv) => ({
                type: mv.part?.category === 'consommable' || mv.part?.category === 'lubrifiant' ? 'consommable' : 'piece',
                description: mv.part?.name ?? 'Pièce atelier',
                quantity: Math.max(1, Math.abs(Number(mv.quantity || 1))),
                unit_price: Number(mv.part?.selling_price ?? 0),
            })),
            ...tstLines.map((t) => ({
                type: 'sous_traitance',
                description: t.description || 'Travaux sous-traités (TST)',
                quantity: 1,
                unit_price: Number(t.amount || 0),
            })),
            ...astLines.map((a) => ({
                type: 'achat_sur_place',
                description: a.description || 'Achat sur place (AST)',
                quantity: Math.max(1, Number(a.quantity || 1)),
                unit_price: Number(a.unit_price || 0),
            })),
            ...laborLines.map((l) => ({
                type: 'main_oeuvre',
                description: l.description || 'Main-d\'œuvre',
                quantity: Math.max(1, Number(l.quantity || 1)),
                unit_price: Number(l.unit_price || 0),
            })),
            ...(pfAmt > 0 ? [{
                type: 'petite_fourniture',
                description: 'PF (Petite Fourniture — 10% Main-d\'œuvre)',
                quantity: 1,
                unit_price: pfAmt,
            }] : []),
        ];
        if (combined.length > 0) {
            invoiceForm.items = combined;
        }
    },
    { immediate: true }
);

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const roParam = params.get('repair_order_id');
    if (roParam) {
        invoiceForm.repair_order_id = Number(roParam);
        window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalAddInvoice'))?.show();
    }
});

const payForm = useForm({
    payment_method: 'especes',
    amount: 0,
});

const closureForm = useForm({
    agency_id: props.agencies?.[0]?.id ?? '',
    closure_date: new Date().toISOString().slice(0, 10),
    cash_total: 0,
    mobile_money_total: 0,
    card_bank_total: 0,
});

function createInvoice() {
    if (!invoiceForm.repair_order_id) return;
    invoiceForm.post(`/ordres-reparation/${invoiceForm.repair_order_id}/facturer`, {
        onSuccess: () => window.bootstrap?.Modal.getInstance(document.getElementById('modalAddInvoice'))?.hide(),
    });
}

function openPay(inv) {
    payingInvoice.value = inv;
    payForm.amount = Math.max(0, inv.total_ttc - inv.deposit_deducted - inv.paid_amount);
}

function submitPayment() {
    if (!payingInvoice.value) return;
    payForm.post(`/factures/${payingInvoice.value.id}/payer`, {
        onSuccess: () => (payingInvoice.value = null),
    });
}

const { askConfirm } = useConfirm();
const creditNoteTarget = ref(null);
const creditNoteForm = useForm({
    credit_note_reason: '',
});

function createCreditNote(inv) {
    creditNoteTarget.value = inv;
    creditNoteForm.reset('credit_note_reason');
    creditNoteForm.clearErrors();
    window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalCreditNote'))?.show();
}

function submitCreditNote() {
    if (!creditNoteTarget.value) return;
    creditNoteForm.post(`/factures/${creditNoteTarget.value.id}/avoir`, {
        onSuccess: () => {
            creditNoteForm.reset('credit_note_reason');
            window.bootstrap?.Modal.getInstance(document.getElementById('modalCreditNote'))?.hide();
        },
    });
}

function invoiceWhatsappUrl(inv) {
    const raw = (inv.customer?.whatsapp_phone || inv.customer?.phone || '').replace(/\D/g, '');
    if (!raw) return null;
    const due = Math.max(0, Number(inv.total_ttc || 0) - Number(inv.paid_amount || 0));
    const fmtDue = new Intl.NumberFormat('fr-FR').format(due);
    const text = `Bonjour ${inv.customer?.name || ''}, nous vous rappelons aimablement que votre facture ${inv.invoice_number} présente un solde restant de ${fmtDue} FCFA. Merci pour votre règlement !`;
    return `https://wa.me/${raw}?text=${encodeURIComponent(text)}`;
}

function remindInvoice(id) {
    askConfirm({
        title: 'Relancer le client',
        message: 'Voulez-vous envoyer une relance par e-mail au client pour cette facture ?',
        confirmLabel: 'Envoyer la relance',
        confirmClass: 'btn-primary',
        onConfirm: () => router.post(`/factures/${id}/relancer`),
    });
}

function submitClosure() {
    closureForm.post('/caisse/cloture', {
        onSuccess: () => window.bootstrap?.Modal.getInstance(document.getElementById('modalClosure'))?.hide(),
    });
}
</script>

<template>
    <Head title="Facturation" />
    <TenantLayout>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h4 fw-bold mb-0">Facturation</h1>
                <p class="text-muted small mb-0">Factures séquentielles, proformas et PDF (encaissements, caisse et avoirs gérés dans Comptabilité)</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button
                    v-if="overdueCount > 0"
                    type="button"
                    class="btn btn-warning btn-sm fw-semibold"
                    @click="runOverdueReminders"
                >
                    <i class="bi bi-bell-fill me-1"></i>Relancer échues J+3/J+7/J+15 ({{ overdueCount }})
                </button>
                <a href="/export-excel/factures" class="btn btn-outline-success btn-sm">
                    <i class="bi bi-file-earmark-excel me-1"></i>Exporter Excel
                </a>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAddInvoice">
                    <i class="bi bi-receipt me-1"></i>Facturer un OR
                </button>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Numéro</th>
                                <th>Client</th>
                                <th>Statut</th>
                                <th class="text-end">Total TTC / Payé</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="inv in invoices.data" :key="inv.id">
                                <td>
                                    <div class="fw-bold">
                                        {{ inv.invoice_number }}
                                        <i v-if="inv.type === 'facture'" class="bi bi-lock-fill text-secondary ms-1" title="Facture validée et verrouillée (seul un avoir comptable est possible)"></i>
                                    </div>
                                    <div class="small text-muted">{{ inv.type }}</div>
                                    <div v-if="inv.type === 'avoir' && inv.credit_note_reason" class="small text-danger mt-1">
                                        Motif : {{ inv.credit_note_reason }}
                                    </div>
                                </td>
                                <td>{{ inv.customer?.name }}</td>
                                <td>
                                    <span class="badge bg-info text-dark">{{ inv.status }}</span>
                                    <div v-if="overdueDays(inv) > 0" class="mt-1">
                                        <span class="badge bg-danger">Échue J+{{ overdueDays(inv) }}</span>
                                    </div>
                                    <div v-if="inv.overdue_reminder_stage > 0" class="mt-1">
                                        <span class="badge bg-warning text-dark">
                                            Relance {{ inv.overdue_reminder_stage === 1 ? 'J+3' : (inv.overdue_reminder_stage === 2 ? 'J+7' : 'J+15') }}
                                        </span>
                                    </div>
                                    <div v-if="inv.installment_plan?.length" class="mt-1">
                                        <span class="badge bg-secondary">{{ inv.installment_plan.length }} échéances</span>
                                    </div>
                                </td>
                                <td class="text-end small">
                                    <div class="fw-bold">{{ new Intl.NumberFormat('fr-FR').format(inv.total_ttc) }} FCFA</div>
                                    <div class="text-success">Payé : {{ new Intl.NumberFormat('fr-FR').format(inv.paid_amount) }} FCFA</div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button v-if="inv.type === 'facture' && inv.status !== 'payee'" type="button" class="btn btn-outline-secondary btn-sm me-1" @click="openInstallmentPlan(inv)">Échéancier</button>
                                    <a
                                        v-if="inv.type === 'facture' && inv.status !== 'payee' && invoiceWhatsappUrl(inv)"
                                        :href="invoiceWhatsappUrl(inv)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="btn btn-success btn-sm me-1"
                                        title="Relancer directement sur WhatsApp"
                                    >
                                        <i class="bi bi-whatsapp me-1"></i>WhatsApp
                                    </a>
                                    <button v-if="inv.type === 'facture' && inv.status !== 'payee' && inv.customer?.email" type="button" class="btn btn-outline-info btn-sm me-1" @click="remindInvoice(inv.id)">
                                        <i class="bi bi-envelope-paper me-1"></i>Relancer
                                    </button>
                                    <button v-if="inv.type === 'facture'" type="button" class="btn btn-outline-warning btn-sm me-1 text-dark" @click="createCreditNote(inv)">Avoir</button>
                                    <a v-if="inv.payments?.length" :href="`/paiements/${inv.payments[0].id}/recu-pdf`" class="btn btn-outline-primary btn-sm me-1">Reçu PDF</a>
                                    <a v-if="inv.payments?.length" :href="`/paiements/${inv.payments[0].id}/imprimer`" target="_blank" class="btn btn-outline-secondary btn-sm me-1">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                    <a :href="`/factures/${inv.id}/pdf`" class="btn btn-outline-dark btn-sm">PDF</a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div v-if="payingInvoice" class="card border-0 shadow-sm border-start border-4 border-success">
            <div class="card-header bg-white fw-bold py-3">Encaisser sur {{ payingInvoice.invoice_number }}</div>
            <div class="card-body p-4">
                <form class="row g-3 align-items-end" @submit.prevent="submitPayment">
                    <div class="col-md-5">
                        <label class="form-label small">Mode de règlement</label>
                        <select v-model="payForm.payment_method" class="form-select">
                            <option value="especes">Espèces</option>
                            <option value="mtn_momo">MTN Mobile Money</option>
                            <option value="orange_money">Orange Money</option>
                            <option value="saspay_checkout">SaSPay en ligne</option>
                            <option value="virement">Virement bancaire</option>
                            <option value="cheque">Chèque</option>
                            <option value="carte">Carte bancaire</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Montant (FCFA)</label>
                        <input v-model.number="payForm.amount" type="number" min="100" class="form-control" required />
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-success w-100" :disabled="payForm.processing">Valider</button>
                    </div>
                </form>
            </div>
        </div>

        <StaticModal id="modalAddInvoice" title="Facturer un Ordre de Réparation" size="modal-lg">
            <form @submit.prevent="createInvoice">
                <div class="row g-2 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Ordre de réparation</label>
                        <RepairOrderAutocomplete
                            v-model="invoiceForm.repair_order_id"
                            :repair-orders="repairOrders"
                            value-field="id"
                            placeholder="Rechercher un N° d'OR..."
                            required
                        />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Date de facture</label>
                        <input v-model="invoiceForm.issued_date" type="date" class="form-control" required />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">
                            TVA (%)
                            <button type="button" class="btn btn-link btn-sm p-0 ms-1" @click="invoiceForm.vat_rate = 0">0% (Sans TVA)</button>
                            <button type="button" class="btn btn-link btn-sm p-0 ms-1" @click="invoiceForm.vat_rate = defaultVatRate || 19.25">{{ defaultVatRate || 19.25 }}%</button>
                        </label>
                        <input v-model.number="invoiceForm.vat_rate" type="number" min="0" max="100" step="0.25" class="form-control" />
                    </div>
                </div>

                <!-- En-tête unifié aperçu -->
                <div v-if="selectedInvoiceRo" class="border rounded p-2 px-3 bg-light small mb-3">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <div><strong>DOIT :</strong> {{ selectedInvoiceRo.customer?.name }}</div>
                            <div v-if="invoiceForm.owner_name"><strong>Propriétaire :</strong> {{ invoiceForm.owner_name }}</div>
                            <div><strong>N° Tél :</strong> {{ selectedInvoiceRo.customer?.whatsapp_phone || selectedInvoiceRo.customer?.phone || '—' }}</div>
                            <div><strong>Kilométrage :</strong> {{ selectedInvoiceRo.vehicle?.mileage ? `${new Intl.NumberFormat('fr-FR').format(selectedInvoiceRo.vehicle.mileage)} km` : '—' }}</div>
                        </div>
                        <div class="col-md-6">
                            <div><strong>Agence :</strong> {{ selectedInvoiceRo.agency?.name || '—' }}</div>
                            <div><strong>Désignation / Type :</strong> {{ selectedInvoiceRo.vehicle?.brand || '—' }} {{ selectedInvoiceRo.vehicle?.model || '' }}</div>
                            <div><strong>Châssis (VIN) :</strong> {{ selectedInvoiceRo.vehicle?.vin || '—' }}</div>
                            <div><strong>Immatriculation :</strong> {{ selectedInvoiceRo.vehicle?.license_plate || '—' }}</div>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Libellé des travaux (facturé)</label>
                    <textarea v-model="invoiceForm.label" rows="2" class="form-control form-control-sm" placeholder="Libellé affiché sur la facture..."></textarea>
                </div>

                <div class="mb-3 p-2 rounded border bg-light">
                    <label class="form-label small fw-semibold mb-1">Code de facturation / Client payeur (optionnel — si payeur différent)</label>
                    <div class="row g-2">
                        <div class="col-6">
                            <input
                                v-model="invoiceForm.billing_code"
                                type="text"
                                class="form-control form-control-sm text-uppercase"
                                :class="{ 'is-invalid': invoiceForm.errors.billing_code }"
                                placeholder="Ex: 411-MAX01"
                            />
                            <div v-if="invoiceForm.errors.billing_code" class="invalid-feedback">{{ invoiceForm.errors.billing_code }}</div>
                        </div>
                        <div class="col-6">
                            <SearchableSelectAutocomplete
                                v-model="invoiceForm.payer_customer_id"
                                :options="customers"
                                :format-option="(c) => `${c.name}${c.billing_code ? ` (${c.billing_code})` : ''}`"
                                input-class="form-control-sm"
                                placeholder="Ou rechercher le payeur..."
                                empty-text="Aucun client trouvé."
                            />
                        </div>
                    </div>
                    <div v-if="matchedPayerByCode" class="small text-success mt-1 fw-semibold">
                        <i class="bi bi-check-circle me-1"></i>Facture émise au nom de : {{ matchedPayerByCode.name }}
                    </div>
                </div>
                <div v-if="invoiceForm.items.length > 1" class="mb-3 small border rounded p-2 bg-white">
                    <div class="fw-semibold mb-1">Lignes pré-remplies depuis l'OR ({{ invoiceForm.items.length }}) :</div>
                    <div v-for="(it, idx) in invoiceForm.items" :key="`inv-it-${idx}`" class="d-flex justify-content-between border-bottom py-1">
                        <span>{{ it.description }} × {{ it.quantity }}</span>
                        <span class="fw-semibold">{{ new Intl.NumberFormat('fr-FR').format(it.quantity * it.unit_price) }} FCFA</span>
                    </div>
                </div>
                <div v-else class="mb-3">
                    <label class="form-label small">Désignation</label>
                    <input v-model="invoiceForm.items[0].description" type="text" class="form-control" required />
                </div>
                <div class="row g-2 mb-3">
                    <div v-if="invoiceForm.items.length === 1" class="col-6">
                        <label class="form-label small">Montant HT (FCFA)</label>
                        <input v-model.number="invoiceForm.items[0].unit_price" type="number" min="0" class="form-control" required />
                    </div>
                    <div :class="invoiceForm.items.length === 1 ? 'col-6' : 'col-12'">
                        <label class="form-label small">Acompte déduit</label>
                        <input v-model.number="invoiceForm.deposit_deducted" type="number" min="0" class="form-control" />
                    </div>
                </div>
                <div class="text-end small mb-3">
                    <div><strong>Total HT :</strong> {{ new Intl.NumberFormat('fr-FR').format(invoiceSubtotalHt) }} FCFA</div>
                    <div><strong>TVA ({{ invoiceForm.vat_rate || 0 }}%) :</strong> {{ new Intl.NumberFormat('fr-FR').format(invoiceVatAmount) }} FCFA</div>
                    <div class="fs-6 fw-bold text-primary">Total TTC : {{ new Intl.NumberFormat('fr-FR').format(invoiceTotalTtc) }} FCFA</div>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="invoiceForm.processing">Générer la facture</button>
                </div>
            </form>
        </StaticModal>

        <StaticModal id="modalInstallmentPlan" title="Échéancier de paiements partiels / Acomptes">
            <form @submit.prevent="submitInstallmentPlan">
                <div v-for="(row, idx) in installmentForm.installments" :key="idx" class="row g-2 align-items-end mb-2">
                    <div class="col-4">
                        <label class="form-label small mb-1">Libellé</label>
                        <input v-model="row.label" type="text" class="form-control form-control-sm" required />
                    </div>
                    <div class="col-3">
                        <label class="form-label small mb-1">Montant</label>
                        <input v-model.number="row.amount" type="number" min="100" class="form-control form-control-sm" required />
                    </div>
                    <div class="col-4">
                        <label class="form-label small mb-1">Échéance</label>
                        <input v-model="row.due_date" type="date" class="form-control form-control-sm" required />
                    </div>
                    <div class="col-1">
                        <button type="button" class="btn btn-outline-danger btn-sm" @click="installmentForm.installments.splice(idx, 1)">×</button>
                    </div>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm mb-3" @click="addInstallmentRow">
                    <i class="bi bi-plus me-1"></i>Ajouter une échéance
                </button>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="installmentForm.processing">Enregistrer</button>
                </div>
            </form>
        </StaticModal>

        <StaticModal id="modalClosure" title="Clôture de caisse journalière">
            <form @submit.prevent="submitClosure">
                <div class="mb-3">
                    <label class="form-label small">Agence</label>
                    <select v-model="closureForm.agency_id" class="form-select" required>
                        <option v-for="ag in agencies" :key="ag.id" :value="ag.id">{{ ag.name }}</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small">Espèces (FCFA)</label>
                    <input v-model.number="closureForm.cash_total" type="number" min="0" class="form-control" required />
                </div>
                <div class="mb-4">
                    <label class="form-label small">Mobile Money (FCFA)</label>
                    <input v-model.number="closureForm.mobile_money_total" type="number" min="0" class="form-control" required />
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="closureForm.processing">Clôturer</button>
                </div>
            </form>
        </StaticModal>

        <StaticModal id="modalCreditNote" :title="creditNoteTarget ? `Demande d'Avoir Comptable — ${creditNoteTarget.invoice_number}` : 'Avoir comptable'">
            <form @submit.prevent="submitCreditNote">
                <div class="alert alert-warning small mb-3">
                    <i class="bi bi-shield-lock me-1"></i>
                    Une facture émise est <strong>verrouillée</strong> et ne peut ni être modifiée ni annulée par un opérateur. Seul le service comptable / gérant peut émettre un avoir justifié.
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Motif justificatif de l'avoir <span class="text-danger">*</span></label>
                    <textarea
                        v-model="creditNoteForm.credit_note_reason"
                        rows="3"
                        class="form-control"
                        :class="{ 'is-invalid': creditNoteForm.errors.credit_note_reason }"
                        placeholder="Ex: Erreur de tarification main-d'œuvre, retour pièce non montée, geste commercial validé..."
                        required
                        minlength="5"
                    ></textarea>
                    <div v-if="creditNoteForm.errors.credit_note_reason" class="invalid-feedback">{{ creditNoteForm.errors.credit_note_reason }}</div>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-danger px-4" :disabled="creditNoteForm.processing">Émettre l'avoir</button>
                </div>
            </form>
        </StaticModal>
    </TenantLayout>
</template>
