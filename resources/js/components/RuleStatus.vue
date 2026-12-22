<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import { formatDateTime, formatScore } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { RuleNode } from '@/types';

/** Dit ce qu'il reste à faire pour ouvrir une leçon ou une épreuve : une liste à cocher, qui suit la règle. */
const props = withDefaults(defineProps<{ rule: RuleNode; depth?: number }>(), { depth: 0 });

function label(node: RuleNode): string {
    switch (node.type) {
        case 'lesson_completed':
            return t('Terminer « :lesson »', { lesson: node.label ?? '' });
        case 'score_at_least':
            return node.score === null || node.score === undefined
                ? t('Obtenir au moins :min/20 à « :evaluation »', {
                      min: formatScore(node.min),
                      evaluation: node.label ?? '',
                  })
                : t('Obtenir au moins :min/20 à « :evaluation » (votre meilleure note : :score)', {
                      min: formatScore(node.min),
                      evaluation: node.label ?? '',
                      score: formatScore(node.score),
                  });
        case 'date_reached':
            return t('Attendre le :date', { date: formatDateTime(node.date) });
        default:
            return '';
    }
}

const headings: Partial<Record<RuleNode['type'], string>> = {
    all: 'Tout ceci :',
    any: 'Au moins une de ces conditions :',
    not: 'Sauf si :',
};
// Un groupe d'une seule condition se lit mieux comme cette condition.
const node = computed(() => {
    let current = props.rule;

    while (current.type !== 'not' && current.children?.length === 1) {
        current = current.children[0];
    }

    return current;
});
const isGroup = (node: RuleNode) => node.children !== undefined;
</script>

<template>
    <component :is="depth === 0 ? 'div' : 'li'" v-if="isGroup(node)">
        <p
            v-if="depth > 0 || node.type !== 'all'"
            class="py-0.5"
            :class="node.satisfied ? 'text-pen-green' : 'font-medium'"
        >
            {{ $t(headings[node.type] ?? '') }}
        </p>
        <ul :class="{ 'ms-2 border-s-2 border-rule-strong ps-4': depth > 0 || node.type !== 'all' }">
            <RuleStatus v-for="(child, index) in node.children" :key="index" :rule="child" :depth="depth + 1" />
        </ul>
    </component>
    <component :is="depth === 0 ? 'p' : 'li'" v-else class="flex items-start gap-2.5 py-1">
        <span
            class="mt-1 flex size-4 shrink-0 items-center justify-center border"
            :class="node.satisfied ? 'border-pen-green text-pen-green' : 'border-ink-soft'"
        >
            <Check v-if="node.satisfied" class="size-3.5 stroke-3" role="img" :aria-label="$t('Fait')" />
        </span>
        <span :class="{ 'text-ink-soft line-through': node.satisfied }">{{ label(node) }}</span>
    </component>
</template>
