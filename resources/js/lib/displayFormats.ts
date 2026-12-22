import { usePage } from '@inertiajs/vue3';

export type DateFormat = 'text' | 'numeric' | 'iso';
export type DisplayFormats = { date: DateFormat; scale: number };

const page = usePage();

/** Format des dates et échelle des notes choisis par l'établissement. Le serveur envoie toujours les notes sur 20. */
export const displayFormats = (): DisplayFormats => page.props?.formats ?? { date: 'text', scale: 20 };

/** « /20 », ou l'échelle choisie. */
export const outOf = () => `/${displayFormats().scale}`;
