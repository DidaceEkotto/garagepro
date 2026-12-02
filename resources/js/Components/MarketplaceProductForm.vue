<script setup>
import FileDropzone from '@/Components/FileDropzone.vue';
import RichTextEditor from '@/Components/RichTextEditor.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    mode: { type: String, default: 'create' }, // 'create' | 'edit'
    product: { type: Object, default: null },
    defaultType: { type: String, default: 'part' },
    vehicleCategoryId: { type: Number, default: null },
    categories: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    defaultCountry: { type: String, default: 'CM' },
    defaultCity: { type: String, default: '' },
});

const currentYear = new Date().getFullYear();
const yearOptions = Array.from({ length: Math.max(1, currentYear - 1960 + 1) }, (_, i) => currentYear - i);

const creatingMissingCategory = ref(false);
const creatingMissingSubCategory = ref(false);

const initialType = props.product?.listing_type || props.defaultType || 'part';
const initialSpecs = props.product?.vehicle_specs || {};

const form = useForm({
    listing_type: initialType,
    category_id: props.product?.category_id ?? (initialType === 'vehicle' && props.vehicleCategoryId ? props.vehicleCategoryId : (props.categories?.[0]?.id ?? '')),
    new_category_name: '',
    sub_category_id: props.product?.sub_category_id ?? '',
    new_sub_category_name: '',
    title: props.product?.title ?? '',
    sku: props.product?.sku ?? '',
    brand: props.product?.brand ?? '',
    vehicle_compatibility: props.product?.vehicle_compatibility ?? '',
    vehicle_brand: props.product?.vehicle_brand ?? '',
    vehicle_model: props.product?.vehicle_model ?? '',
    vehicle_year_from: props.product?.vehicle_year_from ?? '',
    vehicle_year_to: props.product?.vehicle_year_to ?? '',
    vehicle_specs: {
        year: initialSpecs.year ?? props.product?.vehicle_year_from ?? currentYear - 4,
        mileage: initialSpecs.mileage ?? '',
        fuel: initialSpecs.fuel ?? 'essence',
        transmission: initialSpecs.transmission ?? 'automatique',
        color: initialSpecs.color ?? '',
        doors: initialSpecs.doors ?? 5,
        city: initialSpecs.city ?? props.defaultCity ?? '',
        vin: initialSpecs.vin ?? '',
        negotiable: Boolean(initialSpecs.negotiable ?? true),
        papers_ok: initialSpecs.papers_ok !== undefined ? Boolean(initialSpecs.papers_ok) : true,
    },
    condition: props.product?.condition ?? (initialType === 'vehicle' ? 'occasion' : 'neuf'),
    price: props.product?.price ?? (initialType === 'vehicle' ? 5000000 : 15000),
    stock_quantity: props.product?.stock_quantity ?? (initialType === 'vehicle' ? 1 : 5),
    country_code: props.product?.country_code ?? props.defaultCountry ?? 'CM',
    description: props.product?.description ?? '',
    is_published: props.product?.is_published ?? true,
    remove_image_indices: [],
    images: [],
});

const isVehicle = computed(() => form.listing_type === 'vehicle');

function switchListingType(nextType) {
    form.listing_type = nextType;
    if (nextType === 'vehicle') {
        if (props.vehicleCategoryId) {
            form.category_id = props.vehicleCategoryId;
            form.sub_category_id = '';
        }
        if (props.mode === 'create') {
            form.stock_quantity = 1;
            if (form.condition === 'adaptable') form.condition = 'occasion';
            if (Number(form.price) === 15000) form.price = 5000000;
        }
    } else if (props.mode === 'create') {
        const firstPartCat = props.categories.find((c) => Number(c.id) !== Number(props.vehicleCategoryId));
        if (firstPartCat) {
            form.category_id = firstPartCat.id;
            form.sub_category_id = '';
        }
        if (Number(form.stock_quantity) === 1) form.stock_quantity = 5;
        if (Number(form.price) === 5000000) form.price = 15000;
    }
}

watch(
    () => [form.vehicle_brand, form.vehicle_model, form.vehicle_specs.year],
    ([brand, model, year]) => {
        if (props.mode === 'create' && isVehicle.value && !form.isDirty) return;
        if (props.mode === 'create' && isVehicle.value && !form.title && brand && model) {
            form.title = `${brand} ${model}${year ? ` ${year}` : ''}`.trim();
        }
    }
);

const availableSubCategories = computed(() => {
    const cat = props.categories.find((c) => Number(c.id) === Number(form.category_id));
    return cat?.sub_categories ?? [];
});

function toggleRemoveExistingImage(idx) {
    const pos = form.remove_image_indices.indexOf(idx);
    if (pos === -1) {
        form.remove_image_indices.push(idx);
    } else {
        form.remove_image_indices.splice(pos, 1);
    }
}

function submit() {
    const endpoint = props.mode === 'edit' && props.product?.id
        ? `/marketplace-gestion/produits/${props.product.id}`
        : '/marketplace-gestion/produits';

    form.post(endpoint, {
        forceFormData: true,
    });
}
</script>

<template>
    <form @submit.prevent="submit">
        <!-- Sélecteur de type d'annonce : Pièce détachée vs Voiture / Véhicule -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <label class="form-label fw-bold small text-uppercase text-muted mb-3">Type d'annonce sur le Marketplace</label>
                <div class="row g-3">
                    <div class="col-md-6">
                        <button
                            type="button"
                            class="w-100 text-start p-3 rounded-4 border-2 btn"
                            :class="!isVehicle ? 'btn-primary bg-primary-subtle text-dark border-primary shadow-sm' : 'btn-light border text-muted'"
                            @click="switchListingType('part')"
                        >
                            <div class="d-flex align-items-center gap-3">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" :class="!isVehicle ? 'bg-primary text-white' : 'bg-white border text-muted'" style="width: 44px; height: 44px;">
                                    <i class="bi bi-gear-wide-connected fs-5"></i>
                                </span>
                                <div>
                                    <div class="fw-bold">Pièce détachée / Accessoire</div>
                                    <div class="small text-muted">Filtres, freinage, moteur, batterie, pneus, huiles...</div>
                                </div>
                            </div>
                        </button>
                    </div>
                    <div class="col-md-6">
                        <button
                            type="button"
                            class="w-100 text-start p-3 rounded-4 border-2 btn"
                            :class="isVehicle ? 'btn-success bg-success-subtle text-dark border-success shadow-sm' : 'btn-light border text-muted'"
                            @click="switchListingType('vehicle')"
                        >
                            <div class="d-flex align-items-center gap-3">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" :class="isVehicle ? 'bg-success text-white' : 'bg-white border text-muted'" style="width: 44px; height: 44px;">
                                    <i class="bi bi-car-front-fill fs-5"></i>
                                </span>
                                <div>
                                    <div class="fw-bold">Voiture / Véhicule à vendre</div>
                                    <div class="small text-muted">Berline, SUV, 4x4, Pick-up, Utilitaire (neuf ou occasion)</div>
                                </div>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Informations principales -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white py-3 fw-bold">
                <i class="bi me-2" :class="isVehicle ? 'bi-car-front-fill text-success' : 'bi-box-seam text-primary'"></i>
                {{ isVehicle ? 'Informations du véhicule' : 'Informations de la pièce' }}
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">
                            {{ isVehicle ? 'Titre de l\'annonce véhicule *' : 'Titre du produit *' }}
                        </label>
                        <input
                            v-model="form.title"
                            type="text"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.title }"
                            :placeholder="isVehicle ? 'Ex : Toyota RAV4 2020 Automatique Essence — Très propre' : 'Ex : Plaquettes de frein avant Bosch Toyota Corolla'"
                            required
                        />
                        <div v-if="form.errors.title" class="invalid-feedback">{{ form.errors.title }}</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">État *</label>
                        <select v-model="form.condition" class="form-select no-select2" required>
                            <option value="neuf">Neuf</option>
                            <option value="occasion">Occasion</option>
                            <option v-if="!isVehicle" value="adaptable">Adaptable / Équivalent</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Prix (FCFA) *</label>
                        <input
                            v-model.number="form.price"
                            type="number"
                            min="100"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.price }"
                            required
                        />
                        <div v-if="form.errors.price" class="invalid-feedback">{{ form.errors.price }}</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">{{ isVehicle ? 'Quantité disponible *' : 'Stock disponible *' }}</label>
                        <input
                            v-model.number="form.stock_quantity"
                            type="number"
                            min="0"
                            class="form-control"
                            required
                        />
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Pays *</label>
                        <select v-model="form.country_code" class="form-select no-select2" required>
                            <option v-for="c in countries" :key="c.code" :value="c.code">{{ c.name }}</option>
                        </select>
                    </div>

                    <!-- Catégorie & Sous-catégorie -->
                    <div class="col-md-6">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold mb-0">Catégorie *</label>
                            <button type="button" class="btn btn-link btn-sm p-0 small text-decoration-none" @click="creatingMissingCategory = !creatingMissingCategory">
                                {{ creatingMissingCategory ? 'Choisir existante' : '+ Nouvelle catégorie' }}
                            </button>
                        </div>
                        <select v-if="!creatingMissingCategory" v-model="form.category_id" class="form-select no-select2" :class="{ 'is-invalid': form.errors.category_id }">
                            <option value="">Sélectionner...</option>
                            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <input v-else v-model="form.new_category_name" type="text" class="form-control" placeholder="Nom de la nouvelle catégorie..." />
                        <div v-if="form.errors.category_id" class="invalid-feedback d-block">{{ form.errors.category_id }}</div>
                    </div>

                    <div class="col-md-6">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold mb-0">Sous-catégorie</label>
                            <button type="button" class="btn btn-link btn-sm p-0 small text-decoration-none" @click="creatingMissingSubCategory = !creatingMissingSubCategory">
                                {{ creatingMissingSubCategory ? 'Choisir existante' : '+ Nouvelle sous-catégorie' }}
                            </button>
                        </div>
                        <select v-if="!creatingMissingSubCategory" v-model="form.sub_category_id" class="form-select no-select2">
                            <option value="">Aucune</option>
                            <option v-for="sub in availableSubCategories" :key="sub.id" :value="sub.id">{{ sub.name }}</option>
                        </select>
                        <input v-else v-model="form.new_sub_category_name" type="text" class="form-control" placeholder="Nom de la nouvelle sous-catégorie..." />
                    </div>
                </div>
            </div>
        </div>

        <!-- SECTION SPÉCIFIQUE VOITURE -->
        <div v-if="isVehicle" class="card border-0 shadow-sm rounded-4 mb-4 border-start border-4 border-success">
            <div class="card-header bg-white py-3 fw-bold text-success">
                <i class="bi bi-speedometer2 me-2"></i>Fiche technique du véhicule
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Marque *</label>
                        <input v-model="form.vehicle_brand" type="text" class="form-control" placeholder="Ex : Toyota, Mercedes, Hyundai..." required />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Modèle *</label>
                        <input v-model="form.vehicle_model" type="text" class="form-control" placeholder="Ex : RAV4, Corolla, Tucson..." required />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Année *</label>
                        <select v-model.number="form.vehicle_specs.year" class="form-select no-select2" required>
                            <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Kilométrage (km)</label>
                        <input v-model.number="form.vehicle_specs.mileage" type="number" min="0" class="form-control" placeholder="Ex : 85000" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Carburant</label>
                        <select v-model="form.vehicle_specs.fuel" class="form-select no-select2">
                            <option value="essence">Essence</option>
                            <option value="diesel">Diesel</option>
                            <option value="hybride">Hybride</option>
                            <option value="electrique">Électrique</option>
                            <option value="gpl">GPL</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Boîte de vitesses</label>
                        <select v-model="form.vehicle_specs.transmission" class="form-select no-select2">
                            <option value="automatique">Automatique</option>
                            <option value="manuelle">Manuelle</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Couleur</label>
                        <input v-model="form.vehicle_specs.color" type="text" class="form-control" placeholder="Ex : Gris métallisé" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Portes</label>
                        <select v-model.number="form.vehicle_specs.doors" class="form-select no-select2">
                            <option :value="2">2 portes</option>
                            <option :value="3">3 portes</option>
                            <option :value="4">4 portes</option>
                            <option :value="5">5 portes</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Ville où voir la voiture</label>
                        <input v-model="form.vehicle_specs.city" type="text" class="form-control" placeholder="Ex : Douala, Yaoundé..." />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Immatriculation / VIN (optionnel)</label>
                        <input v-model="form.vehicle_specs.vin" type="text" class="form-control text-uppercase" placeholder="Pour badge MboaCar Check" />
                    </div>

                    <div class="col-md-6">
                        <div class="form-check form-switch mt-2">
                            <input id="vehNegotiable" v-model="form.vehicle_specs.negotiable" type="checkbox" class="form-check-input" />
                            <label for="vehNegotiable" class="form-check-label small fw-semibold">Prix négociable</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch mt-2">
                            <input id="vehPapersOk" v-model="form.vehicle_specs.papers_ok" type="checkbox" class="form-check-input" />
                            <label for="vehPapersOk" class="form-check-label small fw-semibold">Dédouané &amp; papiers à jour</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SECTION SPÉCIFIQUE PIÈCE DÉTACHÉE -->
        <div v-else class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white py-3 fw-bold">
                <i class="bi bi-wrench-adjustable text-primary me-2"></i>Référence &amp; Compatibilité véhicule
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Référence / SKU</label>
                        <input v-model="form.sku" type="text" class="form-control" placeholder="Ex : BOSCH-0986494" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Marque de la pièce</label>
                        <input v-model="form.brand" type="text" class="form-control" placeholder="Ex : Bosch, Valeo, Denso..." />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Compatibilité libre</label>
                        <input v-model="form.vehicle_compatibility" type="text" class="form-control" placeholder="Ex : Corolla, Avensis, RAV4" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Marque véhicule</label>
                        <input v-model="form.vehicle_brand" type="text" class="form-control" placeholder="Ex : Toyota" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Modèle véhicule</label>
                        <input v-model="form.vehicle_model" type="text" class="form-control" placeholder="Ex : Corolla" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Année début</label>
                        <select v-model="form.vehicle_year_from" class="form-select no-select2">
                            <option value="">Toutes</option>
                            <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Année fin</label>
                        <select v-model="form.vehicle_year_to" class="form-select no-select2">
                            <option value="">Toutes</option>
                            <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Photos & Description -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white py-3 fw-bold">
                <i class="bi bi-images text-primary me-2"></i>Photos &amp; Description
            </div>
            <div class="card-body p-4">
                <div v-if="mode === 'edit' && product?.existing_images?.length" class="mb-3">
                    <label class="form-label small fw-semibold d-block">Photos actuelles (cliquez sur la corbeille pour retirer)</label>
                    <div class="d-flex flex-wrap gap-3">
                        <div
                            v-for="img in product.existing_images"
                            :key="img.index"
                            class="position-relative border rounded-3 overflow-hidden"
                            :class="form.remove_image_indices.includes(img.index) ? 'opacity-25 border-danger' : ''"
                            style="width: 100px; height: 100px;"
                        >
                            <img :src="img.url" alt="Photo annonce" class="w-100 h-100" style="object-fit: cover;" />
                            <button
                                type="button"
                                class="btn btn-sm position-absolute top-0 end-0 m-1 rounded-circle p-0 d-inline-flex align-items-center justify-content-center"
                                :class="form.remove_image_indices.includes(img.index) ? 'btn-secondary' : 'btn-danger'"
                                style="width: 24px; height: 24px;"
                                :title="form.remove_image_indices.includes(img.index) ? 'Conserver' : 'Supprimer cette photo'"
                                @click="toggleRemoveExistingImage(img.index)"
                            >
                                <i class="bi" :class="form.remove_image_indices.includes(img.index) ? 'bi-arrow-counterclockwise' : 'bi-trash'"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold">
                        {{ mode === 'edit' ? 'Ajouter de nouvelles photos (JPEG, PNG, WebP)' : 'Photos de présentation (JPEG, PNG, WebP)' }}
                    </label>
                    <FileDropzone
                        v-model="form.images"
                        :multiple="true"
                        accept="image/jpeg,image/png,image/webp"
                        :label="isVehicle ? 'Glissez-déposez les photos de la voiture (extérieur, intérieur, compteur...)' : 'Glissez-déposez les photos de la pièce'"
                    />
                    <div v-if="form.errors.images" class="text-danger small mt-1">{{ form.errors.images }}</div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Description détaillée</label>
                    <RichTextEditor v-model="form.description" :placeholder="isVehicle ? 'Décrivez l\'état général, l\'entretien récent, les options (clim, caméra, cuir...)' : 'Décrivez la pièce, la garantie, les références compatibles...'" />
                </div>

                <div v-if="mode === 'edit'" class="form-check form-switch">
                    <input id="prodPublished" v-model="form.is_published" type="checkbox" class="form-check-input" />
                    <label for="prodPublished" class="form-check-label small fw-semibold">Annonce publiée et visible sur le Marketplace</label>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <Link href="/marketplace-gestion/produits" class="btn btn-outline-secondary px-4">
                <i class="bi bi-arrow-left me-1"></i>Retour à mes annonces
            </Link>
            <button type="submit" class="btn btn-primary px-5 py-2 fw-semibold" :disabled="form.processing">
                <span v-if="form.processing" class="spinner-border spinner-border-sm me-2"></span>
                <i v-else class="bi bi-check-lg me-1"></i>
                {{ mode === 'edit' ? 'Enregistrer les modifications' : (isVehicle ? 'Publier la voiture' : 'Publier la pièce') }}
            </button>
        </div>
    </form>
</template>
