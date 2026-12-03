<script setup>
import { Head, Link } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    product: { type: Object, required: true },
    tenant: { type: Object, required: true },
    publicUrl: { type: String, required: true },
});

const qrDataUrl = ref('');
const selectedTheme = ref('navy');
const showPhoto = ref(Boolean(props.product.primary_image));
const showDescription = ref(Boolean(props.product.description));

const themes = {
    navy: {
        label: 'Bleu Nuit',
        headerBg: 'linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%)',
        accent: '#1d4ed8',
        priceBg: 'linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%)',
        priceBorder: '#2563eb',
        qrDark: '#0f172a',
    },
    emerald: {
        label: 'Émeraude',
        headerBg: 'linear-gradient(135deg, #064e3b 0%, #059669 100%)',
        accent: '#059669',
        priceBg: 'linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%)',
        priceBorder: '#10b981',
        qrDark: '#064e3b',
    },
    gold: {
        label: 'Noir & Or',
        headerBg: 'linear-gradient(135deg, #111827 0%, #27272a 100%)',
        accent: '#b45309',
        priceBg: 'linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%)',
        priceBorder: '#d97706',
        qrDark: '#111827',
    },
};

const activeTheme = computed(() => themes[selectedTheme.value] || themes.navy);

async function generateQr() {
    try {
        qrDataUrl.value = await QRCode.toDataURL(props.publicUrl, {
            width: 340,
            margin: 2,
            errorCorrectionLevel: 'M',
            color: {
                dark: activeTheme.value.qrDark,
                light: '#ffffff',
            },
        });
    } catch {
        qrDataUrl.value = '';
    }
}

onMounted(() => {
    generateQr();
});

function selectTheme(key) {
    selectedTheme.value = key;
    generateQr();
}

function printSheet() {
    window.print();
}

function downloadQrPng() {
    if (!qrDataUrl.value) return;
    const a = document.createElement('a');
    a.href = qrDataUrl.value;
    a.download = `qr-${props.product.slug || props.product.id}.png`;
    a.click();
}

function fmt(n) {
    return new Intl.NumberFormat('fr-FR').format(n ?? 0);
}

const specs = computed(() => props.product.vehicle_specs || {});

const specCards = computed(() => [
    {
        icon: 'bi-calendar3',
        label: 'Année',
        value: specs.value.year || props.product.vehicle_year_from || '—',
    },
    {
        icon: 'bi-speedometer2',
        label: 'Kilométrage',
        value: specs.value.mileage !== undefined && specs.value.mileage !== null && specs.value.mileage !== ''
            ? `${fmt(specs.value.mileage)} km`
            : '—',
    },
    {
        icon: 'bi-gear-wide-connected',
        label: 'Boîte de vitesses',
        value: specs.value.transmission ? String(specs.value.transmission) : '—',
        capitalize: true,
    },
    {
        icon: 'bi-fuel-pump-fill',
        label: 'Carburant',
        value: specs.value.fuel ? String(specs.value.fuel) : '—',
        capitalize: true,
    },
    {
        icon: 'bi-palette-fill',
        label: 'Couleur / Portes',
        value: [specs.value.color || null, specs.value.doors ? `${specs.value.doors} portes` : null].filter(Boolean).join(' · ') || '—',
    },
    {
        icon: 'bi-geo-alt-fill',
        label: 'Ville',
        value: specs.value.city || props.tenant.city || '—',
    },
]);

const shortUrl = computed(() => props.publicUrl.replace(/^https?:\/\//, ''));
</script>

<template>
    <Head :title="`Fiche Pare-brise — ${product.title}`" />

    <div class="windshield-page min-vh-100 pb-5">
        <!-- Barre d'outils Studio d'impression (masquée à l'impression) -->
        <div class="no-print sticky-top bg-dark text-white border-bottom border-secondary shadow-sm py-2 px-3">
            <div class="container-lg d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <Link href="/marketplace-gestion/produits" class="btn btn-outline-light btn-sm">
                        <i class="bi bi-arrow-left me-1"></i>Retour
                    </Link>
                    <span class="fw-semibold small d-none d-md-inline">
                        <i class="bi bi-file-earmark-richtext text-warning me-1"></i>Studio Fiche Pare-brise A4
                    </span>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <!-- Sélecteur de thème -->
                    <div class="btn-group btn-group-sm" role="group" aria-label="Thème couleur">
                        <button
                            v-for="(t, key) in themes"
                            :key="key"
                            type="button"
                            class="btn"
                            :class="selectedTheme === key ? 'btn-warning text-dark fw-semibold' : 'btn-outline-light'"
                            @click="selectTheme(key)"
                        >
                            {{ t.label }}
                        </button>
                    </div>

                    <button
                        v-if="product.primary_image"
                        type="button"
                        class="btn btn-sm"
                        :class="showPhoto ? 'btn-info text-dark fw-semibold' : 'btn-outline-light'"
                        @click="showPhoto = !showPhoto"
                    >
                        <i class="bi bi-image me-1"></i>Photo
                    </button>

                    <button type="button" class="btn btn-outline-light btn-sm" :disabled="!qrDataUrl" @click="downloadQrPng">
                        <i class="bi bi-download me-1"></i>QR PNG
                    </button>

                    <button type="button" class="btn btn-success btn-sm fw-bold px-3 shadow-sm" @click="printSheet">
                        <i class="bi bi-printer-fill me-1"></i>Imprimer / PDF
                    </button>
                </div>
            </div>
        </div>

        <!-- Feuille A4 Showroom -->
        <div class="sheet-wrapper px-2 px-md-3 pt-4">
            <div class="sheet-a4 bg-white mx-auto">
                <!-- En-tête Premium -->
                <div class="sheet-header text-white p-4" :style="{ background: activeTheme.headerBg }">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <span class="badge bg-warning text-dark fw-bold px-3 py-2 text-uppercase" style="letter-spacing: 0.06em;">
                                    <i class="bi bi-car-front-fill me-1"></i>À VENDRE · {{ product.condition || 'Occasion' }}
                                </span>
                                <span v-if="tenant.is_verified_pro" class="badge bg-success text-white px-2 py-2">
                                    <i class="bi bi-patch-check-fill me-1"></i>Pro Vérifié
                                </span>
                            </div>
                            <h1 class="display-6 fw-bold mb-1 lh-sm">{{ product.title }}</h1>
                            <div class="text-white-50 fw-medium">
                                <i class="bi bi-shop me-1"></i>{{ tenant.name }}
                                <span v-if="tenant.city"> · {{ tenant.city }}</span>
                            </div>
                        </div>
                        <div class="text-end flex-shrink-0">
                            <div class="bg-white rounded-3 px-3 py-2 shadow-sm d-inline-block">
                                <div class="fw-bold fs-5 text-dark lh-1">Mboa<span class="text-success">Car</span></div>
                                <div class="text-muted" style="font-size: 0.68rem;">mboacar.com</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-4">
                    <!-- Photo principale (optionnelle) -->
                    <div v-if="showPhoto && product.primary_image" class="position-relative rounded-4 overflow-hidden mb-3 border shadow-sm" style="height: 220px; background: #0f172a;">
                        <img :src="product.primary_image" :alt="product.title" class="w-100 h-100" style="object-fit: cover;" />
                        <div class="position-absolute bottom-0 start-0 end-0 p-2 d-flex flex-wrap gap-2" style="background: linear-gradient(transparent, rgba(15,23,42,0.8));">
                            <span v-if="specs.negotiable" class="badge bg-success px-3 py-2">
                                <i class="bi bi-tag-fill me-1"></i>Prix négociable
                            </span>
                            <span v-if="specs.papers_ok" class="badge bg-primary px-3 py-2">
                                <i class="bi bi-file-earmark-check-fill me-1"></i>Papiers en règle
                            </span>
                            <span v-if="specs.vin" class="badge bg-dark border border-light px-3 py-2">
                                <i class="bi bi-shield-check text-info me-1"></i>Historique MboaCar Check
                            </span>
                        </div>
                    </div>

                    <!-- Bandeau Prix XXL (lisible à 3 mètres derrière un pare-brise) -->
                    <div
                        class="rounded-4 p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-3"
                        :style="{ background: activeTheme.priceBg, border: `2px solid ${activeTheme.priceBorder}` }"
                    >
                        <div>
                            <div class="text-uppercase fw-bold small" :style="{ color: activeTheme.accent, letterSpacing: '0.08em' }">
                                Prix de vente
                            </div>
                            <div class="fw-bolder text-dark lh-1 mt-1" style="font-size: 2.65rem;">
                                {{ fmt(product.price) }} <span class="fs-4 fw-bold text-secondary">FCFA</span>
                            </div>
                        </div>
                        <div v-if="!showPhoto || !product.primary_image" class="d-flex flex-column align-items-end gap-2">
                            <span v-if="specs.negotiable" class="badge bg-success fs-6 px-3 py-2">
                                <i class="bi bi-tag-fill me-1"></i>Prix négociable
                            </span>
                            <span v-if="specs.papers_ok" class="badge bg-primary fs-6 px-3 py-2">
                                <i class="bi bi-file-earmark-check-fill me-1"></i>Papiers en règle
                            </span>
                        </div>
                    </div>

                    <!-- Grille 6 caractéristiques clés -->
                    <div class="row g-2 mb-3">
                        <div v-for="card in specCards" :key="card.label" class="col-4">
                            <div class="spec-tile h-100 p-3 rounded-3 border bg-light">
                                <div class="d-flex align-items-center gap-1 text-muted small mb-1">
                                    <i class="bi" :class="card.icon" :style="{ color: activeTheme.accent }"></i>
                                    <span>{{ card.label }}</span>
                                </div>
                                <div class="fs-6 fw-bold text-dark" :class="card.capitalize ? 'text-capitalize' : ''">
                                    {{ card.value }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Description courte -->
                    <div v-if="showDescription && product.description" class="p-3 rounded-3 bg-light border mb-3">
                        <div class="text-uppercase fw-bold text-muted mb-1" style="font-size: 0.72rem; letter-spacing: 0.06em;">
                            Points forts &amp; description
                        </div>
                        <p class="mb-0 small text-dark" style="line-height: 1.5;">
                            {{ product.description.length > 280 ? product.description.slice(0, 280) + '…' : product.description }}
                        </p>
                    </div>

                    <!-- Pied de fiche : Contact vendeur + QR Code Haute Définition -->
                    <div class="rounded-4 p-3 p-md-4 border-2 border" style="background: #f8fafc; border-color: #cbd5e1 !important;">
                        <div class="row g-3 align-items-center">
                            <div class="col-7">
                                <span class="badge bg-success-subtle text-success border border-success-subtle mb-2 px-2 py-1">
                                    <i class="bi bi-whatsapp me-1"></i>Contact direct vendeur
                                </span>
                                <h2 class="h5 fw-bold text-dark mb-1">Intéressé(e) par ce véhicule ?</h2>
                                <p class="text-muted small mb-3">
                                    Scannez le QR Code avec l'appareil photo de votre téléphone pour voir toutes les photos, contacter le vendeur sur WhatsApp ou réserver un essai.
                                </p>
                                <div class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-3 bg-white border shadow-sm mb-2">
                                    <i class="bi bi-telephone-fill fs-5" :style="{ color: activeTheme.accent }"></i>
                                    <span class="fs-4 fw-bold text-dark">{{ tenant.phone || 'Voir sur MboaCar' }}</span>
                                </div>
                                <div class="small text-muted">
                                    <strong>{{ tenant.name }}</strong>
                                    <span v-if="tenant.address"> · {{ tenant.address }}</span>
                                    <span v-else-if="tenant.city"> · {{ tenant.city }}</span>
                                </div>
                                <div v-if="specs.vin" class="small text-success fw-semibold mt-1">
                                    <i class="bi bi-shield-check me-1"></i>VIN vérifiable : <span class="font-monospace">{{ specs.vin }}</span>
                                </div>
                            </div>

                            <div class="col-5 text-center">
                                <div class="qr-frame d-inline-block p-2 bg-white rounded-4 shadow-sm position-relative">
                                    <img
                                        v-if="qrDataUrl"
                                        :src="qrDataUrl"
                                        :alt="`QR Code ${product.title}`"
                                        class="d-block"
                                        style="width: 186px; height: 186px;"
                                    />
                                    <div v-else class="d-flex align-items-center justify-content-center text-muted" style="width: 186px; height: 186px;">
                                        <span class="spinner-border spinner-border-sm me-2"></span>QR…
                                    </div>
                                </div>
                                <div class="fw-bold small text-dark mt-2">
                                    <i class="bi bi-qr-code-scan me-1" :style="{ color: activeTheme.accent }"></i>SCANNEZ-MOI
                                </div>
                                <div class="text-muted text-truncate mx-auto" style="font-size: 0.68rem; max-width: 220px;">
                                    {{ shortUrl }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.windshield-page {
    background: #e2e8f0;
}
.sheet-a4 {
    max-width: 794px;
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 20px 50px rgba(15, 23, 42, 0.18);
    border: 2px solid #0f172a;
}
.qr-frame {
    border: 2px solid #0f172a;
}
@media print {
    @page {
        size: A4 portrait;
        margin: 8mm;
    }
    .no-print {
        display: none !important;
    }
    .windshield-page {
        background: #ffffff !important;
        padding: 0 !important;
        min-height: auto !important;
    }
    .sheet-wrapper {
        padding: 0 !important;
    }
    .sheet-a4 {
        max-width: 100% !important;
        box-shadow: none !important;
        border-radius: 10px !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
</style>
