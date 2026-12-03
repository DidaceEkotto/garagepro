<script setup>
import StaticModal from '@/Components/StaticModal.vue';
import { useConfirm } from '@/composables/useConfirm';
import { useLightbox } from '@/composables/useLightbox';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const { openLightbox } = useLightbox();
const { askConfirm } = useConfirm();

defineProps({
    products: Object,
    typeFilter: { type: String, default: 'all' },
    counts: { type: Object, default: () => ({ all: 0, part: 0, vehicle: 0 }) },
});

const selectedProduct = ref(null);
const deletingProduct = ref(null);
const deletingBusy = ref(false);
const copiedProductId = ref(null);

function publicListingUrl(p) {
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    return `${origin}/marketplace/produit/${p.slug || p.id}`;
}

function whatsappShareListing(p) {
    const prefix = p.listing_type === 'vehicle' ? '🚗 Voiture à vendre' : '🔧 Pièce auto disponible';
    const text = `${prefix} : ${p.title} — ${fmt(p.price)} FCFA\nVoir l'annonce complète : ${publicListingUrl(p)}`;
    return `https://wa.me/?text=${encodeURIComponent(text)}`;
}

async function copyListingLink(p) {
    try {
        await navigator.clipboard.writeText(publicListingUrl(p));
        copiedProductId.value = p.id;
        setTimeout(() => {
            if (copiedProductId.value === p.id) copiedProductId.value = null;
        }, 2000);
    } catch {
        // fallback silencieux
    }
}

function setTypeFilter(type) {
    router.get('/marketplace-gestion/produits', type === 'all' ? {} : { type }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function openProductDetails(product) {
    selectedProduct.value = product;
    window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalProductDetails'))?.show();
}

function toggleProduct(id) {
    askConfirm({
        title: 'Modifier la visibilité de l\'annonce',
        message: 'Voulez-vous vraiment publier ou masquer cette annonce sur le Marketplace ?',
        confirmLabel: 'Confirmer',
        confirmClass: 'btn-primary',
        onConfirm: () => router.post(`/marketplace-gestion/produits/${id}/toggle`),
    });
}

function markAsSold(product) {
    askConfirm({
        title: 'Marquer comme vendu',
        message: `Confirmez-vous que « ${product.title} » est vendu ? L'annonce sera retirée de la vente publique.`,
        confirmLabel: 'Marquer vendu',
        confirmClass: 'btn-success',
        onConfirm: () => router.post(`/marketplace-gestion/produits/${product.id}/vendu`),
    });
}

function requestDeleteProduct(product) {
    deletingProduct.value = product;
    window.bootstrap?.Modal.getOrCreateInstance(document.getElementById('modalConfirmDeleteProduct'))?.show();
}

function confirmDeleteProduct() {
    if (!deletingProduct.value) return;
    deletingBusy.value = true;
    router.delete(`/marketplace-gestion/produits/${deletingProduct.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deletingBusy.value = false;
            deletingProduct.value = null;
            window.bootstrap?.Modal.getInstance(document.getElementById('modalConfirmDeleteProduct'))?.hide();
        },
    });
}

function fmt(n) {
    return new Intl.NumberFormat('fr-FR').format(n ?? 0);
}
</script>

<template>
    <Head title="Marketplace — Mes Annonces" />
    <TenantLayout>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h1 class="h4 fw-bold mb-0">Mes Annonces Marketplace (Pièces &amp; Voitures)</h1>
                <p class="text-muted small mb-0">Publiez et gérez vos pièces détachées et véhicules à vendre</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <Link href="/marketplace-gestion/produits/creer?type=part" class="btn btn-primary btn-sm px-3 fw-semibold">
                    <i class="bi bi-gear-wide-connected me-1"></i>Vendre une pièce
                </Link>
                <Link href="/marketplace-gestion/produits/creer?type=vehicle" class="btn btn-success btn-sm px-3 fw-semibold">
                    <i class="bi bi-car-front-fill me-1"></i>Vendre une voiture
                </Link>
            </div>
        </div>

        <!-- Filtres rapides Tout / Pièces / Voitures -->
        <div class="d-flex flex-wrap gap-2 mb-3">
            <button
                type="button"
                class="btn btn-sm rounded-pill px-3"
                :class="typeFilter === 'all' ? 'btn-dark' : 'btn-outline-secondary'"
                @click="setTypeFilter('all')"
            >
                Tout ({{ counts.all ?? 0 }})
            </button>
            <button
                type="button"
                class="btn btn-sm rounded-pill px-3"
                :class="typeFilter === 'part' ? 'btn-primary' : 'btn-outline-primary'"
                @click="setTypeFilter('part')"
            >
                <i class="bi bi-gear-wide-connected me-1"></i>Pièces ({{ counts.part ?? 0 }})
            </button>
            <button
                type="button"
                class="btn btn-sm rounded-pill px-3"
                :class="typeFilter === 'vehicle' ? 'btn-success' : 'btn-outline-success'"
                @click="setTypeFilter('vehicle')"
            >
                <i class="bi bi-car-front-fill me-1"></i>Voitures ({{ counts.vehicle ?? 0 }})
            </button>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Annonce</th>
                            <th>Catégorie</th>
                            <th>Pays</th>
                            <th class="text-end">Prix</th>
                            <th>Stock</th>
                            <th>Statut</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!products.data?.length">
                            <td colspan="7" class="text-center text-muted py-4 small">Aucune annonce publiée sur le Marketplace.</td>
                        </tr>
                        <tr v-for="p in products.data" :key="p.id">
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <img
                                        v-if="p.image_urls?.length"
                                        :src="p.image_urls[0]"
                                        :alt="p.title"
                                        class="rounded border"
                                        style="width: 48px; height: 48px; object-fit: cover; cursor: zoom-in;"
                                        title="Cliquer pour voir les photos"
                                        @click="openLightbox(p.image_urls, 0, p.title)"
                                    />
                                    <div v-else class="bg-light border rounded d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                                        <i class="bi text-muted" :class="p.listing_type === 'vehicle' ? 'bi-car-front-fill' : 'bi-image'"></i>
                                    </div>
                                    <div>
                                        <div class="fw-bold d-flex flex-wrap align-items-center gap-1">
                                            <span>{{ p.title }}</span>
                                            <span v-if="p.listing_type === 'vehicle'" class="badge bg-success-subtle text-success border border-success-subtle">
                                                <i class="bi bi-car-front-fill me-1"></i>Voiture
                                            </span>
                                            <span v-else class="badge bg-primary-subtle text-primary border border-primary-subtle">Pièce</span>
                                        </div>
                                        <div v-if="p.listing_type === 'vehicle'" class="small text-muted">
                                            <span v-if="p.vehicle_specs?.year">{{ p.vehicle_specs.year }}</span>
                                            <span v-if="p.vehicle_specs?.mileage"> · {{ fmt(p.vehicle_specs.mileage) }} km</span>
                                            <span v-if="p.vehicle_specs?.fuel"> · {{ p.vehicle_specs.fuel }}</span>
                                            <span v-if="p.vehicle_specs?.transmission"> · {{ p.vehicle_specs.transmission }}</span>
                                            <span v-if="p.vehicle_specs?.city"> · {{ p.vehicle_specs.city }}</span>
                                        </div>
                                        <div v-else class="small text-muted">
                                            {{ p.brand || 'Générique' }} • {{ p.condition }} • {{ p.image_urls?.length ?? 0 }} photo(s)
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="small">{{ p.category?.name }} <span v-if="p.sub_category">/ {{ p.sub_category.name }}</span></td>
                            <td><span class="badge bg-light text-dark border">{{ p.country_code }}</span></td>
                            <td class="text-end fw-bold text-primary text-nowrap">
                                {{ fmt(p.price) }} FCFA
                                <div v-if="p.listing_type === 'vehicle' && p.vehicle_specs?.negotiable" class="text-success fw-normal" style="font-size: 0.7rem;">Négociable</div>
                            </td>
                            <td>
                                <span class="badge" :class="p.stock_quantity > 0 ? 'bg-secondary' : 'bg-danger'">
                                    {{ p.stock_quantity > 0 ? p.stock_quantity : 'Vendu / 0' }}
                                </span>
                            </td>
                            <td>
                                <span class="badge" :class="p.is_published ? 'bg-success' : 'bg-secondary'">
                                    {{ p.is_published ? 'Publié' : 'Masqué' }}
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a
                                    v-if="p.is_published"
                                    :href="whatsappShareListing(p)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn btn-outline-success btn-sm me-1"
                                    title="Partager sur WhatsApp"
                                >
                                    <i class="bi bi-whatsapp"></i>
                                </a>
                                <button
                                    v-if="p.is_published"
                                    type="button"
                                    class="btn btn-outline-secondary btn-sm me-1"
                                    title="Copier le lien public"
                                    @click="copyListingLink(p)"
                                >
                                    <i class="bi" :class="copiedProductId === p.id ? 'bi-check2 text-success' : 'bi-link-45deg'"></i>
                                </button>
                                <button type="button" class="btn btn-outline-primary btn-sm me-1" title="Aperçu rapide" @click="openProductDetails(p)">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <a
                                    v-if="p.listing_type === 'vehicle'"
                                    :href="`/marketplace-gestion/produits/${p.id}/fiche-pare-brise`"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn btn-outline-info btn-sm me-1 text-dark"
                                    title="Imprimer la fiche pare-brise A4 avec QR Code"
                                >
                                    <i class="bi bi-qr-code me-1"></i>Pare-brise
                                </a>
                                <Link :href="`/marketplace-gestion/produits/${p.id}/modifier`" class="btn btn-outline-dark btn-sm me-1" title="Modifier l'annonce">
                                    <i class="bi bi-pencil-square me-1"></i>Modifier
                                </Link>
                                <button v-if="p.stock_quantity > 0" type="button" class="btn btn-outline-success btn-sm me-1" title="Marquer comme vendu" @click="markAsSold(p)">
                                    <i class="bi bi-check2-circle me-1"></i>Vendu
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm me-1" @click="toggleProduct(p.id)">
                                    {{ p.is_published ? 'Masquer' : 'Publier' }}
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm" title="Supprimer" @click="requestDeleteProduct(p)">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Aperçu rapide -->
        <StaticModal id="modalProductDetails" :title="selectedProduct?.title || 'Détails de l\'annonce'" size="modal-lg">
            <div v-if="selectedProduct">
                <div v-if="selectedProduct.image_urls?.length" class="d-flex flex-wrap gap-2 mb-3">
                    <img
                        v-for="(imgUrl, idx) in selectedProduct.image_urls"
                        :key="idx"
                        :src="imgUrl"
                        :alt="selectedProduct.title"
                        class="rounded border"
                        style="width: 96px; height: 96px; object-fit: cover; cursor: zoom-in;"
                        @click="openLightbox(selectedProduct.image_urls, idx, selectedProduct.title)"
                    />
                </div>
                <div class="row g-2 small mb-3">
                    <div class="col-md-4"><strong>Type :</strong> {{ selectedProduct.listing_type === 'vehicle' ? 'Voiture / Véhicule' : 'Pièce détachée' }}</div>
                    <div class="col-md-4"><strong>Prix :</strong> {{ fmt(selectedProduct.price) }} FCFA</div>
                    <div class="col-md-4"><strong>État :</strong> {{ selectedProduct.condition }}</div>
                    <template v-if="selectedProduct.listing_type === 'vehicle'">
                        <div class="col-md-4"><strong>Marque / Modèle :</strong> {{ selectedProduct.vehicle_brand }} {{ selectedProduct.vehicle_model }}</div>
                        <div class="col-md-4"><strong>Année / Km :</strong> {{ selectedProduct.vehicle_specs?.year || '—' }} · {{ selectedProduct.vehicle_specs?.mileage ? `${fmt(selectedProduct.vehicle_specs.mileage)} km` : '—' }}</div>
                        <div class="col-md-4"><strong>Carburant / Boîte :</strong> {{ selectedProduct.vehicle_specs?.fuel || '—' }} · {{ selectedProduct.vehicle_specs?.transmission || '—' }}</div>
                    </template>
                </div>
                <div v-if="selectedProduct.description" class="p-3 bg-light rounded border small" style="white-space: pre-wrap;">{{ selectedProduct.description }}</div>
            </div>
        </StaticModal>

        <!-- Confirmation suppression -->
        <StaticModal id="modalConfirmDeleteProduct" title="Supprimer cette annonce ?">
            <p class="small mb-3">
                Voulez-vous vraiment supprimer <strong>{{ deletingProduct?.title }}</strong> du Marketplace ?
            </p>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-danger btn-sm" :disabled="deletingBusy" @click="confirmDeleteProduct">
                    <span v-if="deletingBusy" class="spinner-border spinner-border-sm me-1"></span>Supprimer
                </button>
            </div>
        </StaticModal>
    </TenantLayout>
</template>
