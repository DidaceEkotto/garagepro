<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    modelValue: { type: [String, Number, null], default: '' },
    repairOrders: { type: Array, default: () => [] },
    valueField: { type: String, default: 'id' }, // 'id' | 'order_number'
    placeholder: { type: String, default: 'Taper le N° d\'OR (ex: OR-YDE-...)...' },
    required: { type: Boolean, default: false },
    isInvalid: { type: Boolean, default: false },
    allowEmpty: { type: Boolean, default: true },
    inputClass: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue']);

const rootEl = ref(null);
const open = ref(false);
const query = ref('');

function syncQueryFromModel() {
    if (props.modelValue === '' || props.modelValue === null || props.modelValue === undefined) {
        if (props.valueField === 'order_number') {
            query.value = '';
        } else {
            query.value = '';
        }
        return;
    }

    if (props.valueField === 'order_number') {
        query.value = String(props.modelValue);
        return;
    }

    const match = (props.repairOrders ?? []).find(
        (ro) => Number(ro.id) === Number(props.modelValue)
    );
    if (match) {
        const extra = match.vehicle?.license_plate ? ` (${match.vehicle.license_plate})` : '';
        query.value = `${match.order_number}${extra}`;
    }
}

watch(() => [props.modelValue, props.repairOrders], syncQueryFromModel, { immediate: true });

const filteredOrders = computed(() => {
    const q = query.value.trim().toLowerCase();
    const list = props.repairOrders ?? [];
    if (!q) return list.slice(0, 20);
    return list
        .filter((ro) => {
            const num = String(ro.order_number || '').toLowerCase();
            const plate = String(ro.vehicle?.license_plate || '').toLowerCase();
            const cust = String(ro.customer?.name || '').toLowerCase();
            return num.includes(q) || plate.includes(q) || cust.includes(q);
        })
        .slice(0, 20);
});

function onInput(event) {
    const val = event.target.value;
    query.value = val;
    open.value = true;

    if (props.valueField === 'order_number') {
        emit('update:modelValue', val);
    } else if (val.trim() === '') {
        emit('update:modelValue', '');
    } else {
        const exact = (props.repairOrders ?? []).find(
            (ro) => String(ro.order_number || '').toLowerCase() === val.trim().toLowerCase()
        );
        if (exact) {
            emit('update:modelValue', exact.id);
        }
    }
}

function selectOrder(ro) {
    if (props.valueField === 'order_number') {
        query.value = ro.order_number;
        emit('update:modelValue', ro.order_number);
    } else {
        const extra = ro.vehicle?.license_plate ? ` (${ro.vehicle.license_plate})` : '';
        query.value = `${ro.order_number}${extra}`;
        emit('update:modelValue', ro.id);
    }
    open.value = false;
}

function clearSelection() {
    query.value = '';
    emit('update:modelValue', '');
    open.value = false;
}

function handleClickOutside(e) {
    if (rootEl.value && !rootEl.value.contains(e.target)) {
        open.value = false;
    }
}

onMounted(() => document.addEventListener('click', handleClickOutside));
onBeforeUnmount(() => document.removeEventListener('click', handleClickOutside));
</script>

<template>
    <div ref="rootEl" class="position-relative">
        <div class="input-group">
            <input
                :value="query"
                type="text"
                class="form-control"
                :class="[inputClass, { 'is-invalid': isInvalid }]"
                :placeholder="placeholder"
                :required="required"
                autocomplete="off"
                @focus="open = true"
                @input="onInput"
            />
            <button
                v-if="allowEmpty && query"
                type="button"
                class="btn btn-outline-secondary"
                title="Effacer"
                @click="clearSelection"
            >
                &times;
            </button>
        </div>

        <div
            v-if="open"
            class="dropdown-menu show w-100 shadow-sm border mt-1 p-0"
            style="max-height: 220px; overflow-y: auto; z-index: 1060;"
        >
            <button
                v-for="ro in filteredOrders"
                :key="`ro-opt-${ro.id}`"
                type="button"
                class="dropdown-item d-flex justify-content-between align-items-center py-2 small"
                @mousedown.prevent="selectOrder(ro)"
            >
                <span class="fw-semibold text-primary">{{ ro.order_number }}</span>
                <span class="text-muted text-truncate ms-2" style="max-width: 55%;">
                    {{ [ro.vehicle?.license_plate, ro.customer?.name].filter(Boolean).join(' · ') }}
                </span>
            </button>
            <div v-if="!filteredOrders.length" class="px-3 py-2 small text-muted">
                Aucun OR trouvé dans votre garage.
            </div>
        </div>
    </div>
</template>
