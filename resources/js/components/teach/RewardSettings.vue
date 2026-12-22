<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, X } from '@lucide/vue';
import BadgeStamp from '@/components/BadgeStamp.vue';
import Field from '@/components/Field.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import type { BadgeRule } from '@/lib/badges';
import { BADGE_ICONS, BADGE_TONES } from '@/lib/badges';
import teach from '@/routes/teach';

type Points = Record<'lesson' | 'quiz' | 'solution' | 'live', number>;
type Badge = BadgeRule & { id: number | null; holders_count?: number };

/** Points et badges d'un cours, côté formateur (E3). */
const props = defineProps<{ course: string; rewards: { is_enabled: boolean; points: Points; badges: Badge[] } }>();
const form = useForm({
    is_enabled: props.rewards.is_enabled,
    points: { ...props.rewards.points },
    badges: props.rewards.badges.map((badge) => ({ ...badge })),
});
const SOURCES: [keyof Points, string][] = [
    ['lesson', 'Leçon terminée'],
    ['quiz', 'Quiz réussi'],
    ['solution', 'Réponse retenue au forum'],
    ['live', 'Classe en direct suivie'],
];
const CRITERIA: [BadgeRule['criterion'], string][] = [
    ['points', 'points'],
    ['lesson', 'leçons terminées'],
    ['quiz', 'quiz réussis'],
    ['solution', 'réponses retenues au forum'],
    ['live', 'classes en direct suivies'],
];
const ICON_NAMES: Record<BadgeRule['icon'], string> = {
    star: 'Étoile',
    book: 'Livre',
    check: 'Coche',
    trophy: 'Coupe',
    flame: 'Flamme',
    handshake: 'Poignée de main',
    calendar: 'Calendrier',
    lightbulb: 'Ampoule',
};
const TONE_NAMES: Record<BadgeRule['tone'], string> = { blue: 'Bleu', green: 'Vert', red: 'Rouge', amber: 'Ambre' };
const add = () =>
    form.badges.push({ id: null, title: '', criterion: 'lesson', threshold: 5, icon: 'star', tone: 'blue' });
</script>

<template>
    <section class="mt-14 max-w-3xl">
        <SectionTitle
            :title="$t('Points et badges')"
            :description="
                $t(
                    'Pour encourager, pas pour noter : ils ne comptent pas dans la moyenne et chacun ne voit que les siens.',
                )
            "
        />
        <form
            class="grid gap-6"
            @submit.prevent="form.submit(teach.courses.rewards(course), { preserveScroll: true, preserveState: false })"
        >
            <label class="flex items-center gap-3"
                ><Switch v-model="form.is_enabled" />{{ $t('Donner des points dans ce cours') }}</label
            >
            <template v-if="form.is_enabled">
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <Field
                        v-for="[key, label] in SOURCES"
                        :key="key"
                        :label="$t(label)"
                        :for="`points-${key}`"
                        :error="form.errors[`points.${key}`]"
                        ><Input
                            :id="`points-${key}`"
                            v-model.number="form.points[key]"
                            type="number"
                            min="0"
                            max="1000"
                            required
                    /></Field>
                </div>
                <ul v-if="form.badges.length" class="border-t border-rule-strong">
                    <li
                        v-for="(badge, index) in form.badges"
                        :key="badge.id ?? `nouveau-${index}`"
                        class="flex flex-wrap items-center gap-x-4 gap-y-3 border-b py-4"
                    >
                        <BadgeStamp :badge="badge" is-earned />
                        <div class="grid min-w-60 flex-1 gap-2">
                            <Input
                                v-model="badge.title"
                                required
                                maxlength="60"
                                :aria-label="$t('Nom du badge')"
                                :placeholder="$t('Nom du badge')"
                            />
                            <div class="flex flex-wrap items-center gap-2 text-sm">
                                <span>{{ $t('À partir de') }}</span>
                                <Input
                                    v-model.number="badge.threshold"
                                    type="number"
                                    min="1"
                                    max="100000"
                                    required
                                    class="w-20"
                                    :aria-label="$t('Seuil')"
                                />
                                <NativeSelect
                                    v-model="badge.criterion"
                                    class="w-auto flex-1"
                                    :aria-label="$t('Ce qui est compté')"
                                    ><option v-for="[key, label] in CRITERIA" :key="key" :value="key">
                                        {{ $t(label) }}
                                    </option></NativeSelect
                                >
                            </div>
                        </div>
                        <div class="grid gap-2">
                            <NativeSelect v-model="badge.icon" class="w-40" :aria-label="$t('Dessin')"
                                ><option v-for="(_, key) in BADGE_ICONS" :key="key" :value="key">
                                    {{ $t(ICON_NAMES[key]) }}
                                </option></NativeSelect
                            >
                            <NativeSelect v-model="badge.tone" class="w-40" :aria-label="$t('Encre')"
                                ><option v-for="tone in BADGE_TONES" :key="tone" :value="tone">
                                    {{ $t(TONE_NAMES[tone]) }}
                                </option></NativeSelect
                            >
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="$t('Retirer le badge')"
                            @click="form.badges.splice(index, 1)"
                            ><X
                        /></Button>
                        <p v-if="badge.holders_count" class="w-full text-sm text-ink-soft">
                            {{
                                $tn(badge.holders_count, 'Obtenu par :count apprenant', 'Obtenu par :count apprenants')
                            }}
                        </p>
                    </li>
                </ul>
                <Button type="button" variant="outline" size="sm" class="justify-self-start" @click="add"
                    ><Plus />{{ $t('Ajouter un badge') }}</Button
                >
            </template>
            <Button type="submit" class="justify-self-start" :disabled="form.processing || !form.isDirty">{{
                $t('Enregistrer les points et badges')
            }}</Button>
        </form>
    </section>
</template>
