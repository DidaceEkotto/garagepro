import { ref, watch } from 'vue';

/**
 * Persiste l'onglet actif dans la barre d'adresse (?tab=...) sans recharger la page
 * afin de conserver exactement l'onglet courant lors d'une actualisation (F5).
 */
export function usePersistentTab(paramName = 'tab', defaultValue = '', allowedValues = []) {
    const readInitial = () => {
        if (typeof window === 'undefined') return defaultValue;
        const val = new URLSearchParams(window.location.search).get(paramName);
        if (!val) return defaultValue;
        if (Array.isArray(allowedValues) && allowedValues.length > 0 && !allowedValues.includes(val)) {
            return defaultValue;
        }
        return val;
    };

    const tab = ref(readInitial());

    watch(tab, (next) => {
        if (typeof window === 'undefined') return;
        const url = new URL(window.location.href);
        if (next && next !== defaultValue) {
            url.searchParams.set(paramName, next);
        } else {
            url.searchParams.delete(paramName);
        }
        window.history.replaceState(window.history.state, '', url.toString());
    });

    return tab;
}
