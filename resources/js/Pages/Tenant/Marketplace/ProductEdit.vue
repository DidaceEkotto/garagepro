<script setup>
import MarketplaceProductForm from '@/Components/MarketplaceProductForm.vue';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    product: { type: Object, required: true },
    vehicleCategoryId: { type: Number, default: null },
    categories: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
});
</script>

<template>
    <Head :title="`Modifier — ${product.title}`" />
    <TenantLayout>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h4 fw-bold mb-0">Modifier l'annonce</h1>
                <p class="text-muted small mb-0">{{ product.title }}</p>
            </div>
            <Link href="/marketplace-gestion/produits" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Mes annonces
            </Link>
        </div>

        <MarketplaceProductForm
            mode="edit"
            :product="product"
            :vehicle-category-id="vehicleCategoryId"
            :categories="categories"
            :countries="countries"
        />
    </TenantLayout>
</template>
