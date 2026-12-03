<script setup>
import { Head, Link } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    tenant: { type: Object, required: true },
    publicUrl: { type: String, required: true },
});

const qrDataUrl = ref('');

onMounted(async () => {
    try {
        qrDataUrl.value = await QRCode.toDataURL(props.publicUrl, {
            width: 380,
            margin: 2,
            errorCorrectionLevel: 'M',
            color: { dark: '#0f172a', light: '#ffffff' },
        });
    } catch {
        qrDataUrl.value = '';
    }
});

function printPoster() {
    window.print();
}

function downloadQrPng() {
    if (!qrDataUrl.value) return;
    const a = document.createElement('a');
    a.href = qrDataUrl.value;
    a.download = `qr-garage-${props.tenant.slug}.png`;
    a.click();
}

const shortUrl = computed(() => props.publicUrl.replace(/^https?:\/\//, ''));
</script>

<template>
    <Head :title="`Affiche QR Code — ${tenant.name}`" />

    <div class="poster-page min-vh-100 pb-5">
        <div class="no-print sticky-top bg-dark text-white border-bottom border-secondary shadow-sm py-2 px-3">
            <div class="container-lg d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <Link href="/parametres-espace" class="btn btn-outline-light btn-sm">
                        <i class="bi bi-arrow-left me-1"></i>Retour
                    </Link>
                    <span class="fw-semibold small d-none d-md-inline">
                        <i class="bi bi-qr-code-scan text-warning me-1"></i>Affiche Comptoir QR Code A4
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-light btn-sm" :disabled="!qrDataUrl" @click="downloadQrPng">
                        <i class="bi bi-download me-1"></i>QR PNG
                    </button>
                    <button type="button" class="btn btn-success btn-sm fw-bold px-3" @click="printPoster">
                        <i class="bi bi-printer-fill me-1"></i>Imprimer / PDF
                    </button>
                </div>
            </div>
        </div>

        <div class="poster-wrapper px-2 px-md-3 pt-4">
            <div class="poster-a4 bg-white mx-auto">
                <div class="poster-header text-white text-center p-4 p-md-5">
                    <div class="badge bg-warning text-dark px-3 py-2 mb-3 fw-bold fs-6">
                        <i class="bi bi-qr-code-scan me-1"></i>SCANNEZ AVEC VOTRE TÉLÉPHONE
                    </div>
                    <h1 class="display-5 fw-bold mb-2">{{ tenant.name }}</h1>
                    <div class="fs-5 text-white-50">
                        {{ tenant.formatted_location || tenant.city || 'Établissement partenaire MboaCar' }}
                    </div>
                </div>

                <div class="p-4 p-md-5 text-center">
                    <div class="p-3 border border-2 border-dark rounded-4 d-inline-block bg-white shadow-sm mb-4">
                        <img
                            v-if="qrDataUrl"
                            :src="qrDataUrl"
                            :alt="`QR Code ${tenant.name}`"
                            class="d-block"
                            style="width: 260px; height: 260px;"
                        />
                        <div v-else class="d-flex align-items-center justify-content-center text-muted" style="width: 260px; height: 260px;">
                            <span class="spinner-border spinner-border-sm me-2"></span>QR…
                        </div>
                    </div>

                    <h2 class="h4 fw-bold text-dark mb-4">Prenez rendez-vous en ligne en 30 secondes</h2>

                    <div class="row g-3 text-start mb-4">
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <i class="bi bi-calendar-check-fill text-primary fs-4 d-block mb-1"></i>
                                <div class="fw-bold">Rendez-vous sans attente</div>
                                <div class="small text-muted">Choisissez vos prestations et votre créneau.</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <i class="bi bi-shop text-success fs-4 d-block mb-1"></i>
                                <div class="fw-bold">Pièces &amp; Voitures en vente</div>
                                <div class="small text-muted">Consultez notre catalogue disponible.</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <i class="bi bi-star-fill text-warning fs-4 d-block mb-1"></i>
                                <div class="fw-bold">Avis clients vérifiés</div>
                                <div class="small text-muted">Partagez votre satisfaction en 1 clic.</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <i class="bi bi-telephone-fill text-dark fs-4 d-block mb-1"></i>
                                <div class="fw-bold">Contact direct</div>
                                <div class="small text-muted">{{ tenant.phone || 'Voir sur notre vitrine' }}</div>
                            </div>
                        </div>
                    </div>

                    <div class="pt-3 border-top d-flex justify-content-between align-items-center small text-muted">
                        <strong class="text-dark">{{ shortUrl }}</strong>
                        <span>Propulsé par <strong class="text-dark">Mboa<span class="text-success">Car</span></strong></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.poster-page {
    background: #e2e8f0;
}
.poster-a4 {
    max-width: 760px;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 20px 50px rgba(15, 23, 42, 0.18);
    border: 3px solid #0f172a;
}
.poster-header {
    background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 100%);
}
@media print {
    @page {
        size: A4 portrait;
        margin: 8mm;
    }
    .no-print {
        display: none !important;
    }
    .poster-page {
        background: #ffffff !important;
        padding: 0 !important;
        min-height: auto !important;
    }
    .poster-wrapper {
        padding: 0 !important;
    }
    .poster-a4 {
        max-width: 100% !important;
        box-shadow: none !important;
        border-radius: 10px !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
</style>
