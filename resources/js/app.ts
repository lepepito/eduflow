import { createInertiaApp, router, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { i18n, loadLocale, t } from '@/lib/i18n';
import { rememberReader, startOffline } from '@/lib/offline';

const appName = import.meta.env.VITE_APP_NAME || 'EduFlow';

// Les traductions sont chargées avant le premier affichage, pour ne pas voir passer le français.
await loadLocale(document.documentElement.lang);

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // L'examen, la classe en direct et la page de paiement occupent tout l'écran.
            case name.startsWith('exam/'):
            case name.startsWith('live/'):
            case name === 'checkout/Simulated':
                return null;
            case name.startsWith('public/'):
                return PublicLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.use(i18n);
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#e0405a',
    },
}).then(() => Promise.all([startOffline(), rememberReader(usePage().props.auth.user?.id ?? null)]));

// La langue et la personne peuvent changer d'une page à l'autre (menu, connexion) : le document suit.
router.on('success', (event) => {
    const { locale, auth } = event.detail.page.props;
    void rememberReader(auth.user?.id ?? null);

    if (locale && locale !== document.documentElement.lang) {
        document.documentElement.lang = locale;
        document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr';
        void loadLocale(locale);
    }
});

// Une page ni en ligne ni gardée sur l'appareil : on le dit, sans quitter l'écran en cours.
router.on('networkError', (event) => {
    event.preventDefault();
    toast.error(t("Pas de connexion. Cette page n'est pas gardée sur cet appareil."));
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
