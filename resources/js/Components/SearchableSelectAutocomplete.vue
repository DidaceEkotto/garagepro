<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    modelValue: { type: [String, Number, null], default: '' },
    options: { type: Array, default: () => [] },
    labelKey: { type: String, default: 'name' },
    secondaryKey: { type: String, default: '' },
    valueKey: { type: String, default: 'id' },
    formatOption: { type: Function, default: null },
    placeholder: { type: String, default: 'Commencer à saisir pour rechercher...' },
    emptyText: { type: String, default: 'Aucun résultat trouvé.' },
    required: { type: Boolean, default: false },
    allowEmpty: { type: Boolean, default: true },
    inputClass: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);

const rootEl = ref(null);
const open = ref(false);
const query = ref('');

function optionLabel(item) {
    if (!item) return '';
    if (props.formatOption) return props.formatOption(item);
    const main = item[props.labelKey] ?? '';
    const extra = props.secondaryKey && item[props.secondaryKey] ? ` (${item[props.secondaryKey]})` : '';
    return `${main}${extra}`;
}

function syncQueryFromModel() {
    if (props.modelValue === '' || props.modelValue === null || props.modelValue === undefined) {
        query.value = '';
        return;
    }
    const match = (props.options ?? []).find(
        (opt) => String(opt[props.valueKey]) === String(props.modelValue)
    );
    if (match) {
        query.value = optionLabel(match);
    }
}

watch(() => [props.modelValue, props.options], syncQueryFromModel, { immediate: true });

const filteredOptions = computed(() => {
    const q = query.value.trim().toLowerCase();
    const list = props.options ?? [];
    if (!q) return list.slice(0, 30);
    return list
        .filter((opt) => optionLabel(opt).toLowerCase().includes(q))
        .slice(0, 30);
});

function onInput(event) {
    const val = event.target.value;
    query.value = val;
    open.value = true;

    if (val.trim() === '') {
        emit('update:modelValue', '');
        return;
    }

    const exact = (props.options ?? []).find(
        (opt) => optionLabel(opt).toLowerCase() === val.trim().toLowerCase()
    );
    if (exact) {
        emit('update:modelValue', exact[props.valueKey]);
    }
}

function selectOption(opt) {
    query.value = optionLabel(opt);
    emit('update:modelValue', opt[props.valueKey]);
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
        syncQueryFromModel();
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
                :class="inputClass"
                :placeholder="placeholder"
                :required="required && !modelValue"
                :disabled="disabled"
                autocomplete="off"
                @focus="open = true"
                @input="onInput"
            />
            <button
                v-if="allowEmpty && query && !disabled"
                type="button"
                class="btn btn-outline-secondary"
                title="Effacer"
                @click="clearSelection"
            >
                &times;
            </button>
        </div>

        <div
            v-if="open && !disabled"
            class="dropdown-menu show w-100 shadow-sm border mt-1 p-0"
            style="max-height: 220px; overflow-y: auto; z-index: 1065;"
        >
            <button
                v-for="opt in filteredOptions"
                :key="`opt-${opt[valueKey]}`"
                type="button"
                class="dropdown-item py-2 small text-truncate"
                @mousedown.prevent="selectOption(opt)"
            >
                {{ optionLabel(opt) }}
            </button>
            <div v-if="!filteredOptions.length" class="px-3 py-2 small text-muted">
                {{ emptyText }}
            </div>
        </div>
    </div>
</template>
