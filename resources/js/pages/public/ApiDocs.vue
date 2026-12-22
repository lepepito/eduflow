<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy, Lock } from '@lucide/vue';
import { computed, h } from 'vue';
import type { FunctionalComponent } from 'vue';
import type { Endpoint, Schema, Spec } from '@/lib/openapi';
import { curl, example, properties, resolve, typeName } from '@/lib/openapi';

/** Documentation de l'API. Elle est lue dans la description OpenAPI : les deux ne peuvent pas diverger. */
const props = defineProps<{ spec: Spec; server: string }>();
const sections = computed(() =>
    props.spec.tags.map((tag) => ({
        ...tag,
        id: tag.name.toLowerCase().replaceAll(' ', '-'),
        endpoints: Object.entries(props.spec.paths).flatMap(([path, methods]) =>
            Object.entries(methods)
                .filter(([, operation]) => operation.tags[0] === tag.name)
                .map(([method, operation]): Endpoint => ({ ...operation, method, path })),
        ),
    })),
);
const tones: Record<string, string> = {
    get: 'bg-pen-blue-soft text-pen-blue',
    post: 'bg-pen-green-soft text-pen-green',
    put: 'bg-pen-amber-soft text-pen-amber',
    delete: 'bg-pen-red-soft text-pen-red',
};

/** Texte avec du code entre accents graves. */
const Prose: FunctionalComponent<{ text: string }> = ({ text }) =>
    text.split('\n\n').map((paragraph) =>
        h(
            'p',
            paragraph
                .split('`')
                .map((part, index) =>
                    index % 2 ? h('code', { class: 'bg-tint px-1 font-mono text-[0.9em]', dir: 'ltr' }, part) : part,
                ),
        ),
    );
Prose.props = ['text'];

const bodyOf = (endpoint: Endpoint): Schema | undefined => endpoint.requestBody?.content?.['application/json']?.schema;
const responses = (endpoint: Endpoint) =>
    Object.entries(endpoint.responses).map(([status, response]) => {
        const whole = resolve(props.spec, response);
        const content = Object.values(whole.content ?? {})[0];

        return { status, description: whole.description, schema: content?.schema, sample: content?.example };
    });
const sample = (endpoint: Endpoint) => {
    const success = responses(endpoint).find((response) => response.status.startsWith('2') && response.schema);

    return success ? JSON.stringify(example(props.spec, success.schema!), null, 2) : null;
};
const { copy, copied, text } = useClipboard();
</script>

<template>
    <Head :title="$t('API')" />
    <div class="mx-auto grid max-w-7xl grid-cols-1 gap-x-12 px-4 py-10 sm:px-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
        <nav
            class="mb-10 text-sm lg:sticky lg:top-6 lg:mb-0 lg:max-h-[calc(100svh-3rem)] lg:self-start lg:overflow-y-auto"
            :aria-label="$t('Sommaire')"
        >
            <section v-for="section in sections" :key="section.id" class="mb-5">
                <a :href="`#${section.id}`" class="font-bold hover:text-pen-blue">{{ section.name }}</a>
                <ul class="mt-1 border-s border-rule-strong">
                    <li v-for="endpoint in section.endpoints" :key="endpoint.operationId">
                        <a
                            :href="`#${endpoint.operationId}`"
                            class="block py-1 ps-3 text-ink-soft hover:text-pen-blue"
                            >{{ endpoint.summary }}</a
                        >
                    </li>
                </ul>
            </section>
        </nav>

        <div lang="fr" dir="ltr" class="min-w-0">
            <h1 class="text-4xl leading-tight font-bold tracking-tight">{{ spec.info.title }}</h1>
            <p class="mt-2 font-mono text-ink-soft">{{ server }}</p>
            <div class="mt-5 max-w-[70ch] space-y-3"><Prose :text="spec.info.description" /></div>
            <p class="mt-4">
                <a href="/api/v1/openapi.json" class="text-pen-blue underline underline-offset-4">{{
                    $t('Description OpenAPI 3.1 (JSON)')
                }}</a>
            </p>

            <section v-for="section in sections" :id="section.id" :key="section.id" class="mt-16 scroll-mt-6">
                <h2 class="border-b-2 border-margin pb-2 text-2xl font-bold">{{ section.name }}</h2>
                <div class="mt-3 max-w-[70ch] text-ink-soft"><Prose :text="section.description" /></div>

                <article
                    v-for="endpoint in section.endpoints"
                    :id="endpoint.operationId"
                    :key="endpoint.operationId"
                    class="mt-10 grid scroll-mt-6 grid-cols-1 gap-x-10 gap-y-5 border-b pb-10 last:border-b-0 xl:grid-cols-2"
                >
                    <div class="min-w-0">
                        <h3 class="text-xl font-bold">{{ endpoint.summary }}</h3>
                        <p class="mt-2 flex flex-wrap items-center gap-2 font-mono text-sm">
                            <span class="rounded-sm px-1.5 py-0.5 font-bold" :class="tones[endpoint.method]">{{
                                endpoint.method.toUpperCase()
                            }}</span>
                            <span class="[overflow-wrap:anywhere]">{{ endpoint.path }}</span>
                            <Lock
                                v-if="!endpoint.security"
                                class="size-4 text-ink-soft"
                                :aria-label="$t('Demande un jeton')"
                            />
                        </p>
                        <div v-if="endpoint.description" class="mt-3"><Prose :text="endpoint.description" /></div>

                        <dl v-if="endpoint.parameters?.length" class="mt-5 border-t">
                            <div
                                v-for="parameter in endpoint.parameters.map((item) => resolve(spec, item))"
                                :key="parameter.name"
                                class="border-b py-2"
                            >
                                <dt class="flex flex-wrap items-baseline gap-x-3">
                                    <code class="font-mono text-sm font-bold">{{ parameter.name }}</code>
                                    <span class="text-sm text-ink-soft">{{ typeName(parameter.schema) }}</span>
                                </dt>
                                <dd v-if="parameter.description" class="text-sm">
                                    <Prose :text="parameter.description" />
                                </dd>
                            </div>
                        </dl>
                        <template v-if="bodyOf(endpoint)">
                            <h4 class="mt-5 text-sm font-bold">{{ $t('Corps de la requête') }}</h4>
                            <dl class="mt-1 border-t">
                                <div
                                    v-for="[name, property, isRequired] in properties(spec, bodyOf(endpoint)!)"
                                    :key="name"
                                    class="border-b py-2"
                                >
                                    <dt class="flex flex-wrap items-baseline gap-x-3">
                                        <code class="font-mono text-sm font-bold">{{ name }}</code>
                                        <span class="text-sm text-ink-soft">{{ typeName(property) }}</span>
                                        <span v-if="isRequired" class="text-sm text-pen-red">{{
                                            $t('Obligatoire')
                                        }}</span>
                                    </dt>
                                    <dd v-if="property.description" class="text-sm">
                                        <Prose :text="property.description" />
                                    </dd>
                                </div>
                            </dl>
                        </template>
                        <ul class="mt-5 space-y-1 text-sm">
                            <li v-for="response in responses(endpoint)" :key="response.status" class="flex gap-3">
                                <span
                                    class="font-mono font-bold"
                                    :class="response.status.startsWith('2') ? 'text-pen-green' : 'text-pen-red'"
                                    >{{ response.status }}</span
                                ><Prose :text="response.description" />
                            </li>
                        </ul>
                    </div>

                    <div class="min-w-0 space-y-3 font-mono text-[0.8125rem] leading-relaxed">
                        <div class="relative border border-rule-strong bg-tint">
                            <pre class="overflow-x-auto p-3 pe-12" tabindex="0">{{ curl(server, endpoint) }}</pre>
                            <button
                                type="button"
                                class="absolute end-1 top-1 rounded-md bg-tint p-2 text-ink-soft hover:text-pen-blue"
                                :aria-label="$t('Copier')"
                                @click="copy(curl(server, endpoint))"
                            >
                                <component
                                    :is="copied && text === curl(server, endpoint) ? Check : Copy"
                                    class="size-4"
                                />
                            </button>
                        </div>
                        <pre v-if="sample(endpoint)" class="max-h-96 overflow-auto border p-3" tabindex="0">{{
                            sample(endpoint)
                        }}</pre>
                    </div>
                </article>
            </section>
        </div>
    </div>
</template>
