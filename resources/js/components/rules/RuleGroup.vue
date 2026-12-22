<script setup lang="ts">
import { FolderPlus, Plus, X } from '@lucide/vue';
import ScoreInput from '@/components/ScoreInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import type { RuleGroupNode, RuleItemNode, RuleLeafNode, RuleReferences } from '@/lib/rules';
import { newGroup, newLeaf } from '@/lib/rules';

/** Un groupe de conditions reliées par « et » ou « ou ». Un groupe peut en contenir d'autres. */
const props = withDefaults(defineProps<{ group: RuleGroupNode; references: RuleReferences; depth?: number }>(), {
    depth: 0,
});
const emit = defineEmits<{ remove: [] }>();

const kinds = [
    { value: 'lesson_completed', label: 'Terminer la leçon' },
    { value: 'score_at_least', label: 'Obtenir une note à' },
    { value: 'date_reached', label: 'Attendre le' },
] as const;

/* Le groupe est un objet réactif partagé avec le parent : on le modifie en place. */
const remove = (item: RuleItemNode) => props.group.items.splice(props.group.items.indexOf(item), 1);
const changeKind = (item: RuleLeafNode, kind: string) =>
    props.group.items.splice(props.group.items.indexOf(item), 1, newLeaf(kind as 'lesson_completed'));
</script>

<template>
    <!-- eslint-disable vue/no-mutating-props -->
    <fieldset class="border-s-2 border-rule-strong ps-4">
        <legend class="sr-only">{{ $t('Groupe de conditions') }}</legend>
        <div class="flex items-center gap-2">
            <NativeSelect v-model="group.operator" class="w-auto" :aria-label="$t('Relier les conditions')">
                <option value="all">{{ $t('Toutes ces conditions (et)') }}</option>
                <option value="any">{{ $t('Au moins une de ces conditions (ou)') }}</option>
            </NativeSelect>
            <Button
                v-if="depth > 0"
                variant="ghost"
                size="icon-sm"
                type="button"
                :aria-label="$t('Supprimer ce groupe')"
                @click="emit('remove')"
                ><X
            /></Button>
        </div>
        <ul class="mt-3 space-y-3">
            <li v-for="item in group.items" :key="item.id">
                <RuleGroup
                    v-if="item.kind === 'group'"
                    :group="item"
                    :references="references"
                    :depth="depth + 1"
                    @remove="remove(item)"
                />
                <div v-else class="flex items-start gap-2">
                    <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                        <p v-if="item.kind === 'raw'" class="flex-1 text-ink-soft">
                            {{ $t('Condition avancée, gardée telle quelle') }}
                        </p>
                        <template v-else>
                            <NativeSelect
                                :model-value="item.kind"
                                class="w-48"
                                :aria-label="$t('Type de condition')"
                                @update:model-value="changeKind(item, String($event))"
                            >
                                <option v-for="kind in kinds" :key="kind.value" :value="kind.value">
                                    {{ $t(kind.label) }}
                                </option>
                            </NativeSelect>
                            <NativeSelect
                                v-if="item.kind === 'lesson_completed'"
                                v-model="item.lesson"
                                class="min-w-52 flex-1"
                                :aria-label="$t('Leçon')"
                            >
                                <option value="" disabled>{{ $t('Choisir une leçon') }}</option>
                                <option v-for="lesson in references.lessons" :key="lesson.key" :value="lesson.key">
                                    {{ lesson.title }}
                                </option>
                            </NativeSelect>
                            <template v-else-if="item.kind === 'score_at_least'">
                                <NativeSelect
                                    v-model="item.evaluation"
                                    class="min-w-44 flex-1"
                                    :aria-label="$t('Évaluation')"
                                >
                                    <option value="" disabled>{{ $t('Choisir une évaluation') }}</option>
                                    <option
                                        v-for="evaluation in references.evaluations"
                                        :key="evaluation.id"
                                        :value="evaluation.id"
                                    >
                                        {{ evaluation.title }}
                                    </option>
                                </NativeSelect>
                                <label class="flex items-center gap-2 text-sm"
                                    >{{ $t('au moins') }}<ScoreInput v-model="item.min"
                                /></label>
                            </template>
                            <Input v-else v-model="item.date" type="date" class="w-44" :aria-label="$t('Date')" />
                        </template>
                    </div>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        type="button"
                        class="mt-0.5"
                        :aria-label="$t('Supprimer cette condition')"
                        @click="remove(item)"
                        ><X
                    /></Button>
                </div>
            </li>
        </ul>
        <div class="mt-3 flex flex-wrap gap-2">
            <Button variant="outline" size="sm" type="button" @click="group.items.push(newLeaf('lesson_completed'))"
                ><Plus />{{ $t('Condition') }}</Button
            >
            <Button
                v-if="depth < 3"
                variant="ghost"
                size="sm"
                type="button"
                @click="
                    group.items.push(
                        newGroup(group.operator === 'all' ? 'any' : 'all', [
                            newLeaf('lesson_completed'),
                            newLeaf('lesson_completed'),
                        ]),
                    )
                "
            >
                <FolderPlus />{{ $t('Groupe') }}
            </Button>
        </div>
    </fieldset>
</template>
