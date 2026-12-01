<script setup>
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { useLightbox } from '@/composables/useLightbox';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    openRequests: { type: Array, default: () => [] },
    myMissions: { type: Array, default: () => [] },
    tenantLocation: Object,
});

const { openLightbox } = useLightbox();

const liveOpenRequests = ref([...props.openRequests]);
const liveMyMissions = ref([...props.myMissions]);
const newlyAcceptedBanner = ref('');
const newSosAlertBanner = ref('');
const lastSyncedLabel = ref('En direct');
const soundEnabled = ref(true);

// Partage GPS en direct du dépanneur (façon Uber)
const sharingMissionId = ref(null);
const gpsShareStatus = ref('');
let gpsWatchId = null;
let lastGpsSentTs = 0;

watch(() => props.openRequests, (val) => { liveOpenRequests.value = [...(val || [])]; });
watch(() => props.myMissions, (val) => { liveMyMissions.value = [...(val || [])]; });

function playSosChime(urgent = false) {
    if (!soundEnabled.value || typeof window === 'undefined') return;
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return;
        const ctx = new AudioCtx();
        const notes = urgent ? [880, 1174.66, 880] : [659.25, 880];
        notes.forEach((freq, idx) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.14, ctx.currentTime + idx * 0.16);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + idx * 0.16 + 0.25);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(ctx.currentTime + idx * 0.16);
            osc.stop(ctx.currentTime + idx * 0.16 + 0.26);
        });
    } catch {
        // Non bloquant si le navigateur bloque l'autoplay audio
    }
}

let feedTimer = null;
let feedAbort = null;

async function pollSosFeed() {
    if (typeof document !== 'undefined' && document.hidden) return;
    try {
        if (feedAbort) feedAbort.abort();
        feedAbort = new AbortController();
        const resp = await fetch('/depannage-sos/feed', {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: feedAbort.signal,
        });
        if (!resp.ok) return;
        const data = await resp.json();
        if (!data?.ok) return;

        const prevOpenIds = new Set(liveOpenRequests.value.map((r) => r.id));
        const nextOpen = data.openRequests || [];
        const newAlert = nextOpen.find((r) => !prevOpenIds.has(r.id));
        if (newAlert) {
            newSosAlertBanner.value = `Nouvelle alerte SOS (${newAlert.breakdown_type}) — ${newAlert.driver_name}${newAlert.distance_km !== null ? ` à ${newAlert.distance_km} km` : ''} !`;
            playSosChime(true);
        }

        const prevMissionIds = new Set(liveMyMissions.value.map((m) => m.id));
        const nextMissions = data.myMissions || [];
        const newlyAccepted = nextMissions.find((m) => !prevMissionIds.has(m.id));
        if (newlyAccepted) {
            newlyAcceptedBanner.value = `Devis accepté par ${newlyAccepted.driver_name} (${newlyAccepted.driver_phone}) — ${fmt(newlyAccepted.accepted_price)} !`;
            playSosChime(false);
        }

        liveOpenRequests.value = nextOpen;
        liveMyMissions.value = nextMissions;
        const now = new Date();
        lastSyncedLabel.value = `Synchro ${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}:${String(now.getSeconds()).padStart(2, '0')}`;
    } catch {
        // Silencieux : ne bloque jamais l'utilisateur
    }
}

function stopLiveGpsShare() {
    if (gpsWatchId !== null && typeof navigator !== 'undefined' && navigator.geolocation) {
        navigator.geolocation.clearWatch(gpsWatchId);
    }
    gpsWatchId = null;
    sharingMissionId.value = null;
    gpsShareStatus.value = '';
}

function toggleLiveGpsShare(mission) {
    if (sharingMissionId.value === mission.id) {
        stopLiveGpsShare();
        return;
    }
    if (typeof navigator === 'undefined' || !navigator.geolocation) {
        gpsShareStatus.value = 'Géolocalisation non supportée sur cet appareil.';
        return;
    }

    stopLiveGpsShare();
    sharingMissionId.value = mission.id;
    gpsShareStatus.value = 'Acquisition GPS en cours...';
    lastGpsSentTs = 0;

    const sendCoords = async (lat, lon) => {
        const now = Date.now();
        if (now - lastGpsSentTs < 8000) return;
        lastGpsSentTs = now;
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(`/depannage-sos/${mission.id}/position`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ latitude: lat, longitude: lon }),
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data?.ok) {
                gpsShareStatus.value = `Position transmise à ${data.updated_at || 'l\'instant'}`;
            }
        } catch {
            gpsShareStatus.value = 'Erreur réseau lors de l\'envoi GPS.';
        }
    };

    gpsWatchId = navigator.geolocation.watchPosition(
        (pos) => {
            sendCoords(pos.coords.latitude, pos.coords.longitude);
        },
        () => {
            gpsShareStatus.value = 'Autorisez l\'accès GPS dans votre navigateur.';
        },
        { enableHighAccuracy: true, maximumAge: 5000, timeout: 15000 }
    );
}

const refreshingFeed = ref(false);

async function manualRefreshSos() {
    refreshingFeed.value = true;
    try {
        await pollSosFeed();
    } finally {
        refreshingFeed.value = false;
    }
}

onBeforeUnmount(() => {
    if (feedTimer) clearInterval(feedTimer);
    if (feedAbort) feedAbort.abort();
    stopLiveGpsShare();
});

const offeringReq = ref(null);
const offerForm = useForm({
    price: 15000,
    eta_minutes: 25,
    message: 'Dépanneuse prête à partir immédiatement.',
});

function startOffer(req) {
    offeringReq.value = req;
    offerForm.price = req.my_offer?.price ?? 15000;
    offerForm.eta_minutes = req.my_offer?.eta_minutes ?? 25;
    offerForm.message = req.my_offer?.message ?? 'Dépanneuse prête à partir immédiatement.';
}

function submitOffer() {
    if (!offeringReq.value) return;
    offerForm.post(`/depannage-sos/${offeringReq.value.id}/offre`, {
        preserveScroll: true,
        onSuccess: () => {
            offeringReq.value = null;
            pollSosFeed();
        },
    });
}

function setMissionStatus(id, status) {
    if (status === 'resolved' && sharingMissionId.value === id) {
        stopLiveGpsShare();
    }
    router.patch(`/depannage-sos/${id}/statut`, { status }, {
        preserveScroll: true,
        onSuccess: () => pollSosFeed(),
    });
}

function convertToRepairOrder(id) {
    router.post(`/depannage-sos/${id}/convertir-or`);
}

function googleMapsDirectionsUrl(lat, lon) {
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(`${lat},${lon}`)}`;
}

function fmt(n) {
    return new Intl.NumberFormat('fr-FR').format(n ?? 0) + ' FCFA';
}
</script>

<template>
    <Head title="SOS Dépannage Géolocalisé" />
    <TenantLayout>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h4 fw-bold mb-0"><i class="bi bi-geo-alt-fill text-primary me-2"></i>SOS Dépannage &amp; Remorquage</h1>
                <p class="text-muted small mb-0">
                    Alertes en direct autour de votre atelier ({{ tenantLocation?.formatted_location || 'Localisation à configurer dans Paramètres' }} — rayon {{ tenantLocation?.sos_radius_km }} km)
                </p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button
                    type="button"
                    class="btn btn-sm rounded-pill px-3"
                    :class="soundEnabled ? 'btn-outline-success' : 'btn-outline-secondary'"
                    title="Activer ou couper l'alerte sonore"
                    @click="soundEnabled = !soundEnabled"
                >
                    <i class="bi me-1" :class="soundEnabled ? 'bi-volume-up-fill' : 'bi-volume-mute-fill'"></i>
                    {{ soundEnabled ? 'Son actif' : 'Son coupé' }}
                </button>
                <button
                    type="button"
                    class="btn btn-outline-success btn-sm rounded-pill px-3"
                    :disabled="refreshingFeed"
                    @click="manualRefreshSos"
                >
                    <span v-if="refreshingFeed" class="spinner-border spinner-border-sm me-1"></span>
                    <i v-else class="bi bi-arrow-clockwise me-1"></i>Actualiser
                </button>
                <a href="/sos-depannage" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Page publique SOS
                </a>
            </div>
        </div>

        <div v-if="newSosAlertBanner" class="alert alert-warning border-0 shadow-sm rounded-4 d-flex justify-content-between align-items-center mb-3">
            <div>
                <i class="bi bi-bell-fill me-2 text-danger"></i>
                <strong>Urgence SOS :</strong> {{ newSosAlertBanner }}
            </div>
            <button type="button" class="btn-close btn-sm" @click="newSosAlertBanner = ''"></button>
        </div>

        <div v-if="newlyAcceptedBanner" class="alert alert-success border-0 shadow-sm rounded-4 d-flex justify-content-between align-items-center mb-4">
            <div>
                <i class="bi bi-check-circle-fill me-2"></i>
                <strong>Nouvelle mission confirmée automatiquement :</strong> {{ newlyAcceptedBanner }}
            </div>
            <button type="button" class="btn-close btn-sm" @click="newlyAcceptedBanner = ''"></button>
        </div>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-broadcast text-primary me-2"></i>Alertes SOS en attente ({{ liveOpenRequests.length }})</span>
                        <span class="small fw-normal text-muted">Mise à jour auto</span>
                    </div>
                    <div class="list-group list-group-flush">
                        <div v-if="!liveOpenRequests.length" class="p-4 text-center text-muted small">
                            Aucune panne SOS signalée dans votre zone pour le moment.
                        </div>
                        <div v-for="req in liveOpenRequests" :key="req.id" class="list-group-item p-3">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="flex-grow-1">
                                    <span class="badge bg-primary me-1">{{ req.breakdown_type }}</span>
                                    <span v-if="req.distance_km !== null" class="badge bg-success-subtle text-success">{{ req.distance_km }} km</span>
                                    <span class="small text-muted ms-1">{{ req.created_at }}</span>
                                    <div class="fw-bold mt-1">{{ req.driver_name }} — {{ req.driver_phone }}</div>
                                    <div class="small text-muted">{{ req.vehicle_info || 'Véhicule non précisé' }} • {{ req.location_label }}</div>
                                    <p v-if="req.description" class="small mt-1 mb-0">{{ req.description }}</p>

                                    <!-- Photos de la panne -->
                                    <div v-if="req.photo_urls?.length" class="d-flex flex-wrap gap-2 mt-2">
                                        <img
                                            v-for="(pUrl, pIdx) in req.photo_urls"
                                            :key="pUrl"
                                            :src="pUrl"
                                            alt="Photo panne SOS"
                                            class="rounded border"
                                            style="width: 58px; height: 58px; object-fit: cover; cursor: zoom-in;"
                                            title="Cliquer pour agrandir"
                                            @click="openLightbox(req.photo_urls, pIdx, `Panne ${req.breakdown_type} — ${req.driver_name}`)"
                                        />
                                    </div>

                                    <div v-if="req.my_offer" class="small text-primary fw-semibold mt-1">
                                        <i class="bi bi-clock-history me-1"></i>Votre offre envoyée : {{ fmt(req.my_offer.price) }} ({{ req.my_offer.eta_minutes }} min) — en attente de validation client
                                    </div>
                                </div>
                                <div class="d-flex flex-column gap-1 text-nowrap">
                                    <a
                                        :href="googleMapsDirectionsUrl(req.latitude, req.longitude)"
                                        target="_blank"
                                        rel="noopener"
                                        class="btn btn-outline-success btn-sm"
                                        title="Ouvrir l'itinéraire dans Google Maps"
                                    >
                                        <i class="bi bi-sign-turn-right-fill me-1"></i>Itinéraire Maps
                                    </a>
                                    <a
                                        :href="`https://www.openstreetmap.org/?mlat=${req.latitude}&mlon=${req.longitude}#map=16/${req.latitude}/${req.longitude}`"
                                        target="_blank"
                                        rel="noopener"
                                        class="btn btn-outline-secondary btn-sm"
                                    >
                                        <i class="bi bi-map me-1"></i>Carte OSM
                                    </a>
                                    <button type="button" class="btn btn-primary btn-sm" @click="startOffer(req)">
                                        <i class="bi bi-send me-1"></i>{{ req.my_offer ? 'Modifier offre' : 'Proposer tarif' }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="offeringReq" class="card border-0 shadow-sm border-start border-4 border-primary mt-3 rounded-4">
                    <div class="card-header bg-white fw-bold py-2">Envoyer une offre à {{ offeringReq.driver_name }}</div>
                    <div class="card-body">
                        <form class="row g-2 align-items-end" @submit.prevent="submitOffer">
                            <div class="col-md-4">
                                <label class="form-label small">Tarif estimé (FCFA)</label>
                                <input v-model.number="offerForm.price" type="number" min="0" class="form-control form-control-sm" required />
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Arrivée (min)</label>
                                <input v-model.number="offerForm.eta_minutes" type="number" min="5" class="form-control form-control-sm" required />
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small">Message rapide</label>
                                <input v-model="offerForm.message" type="text" class="form-control form-control-sm" />
                            </div>
                            <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm" @click="offeringReq = null">Annuler</button>
                                <button type="submit" class="btn btn-primary btn-sm px-4" :disabled="offerForm.processing">Envoyer l'offre</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-header bg-white fw-bold py-3">
                        <i class="bi bi-truck text-success me-2"></i>Mes missions SOS acceptées ({{ liveMyMissions.length }})
                    </div>
                    <div class="list-group list-group-flush">
                        <div v-if="!liveMyMissions.length" class="p-4 text-center text-muted small">
                            Aucune mission SOS acceptée pour le moment.
                        </div>
                        <div v-for="m in liveMyMissions" :key="m.id" class="list-group-item p-3 small">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-bold">{{ m.driver_name }} ({{ m.driver_phone }})</span>
                                <span
                                    class="badge rounded-pill"
                                    :class="
                                        m.status === 'resolved'
                                            ? 'bg-success'
                                            : m.status === 'cancelled'
                                                ? 'bg-secondary'
                                                : m.status === 'on_the_way'
                                                    ? 'bg-info text-dark'
                                                    : 'bg-primary'
                                    "
                                >
                                    {{
                                        m.status === 'resolved'
                                            ? 'Terminée'
                                            : m.status === 'cancelled'
                                                ? 'Annulée'
                                                : m.status === 'on_the_way'
                                                    ? 'En route'
                                                    : 'Acceptée'
                                    }}
                                </span>
                            </div>
                            <div class="text-muted mb-2">
                                {{ m.breakdown_type }} • {{ fmt(m.accepted_price) }} • ETA {{ m.accepted_eta_minutes }} min
                                <span v-if="m.vehicle_info"> · {{ m.vehicle_info }}</span>
                            </div>

                            <!-- Photos de la mission -->
                            <div v-if="m.photo_urls?.length" class="d-flex flex-wrap gap-2 mb-2">
                                <img
                                    v-for="(pUrl, pIdx) in m.photo_urls"
                                    :key="pUrl"
                                    :src="pUrl"
                                    alt="Photo panne"
                                    class="rounded border"
                                    style="width: 48px; height: 48px; object-fit: cover; cursor: zoom-in;"
                                    @click="openLightbox(m.photo_urls, pIdx, `Mission SOS — ${m.driver_name}`)"
                                />
                            </div>

                            <!-- Avis client si noté -->
                            <div v-if="m.driver_rating" class="p-2 rounded bg-warning-subtle text-dark mb-2">
                                <i class="bi bi-star-fill text-warning me-1"></i>
                                <strong>Avis client : {{ m.driver_rating }}/5</strong>
                                <span v-if="m.driver_review_comment"> — « {{ m.driver_review_comment }} »</span>
                            </div>

                            <!-- Statut partage GPS en direct -->
                            <div v-if="sharingMissionId === m.id && gpsShareStatus" class="text-primary fw-semibold mb-2">
                                <i class="bi bi-broadcast me-1"></i>{{ gpsShareStatus }}
                            </div>

                            <div class="d-flex flex-wrap gap-1">
                                <a
                                    :href="googleMapsDirectionsUrl(m.latitude, m.longitude)"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-outline-success btn-sm"
                                >
                                    <i class="bi bi-sign-turn-right-fill me-1"></i>Maps
                                </a>

                                <template v-if="m.status !== 'resolved' && m.status !== 'cancelled'">
                                    <button
                                        type="button"
                                        class="btn btn-sm"
                                        :class="sharingMissionId === m.id ? 'btn-danger' : 'btn-outline-info text-dark'"
                                        @click="toggleLiveGpsShare(m)"
                                    >
                                        <i class="bi bi-broadcast me-1"></i>
                                        {{ sharingMissionId === m.id ? 'Arrêter GPS' : 'Partager GPS' }}
                                    </button>
                                    <button
                                        v-if="m.status !== 'on_the_way'"
                                        type="button"
                                        class="btn btn-outline-primary btn-sm"
                                        @click="setMissionStatus(m.id, 'on_the_way')"
                                    >
                                        En route
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-success btn-sm"
                                        @click="setMissionStatus(m.id, 'resolved')"
                                    >
                                        Terminer
                                    </button>
                                </template>

                                <template v-if="m.status !== 'cancelled'">
                                    <Link
                                        v-if="m.repair_order_id"
                                        href="/ordres-reparation"
                                        class="btn btn-outline-dark btn-sm"
                                    >
                                        <i class="bi bi-check2-circle text-success me-1"></i>OR créé
                                    </Link>
                                    <button
                                        v-else
                                        type="button"
                                        class="btn btn-outline-dark btn-sm"
                                        title="Créer automatiquement Client + Véhicule + Ordre de Réparation"
                                        @click="convertToRepairOrder(m.id)"
                                    >
                                        <i class="bi bi-wrench-adjustable me-1"></i>Convertir en OR
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </TenantLayout>
</template>
