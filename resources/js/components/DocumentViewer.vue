<script setup lang="ts">
import { Download, Minus, Plus } from '@lucide/vue';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import { nextTick, onMounted, onUnmounted, ref, shallowRef } from 'vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';

/**
 * Lecture d'un PDF dans la page (B3).
 *
 * Un document protégé porte le nom de la personne en filigrane. Il est peint dans l'image de chaque page,
 * pas posé par-dessus : il reste sur une capture d'écran, et l'inspecteur du navigateur ne l'enlève pas.
 */
const props = defineProps<{ url: string; title: string; watermark: string[] | null; download?: string | null }>();

type Page = { number: number; ratio: number; text: string };
const ZOOMS = [0.75, 1, 1.25, 1.5, 2];
const pdf = shallowRef<PDFDocumentProxy | null>(null);
const pages = ref<Page[]>([]);
const zoom = ref(1);
const current = ref(1);
const hasFailed = ref(false);
const scroller = ref<HTMLElement>();
const canvases = new Map<number, HTMLCanvasElement>();
/** Page → largeur à laquelle elle est dessinée. Une page loin de l'écran est libérée. */
const drawn = new Map<number, number>();
let observer: IntersectionObserver | null = null;

const keep = (number: number) => (element: unknown) => {
    if (element instanceof HTMLCanvasElement) {
        canvases.set(number, element);
    }
};

function stamp(canvas: HTMLCanvasElement) {
    const context = canvas.getContext('2d');

    if (!context || !props.watermark) {
        return;
    }

    const size = canvas.width / 34;
    const line = [...props.watermark, formatDate(new Date().toISOString(), 'short')].join('   ');
    context.save();
    context.globalAlpha = 0.16;
    context.fillStyle = '#c21f3a';
    context.font = `600 ${size}px sans-serif`;
    context.translate(canvas.width / 2, canvas.height / 2);
    context.rotate(-Math.PI / 6);
    const step = context.measureText(line).width + size * 4;
    const reach = Math.hypot(canvas.width, canvas.height) / 2;

    for (let y = -reach, row = 0; y < reach; y += size * 6, row++) {
        for (let x = -reach - (row % 2) * (step / 2); x < reach; x += step) {
            context.fillText(line, x, y);
        }
    }

    context.restore();
}

async function draw(number: number) {
    const canvas = canvases.get(number);
    const width = Math.round((canvas?.parentElement?.clientWidth ?? 0) * Math.min(2, window.devicePixelRatio));

    if (!pdf.value || !canvas || width === 0 || drawn.get(number) === width) {
        return;
    }

    drawn.set(number, width);
    const page = await pdf.value.getPage(number);
    // Dessinée à part, filigrane compris, puis montrée d'un coup : la page nue n'apparaît jamais.
    const sheet = document.createElement('canvas');
    const viewport = page.getViewport({ scale: width / page.getViewport({ scale: 1 }).width });
    sheet.width = viewport.width;
    sheet.height = viewport.height;
    await page.render({ canvas: sheet, viewport }).promise;

    if (drawn.get(number) !== width) {
        return;
    }

    stamp(sheet);
    canvas.width = sheet.width;
    canvas.height = sheet.height;
    canvas.getContext('2d')?.drawImage(sheet, 0, 0);
    const item = pages.value[number - 1];

    if (!item.text) {
        // L'image ne se lit pas à voix haute : le texte de la page est donné aux lecteurs d'écran.
        const { items } = await page.getTextContent();
        item.text = items.map((part) => ('str' in part ? part.str : '')).join(' ');
    }
}

function release(number: number) {
    const canvas = canvases.get(number);

    if (canvas && drawn.delete(number)) {
        canvas.width = 0;
        canvas.height = 0;
    }
}

function watchPages() {
    observer?.disconnect();
    observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                const number = Number((entry.target as HTMLElement).dataset.sheet);

                if (entry.isIntersecting) {
                    void draw(number);
                } else {
                    release(number);
                }
            }
        },
        { root: scroller.value, rootMargin: '800px 0px' },
    );
    scroller.value?.querySelectorAll('[data-sheet]').forEach((element) => observer!.observe(element));
}

function follow() {
    const top = scroller.value!.getBoundingClientRect().top + scroller.value!.clientHeight / 3;
    const elements = [...scroller.value!.querySelectorAll<HTMLElement>('[data-sheet]')];
    const seen = elements.findLast((element) => element.getBoundingClientRect().top <= top);
    current.value = Number(seen?.dataset.sheet ?? 1);
}

async function setZoom(step: number) {
    const index = ZOOMS.indexOf(zoom.value) + step;

    if (index < 0 || index >= ZOOMS.length) {
        return;
    }

    const place = scroller.value!.scrollTop / scroller.value!.scrollHeight;
    zoom.value = ZOOMS[index];
    await nextTick();
    scroller.value!.scrollTop = place * scroller.value!.scrollHeight;
    [...drawn.keys()].forEach((number) => void draw(number));
}

onMounted(async () => {
    try {
        const [library, { default: worker }] = await Promise.all([
            import('pdfjs-dist'),
            import('pdfjs-dist/build/pdf.worker.min.mjs?worker&url'),
        ]);
        library.GlobalWorkerOptions.workerSrc = worker;
        const loaded = await library.getDocument({ url: props.url }).promise;
        const first = (await loaded.getPage(1)).getViewport({ scale: 1 });
        pdf.value = loaded;
        // Hauteur provisoire : celle de la première page, corrigée quand chaque page est dessinée.
        pages.value = Array.from({ length: loaded.numPages }, (_, index) => ({
            number: index + 1,
            ratio: first.width / first.height,
            text: '',
        }));
        await nextTick();
        watchPages();
    } catch {
        hasFailed.value = true;
    }
});
onUnmounted(() => {
    observer?.disconnect();
    void pdf.value?.loadingTask.destroy();
});
</script>

<template>
    <figure class="border border-rule-strong">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b bg-tint px-3 py-1.5 print:hidden">
            <figcaption class="min-w-0 flex-1 truncate font-medium">{{ title }}</figcaption>
            <span v-if="pages.length" class="text-sm text-ink-soft tabular">{{
                $t('Page :n sur :total', { n: current, total: pages.length })
            }}</span>
            <span class="flex items-center gap-1">
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    :aria-label="$t('Réduire')"
                    :disabled="zoom === ZOOMS[0]"
                    @click="setZoom(-1)"
                    ><Minus
                /></Button>
                <span class="w-12 text-center text-sm tabular">{{ Math.round(zoom * 100) }} %</span>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    :aria-label="$t('Agrandir')"
                    :disabled="zoom === ZOOMS.at(-1)"
                    @click="setZoom(1)"
                    ><Plus
                /></Button>
            </span>
            <Button v-if="download" variant="outline" size="sm" as-child
                ><a :href="download"><Download />{{ $t('Télécharger') }}</a></Button
            >
        </div>
        <div
            ref="scroller"
            class="h-[75vh] overflow-auto bg-secondary p-3 outline-offset-[-2px] sm:p-5 print:hidden"
            tabindex="0"
            :aria-label="title"
            @scroll.passive="follow"
            @contextmenu.prevent
        >
            <p v-if="hasFailed" class="p-6 text-center text-pen-red" role="alert">
                {{ $t("Ce document ne s'affiche pas. Rechargez la page pour réessayer.") }}
            </p>
            <p v-else-if="pages.length === 0" class="p-6 text-center text-ink-soft" role="status">
                {{ $t('Chargement…') }}
            </p>
            <div
                v-for="page in pages"
                :key="page.number"
                :data-sheet="page.number"
                class="mx-auto mb-4 bg-white shadow-[0_0_0_1px_var(--rule-strong)] last:mb-0"
                :style="{ width: `${zoom * 100}%`, maxWidth: `${zoom * 56}rem`, aspectRatio: page.ratio }"
            >
                <canvas :ref="keep(page.number)" class="size-full" aria-hidden="true" />
                <p class="sr-only">{{ page.text }}</p>
            </div>
        </div>
        <p v-if="watermark" class="border-t px-3 py-1.5 text-sm text-ink-soft print:border-0">
            {{ $t('Document protégé : il se lit ici, et chaque page porte le nom de la personne qui le lit.') }}
        </p>
    </figure>
</template>
