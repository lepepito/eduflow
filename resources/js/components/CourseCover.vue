<script setup lang="ts">
import { computed } from 'vue';

/**
 * Un cours est un cahier : une couverture de couleur, comme les protège-cahiers
 * que l'école impose par matière, et une étiquette écrite à la main.
 */
const props = withDefaults(defineProps<{ title: string; code?: string; cover: string; size?: 'sm' | 'md' | 'lg' }>(), {
    size: 'md',
    code: undefined,
});

const COLORS: Record<string, string> = {
    bleu: '#2c4bd8',
    rouge: '#cf3045',
    vert: '#1f8a61',
    jaune: '#e2a60c',
    violet: '#6a47b3',
    orange: '#e06c14',
    turquoise: '#128597',
    rose: '#cf4a85',
};
const color = computed(() => COLORS[props.cover] ?? COLORS.bleu);
</script>

<template>
    <div class="cover" :class="`cover-${size}`" :style="{ '--cover': color }" aria-hidden="true">
        <div v-if="size !== 'sm'" class="cover-label">
            <span class="cover-title hand" :class="{ 'cover-title-long': title.length > 32 }">{{ title }}</span>
            <span v-if="code" class="cover-code">{{ code }}</span>
        </div>
    </div>
</template>

<style scoped>
.cover {
    position: relative;
    container-type: inline-size;
    aspect-ratio: 4 / 5;
    width: 100%;
    border-start-start-radius: 3px;
    border-end-start-radius: 3px;
    border-start-end-radius: 9px;
    border-end-end-radius: 9px;
    background:
        repeating-linear-gradient(45deg, rgb(255 255 255 / 7%) 0 1.5px, transparent 1.5px 6px),
        repeating-linear-gradient(-45deg, rgb(0 0 0 / 5%) 0 1.5px, transparent 1.5px 6px), var(--cover);
    overflow: hidden;
}

/* La reliure */
.cover::before {
    content: '';
    position: absolute;
    inset-block: 0;
    inset-inline-start: 0;
    width: 7.5%;
    background: rgb(0 0 0 / 22%);
    border-inline-end: 1px solid rgb(255 255 255 / 25%);
}

.cover-label {
    position: absolute;
    inset-block-start: 13%;
    inset-inline: 16% 9%;
    height: 47%;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 4cqi 5cqi 4.5cqi;
    background: #fff;
    border-radius: 3px;
    outline: 1.5px solid #fff;
    outline-offset: 2px;
    box-shadow: inset 0 0 0 1.5px color-mix(in srgb, var(--cover) 75%, #fff);
    color: #1b2a8c;
}

.cover-title {
    --line: 13cqi;
    font-size: 7.4cqi;
    line-height: var(--line);
    /* L'étiquette est lignée : le titre se pose dessus. */
    background: repeating-linear-gradient(
        to bottom,
        transparent 0 calc(var(--line) - 1px),
        #c9cff0 calc(var(--line) - 1px) var(--line)
    );
    background-position-y: -1.6cqi;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 3;
    overflow: hidden;
    min-height: calc(var(--line) * 3);
}

.cover-title-long {
    font-size: 6.6cqi;
}

.cover-code {
    font-size: 5.6cqi;
    line-height: 1;
    color: #535c8c;
}

.cover-sm {
    width: 2.25rem;
    flex-shrink: 0;
    border-start-end-radius: 4px;
    border-end-end-radius: 4px;
}

/* En petit, l'étiquette n'est plus qu'un rectangle blanc. */
.cover-sm::after {
    content: '';
    position: absolute;
    inset: 20% 16% 48% 24%;
    background: #fff;
    border-radius: 1px;
}
</style>
