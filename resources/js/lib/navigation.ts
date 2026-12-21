import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    Award,
    BookOpen,
    CalendarClock,
    ClipboardCheck,
    CreditCard,
    House,
    Library,
} from '@lucide/vue';
import { index as catalog } from '@/routes/catalog';
import learn from '@/routes/learn';
import type { Role } from '@/types';

export type NavEntry = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
    isHome?: boolean;
    count?: number;
};

export type NavSection = { role: Role; label: string; items: NavEntry[] };

/** Menu de chaque rôle. Une personne qui a deux rôles voit les deux menus. */
export function navigationFor(roles: Role[], pending: Record<string, number> = {}): NavSection[] {
    const sections: Record<Role, NavSection> = {
        learner: {
            role: 'learner',
            label: 'Mes études',
            items: [
                { title: 'Accueil', href: learn.dashboard(), icon: House, isHome: true },
                { title: 'Mes cours', href: learn.courses.index(), icon: BookOpen },
                { title: 'Évaluations', href: learn.evaluations.index(), icon: CalendarClock },
                { title: 'Notes', href: learn.grades(), icon: ClipboardCheck },
                { title: 'Certificats', href: learn.certificates(), icon: Award },
                { title: 'Paiements', href: learn.orders(), icon: CreditCard },
                { title: 'Catalogue', href: catalog(), icon: Library },
            ],
        },
        trainer: { role: 'trainer', label: 'Mon enseignement', items: [] },
        manager: { role: 'manager', label: 'Responsable pédagogique', items: [] },
        proctor: { role: 'proctor', label: 'Surveillance', items: [] },
        admin: { role: 'admin', label: 'Administration', items: [] },
    };

    return (Object.keys(sections) as Role[]).filter((role) => roles.includes(role)).map((role) => sections[role]);
}
