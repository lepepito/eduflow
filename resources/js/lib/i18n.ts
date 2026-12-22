import { usePage } from '@inertiajs/vue3';
import type { App } from 'vue';
import { computed, shallowRef } from 'vue';
import { outOf } from '@/lib/displayFormats';

export type Locale = 'fr' | 'ar' | 'en';
type Params = Record<string, string | number>;

/**
 * Les textes de l'interface sont écrits en français dans le code et servent de clé.
 * lang/ar.json et lang/en.json, partagés avec Laravel, donnent leur traduction.
 */
const files = import.meta.glob<Record<string, string>>('../../../lang/{ar,en}.json', { import: 'default' });

const messages = shallowRef<Record<string, string>>({});

export async function loadLocale(locale: string): Promise<void> {
    const file = files[`../../../lang/${locale}.json`];
    messages.value = file ? await file() : {};
}

const isArabic = () => document.documentElement.lang === 'ar';

/**
 * Un titre français dans une phrase arabe : les marques Unicode d'isolement gardent
 * chaque morceau dans son sens de lecture, sans mélanger les chiffres et la ponctuation.
 */
const isolate = (value: string | number) => (isArabic() ? `\u2068${value}\u2069` : String(value));

export function t(key: string, params: Params = {}): string {
    // Les textes parlent de notes sur 20 : l'échelle de l'établissement les remplace. En arabe, « 10/20 »
    // s'inverserait : la fraction se lit d'un bloc, de gauche à droite.
    let text = (messages.value[key] ?? key).replace(/(:\w+)\/20/g, (_, score: string) => {
        const fraction = score + outOf();

        return isArabic() ? `\u2066${fraction}\u2069` : fraction;
    });

    for (const [name, value] of Object.entries(params)) {
        text = text.replaceAll(`:${name}`, isolate(value));
    }

    return text;
}

/** « Karim Berrada, Groupe A, hier » : saute les morceaux vides, avec la virgule de la langue. */
export function join(...parts: (string | number | null | undefined | false)[]): string {
    return parts
        .filter((part) => part !== null && part !== undefined && part !== false && part !== '')
        .map((part) => isolate(part as string | number))
        .join(isArabic() ? '، ' : ', ');
}

/**
 * Choisit entre un texte au singulier et un texte au pluriel. Zéro est singulier en français, pluriel en anglais.
 * `shown` remplace le nombre affiché, quand il faut l'écrire avec une virgule.
 */
export function tn(count: number, one: string, many: string, shown: string | number = count): string {
    const isOne = document.documentElement.lang === 'fr' ? count < 2 : count === 1;

    return t(isOne ? one : many, { count: shown });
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
        app.config.globalProperties.$join = join;
    },
};
