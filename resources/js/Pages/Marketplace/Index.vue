<script setup>
import MarketplaceProductCard from '@/Components/MarketplaceProductCard.vue';
import MarketplaceQuickViewModal from '@/Components/MarketplaceQuickViewModal.vue';
import { useI18n } from '@/composables/useI18n';
import MarketplaceLayout from '@/Layouts/MarketplaceLayout.vue';
import { useMarketplaceCart } from '@/composables/useMarketplaceCart';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';

const { t } = useI18n();

const props = defineProps({
    products: Object,
    bestSellers: { type: Array, default: () => [] },
    newProducts: { type: Array, default: () => [] },
    banners: { type: Object, default: () => ({}) },
    hasActiveFilters: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    isBestSellers: { type: Boolean, default: false },
    filters: Object,
});

const { addToCart } = useMarketplaceCart();

const quickProduct = ref(null);
const showLeadForm = ref(false);
const leadForm = useForm({
    lead_type: props.filters?.listing_type === 'vehicle' ? 'vehicle' : 'part',
    query_text: props.filters?.q || [props.filters?.vehicle_brand, props.filters?.vehicle_model, props.filters?.vehicle_year].filter(Boolean).join(' '),
    buyer_name: '',
    buyer_phone: '',
    city: props.filters?.city || '',
    budget: props.filters?.max_price || '',
    website: '',
});

function submitSearchLead() {
    leadForm.post('/marketplace/demande-recherche', {
        preserveScroll: true,
        onSuccess: () => {
            leadForm.reset('query_text', 'budget');
            showLeadForm.value = false;
        },
    });
}

// Comparateur rapide de voitures (jusqu'à 3 véhicules en localStorage, zéro charge serveur)
const comparedVehicles = ref([]);
const showCompareModal = ref(false);

onMounted(() => {
    try {
        const raw = window.localStorage.getItem('mboacar_compare_vehicles');
        if (raw) {
            const parsed = JSON.parse(raw);
            if (Array.isArray(parsed)) comparedVehicles.value = parsed.slice(0, 3);
        }
    } catch {
        comparedVehicles.value = [];
    }
});

function persistCompare() {
    try {
        window.localStorage.setItem('mboacar_compare_vehicles', JSON.stringify(comparedVehicles.value));
    } catch {
        // ignore
    }
}

function isCompared(id) {
    return comparedVehicles.value.some((v) => Number(v.id) === Number(id));
}

function toggleCompare(product) {
    if (product.listing_type !== 'vehicle') return;
    const idx = comparedVehicles.value.findIndex((v) => Number(v.id) === Number(product.id));
    if (idx !== -1) {
        comparedVehicles.value.splice(idx, 1);
    } else {
        if (comparedVehicles.value.length >= 3) {
            comparedVehicles.value.shift();
        }
        comparedVehicles.value.push({
            id: product.id,
            slug: product.slug,
            title: product.title,
            price: product.price,
            condition: product.condition,
            primary_image: product.primary_image,
            vehicle_brand: product.vehicle_brand,
            vehicle_model: product.vehicle_model,
            vehicle_specs: product.vehicle_specs || {},
            seller_city: product.seller?.city || product.vehicle_specs?.city || '',
        });
    }
    persistCompare();
}

function clearCompare() {
    comparedVehicles.value = [];
    showCompareModal.value = false;
    persistCompare();
}
const currentYear = new Date().getFullYear();
const yearOptions = Array.from({ length: Math.max(1, currentYear - 1960 + 1) }, (_, i) => currentYear - i);

const vehicleFilter = reactive({
    vehicle_brand: props.filters?.vehicle_brand || '',
    vehicle_model: props.filters?.vehicle_model || '',
    vehicle_year: props.filters?.vehicle_year || '',
    max_price: props.filters?.max_price || '',
    fuel: props.filters?.fuel || '',
    transmission: props.filters?.transmission || '',
    city: props.filters?.city || '',
});

function applyVehicleFilter() {
    router.get('/marketplace', {
        ...props.filters,
        vehicle_brand: vehicleFilter.vehicle_brand || undefined,
        vehicle_model: vehicleFilter.vehicle_model || undefined,
        vehicle_year: vehicleFilter.vehicle_year || undefined,
        max_price: vehicleFilter.max_price || undefined,
        fuel: vehicleFilter.fuel || undefined,
        transmission: vehicleFilter.transmission || undefined,
        city: vehicleFilter.city || undefined,
    }, { preserveScroll: true });
}

function setListingType(type) {
    router.get('/marketplace', {
        ...props.filters,
        listing_type: type || undefined,
    }, { preserveScroll: true });
}

const topBanner = computed(() => {
    if (props.banners?.top) {
        return props.banners.top;
    }

    return {
        title: 'Offres Spéciales Pièces & Entretien Auto',
        subtitle: 'Profitez des meilleurs prix sur les pièces d\'origine et adaptables livrées rapidement partout en Afrique.',
        image_url: '/images/hero-garage.jpg',
        gradient_from: '#0f172a',
        gradient_to: '#1d4ed8',
        button_text: 'Découvrir les bons plans',
        button_url: '/marketplace/bons-plans',
        is_external: false,
    };
});

function openQuickView(product) {
    quickProduct.value = product;
}

function bannerStyle(banner) {
    const from = banner.gradient_from || '#0f172a';
    const to = banner.gradient_to || '#2563eb';
    const imgPart = banner.image_url ? `, url('${banner.image_url}') center/cover no-repeat` : '';
    return `background: linear-gradient(120deg, ${from}ee 0%, ${to}cc 100%)${imgPart};`;
}

function fmt(n) {
    return new Intl.NumberFormat('fr-FR').format(n ?? 0) + ' FCFA';
}
</script>

<template>
    <Head :title="isBestSellers ? 'Bons plans — Pièces les plus vendues' : 'Marketplace Pièces Automobiles'" />
    <MarketplaceLayout>
        <!-- Bannière Header épurée (collée directement au menu) -->
        <section
            class="text-white py-4"
            style="background: linear-gradient(125deg, #0f172a 0%, #1e3a8a 65%, #2563eb 100%);"
        >
            <div class="container py-2">
                <div class="row align-items-center g-3">
                    <div class="col-lg-8">
                        <span class="badge rounded-pill px-3 py-1 mb-2 fw-semibold" :class="isBestSellers ? 'bg-danger text-white' : 'bg-warning text-dark'">
                            <i class="bi me-1" :class="isBestSellers ? 'bi-fire' : 'bi-shop'"></i>
                            {{ isBestSellers ? 'Bons plans • Top des ventes' : 'Marketplace Pièces Automobiles' }}
                        </span>
                        <h1 class="h2 fw-bold mb-1">
                            {{ isBestSellers ? 'Les pièces les plus vendues du moment' : 'Pièces auto & Voitures à vendre partout en Afrique' }}
                        </h1>
                        <p class="text-white-50 small mb-0">
                            {{ isBestSellers
                                ? 'Découvrez les pièces automobiles les plus commandées par les automobilistes et ateliers.'
                                : 'Pièces détachées et véhicules (neufs ou d\'occasion) proposés directement par des professionnels vérifiés.' }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <div class="container py-4">
            <!-- Filtre rapide Tout / Pièces Auto / Voitures à vendre -->
            <div v-if="!isBestSellers" class="d-flex flex-wrap gap-2 mb-3">
                <button
                    type="button"
                    class="btn btn-sm rounded-pill px-3 fw-semibold"
                    :class="!filters?.listing_type ? 'btn-dark' : 'btn-outline-secondary'"
                    @click="setListingType('')"
                >
                    <i class="bi bi-grid me-1"></i>Tout voir
                </button>
                <button
                    type="button"
                    class="btn btn-sm rounded-pill px-3 fw-semibold"
                    :class="filters?.listing_type === 'part' ? 'btn-primary' : 'btn-outline-primary'"
                    @click="setListingType('part')"
                >
                    <i class="bi bi-gear-wide-connected me-1"></i>Pièces Auto
                </button>
                <button
                    type="button"
                    class="btn btn-sm rounded-pill px-3 fw-semibold"
                    :class="filters?.listing_type === 'vehicle' ? 'btn-success' : 'btn-outline-success'"
                    @click="setListingType('vehicle')"
                >
                    <i class="bi bi-car-front-fill me-1"></i>Voitures à vendre
                </button>
            </div>

            <!-- Recherche par véhicule (Marque / Modèle / Année) -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-3">
                    <form class="row g-2 align-items-end" @submit.prevent="applyVehicleFilter">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1"><i class="bi bi-car-front text-primary me-1"></i>Marque</label>
                            <input v-model="vehicleFilter.vehicle_brand" type="text" class="form-control form-control-sm" placeholder="Ex: Toyota, Peugeot..." />
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Modèle</label>
                            <input v-model="vehicleFilter.vehicle_model" type="text" class="form-control form-control-sm" placeholder="Ex: Corolla, 308..." />
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold mb-1">{{ t('layoutExtra.year') }}</label>
                            <select v-model="vehicleFilter.vehicle_year" class="form-select form-select-sm">
                                <option value="">{{ t('layoutExtra.allYears') }}</option>
                                <option v-for="y in yearOptions" :key="y" :value="String(y)">{{ y }}</option>
                            </select>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                                <i class="bi bi-search me-1"></i>Filtrer par véhicule
                            </button>
                            <Link v-if="hasActiveFilters" href="/marketplace" class="btn btn-outline-secondary btn-sm">
                                Réinitialiser
                            </Link>
                        </div>

                        <!-- Filtres avancés dédiés aux Voitures à vendre -->
                        <template v-if="filters?.listing_type === 'vehicle'">
                            <div class="col-6 col-md-3 mt-2">
                                <label class="form-label small fw-semibold mb-1"><i class="bi bi-cash-coin text-success me-1"></i>Budget max (FCFA)</label>
                                <input v-model="vehicleFilter.max_price" type="number" min="0" step="100000" class="form-control form-control-sm" placeholder="Ex: 10000000" />
                            </div>
                            <div class="col-6 col-md-3 mt-2">
                                <label class="form-label small fw-semibold mb-1">Boîte de vitesses</label>
                                <select v-model="vehicleFilter.transmission" class="form-select form-select-sm">
                                    <option value="">Toutes</option>
                                    <option value="automatique">Automatique</option>
                                    <option value="manuelle">Manuelle</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3 mt-2">
                                <label class="form-label small fw-semibold mb-1">Carburant</label>
                                <select v-model="vehicleFilter.fuel" class="form-select form-select-sm">
                                    <option value="">Tous</option>
                                    <option value="essence">Essence</option>
                                    <option value="diesel">Diesel</option>
                                    <option value="hybride">Hybride</option>
                                    <option value="electrique">Électrique</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3 mt-2">
                                <label class="form-label small fw-semibold mb-1">Ville</label>
                                <input v-model="vehicleFilter.city" type="text" class="form-control form-control-sm" placeholder="Ex: Douala, Yaoundé..." />
                            </div>
                        </template>
                    </form>
                </div>
            </div>

            <!-- Bannière publicitaire principale (gérée par l'Admin ou par défaut) -->
            <div v-if="topBanner" class="rounded-4 text-white p-4 p-md-5 mb-4 shadow-sm overflow-hidden" :style="bannerStyle(topBanner)">
                <div class="row align-items-center g-3">
                    <div class="col-lg-8">
                        <span class="badge bg-warning text-dark rounded-pill px-3 py-1 mb-2 fw-semibold">
                            <i class="bi bi-megaphone-fill me-1"></i>Sponsorisé • Bon plan
                        </span>
                        <h2 class="h3 fw-bold mb-2">{{ topBanner.title }}</h2>
                        <p v-if="topBanner.subtitle" class="text-white-50 mb-0">{{ topBanner.subtitle }}</p>
                    </div>
                    <div v-if="topBanner.button_url" class="col-lg-4 text-lg-end">
                        <a
                            v-if="topBanner.is_external"
                            :href="topBanner.button_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn btn-warning btn-lg fw-semibold text-dark px-4 shadow"
                        >
                            {{ topBanner.button_text }} <i class="bi bi-box-arrow-up-right ms-1 small"></i>
                        </a>
                        <Link v-else :href="topBanner.button_url" class="btn btn-warning btn-lg fw-semibold text-dark px-4 shadow">
                            {{ topBanner.button_text }} <i class="bi bi-arrow-right ms-1"></i>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- MODE FILTRÉ OU BONS PLANS -->
            <template v-if="hasActiveFilters || isBestSellers">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0">{{ isBestSellers ? 'Top des ventes (Bons plans)' : 'Résultats de la recherche' }}</h2>
                    <span class="small text-muted">{{ products.total ?? products.data?.length ?? 0 }} pièce(s)</span>
                </div>

                <div v-if="!products.data?.length" class="card border shadow-sm p-4 p-md-5 text-center">
                    <i class="bi bi-search fs-1 text-primary mb-2"></i>
                    <div class="fw-bold fs-5 mb-1">Aucun résultat pour ces critères.</div>
                    <p class="text-muted small mb-4">
                        Laissez votre recherche et votre WhatsApp ci-dessous : nos garages et vendeurs partenaires MboaCar vous recontacteront dès qu'une offre correspond.
                    </p>
                    <form class="row g-2 text-start mx-auto" style="max-width: 680px;" @submit.prevent="submitSearchLead">
                        <input v-model="leadForm.website" type="text" class="d-none" tabindex="-1" autocomplete="off" />
                        <div class="col-md-4">
                            <select v-model="leadForm.lead_type" class="form-select form-select-sm">
                                <option value="part">Pièce détachée</option>
                                <option value="vehicle">Voiture à acheter</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <input v-model="leadForm.query_text" type="text" class="form-control form-control-sm" placeholder="Ex: Toyota RAV4 2020 auto ou Alternateur Hilux *" required />
                        </div>
                        <div class="col-md-4">
                            <input v-model="leadForm.buyer_name" type="text" class="form-control form-control-sm" placeholder="Votre nom *" required />
                        </div>
                        <div class="col-md-4">
                            <input v-model="leadForm.buyer_phone" type="text" class="form-control form-control-sm" placeholder="WhatsApp / Tél *" required />
                        </div>
                        <div class="col-md-4">
                            <input v-model="leadForm.city" type="text" class="form-control form-control-sm" placeholder="Ville (ex: Douala)" />
                        </div>
                        <div class="col-12 text-center mt-2">
                            <button type="submit" class="btn btn-success btn-sm px-4 fw-semibold" :disabled="leadForm.processing">
                                <i class="bi bi-whatsapp me-1"></i>Envoyer ma recherche aux partenaires MboaCar
                            </button>
                        </div>
                    </form>
                </div>

                <div v-else class="row g-3">
                    <div v-for="p in products.data" :key="p.id" class="col-sm-6 col-md-4 col-lg-3">
                        <MarketplaceProductCard
                            :product="p"
                            :compared="isCompared(p.id)"
                            @add-to-cart="addToCart($event.id, 1, false)"
                            @quick-view="openQuickView"
                            @toggle-compare="toggleCompare"
                        />
                    </div>
                </div>
            </template>

            <!-- MODE 3 LIGNES + 2 BANNIÈRES PUBLICITAIRES ADMIN -->
            <template v-else>
                <!-- LIGNE 1 : Les produits les plus vendus / les plus consultés -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0"><i class="bi bi-fire text-danger me-2"></i>{{ t('mp.bestSellers') }}</h2>
                    <Link href="/marketplace/bons-plans" class="small fw-semibold text-decoration-none">{{ t('mp.seeAll') }} <i class="bi bi-arrow-right"></i></Link>
                </div>
                <div class="row g-3 mb-4">
                    <div v-for="p in bestSellers" :key="`bs-${p.id}`" class="col-sm-6 col-md-4 col-lg-3">
                        <MarketplaceProductCard
                            :product="p"
                            badge-text="Top"
                            badge-class="bg-danger"
                            @add-to-cart="addToCart($event.id, 1, false)"
                            @quick-view="openQuickView"
                        />
                    </div>
                </div>

                <!-- BANNIÈRE PUBLICITAIRE 1 (gérée par l'Admin) -->
                <div v-if="banners?.row_1" class="rounded-4 text-white p-4 p-md-5 mb-5 shadow-sm overflow-hidden" :style="bannerStyle(banners.row_1)">
                    <div class="row align-items-center g-3">
                        <div class="col-lg-8">
                            <h3 class="h3 fw-bold mb-2">{{ banners.row_1.title }}</h3>
                            <p v-if="banners.row_1.subtitle" class="text-white-50 mb-0">{{ banners.row_1.subtitle }}</p>
                        </div>
                        <div v-if="banners.row_1.button_url" class="col-lg-4 text-lg-end">
                            <a
                                v-if="banners.row_1.is_external"
                                :href="banners.row_1.button_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="btn btn-warning btn-lg fw-semibold text-dark px-4 shadow"
                            >
                                {{ banners.row_1.button_text }} <i class="bi bi-box-arrow-up-right ms-1 small"></i>
                            </a>
                            <Link v-else :href="banners.row_1.button_url" class="btn btn-warning btn-lg fw-semibold text-dark px-4 shadow">
                                {{ banners.row_1.button_text }} <i class="bi bi-arrow-right ms-1"></i>
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- LIGNE 2 : Nouveaux produits -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0"><i class="bi bi-stars text-primary me-2"></i>{{ t('mp.newProducts') }}</h2>
                </div>
                <div class="row g-3 mb-4">
                    <div v-for="p in newProducts" :key="`new-${p.id}`" class="col-sm-6 col-md-4 col-lg-3">
                        <MarketplaceProductCard
                            :product="p"
                            badge-text="Nouveau"
                            badge-class="bg-success"
                            @add-to-cart="addToCart($event.id, 1, false)"
                            @quick-view="openQuickView"
                        />
                    </div>
                </div>

                <!-- BANNIÈRE PUBLICITAIRE 2 (gérée par l'Admin) -->
                <div v-if="banners?.row_2" class="rounded-4 text-white p-4 p-md-5 mb-5 shadow-sm overflow-hidden" :style="bannerStyle(banners.row_2)">
                    <div class="row align-items-center g-3">
                        <div class="col-lg-8">
                            <h3 class="h3 fw-bold mb-2">{{ banners.row_2.title }}</h3>
                            <p v-if="banners.row_2.subtitle" class="text-white-50 mb-0">{{ banners.row_2.subtitle }}</p>
                        </div>
                        <div v-if="banners.row_2.button_url" class="col-lg-4 text-lg-end">
                            <a
                                v-if="banners.row_2.is_external"
                                :href="banners.row_2.button_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="btn btn-light btn-lg fw-semibold text-dark px-4 shadow"
                            >
                                {{ banners.row_2.button_text }} <i class="bi bi-box-arrow-up-right ms-1 small"></i>
                            </a>
                            <Link v-else :href="banners.row_2.button_url" class="btn btn-light btn-lg fw-semibold text-dark px-4 shadow">
                                {{ banners.row_2.button_text }} <i class="bi bi-arrow-right ms-1"></i>
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- LIGNE 3 : Les autres produits -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0"><i class="bi bi-grid-fill text-secondary me-2"></i>{{ t('mp.otherProducts') }}</h2>
                    <span class="small text-muted">{{ products.total ?? products.data?.length ?? 0 }} pièce(s)</span>
                </div>
                <div class="row g-3">
                    <div v-for="p in products.data" :key="`all-${p.id}`" class="col-sm-6 col-md-4 col-lg-3">
                        <MarketplaceProductCard
                            :product="p"
                            :compared="isCompared(p.id)"
                            @add-to-cart="addToCart($event.id, 1, false)"
                            @quick-view="openQuickView"
                            @toggle-compare="toggleCompare"
                        />
                    </div>
                </div>
            </template>

            <!-- Bannière Capture de leads (Pièce ou Voiture introuvable ?) -->
            <div class="card border-0 shadow-sm rounded-4 mt-5 bg-white">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <h3 class="h6 fw-bold mb-1 text-dark">
                                <i class="bi bi-megaphone-fill text-success me-2"></i>Vous ne trouvez pas une pièce ou une voiture précise ?
                            </h3>
                            <p class="text-muted small mb-0">Décrivez votre besoin gratuitement — nos garages et vendeurs partenaires vous contactent directement sur WhatsApp.</p>
                        </div>
                        <button type="button" class="btn btn-outline-success btn-sm fw-semibold rounded-pill px-3" @click="showLeadForm = !showLeadForm">
                            <i class="bi bi-search-heart me-1"></i>{{ showLeadForm ? 'Fermer le formulaire' : 'Lancer une recherche gratuite' }}
                        </button>
                    </div>

                    <form v-if="showLeadForm" class="row g-2 mt-3 pt-3 border-top" @submit.prevent="submitSearchLead">
                        <input v-model="leadForm.website" type="text" class="d-none" tabindex="-1" autocomplete="off" />
                        <div class="col-md-3">
                            <select v-model="leadForm.lead_type" class="form-select form-select-sm">
                                <option value="part">Pièce détachée</option>
                                <option value="vehicle">Voiture à acheter</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <input v-model="leadForm.query_text" type="text" class="form-control form-control-sm" placeholder="Que cherchez-vous ? (Marque, modèle, pièce...) *" required />
                        </div>
                        <div class="col-md-4">
                            <input v-model="leadForm.budget" type="text" class="form-control form-control-sm" placeholder="Budget indicatif (optionnel)" />
                        </div>
                        <div class="col-md-4">
                            <input v-model="leadForm.buyer_name" type="text" class="form-control form-control-sm" placeholder="Votre nom *" required />
                        </div>
                        <div class="col-md-4">
                            <input v-model="leadForm.buyer_phone" type="text" class="form-control form-control-sm" placeholder="Numéro WhatsApp *" required />
                        </div>
                        <div class="col-md-4">
                            <input v-model="leadForm.city" type="text" class="form-control form-control-sm" placeholder="Votre ville (ex: Douala, Yaoundé)" />
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-success btn-sm px-4 fw-semibold" :disabled="leadForm.processing">
                                <i class="bi bi-send me-1"></i>Transmettre ma demande
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Barre flottante Comparateur de voitures (jusqu'à 3 véhicules) -->
        <div
            v-if="comparedVehicles.length > 0"
            class="position-fixed bottom-0 start-50 translate-middle-x mb-3 px-3 py-2 bg-dark text-white rounded-pill shadow-lg d-flex align-items-center gap-3"
            style="z-index: 1050; max-width: 95vw;"
        >
            <span class="small fw-semibold">
                <i class="bi bi-columns-gap text-warning me-1"></i>Comparateur ({{ comparedVehicles.length }}/3)
            </span>
            <button type="button" class="btn btn-warning btn-sm rounded-pill fw-semibold px-3 text-dark" @click="showCompareModal = true">
                Comparer maintenant
            </button>
            <button type="button" class="btn btn-outline-light btn-sm rounded-pill py-0 px-2" title="Vider" @click="clearCompare">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <!-- Modale Comparateur côte à côte -->
        <div v-if="showCompareModal && comparedVehicles.length" class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center p-3" style="background: rgba(15,23,42,0.72); z-index: 1060;" @click.self="showCompareModal = false">
            <div class="bg-white rounded-4 shadow-lg w-100 overflow-hidden" style="max-width: 960px; max-height: 90vh; overflow-y: auto;">
                <div class="d-flex justify-content-between align-items-center p-3 border-bottom bg-light">
                    <h3 class="h6 fw-bold mb-0"><i class="bi bi-columns-gap text-primary me-2"></i>Comparateur de véhicules ({{ comparedVehicles.length }}/3)</h3>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-danger btn-sm" @click="clearCompare">Tout effacer</button>
                        <button type="button" class="btn-close" @click="showCompareModal = false"></button>
                    </div>
                </div>
                <div class="table-responsive p-3">
                    <table class="table table-bordered align-middle small mb-0 text-center">
                        <thead class="table-light">
                            <tr>
                                <th class="text-start" style="width: 150px;">Critère</th>
                                <th v-for="v in comparedVehicles" :key="`cmp-${v.id}`">
                                    <div class="fw-bold text-dark mb-1">{{ v.title }}</div>
                                    <Link :href="`/marketplace/produit/${v.slug || v.id}`" class="btn btn-success btn-sm py-0 px-2">Voir l'annonce</Link>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="text-start fw-semibold">Prix</td>
                                <td v-for="v in comparedVehicles" :key="`p-${v.id}`" class="fw-bold text-primary fs-6">{{ fmt(v.price) }}</td>
                            </tr>
                            <tr>
                                <td class="text-start fw-semibold">Année</td>
                                <td v-for="v in comparedVehicles" :key="`y-${v.id}`">{{ v.vehicle_specs?.year || '—' }}</td>
                            </tr>
                            <tr>
                                <td class="text-start fw-semibold">Kilométrage</td>
                                <td v-for="v in comparedVehicles" :key="`km-${v.id}`">{{ v.vehicle_specs?.mileage ? new Intl.NumberFormat('fr-FR').format(v.vehicle_specs.mileage) + ' km' : '—' }}</td>
                            </tr>
                            <tr>
                                <td class="text-start fw-semibold">Boîte</td>
                                <td v-for="v in comparedVehicles" :key="`tr-${v.id}`" class="text-capitalize">{{ v.vehicle_specs?.transmission || '—' }}</td>
                            </tr>
                            <tr>
                                <td class="text-start fw-semibold">Carburant</td>
                                <td v-for="v in comparedVehicles" :key="`fu-${v.id}`" class="text-capitalize">{{ v.vehicle_specs?.fuel || '—' }}</td>
                            </tr>
                            <tr>
                                <td class="text-start fw-semibold">Ville</td>
                                <td v-for="v in comparedVehicles" :key="`ci-${v.id}`">{{ v.seller_city || '—' }}</td>
                            </tr>
                            <tr>
                                <td class="text-start fw-semibold">Papiers / Négociable</td>
                                <td v-for="v in comparedVehicles" :key="`ok-${v.id}`">
                                    <span v-if="v.vehicle_specs?.papers_ok" class="badge bg-primary-subtle text-primary me-1">Papiers OK</span>
                                    <span v-if="v.vehicle_specs?.negotiable" class="badge bg-success-subtle text-success">Négociable</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <MarketplaceQuickViewModal :product="quickProduct" />
    </MarketplaceLayout>
</template>
