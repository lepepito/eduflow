import { displayFormats } from '@/lib/displayFormats';
import { t } from '@/lib/i18n';

// Chiffres arabes occidentaux partout, comme l'usage marocain.
const TAGS: Record<string, string> = {
    fr: 'fr-FR',
    ar: 'ar-MA-u-nu-latn',
    en: 'en-GB',
};

const tag = () => TAGS[document.documentElement.lang] ?? 'fr-FR';

/** Jour et mois en chiffres, dans l'ordre choisi par l'établissement : 22/12/2026 ou 2026-12-22. */
const numericDay = (date: Date) =>
    new Intl.DateTimeFormat(displayFormats().date === 'iso' ? 'sv-SE' : 'fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    }).format(date);

export function formatDate(iso: string | null | undefined, style: 'short' | 'long' | 'full' = 'long'): string {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);

    if (displayFormats().date !== 'text') {
        const day = numericDay(date);

        return style === 'full' ? `${new Intl.DateTimeFormat(tag(), { weekday: 'short' }).format(date)} ${day}` : day;
    }

    const options: Intl.DateTimeFormatOptions =
        style === 'short'
            ? { day: 'numeric', month: 'short' }
            : style === 'long'
              ? { day: 'numeric', month: 'long', year: 'numeric' }
              : { weekday: 'long', day: 'numeric', month: 'long' };

    return new Intl.DateTimeFormat(tag(), options).format(date);
}

export function formatDateTime(iso: string | null | undefined): string {
    if (!iso) {
        return '';
    }

    if (displayFormats().date !== 'text') {
        return `${numericDay(new Date(iso))} ${formatTime(iso)}`;
    }

    return new Intl.DateTimeFormat(tag(), {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
}

export function formatTime(iso: string, withSeconds = false): string {
    return new Intl.DateTimeFormat(tag(), {
        hour: '2-digit',
        minute: '2-digit',
        second: withSeconds ? '2-digit' : undefined,
    }).format(new Date(iso));
}

export function formatRelative(iso: string | null | undefined): string {
    if (!iso) {
        return t('jamais');
    }

    const seconds = (new Date(iso).getTime() - Date.now()) / 1000;
    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];
    const formatter = new Intl.RelativeTimeFormat(tag(), { numeric: 'auto' });

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return formatter.format(Math.round(seconds / size), unit);
        }
    }

    return t("à l'instant");
}

export function formatMoney(cents: number): string {
    return new Intl.NumberFormat(tag(), {
        style: 'currency',
        currency: 'MAD',
        minimumFractionDigits: cents % 100 === 0 ? 0 : 2,
    }).format(cents / 100);
}

export function formatNumber(value: number, digits = 0): string {
    return new Intl.NumberFormat(tag(), {
        maximumFractionDigits: digits,
    }).format(value);
}

/** Une note reçue sur 20, écrite dans l'échelle de l'établissement : 12,5 sur 20 ou 62,5 sur 100. */
export function formatScore(value: number | null | undefined): string {
    return value === null || value === undefined ? '–' : formatNumber((value * displayFormats().scale) / 20, 2);
}

/** Durée en h:mm:ss ou mm:ss, pour les minuteries et les vidéos. */
export function formatClock(totalSeconds: number): string {
    const seconds = Math.max(0, Math.floor(totalSeconds));
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = String(seconds % 60).padStart(2, '0');

    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${String(m).padStart(2, '0')}:${s}`;
}

export function formatDuration(minutes: number): string {
    if (minutes < 60) {
        return t(':count min', { count: minutes });
    }

    const rest = minutes % 60;

    return rest === 0
        ? t(':count h', { count: minutes / 60 })
        : t(':hours h :minutes', { hours: Math.floor(minutes / 60), minutes: String(rest).padStart(2, '0') });
}

export function formatBytes(bytes: number): string {
    const mb = bytes / 1024 / 1024;

    return mb >= 1 ? t(':size Mo', { size: formatNumber(mb, 1) }) : t(':size Ko', { size: formatNumber(bytes / 1024) });
}

/** Date du serveur vers un champ datetime-local, à l'heure du poste. */
export function toLocalInput(iso: string | null | undefined): string {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);

    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}
