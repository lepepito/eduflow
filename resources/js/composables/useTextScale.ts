import { ref } from 'vue';

/** Taille du texte choisie par l'utilisateur, gardée dans ce navigateur (accessibilité). */
const scale = ref(1);

export const TEXT_SCALES = [1, 1.15, 1.3, 1.5];

try {
    scale.value = Number(localStorage.getItem('text-scale')) || 1;
} catch {
    // Stockage local bloqué : la taille par défaut convient.
}

export function useTextScale() {
    function setScale(value: number) {
        scale.value = value;
        document.documentElement.style.setProperty('--text-scale', String(value));

        try {
            localStorage.setItem('text-scale', String(value));
        } catch {
            // La taille s'applique quand même jusqu'à la fermeture de la page.
        }
    }

    return { scale, setScale };
}
