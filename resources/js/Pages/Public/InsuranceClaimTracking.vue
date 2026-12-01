<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    claim: { type: Object, required: true },
    pdfUrl: { type: String, default: '' },
});

const refreshing = ref(false);
const lastSyncTime = ref(new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', second: '2-digit' }));

function manualRefresh() {
    if (refreshing.value) return;
    refreshing.value = true;
    router.reload({
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            lastSyncTime.value = new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        },
        onFinish: () => {
            refreshing.value = false;
        },
    });
}

const steps = [
    { key: 'declare', label: 'Déclaré', icon: 'bi-file-earmark-text' },
    { key: 'expertise', label: 'Expertise', icon: 'bi-search' },
    { key: 'accord_prise_en_charge', label: 'Prise en charge', icon: 'bi-shield-check' },
    { key: 'en_reparation', label: 'En réparation', icon: 'bi-wrench-adjustable' },
    { key: 'cloture', label: 'Clôturé', icon: 'bi-check-circle-fill' },
];

const isRefused = computed(() => props.claim?.status === 'refuse');

const currentStepIndex = computed(() => {
    const idx = steps.findIndex((s) => s.key === props.claim?.status);
    return idx === -1 ? 0 : idx;
});

function statusLabel(status) {
    const map = {
        declare: 'Sinistre déclaré',
        expertise: 'En cours d\'expertise',
        accord_prise_en_charge: 'Prise en charge accordée',
        en_reparation: 'Véhicule en réparation',
        cloture: 'Dossier clôturé',
        refuse: 'Prise en charge refusée',
    };
    return map[status] || status;
}

function fmt(n) {
    return new Intl.NumberFormat('fr-FR').format(n ?? 0);
}
</script>

<template>
    <Head :title="`Suivi Sinistre ${claim.claim_number}`" />
    <div class="min-vh-100 bg-light py-4">
        <div class="container" style="max-width: 860px;">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <Link href="/" class="text-decoration-none d-inline-flex align-items-center gap-2">
                    <img src="/assets/images/logo.png" alt="MboaCar" class="bg-white rounded-3 px-2 py-1 shadow-sm" style="height: 36px; width: auto; object-fit: contain;" />
                </Link>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button
                        type="button"
                        class="btn btn-outline-success btn-sm rounded-pill px-3"
                        :disabled="refreshing"
                        @click="manualRefresh"
                    >
                        <span v-if="refreshing" class="spinner-border spinner-border-sm me-1"></span>
                        <i v-else class="bi bi-arrow-clockwise me-1"></i>Actualiser ({{ lastSyncTime }})
                    </button>
                    <Link href="/mon-espace-client" class="btn btn-outline-dark btn-sm">
                        <i class="bi bi-person-circle me-1"></i>Mon Espace Client
                    </Link>
                    <a v-if="pdfUrl" :href="pdfUrl" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-file-earmark-pdf me-1"></i>Télécharger PDF
                    </a>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
                        <div>
                            <span class="badge bg-success bg-opacity-10 text-success mb-2">
                                <i class="bi bi-shield-check me-1"></i>Suivi sinistre assurance en direct
                            </span>
                            <h1 class="h4 fw-bold mb-1">
                                Dossier {{ claim.claim_number }}
                            </h1>
                            <div class="text-muted small">
                                <span v-if="claim.vehicle">{{ claim.vehicle.license_plate }} · {{ claim.vehicle.brand }} {{ claim.vehicle.model }}</span>
                                <span v-if="claim.incident_date"> · Incident du {{ claim.incident_date }}</span>
                            </div>
                        </div>
                        <span
                            class="badge fs-6 px-3 py-2"
                            :class="isRefused ? 'bg-danger' : (claim.status === 'cloture' ? 'bg-success' : 'bg-primary')"
                        >
                            {{ statusLabel(claim.status) }}
                        </span>
                    </div>

                    <!-- Frise chronologique -->
                    <div v-if="isRefused" class="alert alert-danger border-0 mb-4">
                        <i class="bi bi-x-circle-fill me-2"></i>
                        <strong>Prise en charge refusée :</strong>
                        Veuillez contacter votre assureur pour plus de détails sur ce dossier.
                    </div>
                    <div v-else class="row g-2 mb-4">
                        <div v-for="(step, idx) in steps" :key="step.key" class="col">
                            <div
                                class="p-2 rounded-3 text-center border h-100"
                                :class="
                                    idx < currentStepIndex
                                        ? 'bg-success-subtle border-success text-success'
                                        : idx === currentStepIndex
                                            ? 'bg-primary text-white border-primary shadow-sm'
                                            : 'bg-light text-muted border-light-subtle'
                                "
                            >
                                <i class="bi d-block fs-5 mb-1" :class="step.icon"></i>
                                <div class="fw-semibold" style="font-size: 0.78rem;">{{ step.label }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Détails financiers & intervenants -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="text-muted small">Montant estimé</div>
                                <div class="h5 fw-bold mb-0">{{ fmt(claim.estimated_amount) }} FCFA</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded-3 bg-success-subtle border border-success-subtle h-100">
                                <div class="text-success small">Prise en charge approuvée</div>
                                <div class="h5 fw-bold text-success mb-0">
                                    {{ fmt(claim.approved_amount) }} FCFA
                                    <span v-if="claim.insurance_share_percent" class="small fw-normal">({{ claim.insurance_share_percent }}%)</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded-3 bg-warning-subtle border border-warning-subtle h-100">
                                <div class="text-warning-emphasis small">Franchise client</div>
                                <div class="h5 fw-bold text-dark mb-0">{{ fmt(claim.client_deductible_amount) }} FCFA</div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 small">
                        <div class="col-md-6">
                            <div class="p-3 rounded-3 border bg-white h-100">
                                <div class="fw-bold mb-2"><i class="bi bi-building-check text-success me-1"></i>Assurance &amp; Police</div>
                                <div><strong>Assureur :</strong> {{ claim.insurer_name || '—' }}</div>
                                <div><strong>Police N° :</strong> {{ claim.policy_number || '—' }}</div>
                                <div v-if="claim.expert_name"><strong>Expert :</strong> {{ claim.expert_name }}</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 rounded-3 border bg-white h-100">
                                <div class="fw-bold mb-2"><i class="bi bi-wrench-adjustable text-primary me-1"></i>Garage partenaire</div>
                                <div><strong>Atelier :</strong> {{ claim.garage_name || 'En attente d\'affectation' }}</div>
                                <div v-if="claim.repair_order_number"><strong>Ordre de réparation :</strong> {{ claim.repair_order_number }}</div>
                                <div v-if="claim.repair_order_tracking_url" class="mt-2">
                                    <a :href="claim.repair_order_tracking_url" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-broadcast me-1"></i>Suivre la réparation en direct
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="claim.description || claim.expert_notes" class="mt-3 p-3 rounded-3 bg-light border small">
                        <div v-if="claim.description" class="mb-2">
                            <strong>Description du sinistre :</strong> {{ claim.description }}
                        </div>
                        <div v-if="claim.expert_notes">
                            <strong>Observations de l'expert :</strong> {{ claim.expert_notes }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
