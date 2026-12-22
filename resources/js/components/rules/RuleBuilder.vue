<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import RuleGroup from '@/components/rules/RuleGroup.vue';
import type { Rule, RuleReferences } from '@/lib/rules';
import { describeRule, parseRule, serializeRule } from '@/lib/rules';

/** Construit une règle de déblocage, du simple « après la leçon 1 » au « A et (B ou C) » (A2). */
defineProps<{ references: RuleReferences }>();
const rule = defineModel<Rule | null>({ default: null });

const root = reactive(parseRule(rule.value));
const current = computed(() => serializeRule(root));
watch(current, (value) => (rule.value = value));
</script>

<template>
    <div>
        <RuleGroup :group="root" :references="references" />
        <p class="mt-4 bg-tint px-3 py-2 text-sm" aria-live="polite">
            {{
                current
                    ? $t("S'ouvre avec : :rule", { rule: describeRule(current, references) })
                    : $t('Sans condition : ouverte à tous les inscrits.')
            }}
        </p>
    </div>
</template>
