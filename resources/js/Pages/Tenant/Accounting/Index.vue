<script setup>
import RepairOrderAutocomplete from '@/Components/RepairOrderAutocomplete.vue';
import StaticModal from '@/Components/StaticModal.vue';
import { useConfirm } from '@/composables/useConfirm';
import { usePersistentTab } from '@/composables/usePersistentTab';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    balance: { type: Array, default: () => [] },
    incomeStatement: { type: Object, default: () => ({}) },
    vatSummary: { type: Object, default: () => ({}) },
    entries: { type: Array, default: () => [] },
    fiscalYears: { type: Array, default: () => [] },
    accounts: { type: Array, default: () => [] },
    journals: { type: Array, default: () => [] },
    agencies: { type: Array, default: () => [] },
    liveCashSessions: { type: Array, default: () => [] },
    cashClosuresHistory: { type: Array, default: () => [] },
    recentCashPayments: { type: Array, default: () => [] },
    repairOrders: { type: Array, default: () => [] },
    agedCustomerBalance: { type: Array, default: () => [] },
});

const activeTab = usePersistentTab('tab', 'caisse', ['caisse', 'aged_balance', 'general_balance']);
const { askConfirm } = useConfirm();

function fmt(n) {
    return new Intl.NumberFormat('fr-FR').format(Math.round(Number(n ?? 0))) + ' FCFA';
}

function paymentMethodLabel(method) {
    return {
        especes: 'Espèces',
        orange_money: 'Orange Money',
        mtn_momo: 'MTN MoMo',
        cheque: 'Chèque',
        virement: 'Virement',
        carte: 'Carte',
    }[method] || method || '—';
}

function paymentNatureLabel(nature) {
    return {
        avance: 'Avance',
        paiement_global: 'Paiement global',
        reliquat: 'Reliquat / Solde',
    }[nature] || null;
}

// --- 1. Caisse Quotidienne (Ouverture / Fermeture) ---
const selectedCashSession = ref(null);
const isAddingFundsToOpen = computed(() => selectedCashSession.value?.status === 'open');
const isReopeningClosed = computed(() => selectedCashSession.value?.status === 'closed' || openCashForm.reopen);

const openCashForm = useForm({
    agency_id: '',
    closure_date: new Date().toISOString().slice(0, 10),
    opening_float: 0,
    added_funds: 0,
    added_funds_origin: '',
    reopen: false,
    notes: '',
});

const closeCashForm = useForm({
    agency_id: '',
    closure_date: new Date().toISOString().slice(0, 10),
    counted_cash: 0,
    notes: '',
});

function openOpenCashModal(sess) {
    selectedCashSession.value = sess;
    openCashForm.clearErrors();
    openCashForm.agency_id = sess.agency_id;
    openCashForm.closure_date = sess.closure_date;
    openCashForm.reopen = false;
    openCashForm.opening_float = sess.status === 'open'
        ? (sess.opening_float || 0)
        : (sess.previous_closing_balance || 0);
    openCashForm.added_funds = 0;
    openCashForm.added_funds_origin = '';
    openCashForm.notes = '';
    window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalOpenCashAcc'))?.show();
}

function openReopenCashModal(sess) {
    selectedCashSession.value = sess;
    openCashForm.clearErrors();
    openCashForm.agency_id = sess.agency_id;
    openCashForm.closure_date = sess.closure_date;
    openCashForm.reopen = true;
    openCashForm.opening_float = sess.counted_cash ?? sess.expected_cash ?? 0;
    openCashForm.added_funds = 0;
    openCashForm.added_funds_origin = '';
    openCashForm.notes = '';
    window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalOpenCashAcc'))?.show();
}

function submitOpenCash() {
    openCashForm.post('/caisse/ouvrir', {
        preserveScroll: true,
        onSuccess: () => window.bootstrap?.Modal.getInstance(document.getElementById('modalOpenCashAcc'))?.hide(),
    });
}

function openCloseCashModal(sess) {
    selectedCashSession.value = sess;
    closeCashForm.agency_id = sess.agency_id;
    closeCashForm.closure_date = sess.closure_date;
    closeCashForm.counted_cash = sess.expected_cash || 0;
    closeCashForm.notes = '';
    window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalCloseCashAcc'))?.show();
}

function submitCloseCash() {
    closeCashForm.post('/caisse/cloture', {
        preserveScroll: true,
        onSuccess: () => window.bootstrap?.Modal.getInstance(document.getElementById('modalCloseCashAcc'))?.hide(),
    });
}

const closeDiscrepancy = computed(() => {
    if (!selectedCashSession.value) return 0;
    return Number(closeCashForm.counted_cash || 0) - Number(selectedCashSession.value.expected_cash || 0);
});

const totalTodayRecipes = computed(() =>
    (props.liveCashSessions ?? []).reduce((acc, s) => acc + Number(s.total_amount || 0), 0)
);

// --- 2. Nouvelle écriture (Règlement / Avance / Reliquat par N° d'OR) ---
const orPaymentForm = useForm({
    repair_order_id: '',
    payment_date: new Date().toISOString().slice(0, 10),
    label: 'Avance travaux',
    payment_nature: 'avance',
    amount: 0,
    payment_method: 'especes',
    check_number: '',
    check_bank: '',
});

const selectedPaymentOrder = computed(() =>
    (props.repairOrders ?? []).find((ro) => Number(ro.id) === Number(orPaymentForm.repair_order_id)) ?? null
);

watch(
    () => orPaymentForm.payment_nature,
    (nature) => {
        if (nature === 'paiement_global') {
            orPaymentForm.label = 'Paiement global travaux';
            if (selectedPaymentOrder.value?.remaining_due > 0) {
                orPaymentForm.amount = selectedPaymentOrder.value.remaining_due;
            }
        } else if (nature === 'reliquat') {
            orPaymentForm.label = 'Solde / Reliquat travaux';
            if (selectedPaymentOrder.value?.remaining_due > 0) {
                orPaymentForm.amount = selectedPaymentOrder.value.remaining_due;
            }
        } else {
            orPaymentForm.label = 'Avance travaux';
        }
    }
);

const previewRemainingAfterPayment = computed(() => {
    if (!selectedPaymentOrder.value) return 0;
    return Math.max(0, Number(selectedPaymentOrder.value.remaining_due || 0) - Number(orPaymentForm.amount || 0));
});

function submitOrPayment() {
    orPaymentForm.post('/comptabilite/encaissement-or', {
        preserveScroll: true,
        onSuccess: () => {
            orPaymentForm.reset('repair_order_id', 'amount', 'check_number', 'check_bank');
            orPaymentForm.payment_nature = 'avance';
            orPaymentForm.label = 'Avance travaux';
            orPaymentForm.payment_method = 'especes';
            window.bootstrap?.Modal.getInstance(document.getElementById('modalOrPayment'))?.hide();
        },
    });
}

// --- 3. Avoir facture par N° d'OR ---
const billedOrders = computed(() =>
    (props.repairOrders ?? []).filter((ro) => ro.has_active_invoice)
);

const creditNoteForm = useForm({
    repair_order_id: '',
    credit_note_reason: '',
});

const selectedCreditOrder = computed(() =>
    billedOrders.value.find((ro) => Number(ro.id) === Number(creditNoteForm.repair_order_id)) ?? null
);

function submitCreditNoteByOr() {
    creditNoteForm.post('/comptabilite/avoir-or', {
        preserveScroll: true,
        onSuccess: () => {
            creditNoteForm.reset('repair_order_id', 'credit_note_reason');
            window.bootstrap?.Modal.getInstance(document.getElementById('modalCreditNoteByOr'))?.hide();
        },
    });
}

// --- 4. Balance âgée ---
const agedSearch = ref('');
const filteredAgedBalance = computed(() => {
    const q = agedSearch.value.trim().toLowerCase();
    if (!q) return props.agedCustomerBalance ?? [];
    return (props.agedCustomerBalance ?? []).filter((row) =>
        [row.customer_name, row.billing_code, row.phone].filter(Boolean).join(' ').toLowerCase().includes(q)
    );
});

const totalAgedDebit = computed(() => filteredAgedBalance.value.reduce((a, r) => a + Number(r.total_debit || 0), 0));
const totalAgedCredit = computed(() => filteredAgedBalance.value.reduce((a, r) => a + Number(r.total_credit || 0), 0));
const totalAgedDue = computed(() => filteredAgedBalance.value.reduce((a, r) => a + Number(r.balance_due || 0), 0));

function closeFy(id) {
    askConfirm({
        title: 'Clôturer l\'exercice comptable',
        message: 'Attention : voulez-vous vraiment clôturer cet exercice comptable ? Aucune nouvelle écriture ne pourra plus y être ajoutée.',
        confirmLabel: 'Clôturer définitivement',
        confirmClass: 'btn-danger',
        onConfirm: () => router.post(`/comptabilite/exercices/${id}/cloturer`),
    });
}
</script>

<template>
    <Head title="Comptabilité & Caisse" />
    <TenantLayout>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h4 fw-bold mb-0">Comptabilité &amp; Caisse</h1>
                <p class="text-muted small mb-0">Ouverture/fermeture quotidienne de caisse, encaissements par N° d'OR, balance âgée clients et avoirs</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalOrPayment">
                    <i class="bi bi-cash-coin me-1"></i>Nouvelle écriture
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalCreditNoteByOr">
                    <i class="bi bi-receipt-cutoff me-1"></i>Avoir facture
                </button>
                <a href="/comptabilite/balance-pdf" class="btn btn-outline-dark btn-sm">
                    <i class="bi bi-file-pdf me-1"></i>Balance PDF
                </a>
            </div>
        </div>

        <!-- KPIs synthèse -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="small text-muted">Solde réel des recettes (Aujourd'hui)</div>
                        <div class="h5 fw-bold text-success mb-0">{{ fmt(totalTodayRecipes) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="small text-muted">Total Créances Clients (Balance âgée)</div>
                        <div class="h5 fw-bold text-danger mb-0">{{ fmt(totalAgedDue) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="small text-muted">Produits (Classe 7) · TVA Nette Due</div>
                        <div class="h6 fw-bold mb-0">{{ fmt(incomeStatement?.revenue) }} <span class="text-muted fw-normal">| TVA : {{ fmt(vatSummary?.net_vat_due) }}</span></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Onglets principaux -->
        <ul class="nav nav-tabs mb-4">
            <li class="nav-item">
                <button type="button" class="nav-link fw-semibold" :class="{ active: activeTab === 'caisse' }" @click="activeTab = 'caisse'">
                    <i class="bi bi-safe2 me-1"></i>Caisse quotidienne
                </button>
            </li>
            <li class="nav-item">
                <button type="button" class="nav-link fw-semibold" :class="{ active: activeTab === 'aged_balance' }" @click="activeTab = 'aged_balance'">
                    <i class="bi bi-people me-1"></i>Balance âgée Clients (Débit / Crédit)
                </button>
            </li>
            <li class="nav-item">
                <button type="button" class="nav-link fw-semibold" :class="{ active: activeTab === 'general_balance' }" @click="activeTab = 'general_balance'">
                    <i class="bi bi-journal-bookmark me-1"></i>Balance générale &amp; Exercices
                </button>
            </li>
        </ul>

        <!-- ONGLET 1 : CAISSE QUOTIDIENNE -->
        <div v-if="activeTab === 'caisse'">
            <div class="row g-3 mb-4">
                <div v-for="sess in liveCashSessions" :key="sess.agency_id" class="col-md-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold">{{ sess.agency_name }}</div>
                                <div class="small text-muted">Caisse du {{ sess.closure_date }}</div>
                            </div>
                            <span class="badge" :class="sess.status === 'open' ? 'bg-success' : (sess.status === 'closed' ? 'bg-secondary' : 'bg-warning text-dark')">
                                {{ sess.status === 'open' ? `Ouverte (${sess.opened_at})` : (sess.status === 'closed' ? `Fermée (${sess.closed_at})` : 'Non ouverte') }}
                            </span>
                        </div>
                        <div class="card-body small">
                            <div class="row g-2 mb-3">
                                <div class="col-6">Fond d'ouverture (veille + apports) : <strong>{{ fmt(sess.opening_float) }}</strong></div>
                                <div class="col-6">Recettes Espèces : <strong class="text-success">+{{ fmt(sess.cash_total) }}</strong></div>
                                <div class="col-6">Mobile Money (OM / MoMo) : <strong>{{ fmt(sess.mobile_money_total) }}</strong></div>
                                <div class="col-6">Chèques / Carte : <strong>{{ fmt(sess.card_bank_total) }}</strong></div>
                                <div class="col-6">Virements : <strong>{{ fmt(sess.virement_total) }}</strong></div>
                                <div class="col-6">Dépenses espèces : <strong class="text-danger">-{{ fmt(sess.expenses_cash_total) }}</strong></div>
                            </div>
                            <div v-if="sess.added_funds > 0" class="alert alert-info py-1 px-2 small mb-2">
                                Apport rajouté : <strong>{{ fmt(sess.added_funds) }}</strong>
                                <span v-if="sess.added_funds_origin"> ({{ sess.added_funds_origin }})</span>
                            </div>
                            <div class="p-2 rounded bg-light border d-flex justify-content-between align-items-center mb-3">
                                <span><strong>Solde réel recettes :</strong> {{ fmt(sess.total_amount) }}</span>
                                <span><strong>Espèces en caisse :</strong> <span class="text-primary fw-bold">{{ fmt(sess.expected_cash) }}</span></span>
                            </div>
                            <div v-if="sess.vacation_history?.length" class="alert alert-light border py-1 px-2 small mb-2">
                                <div v-for="vh in sess.vacation_history" :key="`vh-${sess.agency_id}-${vh.vacation}`">
                                    <strong>Vacation {{ vh.vacation }}</strong> ({{ vh.opened_at || '—' }} → {{ vh.closed_at || '—' }}) · Compté : <strong>{{ fmt(vh.counted_cash) }}</strong> · Recettes : {{ fmt(vh.total_amount) }}
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <button v-if="sess.status !== 'closed'" type="button" class="btn btn-outline-primary btn-sm" @click="openOpenCashModal(sess)">
                                    <i class="bi me-1" :class="sess.status === 'open' ? 'bi-plus-circle' : 'bi-unlock'"></i>
                                    {{ sess.status === 'open' ? 'Ajouter un apport' : 'Ouverture de la caisse' }}
                                </button>
                                <button v-if="sess.status !== 'closed'" type="button" class="btn btn-primary btn-sm" @click="openCloseCashModal(sess)">
                                    <i class="bi bi-lock me-1"></i>Fermer la caisse (Z)
                                </button>
                                <template v-else>
                                    <span class="text-muted small">
                                        Clôturée · Compté : <strong>{{ fmt(sess.counted_cash) }}</strong> · Écart : <strong>{{ fmt(sess.cash_discrepancy) }}</strong>
                                    </span>
                                    <button type="button" class="btn btn-outline-success btn-sm" @click="openReopenCashModal(sess)">
                                        <i class="bi bi-unlock me-1"></i>Rouvrir la caisse (Nouvelle vacation)
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Journal des encaissements / écritures validées -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-bold"><i class="bi bi-receipt me-1 text-primary"></i>Encaissements &amp; Mouvements de caisse</div>
                        <div class="small text-muted">Toutes les écritures validées via « Nouvelle écriture » apparaissent immédiatement ici, dans les compteurs caisse et dans la Balance âgée.</div>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalOrPayment">
                        <i class="bi bi-plus-lg me-1"></i>Nouvelle écriture
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0 align-middle small">
                        <thead class="table-light">
                            <tr>
                                <th>Date / Heure</th>
                                <th>Agence</th>
                                <th>N° d'OR / Réf.</th>
                                <th>Client (Compte)</th>
                                <th>Libellé / Nature</th>
                                <th>Mode de paiement</th>
                                <th class="text-end">Montant</th>
                                <th class="text-end">Reçu</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="!recentCashPayments.length">
                                <td colspan="8" class="text-center text-muted py-4">Aucun encaissement enregistré pour le moment.</td>
                            </tr>
                            <tr v-for="p in recentCashPayments" :key="`pay-${p.id}`">
                                <td class="text-nowrap">
                                    {{ p.paid_at }}
                                    <span v-if="p.is_today" class="badge bg-success-subtle text-success ms-1">Aujourd'hui</span>
                                </td>
                                <td>{{ p.agency_name }}</td>
                                <td class="fw-semibold text-primary">{{ p.reference_code }}</td>
                                <td>
                                    <div class="fw-semibold">{{ p.customer_name || '—' }}</div>
                                    <span v-if="p.billing_code" class="badge bg-light text-dark border" style="font-size: 0.7rem;">{{ p.billing_code }}</span>
                                </td>
                                <td>
                                    <div>{{ p.label }}</div>
                                    <span v-if="paymentNatureLabel(p.payment_nature)" class="badge bg-primary-subtle text-primary" style="font-size: 0.7rem;">
                                        {{ paymentNatureLabel(p.payment_nature) }}
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">{{ paymentMethodLabel(p.payment_method) }}</span>
                                    <div v-if="p.payment_method === 'cheque' && (p.check_number || p.check_bank)" class="text-muted mt-1" style="font-size: 0.72rem;">
                                        N° {{ p.check_number }} <span v-if="p.check_bank">· {{ p.check_bank }}</span>
                                    </div>
                                </td>
                                <td class="text-end fw-bold text-success text-nowrap">+{{ fmt(p.amount) }}</td>
                                <td class="text-end">
                                    <a :href="p.receipt_url" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2" title="Télécharger le reçu PDF">
                                        <i class="bi bi-file-earmark-pdf"></i>
                                    </a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="cashClosuresHistory.length" class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold">Historique des fermetures de caisse (Z)</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle small">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Agence</th>
                                <th class="text-end">Fond ouverture</th>
                                <th class="text-end">Recettes totales</th>
                                <th class="text-end">Attendu espèces</th>
                                <th class="text-end">Compté</th>
                                <th class="text-end">Écart</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="h in cashClosuresHistory" :key="h.id">
                                <td>{{ String(h.closure_date).slice(0, 10) }}</td>
                                <td class="fw-semibold">{{ h.agency?.name }}</td>
                                <td class="text-end">{{ fmt(h.opening_float) }}</td>
                                <td class="text-end text-success fw-semibold">{{ fmt(h.total_amount) }}</td>
                                <td class="text-end">{{ fmt(h.expected_cash) }}</td>
                                <td class="text-end fw-bold">{{ fmt(h.counted_cash) }}</td>
                                <td class="text-end" :class="h.cash_discrepancy < 0 ? 'text-danger fw-bold' : 'text-success'">{{ fmt(h.cash_discrepancy) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ONGLET 2 : BALANCE ÂGÉE CLIENTS (DÉBIT / CRÉDIT) -->
        <div v-else-if="activeTab === 'aged_balance'" class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <div class="fw-bold">Balance âgée &amp; Suivi des Comptes Clients</div>
                    <div class="small text-muted">Factures en Débit, Avances &amp; Règlements en Crédit, et Solde restant dû</div>
                </div>
                <input v-model="agedSearch" type="text" class="form-control form-control-sm" style="max-width: 260px;" placeholder="Rechercher client ou code 411-..." />
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0 align-middle small">
                    <thead class="table-light">
                        <tr>
                            <th>Code comptable</th>
                            <th>Client</th>
                            <th class="text-center">Factures</th>
                            <th class="text-end">Débit (Facturé)</th>
                            <th class="text-end">Crédit (Payé / Avances)</th>
                            <th class="text-end">Solde / Reste dû</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!filteredAgedBalance.length">
                            <td colspan="6" class="text-center text-muted py-4">Aucun compte client mouvementé pour le moment.</td>
                        </tr>
                        <tr v-for="row in filteredAgedBalance" :key="`ab-${row.customer_id}`">
                            <td class="fw-bold text-primary">{{ row.billing_code || '—' }}</td>
                            <td>
                                <div class="fw-semibold">{{ row.customer_name }}</div>
                                <div v-if="row.phone" class="text-muted" style="font-size: 0.72rem;">{{ row.phone }}</div>
                            </td>
                            <td class="text-center">{{ row.invoices_count }}</td>
                            <td class="text-end fw-semibold">{{ fmt(row.total_debit) }}</td>
                            <td class="text-end text-success fw-semibold">{{ fmt(row.total_credit) }}</td>
                            <td class="text-end fw-bold" :class="row.balance_due > 0 ? 'text-danger' : 'text-success'">{{ fmt(row.balance_due) }}</td>
                        </tr>
                    </tbody>
                    <tfoot v-if="filteredAgedBalance.length" class="table-light fw-bold">
                        <tr>
                            <td colspan="3">TOTAUX</td>
                            <td class="text-end">{{ fmt(totalAgedDebit) }}</td>
                            <td class="text-end text-success">{{ fmt(totalAgedCredit) }}</td>
                            <td class="text-end text-danger">{{ fmt(totalAgedDue) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- ONGLET 3 : BALANCE GÉNÉRALE & EXERCICES -->
        <div v-else class="row g-4">
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white fw-bold">Balance générale SYSCOHADA</div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle small">
                            <thead class="table-light">
                                <tr><th>Compte</th><th>Intitulé</th><th class="text-end">Débit</th><th class="text-end">Crédit</th></tr>
                            </thead>
                            <tbody>
                                <tr v-for="b in balance" :key="b.code">
                                    <td class="fw-bold">{{ b.code }}</td>
                                    <td>{{ b.name }}</td>
                                    <td class="text-end">{{ fmt(b.debit) }}</td>
                                    <td class="text-end">{{ fmt(b.credit) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white fw-bold">Exercices comptables</div>
                    <div class="card-body">
                        <div v-for="fy in fiscalYears" :key="fy.id" class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <div class="fw-semibold">{{ fy.label }}</div>
                                <span class="badge" :class="fy.status === 'ouvert' ? 'bg-success' : 'bg-secondary'">{{ fy.status }}</span>
                            </div>
                            <button v-if="fy.status === 'ouvert'" type="button" class="btn btn-outline-danger btn-sm" @click="closeFy(fy.id)">Clôturer</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL : NOUVELLE ÉCRITURE (ENCAISSEMENT / AVANCE / RELIQUAT PAR N° D'OR) -->
        <StaticModal id="modalOrPayment" title="Nouvelle écriture — Encaissement / Avance sur OR" size="modal-lg">
            <form @submit.prevent="submitOrPayment">
                <div v-if="Object.keys(orPaymentForm.errors).length" class="alert alert-danger small mb-3">
                    <div v-for="(msg, field) in orPaymentForm.errors" :key="field">{{ msg }}</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Numéro d'OR <span class="text-danger">*</span></label>
                    <RepairOrderAutocomplete
                        v-model="orPaymentForm.repair_order_id"
                        :repair-orders="repairOrders"
                        value-field="id"
                        placeholder="Commencer à saisir le N° d'OR (ex: OR-AG01-...)"
                        :is-invalid="Boolean(orPaymentForm.errors.repair_order_id)"
                        required
                    />
                    <div v-if="orPaymentForm.errors.repair_order_id" class="text-danger small mt-1">{{ orPaymentForm.errors.repair_order_id }}</div>
                </div>

                <!-- Vérification automatique Client + Compte comptable -->
                <div v-if="selectedPaymentOrder" class="alert alert-light border border-primary-subtle small mb-3">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <div><strong>Client :</strong> {{ selectedPaymentOrder.customer?.name }}</div>
                            <div><strong>Compte comptable :</strong> <span class="badge bg-primary">{{ selectedPaymentOrder.customer?.billing_code || 'Non défini' }}</span></div>
                        </div>
                        <div class="col-md-6 text-md-end">
                            <div><strong>Total OR / Facture :</strong> {{ fmt(selectedPaymentOrder.total_ttc) }}</div>
                            <div><strong>Déjà versé :</strong> <span class="text-success">{{ fmt(selectedPaymentOrder.already_paid) }}</span> · <strong>Reste :</strong> <span class="text-danger">{{ fmt(selectedPaymentOrder.remaining_due) }}</span></div>
                        </div>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Date <span class="text-danger">*</span></label>
                        <input v-model="orPaymentForm.payment_date" type="date" class="form-control" required />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Nature du règlement <span class="text-danger">*</span></label>
                        <select v-model="orPaymentForm.payment_nature" class="form-select" required>
                            <option value="avance">Avance</option>
                            <option value="paiement_global">Paiement global</option>
                            <option value="reliquat">Reliquat / Solde</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Mode de paiement <span class="text-danger">*</span></label>
                        <select v-model="orPaymentForm.payment_method" class="form-select" required>
                            <option value="especes">Espèces</option>
                            <option value="orange_money">Orange Money (OM)</option>
                            <option value="mtn_momo">MTN Mobile Money (MoMo)</option>
                            <option value="cheque">Chèque</option>
                            <option value="virement">Virement bancaire</option>
                        </select>
                    </div>
                </div>

                <div v-if="orPaymentForm.payment_method === 'cheque'" class="row g-2 mb-3 p-2 rounded border bg-warning-subtle">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Numéro du chèque <span class="text-danger">*</span></label>
                        <input
                            v-model="orPaymentForm.check_number"
                            type="text"
                            class="form-control form-control-sm"
                            :class="{ 'is-invalid': orPaymentForm.errors.check_number }"
                            placeholder="Ex: CHQ-0098451"
                            required
                        />
                        <div v-if="orPaymentForm.errors.check_number" class="invalid-feedback">{{ orPaymentForm.errors.check_number }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Banque émettrice <span class="text-danger">*</span></label>
                        <input
                            v-model="orPaymentForm.check_bank"
                            type="text"
                            class="form-control form-control-sm"
                            :class="{ 'is-invalid': orPaymentForm.errors.check_bank }"
                            placeholder="Ex: Afriland First Bank / SGC / BICEC"
                            required
                        />
                        <div v-if="orPaymentForm.errors.check_bank" class="invalid-feedback">{{ orPaymentForm.errors.check_bank }}</div>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Libellé de l'opération <span class="text-danger">*</span></label>
                        <input v-model="orPaymentForm.label" type="text" class="form-control" placeholder="Ex: Avance travaux, Paiement travaux, Solde..." required />
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Montant versé (FCFA) <span class="text-danger">*</span></label>
                        <input v-model.number="orPaymentForm.amount" type="number" min="1" class="form-control" required />
                    </div>
                </div>

                <div v-if="selectedPaymentOrder && orPaymentForm.amount > 0" class="small text-end text-muted mb-3">
                    Reliquat estimé après validation : <strong class="text-dark">{{ fmt(previewRemainingAfterPayment) }}</strong>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="orPaymentForm.processing">Valider l'écriture</button>
                </div>
            </form>
        </StaticModal>

        <!-- MODAL : AVOIR FACTURE PAR N° D'OR -->
        <StaticModal id="modalCreditNoteByOr" title="Avoir facture (Service Comptable)">
            <form @submit.prevent="submitCreditNoteByOr">
                <div class="alert alert-warning small mb-3">
                    <i class="bi bi-info-circle me-1"></i>
                    L'émission d'un avoir comptable annule la facture en cours et <strong>remet l'OR en statut « en_cours »</strong> pour correction et refacturation.
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Numéro d'OR facturé <span class="text-danger">*</span></label>
                    <RepairOrderAutocomplete
                        v-model="creditNoteForm.repair_order_id"
                        :repair-orders="billedOrders"
                        value-field="id"
                        placeholder="Rechercher l'OR à annuler par avoir..."
                        :is-invalid="Boolean(creditNoteForm.errors.repair_order_id)"
                        required
                    />
                    <div v-if="creditNoteForm.errors.repair_order_id" class="text-danger small mt-1">{{ creditNoteForm.errors.repair_order_id }}</div>
                    <div v-if="selectedCreditOrder" class="small text-muted mt-1">
                        Facture active : <strong>{{ selectedCreditOrder.active_invoice_number }}</strong> · Client : <strong>{{ selectedCreditOrder.customer?.name }}</strong> ({{ selectedCreditOrder.customer?.billing_code }})
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Justificatif de l'avoir <span class="text-danger">*</span></label>
                    <textarea
                        v-model="creditNoteForm.credit_note_reason"
                        rows="3"
                        class="form-control"
                        :class="{ 'is-invalid': creditNoteForm.errors.credit_note_reason }"
                        placeholder="Motif précis de la demande d'avoir..."
                        required
                        minlength="5"
                    ></textarea>
                    <div v-if="creditNoteForm.errors.credit_note_reason" class="invalid-feedback">{{ creditNoteForm.errors.credit_note_reason }}</div>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-danger px-4" :disabled="creditNoteForm.processing">Émettre l'avoir &amp; Remettre en cours</button>
                </div>
            </form>
        </StaticModal>

        <!-- MODAL : OUVERTURE DE LA CAISSE / APPORT / REOUVERTURE VACATION -->
        <StaticModal id="modalOpenCashAcc" :title="isReopeningClosed ? 'Rouvrir la caisse (Nouvelle vacation / Après-midi)' : (isAddingFundsToOpen ? 'Ajouter un apport en caisse' : 'Ouverture quotidienne de la caisse')">
            <form @submit.prevent="submitOpenCash">
                <div v-if="Object.keys(openCashForm.errors).length" class="alert alert-danger small mb-3">
                    <div v-for="(msg, field) in openCashForm.errors" :key="field">{{ msg }}</div>
                </div>

                <div v-if="isAddingFundsToOpen" class="alert alert-info small mb-3">
                    Fond d'ouverture actuel de <strong>{{ selectedCashSession?.agency_name }}</strong> :
                    <strong>{{ fmt(selectedCashSession?.opening_float) }}</strong>
                </div>

                <div v-if="!isAddingFundsToOpen" class="mb-3">
                    <label class="form-label small fw-semibold">
                        {{ isReopeningClosed ? 'Solde de reprise en caisse (clôture précédente) (FCFA)' : 'Fond de caisse de la veille (FCFA)' }}
                    </label>
                    <input v-model.number="openCashForm.opening_float" type="number" min="0" class="form-control" required />
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">
                            {{ isAddingFundsToOpen ? 'Montant de l\'apport (FCFA)' : 'Rajout / Apport en caisse (FCFA)' }}
                            <span v-if="isAddingFundsToOpen" class="text-danger">*</span>
                        </label>
                        <input
                            v-model.number="openCashForm.added_funds"
                            type="number"
                            :min="isAddingFundsToOpen ? 1 : 0"
                            :required="isAddingFundsToOpen"
                            class="form-control"
                        />
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Origine des fonds ajoutés</label>
                        <input v-model="openCashForm.added_funds_origin" type="text" class="form-control" placeholder="Ex: Retrait banque, Direction..." />
                    </div>
                </div>
                <div class="alert alert-light border small mb-3">
                    {{ isAddingFundsToOpen ? 'Nouveau fond d\'ouverture total' : (isReopeningClosed ? 'Nouveau solde de départ (reprise + apport)' : 'Total fond d\'ouverture') }} :
                    <strong>{{ fmt((openCashForm.opening_float || 0) + (openCashForm.added_funds || 0)) }}</strong>
                </div>
                <div class="mb-3">
                    <label class="form-label small">Notes (optionnel)</label>
                    <input v-model="openCashForm.notes" type="text" class="form-control" />
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="openCashForm.processing">
                        {{ isAddingFundsToOpen ? 'Ajouter l\'apport' : (isReopeningClosed ? 'Rouvrir la caisse' : 'Ouvrir la caisse') }}
                    </button>
                </div>
            </form>
        </StaticModal>

        <!-- MODAL : FERMETURE DE LA CAISSE (Z) -->
        <StaticModal id="modalCloseCashAcc" title="Fermeture de la caisse (Clôture Z)">
            <form v-if="selectedCashSession" @submit.prevent="submitCloseCash">
                <div v-if="Object.keys(closeCashForm.errors).length" class="alert alert-danger small mb-3">
                    <div v-for="(msg, field) in closeCashForm.errors" :key="field">{{ msg }}</div>
                </div>
                <div class="alert alert-light border small mb-3">
                    <div>Fond de la veille + Apports : <strong>{{ fmt(selectedCashSession.opening_float) }}</strong></div>
                    <div>Recettes espèces du jour : <strong class="text-success">+{{ fmt(selectedCashSession.cash_total) }}</strong></div>
                    <div>Sorties / Dépenses espèces : <strong class="text-danger">-{{ fmt(selectedCashSession.expenses_cash_total) }}</strong></div>
                    <div class="border-top pt-1 mt-1"><strong>Solde espèces attendu : {{ fmt(selectedCashSession.expected_cash) }}</strong></div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Solde réel compté en caisse (FCFA) <span class="text-danger">*</span></label>
                    <input v-model.number="closeCashForm.counted_cash" type="number" min="0" class="form-control" required />
                    <div class="small mt-1" :class="closeDiscrepancy < 0 ? 'text-danger fw-bold' : 'text-success'">
                        Écart constaté : {{ fmt(closeDiscrepancy) }}
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small">Observations de clôture</label>
                    <textarea v-model="closeCashForm.notes" rows="2" class="form-control"></textarea>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="closeCashForm.processing">Clôturer la caisse</button>
                </div>
            </form>
        </StaticModal>
    </TenantLayout>
</template>
