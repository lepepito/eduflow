import { beforeEach, describe, expect, it } from 'vite-plus/test';
import { join, loadLocale, t, tn } from '@/lib/i18n';

const speak = async (locale: string) => {
    document.documentElement.lang = locale;
    await loadLocale(locale);
};
const visible = (text: string) => text.replace(/[\u2066-\u2069]/g, '');

describe('textes de l’interface', () => {
    beforeEach(() => speak('fr'));

    it('affiche le français, qui sert de clé', () => {
        expect(t(':count leçons', { count: 3 })).toBe('3 leçons');
        expect(t('Texte sans traduction')).toBe('Texte sans traduction');
    });

    it('accorde zéro selon la langue', async () => {
        expect(tn(0, ':count leçon', ':count leçons')).toBe('0 leçon');
        await speak('en');
        expect(tn(0, ':count leçon', ':count leçons')).toBe('0 lessons');
        expect(tn(1, ':count leçon', ':count leçons')).toBe('1 lesson');
    });

    it('assemble les morceaux non vides, avec la virgule de la langue', async () => {
        expect(join('Karim', null, '', 0, false, 'Groupe A')).toBe('Karim, 0, Groupe A');
        await speak('ar');
        expect(visible(join('Karim', 'Groupe A'))).toBe('Karim، Groupe A');
    });

    it('isole les mots français dans une phrase arabe', async () => {
        await speak('ar');
        expect(t(':name est inscrit.', { name: 'Salma' })).toContain('\u2068Salma\u2069');
    });
});
