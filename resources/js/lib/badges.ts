import { BookOpen, CalendarCheck, Check, Flame, Handshake, Lightbulb, Star, Trophy } from '@lucide/vue';
import { tn } from '@/lib/i18n';

export const BADGE_ICONS = {
    star: Star,
    book: BookOpen,
    check: Check,
    trophy: Trophy,
    flame: Flame,
    handshake: Handshake,
    calendar: CalendarCheck,
    lightbulb: Lightbulb,
} as const;
export const BADGE_TONES = ['blue', 'green', 'red', 'amber'] as const;

export type Criterion = 'points' | 'lesson' | 'quiz' | 'solution' | 'live';
export type BadgeLook = {
    title: string;
    icon: keyof typeof BADGE_ICONS;
    tone: (typeof BADGE_TONES)[number];
};
export type BadgeRule = BadgeLook & { criterion: Criterion; threshold: number };

/** Ce qu'il faut faire pour obtenir un badge, en toutes lettres. */
export function badgeRule(criterion: Criterion, count: number): string {
    switch (criterion) {
        case 'points':
            return tn(count, ':count point', ':count points');
        case 'lesson':
            return tn(count, ':count leçon terminée', ':count leçons terminées');
        case 'quiz':
            return tn(count, ':count quiz réussi', ':count quiz réussis');
        case 'solution':
            return tn(count, ':count réponse retenue au forum', ':count réponses retenues au forum');
        case 'live':
            return tn(count, ':count classe en direct suivie', ':count classes en direct suivies');
    }
}
