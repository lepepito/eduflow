<script setup lang="ts">
import { Flag } from '@lucide/vue';
import type { Question } from '@/types';

/** Plan de la copie : chaque case mène à sa question et dit si elle est remplie. */
defineProps<{ questions: Question[]; answered: Set<number>; flagged: Set<number>; current: number | null }>();
const emit = defineEmits<{ go: [question: Question] }>();
</script>

<template>
    <ol class="flex flex-wrap gap-1.5">
        <li v-for="question in questions" :key="question.id">
            <button
                type="button"
                class="relative flex size-9 items-center justify-center border-2 text-sm font-bold"
                :class="[
                    answered.has(question.id)
                        ? 'border-pen-blue bg-pen-blue text-primary-foreground'
                        : 'border-rule-strong bg-paper',
                    { 'outline-2 outline-offset-2 outline-ink': current === question.id },
                ]"
                :aria-label="
                    $t('Question :n, :state', {
                        n: question.position,
                        state: `${answered.has(question.id) ? $t('remplie') : $t('vide')}${flagged.has(question.id) ? `, ${$t('à revoir')}` : ''}`,
                    })
                "
                :aria-current="current === question.id ? 'true' : undefined"
                @click="emit('go', question)"
            >
                {{ question.position }}
                <Flag
                    v-if="flagged.has(question.id)"
                    class="absolute -end-1.5 -top-1.5 size-4 fill-marker text-ink"
                    aria-hidden="true"
                />
            </button>
        </li>
    </ol>
</template>
