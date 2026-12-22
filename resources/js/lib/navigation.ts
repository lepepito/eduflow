import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    Award,
    BookOpen,
    CalendarClock,
    ClipboardCheck,
    CreditCard,
    DoorOpen,
    FolderOpen,
    Gavel,
    House,
    Layers,
    LayoutDashboard,
    Library,
    LibraryBig,
    Megaphone,
    MessageCircleWarning,
    PenLine,
    ScrollText,
    SlidersHorizontal,
    Users,
} from '@lucide/vue';
import admin from '@/routes/admin';
import { index as catalog } from '@/routes/catalog';
import learn from '@/routes/learn';
import manage from '@/routes/manage';
import proctor from '@/routes/proctor';
import teach from '@/routes/teach';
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
        trainer: {
            role: 'trainer',
            label: 'Mon enseignement',
            items: [
                { title: 'Tableau de bord', href: teach.dashboard(), icon: LayoutDashboard, isHome: true },
                { title: 'Mes cours', href: teach.courses.index(), icon: BookOpen },
                { title: 'Ressources', href: teach.media.index(), icon: FolderOpen },
                { title: 'Banques de questions', href: teach.banks.index(), icon: LibraryBig },
                { title: 'Corrections', href: teach.grading.index(), icon: PenLine, count: pending.grading },
                // Seulement pour un formateur désigné comme surveillant d'une salle.
                ...(pending.rooms && !roles.includes('proctor')
                    ? [{ title: "Salles d'examen", href: proctor.dashboard(), icon: DoorOpen }]
                    : []),
            ],
        },
        manager: {
            role: 'manager',
            label: 'Pilotage',
            items: [
                { title: 'Tableau de bord', href: manage.dashboard(), icon: LayoutDashboard, isHome: true },
                { title: 'Cursus', href: manage.programs.index(), icon: Layers },
                { title: 'Examens', href: manage.exams.index(), icon: CalendarClock },
                { title: 'Jury', href: manage.jury.index(), icon: Gavel },
                { title: 'Recours', href: manage.appeals.index(), icon: MessageCircleWarning, count: pending.appeals },
                { title: 'Certificats', href: manage.certificates.index(), icon: Award },
                { title: 'Annonces', href: manage.announcements.index(), icon: Megaphone },
                { title: 'Journal', href: manage.activity(), icon: ScrollText },
                { title: 'Réglages', href: manage.settings.edit(), icon: SlidersHorizontal },
            ],
        },
        proctor: {
            role: 'proctor',
            label: 'Surveillance',
            items: [{ title: "Salles d'examen", href: proctor.dashboard(), icon: DoorOpen }],
        },
        admin: {
            role: 'admin',
            label: 'Administration',
            items: [
                { title: 'Tableau de bord', href: admin.dashboard(), icon: LayoutDashboard, isHome: true },
                { title: 'Comptes', href: admin.users.index(), icon: Users },
                { title: 'Ventes', href: admin.commerce.index(), icon: CreditCard },
                { title: 'Journal', href: admin.activity(), icon: ScrollText },
            ],
        },
    };

    return (Object.keys(sections) as Role[]).filter((role) => roles.includes(role)).map((role) => sections[role]);
}
