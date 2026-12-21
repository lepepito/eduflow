import { usePage } from '@inertiajs/vue3';
import type { App } from 'vue';
import { computed, shallowRef } from 'vue';

export type Locale = 'fr' | 'ar' | 'en';
type Params = Record<string, string | number>;

/**
 * Les textes de l'interface sont écrits en français dans le code et servent de clé.
 * lang/ar.json et lang/en.json, partagés avec Laravel, donnent leur traduction.
 */
const files = import.meta.glob<Record<string, string>>(
    '../../../lang/{ar,en}.json',
    { import: 'default' },
);

const messages = shallowRef<Record<string, string>>({});

export async function loadLocale(locale: string): Promise<void> {
    const file = files[`../../../lang/${locale}.json`];
    messages.value = file ? await file() : {};
}

export function t(key: string, params: Params = {}): string {
    let text = messages.value[key] ?? key;

    for (const [name, value] of Object.entries(params)) {
        text = text.replaceAll(`:${name}`, String(value));
    }

    return text;
}

/** Choisit entre un texte au singulier et un texte au pluriel. */
export function tn(count: number, one: string, many: string): string {
    return t(count < 2 ? one : many, { count });
}

export function useLocale() {
    const page = usePage();
    const locale = computed(() => (page.props.locale as Locale) ?? 'fr');

    return {
        locale,
        isRtl: computed(() => locale.value === 'ar'),
    };
}

export const i18n = {
    install(app: App): void {
        app.config.globalProperties.$t = t;
        app.config.globalProperties.$tn = tn;
    },
};
