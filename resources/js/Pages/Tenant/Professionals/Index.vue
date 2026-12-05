<script setup>
import DatePickerInput from '@/Components/DatePickerInput.vue';
import FileDropzone from '@/Components/FileDropzone.vue';
import PhoneInput from '@/Components/PhoneInput.vue';
import StaticModal from '@/Components/StaticModal.vue';
import { useConfirm } from '@/composables/useConfirm';
import { useLightbox } from '@/composables/useLightbox';
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const { openLightbox } = useLightbox();

const props = defineProps({
    professionals: Array,
    agencies: Array,
    availableRoles: Array,
    menuCatalog: { type: Array, default: () => [] },
    roleDefaultMenus: { type: Object, default: () => ({}) },
    canManage: Boolean,
});

const showPassword = ref(false);
const showPasswordConfirmation = ref(false);

const allMenuKeys = computed(() =>
    (props.menuCatalog || []).flatMap((g) => (g.items || []).map((i) => i.key))
);

function defaultMenusFor(role) {
    return [...(props.roleDefaultMenus?.[role] ?? allMenuKeys.value)];
}

const form = useForm({
    name: '',
    email: '',
    phone: '',
    role: 'mecanicien',
    agency_id: props.agencies?.[0]?.id ?? '',
    gender: 'M',
    marital_status: 'celibataire',
    birth_date: '',
    birth_place: '',
    base_salary: 150000,
    commission_rate: 5,
    photo: null,
    password: '',
    password_confirmation: '',
    has_custom_menus: true,
    allowed_menus: defaultMenusFor('mecanicien'),
});

watch(
    () => form.role,
    (newRole) => {
        form.allowed_menus = defaultMenusFor(newRole);
    }
);

function toggleMenu(targetForm, key) {
    const idx = targetForm.allowed_menus.indexOf(key);
    if (idx === -1) {
        targetForm.allowed_menus.push(key);
    } else {
        targetForm.allowed_menus.splice(idx, 1);
    }
}

function selectAllMenus(targetForm) {
    targetForm.allowed_menus = [...allMenuKeys.value];
}

function clearAllMenus(targetForm) {
    targetForm.allowed_menus = [];
}

function applyRolePreset(targetForm) {
    targetForm.allowed_menus = defaultMenusFor(targetForm.role);
}

const passwordMismatch = computed(() =>
    Boolean(form.password_confirmation) && form.password !== form.password_confirmation
);

const formErrorList = computed(() => Object.values(form.errors || {}).filter(Boolean));
const editFormErrorList = computed(() => Object.values(editForm.errors || {}).filter(Boolean));

function scrollModalToTop(modalId) {
    const body = document.querySelector(`#${modalId} .modal-body`);
    if (body) body.scrollTo({ top: 0, behavior: 'smooth' });
}

function createProfessional() {
    if (form.password !== form.password_confirmation) {
        form.setError('password_confirmation', 'Les mots de passe ne correspondent pas.');
        return;
    }
    form.clearErrors('password_confirmation');
    form.post('/professionnels', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('name', 'email', 'phone', 'birth_date', 'birth_place', 'photo', 'password', 'password_confirmation');
            form.allowed_menus = defaultMenusFor(form.role);
            const modalEl = document.getElementById('modalAddProfessional');
            if (modalEl && window.bootstrap) {
                window.bootstrap.Modal.getInstance(modalEl)?.hide();
            }
        },
        onError: () => scrollModalToTop('modalAddProfessional'),
    });
}

const editingId = ref(null);

const editForm = useForm({
    _method: 'PUT',
    name: '',
    email: '',
    phone: '',
    role: 'mecanicien',
    agency_id: '',
    gender: 'M',
    marital_status: 'celibataire',
    birth_date: '',
    birth_place: '',
    base_salary: 0,
    commission_rate: 0,
    photo: null,
    has_custom_menus: true,
    allowed_menus: [],
});

function openEdit(p) {
    editingId.value = p.id;
    editForm.name = p.name;
    editForm.email = p.email;
    editForm.phone = p.phone ?? '';
    const r = p.role ?? p.roles?.[0] ?? 'mecanicien';
    editForm.role = r;
    editForm.agency_id = p.default_agency_id ?? props.agencies?.[0]?.id ?? '';
    editForm.gender = p.gender ?? 'M';
    editForm.marital_status = p.marital_status ?? 'celibataire';
    editForm.birth_date = p.birth_date ?? '';
    editForm.birth_place = p.birth_place ?? '';
    editForm.base_salary = p.base_salary ?? 0;
    editForm.commission_rate = p.commission_rate ?? 0;
    editForm.photo = null;
    editForm.has_custom_menus = true;
    editForm.allowed_menus = Array.isArray(p.allowed_menus) ? [...p.allowed_menus] : defaultMenusFor(r);
}

function updateProfessional() {
    if (!editingId.value) return;
    editForm.post(`/professionnels/${editingId.value}`, {
        forceFormData: true,
        onSuccess: () => {
            window.bootstrap?.Modal.getInstance(document.getElementById('modalEditProfessional'))?.hide();
        },
    });
}

const { askConfirm } = useConfirm();

function toggleActive(id) {
    askConfirm({
        title: 'Changer le statut du compte',
        message: 'Voulez-vous vraiment activer ou suspendre ce compte professionnel ?',
        confirmLabel: 'Confirmer',
        confirmClass: 'btn-primary',
        onConfirm: () => router.post(`/professionnels/${id}/statut`),
    });
}

function resetPassword(p) {
    askConfirm({
        title: 'Réinitialiser le mot de passe',
        message: `Voulez-vous vraiment réinitialiser le mot de passe de ${p.name} à 00000000 ?`,
        confirmLabel: 'Réinitialiser',
        confirmClass: 'btn-warning text-dark',
        onConfirm: () => router.post(`/professionnels/${p.id}/reinitialiser-mot-de-passe`),
    });
}
</script>

<template>
    <Head title="Professionnels" />

    <TenantLayout>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h4 fw-bold mb-0">Professionnels &amp; Équipe</h1>
                <p class="text-muted small mb-0">Comptes utilisateurs et fiches RH complètes (salaire, commissions, état civil)</p>
            </div>
            <button
                v-if="canManage"
                type="button"
                class="btn btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#modalAddProfessional"
            >
                <i class="bi bi-person-plus me-1"></i>Ajouter un professionnel
            </button>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Professionnel</th>
                                <th>Rôle &amp; Agence</th>
                                <th>État civil</th>
                                <th class="text-end">Salaire / Com.</th>
                                <th>Statut</th>
                                <th v-if="canManage" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in professionals" :key="p.id">
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img
                                            v-if="p.photo_url"
                                            :src="p.photo_url"
                                            :alt="p.name"
                                            class="rounded-circle border"
                                            style="width: 36px; height: 36px; object-fit: cover; cursor: zoom-in;"
                                            title="Cliquer pour agrandir"
                                            @click="openLightbox([p.photo_url], 0, p.name)"
                                        />
                                        <div v-else class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center fw-bold" style="width: 36px; height: 36px;">
                                            {{ p.name?.charAt(0)?.toUpperCase() }}
                                        </div>
                                        <div>
                                            <div class="fw-semibold">{{ p.name }}</div>
                                            <div class="small text-muted">{{ p.email }} • {{ p.phone ?? '-' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span v-if="p.is_owner" class="badge bg-dark me-1">Propriétaire</span>
                                    <span v-for="r in p.roles" :key="r" class="badge bg-primary me-1">{{ r }}</span>
                                    <span v-if="!p.is_owner && Array.isArray(p.allowed_menus)" class="badge bg-success-subtle text-success border border-success-subtle">
                                        <i class="bi bi-check2-square me-1"></i>{{ p.allowed_menus.length }} menu(s)
                                    </span>
                                    <div class="small text-muted">{{ p.default_agency ?? '-' }}</div>
                                </td>
                                <td class="small">
                                    <div>{{ p.gender === 'F' ? 'Féminin' : (p.gender === 'M' ? 'Masculin' : '-') }} • {{ p.marital_status ?? '-' }}</div>
                                    <div class="text-muted">{{ p.birth_date ?? '' }} {{ p.birth_place ? 'à ' + p.birth_place : '' }}</div>
                                </td>
                                <td class="text-end small">
                                    <div class="fw-semibold">{{ new Intl.NumberFormat('fr-FR').format(p.base_salary ?? 0) }} FCFA</div>
                                    <div class="text-muted">{{ p.commission_rate ?? 0 }} % com.</div>
                                </td>
                                <td>
                                    <span class="badge" :class="p.is_active ? 'bg-success' : 'bg-secondary'">
                                        {{ p.is_active ? 'Actif' : 'Inactif' }}
                                    </span>
                                </td>
                                <td v-if="canManage" class="text-end text-nowrap">
                                    <template v-if="!p.is_owner">
                                        <button
                                            type="button"
                                            class="btn btn-outline-primary btn-sm me-1"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditProfessional"
                                            @click="openEdit(p)"
                                        >
                                            Modifier
                                        </button>
                                        <button type="button" class="btn btn-outline-warning btn-sm me-1" title="Générer un mot de passe temporaire aléatoire" @click="resetPassword(p)">
                                            Réinitialiser MDP
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="toggleActive(p.id)">
                                            {{ p.is_active ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </template>
                                    <span v-else class="badge bg-light text-muted border">Compte principal protégé</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Static Modal : Ajouter un professionnel -->
        <StaticModal id="modalAddProfessional" title="Nouveau professionnel (Compte + Fiche RH)" size="modal-lg">
            <form @submit.prevent="createProfessional">
                <div v-if="formErrorList.length" class="alert alert-danger small py-2 mb-3">
                    <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Veuillez corriger les erreurs suivantes :</div>
                    <ul class="mb-0 ps-3">
                        <li v-for="(err, idx) in formErrorList" :key="`add-err-${idx}`">{{ err }}</li>
                    </ul>
                </div>
                <div v-if="!agencies || agencies.length === 0" class="alert alert-warning small py-2 mb-3">
                    Aucune agence active trouvée. Veuillez d'abord activer une agence dans le menu <strong>Agences</strong>.
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small">Nom complet</label>
                        <input v-model="form.name" type="text" class="form-control" :class="{ 'is-invalid': form.errors.name }" required />
                        <div v-if="form.errors.name" class="invalid-feedback">{{ form.errors.name }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Adresse e-mail</label>
                        <input v-model="form.email" type="email" class="form-control" :class="{ 'is-invalid': form.errors.email }" required />
                        <div v-if="form.errors.email" class="invalid-feedback">{{ form.errors.email }}</div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small">Téléphone</label>
                        <PhoneInput v-model="form.phone" :is-invalid="!!form.errors.phone" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Rôle métier</label>
                        <select v-model="form.role" class="form-select">
                            <option v-for="r in availableRoles" :key="r.value" :value="r.value">{{ r.label }}</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Agence</label>
                        <select v-model="form.agency_id" class="form-select" required>
                            <option v-for="a in agencies" :key="a.id" :value="a.id">{{ a.name }}</option>
                        </select>
                    </div>
                </div>

                <!-- Sélection granulaire des menus de la barre latérale -->
                <div class="border rounded-3 p-3 bg-light mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div>
                            <div class="fw-bold small text-dark">
                                <i class="bi bi-list-check text-primary me-1"></i>Accès aux menus (barre latérale gauche)
                                <span class="badge bg-primary ms-1">{{ form.allowed_menus.length }} / {{ allMenuKeys.length }}</span>
                            </div>
                            <div class="text-muted" style="font-size: 0.75rem;">
                                Cochez uniquement les menus auxquels ce professionnel aura accès. Le rôle métier ci-dessus sert de pré-remplissage modifiable.
                            </div>
                        </div>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-primary" @click="selectAllMenus(form)">Tout cocher</button>
                            <button type="button" class="btn btn-outline-secondary" @click="clearAllMenus(form)">Tout décocher</button>
                        </div>
                    </div>

                    <div class="row g-2" style="max-height: 260px; overflow-y: auto;">
                        <div v-for="group in menuCatalog" :key="`add-${group.group}`" class="col-12">
                            <div class="fw-semibold text-uppercase text-muted border-bottom pb-1 mb-1 mt-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                                {{ group.group }}
                            </div>
                            <div class="row g-1">
                                <div v-for="item in group.items" :key="`add-m-${item.key}`" class="col-sm-6 col-md-4">
                                    <label
                                        class="d-flex align-items-center gap-2 p-1 px-2 rounded-2 border bg-white small mb-0"
                                        :class="form.allowed_menus.includes(item.key) ? 'border-primary bg-primary-subtle' : ''"
                                        style="cursor: pointer;"
                                    >
                                        <input
                                            type="checkbox"
                                            class="form-check-input mt-0 flex-shrink-0"
                                            :checked="form.allowed_menus.includes(item.key)"
                                            @change="toggleMenu(form, item.key)"
                                        />
                                        <i class="bi text-primary flex-shrink-0" :class="item.icon"></i>
                                        <span class="text-truncate" :title="item.label">{{ item.label }}</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label small">Sexe</label>
                        <select v-model="form.gender" class="form-select">
                            <option value="M">Masculin</option>
                            <option value="F">Féminin</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Statut matrimonial</label>
                        <select v-model="form.marital_status" class="form-select">
                            <option value="celibataire">Célibataire</option>
                            <option value="marie">Marié(e)</option>
                            <option value="divorce">Divorcé(e)</option>
                            <option value="veuf">Veuf / Veuve</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Date de naissance</label>
                        <DatePickerInput v-model="form.birth_date" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Lieu de naissance</label>
                        <input v-model="form.birth_place" type="text" class="form-control" placeholder="Douala" />
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small">Salaire de base (FCFA)</label>
                        <input v-model.number="form.base_salary" type="number" min="0" class="form-control" required />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Commission (%)</label>
                        <input v-model="form.commission_rate" type="number" step="0.5" min="0" max="100" class="form-control" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Photo (facultatif)</label>
                        <FileDropzone v-model="form.photo" label="Glisser-déposer une photo" />
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label small">Mot de passe initial</label>
                        <div class="input-group">
                            <input
                                v-model="form.password"
                                :type="showPassword ? 'text' : 'password'"
                                class="form-control"
                                :class="{ 'is-invalid': form.errors.password }"
                                minlength="8"
                                required
                            />
                            <button type="button" class="btn btn-outline-secondary" @click="showPassword = !showPassword">
                                <i :class="showPassword ? 'bi bi-eye-slash' : 'bi bi-eye'"></i>
                            </button>
                            <div v-if="form.errors.password" class="invalid-feedback">{{ form.errors.password }}</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Confirmer le mot de passe</label>
                        <div class="input-group">
                            <input
                                v-model="form.password_confirmation"
                                :type="showPasswordConfirmation ? 'text' : 'password'"
                                class="form-control"
                                :class="{ 'is-invalid': passwordMismatch || form.errors.password_confirmation }"
                                minlength="8"
                                required
                            />
                            <button type="button" class="btn btn-outline-secondary" @click="showPasswordConfirmation = !showPasswordConfirmation">
                                <i :class="showPasswordConfirmation ? 'bi bi-eye-slash' : 'bi bi-eye'"></i>
                            </button>
                            <div v-if="passwordMismatch || form.errors.password_confirmation" class="invalid-feedback">
                                {{ form.errors.password_confirmation || 'Les mots de passe ne correspondent pas.' }}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="form.processing || !agencies || agencies.length === 0">
                        <span v-if="form.processing" class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                        {{ form.processing ? 'Enregistrement...' : 'Enregistrer le professionnel' }}
                    </button>
                </div>
            </form>
        </StaticModal>

        <!-- Static Modal : Modifier un professionnel -->
        <StaticModal id="modalEditProfessional" title="Modifier le professionnel" size="modal-lg">
            <form @submit.prevent="updateProfessional">
                <div v-if="editFormErrorList.length" class="alert alert-danger small py-2 mb-3">
                    <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Veuillez corriger les erreurs suivantes :</div>
                    <ul class="mb-0 ps-3">
                        <li v-for="(err, idx) in editFormErrorList" :key="`edit-err-${idx}`">{{ err }}</li>
                    </ul>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small">Nom complet</label>
                        <input v-model="editForm.name" type="text" class="form-control" required />
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Adresse e-mail</label>
                        <input v-model="editForm.email" type="email" class="form-control" required />
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small">Téléphone</label>
                        <PhoneInput v-model="editForm.phone" :is-invalid="!!editForm.errors.phone" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Rôle métier</label>
                        <select v-model="editForm.role" class="form-select">
                            <option v-for="r in availableRoles" :key="r.value" :value="r.value">{{ r.label }}</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Agence</label>
                        <select v-model="editForm.agency_id" class="form-select" required>
                            <option v-for="a in agencies" :key="a.id" :value="a.id">{{ a.name }}</option>
                        </select>
                    </div>
                </div>

                <!-- Modification des menus autorisés -->
                <div class="border rounded-3 p-3 bg-light mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div>
                            <div class="fw-bold small text-dark">
                                <i class="bi bi-list-check text-primary me-1"></i>Menus autorisés dans la barre latérale
                                <span class="badge bg-primary ms-1">{{ editForm.allowed_menus.length }} / {{ allMenuKeys.length }}</span>
                            </div>
                            <div class="text-muted" style="font-size: 0.75rem;">
                                Cochez ou décochez librement les accès de ce professionnel (effet immédiat).
                            </div>
                        </div>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-info text-dark" @click="applyRolePreset(editForm)">Modèle du rôle</button>
                            <button type="button" class="btn btn-outline-primary" @click="selectAllMenus(editForm)">Tout cocher</button>
                            <button type="button" class="btn btn-outline-secondary" @click="clearAllMenus(editForm)">Tout décocher</button>
                        </div>
                    </div>

                    <div class="row g-2" style="max-height: 260px; overflow-y: auto;">
                        <div v-for="group in menuCatalog" :key="`edit-${group.group}`" class="col-12">
                            <div class="fw-semibold text-uppercase text-muted border-bottom pb-1 mb-1 mt-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">
                                {{ group.group }}
                            </div>
                            <div class="row g-1">
                                <div v-for="item in group.items" :key="`edit-m-${item.key}`" class="col-sm-6 col-md-4">
                                    <label
                                        class="d-flex align-items-center gap-2 p-1 px-2 rounded-2 border bg-white small mb-0"
                                        :class="editForm.allowed_menus.includes(item.key) ? 'border-primary bg-primary-subtle' : ''"
                                        style="cursor: pointer;"
                                    >
                                        <input
                                            type="checkbox"
                                            class="form-check-input mt-0 flex-shrink-0"
                                            :checked="editForm.allowed_menus.includes(item.key)"
                                            @change="toggleMenu(editForm, item.key)"
                                        />
                                        <i class="bi text-primary flex-shrink-0" :class="item.icon"></i>
                                        <span class="text-truncate" :title="item.label">{{ item.label }}</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label small">Sexe</label>
                        <select v-model="editForm.gender" class="form-select">
                            <option value="M">Masculin</option>
                            <option value="F">Féminin</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Statut matrimonial</label>
                        <select v-model="editForm.marital_status" class="form-select">
                            <option value="celibataire">Célibataire</option>
                            <option value="marie">Marié(e)</option>
                            <option value="divorce">Divorcé(e)</option>
                            <option value="veuf">Veuf / Veuve</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Date naissance</label>
                        <DatePickerInput v-model="editForm.birth_date" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Lieu naissance</label>
                        <input v-model="editForm.birth_place" type="text" class="form-control" />
                    </div>
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label small">Salaire (FCFA)</label>
                        <input v-model.number="editForm.base_salary" type="number" min="0" class="form-control" required />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Commission (%)</label>
                        <input v-model="editForm.commission_rate" type="number" step="0.5" min="0" max="100" class="form-control" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Nouvelle photo (facultatif)</label>
                        <FileDropzone v-model="editForm.photo" label="Glisser-déposer une photo" />
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4" :disabled="editForm.processing">Enregistrer</button>
                </div>
            </form>
        </StaticModal>
    </TenantLayout>
</template>
