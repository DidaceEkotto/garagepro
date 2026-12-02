<script setup>
import MarketplaceProductForm from '@/Components/MarketplaceProductForm.vue';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    defaultType: { type: String, default: 'part' },
    vehicleCategoryId: { type: Number, default: null },
    categories: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    defaultCountry: { type: String, default: 'CM' },
    defaultCity: { type: String, default: '' },
});
</script>

<template>
    <Head title="Publier une annonce — Marketplace" />
    <TenantLayout>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h4 fw-bold mb-0">Publier une nouvelle annonce Marketplace</h1>
                <p class="text-muted small mb-0">Vendez une pièce détachée ou une voiture (neuve / occasion) directement sur MboaCar</p>
            </div>
            <Link href="/marketplace-gestion/produits" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Mes annonces
            </Link>
        </div>

        <MarketplaceProductForm
            mode="create"
            :default-type="defaultType"
            :vehicle-category-id="vehicleCategoryId"
            :categories="categories"
            :countries="countries"
            :default-country="defaultCountry"
            :default-city="defaultCity"
        />
    </TenantLayout>
</template>
