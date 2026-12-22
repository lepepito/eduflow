<script setup lang="ts">
import { Eraser, Pencil, Trash2, Type, Undo2 } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import { t } from '@/lib/i18n';
import type { Chalk, Stroke } from '@/live/types';
import { CHALKS } from '@/live/types';

/** Tableau noir partagé, en vectoriel : net à toutes les tailles et léger à transmettre. */
const props = defineProps<{ strokes: Stroke[]; drafts: Stroke[]; me: number; canDraw: boolean; canClear: boolean }>();
const emit = defineEmits<{
    progress: [stroke: Stroke, done: boolean];
    save: [stroke: Stroke];
    erase: [ids: string[] | null];
}>();

const WIDTH = 1600;
const HEIGHT = 900;
const names: Record<Chalk, string> = {
    white: 'Craie blanche',
    yellow: 'Craie jaune',
    blue: 'Craie bleue',
    red: 'Craie rouge',
    green: 'Craie verte',
};
const board = ref<SVGSVGElement>();
const tool = ref<'pen' | 'text' | 'eraser'>('pen');
const color = ref<Chalk>('white');
const isWide = ref(false);
const current = ref<Stroke | null>(null);
const textAt = ref<{ x: number; y: number; value: string } | null>(null);
const textInput = ref<HTMLInputElement>();
const visible = computed(() => [...props.strokes, ...props.drafts, ...(current.value ? [current.value] : [])]);
const lastOfMine = computed(() => props.strokes.findLast((stroke) => stroke.user_id === props.me));

function position(event: PointerEvent): [number, number] {
    const box = board.value!.getBoundingClientRect();

    return [
        Math.round(((event.clientX - box.left) / box.width) * WIDTH),
        Math.round(((event.clientY - box.top) / box.height) * HEIGHT),
    ];
}

/** Courbe lissée : chaque point sert de poignée entre deux milieux. */
function path(points: number[]): string {
    if (points.length < 6) {
        const [x, y, x2 = x, y2 = y + 0.1] = points;

        return `M${x} ${y}L${x2} ${y2}`;
    }

    let line = `M${points[0]} ${points[1]}`;

    for (let i = 2; i < points.length - 2; i += 2) {
        line += `Q${points[i]} ${points[i + 1]} ${(points[i] + points[i + 2]) / 2} ${(points[i + 1] + points[i + 3]) / 2}`;
    }

    return `${line}L${points.at(-2)} ${points.at(-1)}`;
}

let unsent: number[] = [];
let lastSent = 0;

function start(event: PointerEvent) {
    if (!props.canDraw || event.button !== 0) {
        return;
    }

    const [x, y] = position(event);

    if (tool.value === 'text') {
        event.preventDefault();
        writeText();
        textAt.value = { x, y, value: '' };
        void nextTick(() => textInput.value?.focus());

        return;
    }

    (event.target as Element).setPointerCapture(event.pointerId);

    if (tool.value === 'eraser') {
        eraseAt(x, y);

        return;
    }

    current.value = {
        id: crypto.randomUUID(),
        user_id: props.me,
        type: 'path',
        color: color.value,
        size: isWide.value ? 12 : 5,
        points: [x, y],
    };
    unsent = [x, y];
    lastSent = 0;
}

function move(event: PointerEvent) {
    if (tool.value === 'eraser' && event.buttons === 1 && props.canDraw) {
        eraseAt(...position(event));

        return;
    }

    const stroke = current.value;

    if (!stroke) {
        return;
    }

    const [x, y] = position(event);
    const isFar = Math.hypot(x - stroke.points.at(-2)!, y - stroke.points.at(-1)!) > 3;

    if (!isFar || stroke.points.length >= 3998) {
        return;
    }

    stroke.points.push(x, y);
    unsent.push(x, y);

    // Quinze envois par seconde suffisent à un geste fluide chez les autres.
    if (event.timeStamp - lastSent > 65) {
        emit('progress', { ...stroke, points: unsent }, false);
        unsent = [];
        lastSent = event.timeStamp;
    }
}

function finish() {
    const stroke = current.value;

    if (!stroke) {
        return;
    }

    emit('progress', { ...stroke, points: unsent }, true);
    emit('save', stroke);
    current.value = null;
}

function writeText() {
    const text = textAt.value;
    textAt.value = null;

    if (text?.value.trim()) {
        const stroke: Stroke = {
            id: crypto.randomUUID(),
            user_id: props.me,
            type: 'text',
            color: color.value,
            size: isWide.value ? 64 : 40,
            points: [text.x, text.y],
            text: text.value.trim(),
        };
        emit('progress', stroke, true);
        emit('save', stroke);
    }
}

function eraseAt(x: number, y: number) {
    const touched = props.strokes.filter((stroke) => {
        if (stroke.type === 'text') {
            const [left, base] = stroke.points;
            const width = (stroke.text?.length ?? 0) * stroke.size * 0.5;

            return x > left - 10 && x < left + width && y > base - stroke.size && y < base + 15;
        }

        return stroke.points.some((value, i) => i % 2 === 0 && Math.hypot(value - x, stroke.points[i + 1] - y) < 24);
    });

    if (touched.length) {
        emit(
            'erase',
            touched.map((stroke) => stroke.id),
        );
    }
}
</script>

<template>
    <div class="flex min-h-0 flex-col">
        <div class="relative min-h-0 flex-1 border-4 border-[#8a6a3f] bg-[#15201c]">
            <svg
                ref="board"
                :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
                class="block size-full touch-none select-none"
                :class="canDraw ? (tool === 'text' ? 'cursor-text' : 'cursor-crosshair') : ''"
                role="img"
                :aria-label="$t('Tableau partagé')"
                preserveAspectRatio="none"
                @pointerdown="start"
                @pointermove="move"
                @pointerup="finish"
                @pointercancel="finish"
            >
                <template v-for="stroke in visible" :key="stroke.id">
                    <path
                        v-if="stroke.type === 'path'"
                        :d="path(stroke.points)"
                        fill="none"
                        :stroke="CHALKS[stroke.color]"
                        :stroke-width="stroke.size"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-opacity="0.92"
                    />
                    <text
                        v-else
                        :x="stroke.points[0]"
                        :y="stroke.points[1]"
                        :fill="CHALKS[stroke.color]"
                        :font-size="stroke.size"
                        class="hand"
                    >
                        {{ stroke.text }}
                    </text>
                </template>
            </svg>
            <input
                v-if="textAt"
                ref="textInput"
                v-model="textAt.value"
                maxlength="300"
                dir="auto"
                class="absolute w-1/2 -translate-y-full border-b border-dashed bg-transparent hand text-2xl outline-none"
                :style="{
                    insetInlineStart: 'auto',
                    left: `${(textAt.x / WIDTH) * 100}%`,
                    top: `${(textAt.y / HEIGHT) * 100}%`,
                    color: CHALKS[color],
                    borderColor: CHALKS[color],
                }"
                :aria-label="$t('Texte à écrire au tableau')"
                @keydown.enter="writeText"
                @keydown.esc="textAt = null"
                @blur="writeText"
            />
        </div>

        <div
            v-if="canDraw"
            class="mt-2 flex flex-wrap items-center gap-1"
            role="toolbar"
            :aria-label="$t('Outils du tableau')"
        >
            <button
                v-for="item in [
                    { key: 'pen', icon: Pencil, label: 'Craie' },
                    { key: 'text', icon: Type, label: 'Texte' },
                    { key: 'eraser', icon: Eraser, label: 'Éponge' },
                ] as const"
                :key="item.key"
                type="button"
                class="flex size-9 items-center justify-center rounded-md hover:bg-secondary aria-pressed:bg-tint aria-pressed:text-pen-blue"
                :aria-pressed="tool === item.key"
                :aria-label="t(item.label)"
                :title="t(item.label)"
                @click="tool = item.key"
            >
                <component :is="item.icon" class="size-5" />
            </button>
            <span class="mx-1 h-6 border-s" aria-hidden="true" />
            <button
                v-for="(hex, name) in CHALKS"
                :key="name"
                type="button"
                class="flex size-9 items-center justify-center rounded-md aria-pressed:bg-tint"
                :aria-pressed="color === name"
                :aria-label="t(names[name])"
                :title="t(names[name])"
                @click="color = name"
            >
                <span
                    class="size-5 rounded-full border border-ink-soft"
                    :class="{ 'ring-2 ring-pen-blue ring-offset-2 ring-offset-paper': color === name }"
                    :style="{ background: hex }"
                />
            </button>
            <button
                type="button"
                class="ms-1 h-9 rounded-md px-3 text-sm hover:bg-secondary aria-pressed:bg-tint aria-pressed:text-pen-blue"
                :aria-pressed="isWide"
                @click="isWide = !isWide"
            >
                {{ $t('Trait épais') }}
            </button>
            <button
                type="button"
                class="ms-auto flex size-9 items-center justify-center rounded-md hover:bg-secondary disabled:opacity-40"
                :disabled="!lastOfMine"
                :aria-label="$t('Annuler mon dernier trait')"
                :title="$t('Annuler mon dernier trait')"
                @click="emit('erase', [lastOfMine!.id])"
            >
                <Undo2 class="size-5" />
            </button>
            <button
                v-if="canClear"
                type="button"
                class="flex h-9 items-center gap-1.5 rounded-md px-3 text-sm text-pen-red hover:bg-secondary disabled:opacity-40"
                :disabled="strokes.length === 0"
                @click="emit('erase', null)"
            >
                <Trash2 class="size-4" />{{ $t('Tout effacer') }}
            </button>
        </div>
    </div>
</template>
