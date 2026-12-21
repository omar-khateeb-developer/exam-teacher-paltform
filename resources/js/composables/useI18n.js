import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export function useI18n() {
    const page = usePage();
    const locale = computed(() => page.props.locale || 'ar');
    const dir = computed(() => page.props.dir || 'rtl');
    const translations = computed(() => page.props.translations || {});

    function t(key) {
        return translations.value[key] ?? key;
    }

    return { locale, dir, t };
}
