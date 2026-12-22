<script setup lang="ts">
import BadgeStamp from '@/components/BadgeStamp.vue';
import type { BadgeRule } from '@/lib/badges';
import { badgeRule } from '@/lib/badges';
import { formatDate } from '@/lib/format';

export type RewardsData = {
    total: number;
    points: Record<'lesson' | 'quiz' | 'solution' | 'live', number>;
    badges: (BadgeRule & { id: number; reached: number; awarded_at: string | null })[];
};

/** Points et badges d'un cours, côté apprenant (E3). */
defineProps<{ rewards: RewardsData }>();
</script>

<template>
    <div class="border-t border-rule-strong pt-4">
        <p>
            <span class="text-2xl font-bold tabular">{{ rewards.total }}</span>
            {{ $tn(rewards.total, 'point', 'points') }}
        </p>
        <ul class="mt-1 text-sm text-ink-soft">
            <li v-if="rewards.points.lesson">
                {{ $t('Une leçon terminée : :count', { count: rewards.points.lesson }) }}
            </li>
            <li v-if="rewards.points.quiz">{{ $t('Un quiz réussi : :count', { count: rewards.points.quiz }) }}</li>
            <li v-if="rewards.points.solution">
                {{ $t('Une réponse retenue au forum : :count', { count: rewards.points.solution }) }}
            </li>
            <li v-if="rewards.points.live">
                {{ $t('Une classe en direct suivie : :count', { count: rewards.points.live }) }}
            </li>
        </ul>
        <ul v-if="rewards.badges.length" class="mt-5 space-y-4">
            <li v-for="badge in rewards.badges" :key="badge.id" class="flex items-center gap-4">
                <BadgeStamp :badge="badge" :is-earned="badge.awarded_at !== null" />
                <span>
                    <span class="block font-medium">{{ badge.title }}</span>
                    <span class="block text-sm text-ink-soft">
                        {{
                            badge.awarded_at
                                ? $t('Obtenu le :date', { date: formatDate(badge.awarded_at) })
                                : $t(':done sur :goal', {
                                      done: badge.reached,
                                      goal: badgeRule(badge.criterion, badge.threshold),
                                  })
                        }}
                    </span>
                </span>
            </li>
        </ul>
    </div>
</template>
