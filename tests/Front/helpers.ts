import type { App } from 'vue';
import { createApp } from 'vue';

/** Exécute un composable dans un vrai composant : ses `onMounted` et `onUnmounted` sont appelés. */
export function mounted<T>(composable: () => T): { result: T; app: App } {
    let result!: T;
    const app = createApp({
        setup() {
            result = composable();

            return () => null;
        },
    });
    app.mount(document.createElement('div'));

    return { result, app };
}
