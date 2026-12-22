<script setup lang="ts">
import katex from 'katex';
import { computed } from 'vue';
import { parseStatement } from '@/lib/statement';

/** Énoncé d'une question. Le contenu des trous est fourni par le parent. */
const props = defineProps<{ text: string }>();
const parts = computed(() => parseStatement(props.text));
const renderMath = (latex: string) => katex.renderToString(latex, { throwOnError: false });
</script>

<template>
    <div class="leading-relaxed [overflow-wrap:anywhere] whitespace-pre-line" dir="auto">
        <template v-for="(part, index) in parts" :key="index">
            <pre
                v-if="part.type === 'block'"
                tabindex="0"
                class="my-2 overflow-x-auto border-s-3 border-rule-strong bg-tint px-4 py-3 text-start font-mono text-[0.9375rem] leading-normal whitespace-pre"
                dir="ltr"
                >{{ part.value }}</pre>
            <code
                v-else-if="part.type === 'code'"
                class="rounded-sm bg-tint px-1 py-0.5 font-mono text-[0.92em]"
                dir="ltr"
                >{{ part.value }}</code
            >
            <!-- eslint-disable-next-line vue/no-v-html : HTML produit par KaTeX, qui échappe la formule -->
            <span v-else-if="part.type === 'math'" dir="ltr" v-html="renderMath(part.value)" />
            <slot v-else-if="part.type === 'blank'" name="blank" :id="part.value"
                ><span class="inline-block w-24 border-b border-ink"
            /></slot>
            <template v-else>{{ part.value }}</template>
        </template>
    </div>
</template>
