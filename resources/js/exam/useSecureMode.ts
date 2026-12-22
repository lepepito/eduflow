import { onMounted, onUnmounted, ref } from 'vue';

export type IncidentType = 'tab_hidden' | 'window_blur' | 'fullscreen_exit' | 'copy' | 'paste' | 'context_menu';

/**
 * Mode sécurisé (C5) : plein écran, et signalement des sorties d'onglet, copies et collages.
 *
 * Un navigateur ne peut pas empêcher un candidat de sortir de la page. Ce mode dissuade et laisse
 * une trace ; c'est le surveillant, puis le jury, qui jugent.
 */
export function useSecureMode(isEnabled: boolean, report: (type: IncidentType) => void) {
    const isFullscreen = ref(document.fullscreenElement !== null);
    const lastIncident = ref<IncidentType | null>(null);
    const lastReport = new Map<IncidentType, number>();

    function signal(type: IncidentType) {
        const now = performance.now();

        // Une même action déclenche souvent plusieurs événements à la suite.
        if (now - (lastReport.get(type) ?? -Infinity) < 1500) {
            return;
        }

        lastReport.set(type, now);
        lastIncident.value = type;
        report(type);
    }

    const enterFullscreen = () => document.documentElement.requestFullscreen?.().catch(() => {});

    const onFullscreen = () => {
        const wasFullscreen = isFullscreen.value;
        isFullscreen.value = document.fullscreenElement !== null;

        if (wasFullscreen && !isFullscreen.value) {
            signal('fullscreen_exit');
        }
    };
    const onVisibility = () => document.hidden && signal('tab_hidden');
    // Changer d'onglet fait aussi perdre le focus : on ne signale alors qu'une seule fois.
    const onBlur = () =>
        window.setTimeout(() => !document.hidden && !document.hasFocus() && signal('window_blur'), 200);
    const block = (type: IncidentType) => (event: Event) => {
        event.preventDefault();
        signal(type);
    };
    const onKeydown = (event: KeyboardEvent) => {
        // Impression et enregistrement de la page.
        if ((event.ctrlKey || event.metaKey) && ['p', 's'].includes(event.key.toLowerCase())) {
            event.preventDefault();
        }
    };

    const listeners: [EventTarget, string, EventListener][] = [
        [document, 'fullscreenchange', onFullscreen],
        [document, 'visibilitychange', onVisibility],
        [window, 'blur', onBlur],
        [document, 'copy', block('copy')],
        [document, 'cut', block('copy')],
        [document, 'paste', block('paste')],
        [document, 'contextmenu', block('context_menu')],
        [document, 'keydown', onKeydown as EventListener],
    ];

    onMounted(
        () => isEnabled && listeners.forEach(([target, name, listener]) => target.addEventListener(name, listener)),
    );
    onUnmounted(() => {
        listeners.forEach(([target, name, listener]) => target.removeEventListener(name, listener));

        if (document.fullscreenElement) {
            void document.exitFullscreen().catch(() => {});
        }
    });

    return { isFullscreen, lastIncident, enterFullscreen };
}
