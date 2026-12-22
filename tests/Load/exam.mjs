/**
 * Simulateur d'examen. Chaque candidat fait les mêmes appels que la page d'examen, au même rythme :
 * il entre en salle, répond, se corrige, rédige, perd parfois le réseau, puis remet sa copie.
 *
 * Lancé par `php artisan load:exam`, qui prépare les comptes puis compare la base aux réponses données.
 */
import { createWriteStream, readFileSync, writeFileSync } from 'node:fs';
import { Agent as HttpAgent, request as httpRequest } from 'node:http';
import { Agent as HttpsAgent, request as httpsRequest } from 'node:https';
import { monitorEventLoopDelay, performance } from 'node:perf_hooks';

const [planPath, copiesPath, reportPath] = process.argv.slice(2);
const plan = JSON.parse(readFileSync(planPath, 'utf8'));
const target = new URL(plan.url);
const isSecure = target.protocol === 'https:';
const agent = new (isSecure ? HttpsAgent : HttpAgent)({ keepAlive: true, maxFreeSockets: 1024 });
const send = isSecure ? httpsRequest : httpRequest;

const TIMEOUT = 8000;
const DEBOUNCE = 700;
/** Part des candidats qui perdent le réseau pendant 90 secondes. */
const CUT_SHARE = 0.05;
const CUT_MS = 90_000;
/** Part des sauvegardes écrites par le serveur, mais dont la confirmation n'arrive jamais. */
const LOST_SHARE = 0.01;
const BUCKET_MS = 10_000;

const start = performance.now();
const elapsed = () => performance.now() - start;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, Math.max(0, ms)));
const loopDelay = monitorEventLoopDelay({ resolution: 20 });
loopDelay.enable();

/** Mesures par type d'appel : [instant de départ, durée en ms]. */
const samples = { start: [], open: [], save: [], heartbeat: [], submit: [], proctor: [] };
const failures = {};
const drifts = [];
const totals = { cuts: 0, lost: 0, resent: 0, active: 0, done: 0 };

/** Générateur mulberry32 : avec la même graine, la même épreuve se rejoue à l'identique. */
function generator(seed) {
    return () => {
        seed = (seed + 0x6d2b79f5) | 0;
        let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;

        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

function call(kind, method, path, cookie, body, headers = {}) {
    return new Promise((resolve, reject) => {
        const payload = body === undefined ? null : JSON.stringify(body);
        const sentAt = performance.now();
        const fail = (reason) => {
            failures[`${kind} : ${reason}`] = (failures[`${kind} : ${reason}`] ?? 0) + 1;
            reject(new Error(reason));
        };
        const request = send(
            {
                agent,
                host: target.hostname,
                port: target.port,
                method,
                path,
                timeout: TIMEOUT,
                headers: {
                    Accept: 'application/json',
                    ...(cookie !== null && { Cookie: `${plan.cookie_name}=${cookie}` }),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Sec-Fetch-Site': 'same-origin',
                    ...(payload !== null && {
                        'Content-Type': 'application/json',
                        'Content-Length': Buffer.byteLength(payload),
                    }),
                    ...headers,
                },
            },
            (response) => {
                const chunks = [];
                response.on('data', (chunk) => chunks.push(chunk));
                response.on('error', () => fail('réponse interrompue'));
                response.on('end', () => {
                    const receivedAt = performance.now();
                    samples[kind].push([sentAt - start, receivedAt - sentAt]);

                    if (response.statusCode >= 400) {
                        fail(`HTTP ${response.statusCode}`);

                        return;
                    }

                    const text = Buffer.concat(chunks).toString();
                    resolve({
                        headers: response.headers,
                        json: text.startsWith('{') ? JSON.parse(text) : null,
                        sentAt,
                        receivedAt,
                    });
                });
            },
        );
        request.on('timeout', () => request.destroy(new Error('sans réponse en 8 s')));
        request.on('error', (error) => fail(error.code ?? error.message));
        request.end(payload);
    });
}

/** Réessaie comme le ferait une personne devant une page qui ne s'ouvre pas. */
async function insist(random, action) {
    for (;;) {
        try {
            return await action();
        } catch {
            await sleep(2000 + 3000 * random());
        }
    }
}

const inertia = { 'X-Inertia': 'true', 'X-Inertia-Version': plan.inertia_version };
const words =
    'une requête lente se lit dans son plan puis un index bien choisi évite de parcourir toute la table'.split(' ');

/** Ce que le candidat fera, minute par minute : choix, corrections, et réponses rédigées par à-coups. */
function script(questions, random, duration) {
    const actions = [];
    const share = (duration * 0.92) / questions.length;

    questions.forEach((question, index) => {
        const at = share * (index + 0.2 + 0.6 * random());

        if (question.options === null) {
            let text = '';

            for (let pause = 0; pause < Math.min(90_000, share * 0.9); pause += 3000 + 8000 * random()) {
                text += `${Array.from({ length: 6 }, () => words[Math.floor(random() * words.length)]).join(' ')} `;
                actions.push([at + pause, question.id, { text: text.trim() }]);
            }

            return;
        }

        const choose = () => ({
            choice: question.options.choices[Math.floor(random() * question.options.choices.length)].id,
        });
        actions.push([at, question.id, choose()]);

        if (random() < 0.25) {
            actions.push([Math.min(at + 2000 + share * 3 * random(), duration * 0.95), question.id, choose()]);
        }
    });

    return actions.sort(([a], [b]) => a - b);
}

async function candidate(cookie, index) {
    const random = generator(plan.seed + index);
    await sleep(random() * plan.arrival_ms);

    const entry = await insist(random, () =>
        call('start', 'POST', `/exam/evaluations/${plan.evaluation}/attempts`, cookie, {}, inertia),
    );
    const path = new URL(entry.headers.location, target).pathname;
    const {
        json: page,
        sentAt,
        receivedAt,
    } = await insist(random, () => call('open', 'GET', path, cookie, undefined, inertia));
    const { attempt, questions, state, links } = page.props;
    totals.active++;

    // La minuterie du navigateur : heure du serveur, puis temps écoulé sur l'appareil.
    let offset = Date.parse(state.server_now) + (receivedAt - sentAt) / 2 - receivedAt;
    const sync = (response) => {
        const fresh =
            Date.parse(response.json.server_now) + (response.receivedAt - response.sentAt) / 2 - response.receivedAt;
        drifts.push(Math.abs(fresh - offset));
        offset = fresh;
    };

    const given = new Map();
    const pending = new Map();
    const joinedAt = performance.now();
    const duration = Date.parse(state.deadline_at) - Date.parse(state.server_now);
    const cutAt = random() < CUT_SHARE ? joinedAt + duration * (0.1 + 0.6 * random()) : Infinity;
    totals.cuts += cutAt < Infinity ? 1 : 0;

    let seq = 0;
    let heartbeat = 1000 * (state.heartbeat_s ?? 10);
    let isOffline = false;
    let failed = 0;
    let timer;
    let sending = Promise.resolve();
    let isSending = false;
    let isOver = false;

    const schedule = (delay) => {
        clearTimeout(timer);

        if (!isOver) {
            timer = setTimeout(flush, delay);
        }
    };

    function flush() {
        if (!isSending) {
            isSending = true;
            sending = save().finally(() => (isSending = false));
        }
    }

    async function save() {
        const batch = [...pending.values()];

        try {
            const now = performance.now();

            if (now >= cutAt && now < cutAt + CUT_MS) {
                throw new Error('réseau coupé');
            }

            const response = await call(batch.length > 0 ? 'save' : 'heartbeat', 'PUT', links.save, null, {
                answers: batch,
                offline: isOffline,
            });

            if (batch.length > 0 && random() < LOST_SHARE) {
                totals.lost++;
                throw new Error('confirmation perdue');
            }

            totals.resent += isOffline ? batch.length : 0;

            for (const { question_id, seq: confirmed } of response.json.saved) {
                if (pending.get(question_id)?.seq === confirmed) {
                    pending.delete(question_id);
                }
            }

            sync(response);
            heartbeat = 1000 * (response.json.heartbeat_s ?? 10);
            isOffline = false;
            failed = 0;
            schedule(pending.size > 0 ? DEBOUNCE : heartbeat);
        } catch {
            isOffline = true;
            failed++;
            schedule(Math.min(5000, 500 * 2 ** failed) * (0.6 + 0.4 * random()));
        }
    }

    flush();

    for (const [at, question, value] of script(questions, random, duration)) {
        await sleep(joinedAt + at - performance.now());
        const answer = {
            question_id: question,
            value,
            seq: ++seq,
            client_at: new Date(performance.now() + offset).toISOString(),
        };
        given.set(question, answer);
        pending.set(question, answer);

        if (!isOffline) {
            schedule(DEBOUNCE);
        }
    }

    // La copie n'est remise qu'une fois la file vidée, comme dans la page.
    while (pending.size > 0) {
        await sleep(500);
    }

    isOver = true;
    clearTimeout(timer);
    await sending;
    await insist(random, () => call('submit', 'POST', links.submit, null, {}));
    copies.write(
        `${JSON.stringify({ attempt: attempt.id, answers: [...given.values()].map(({ question_id, value, seq: n }) => [question_id, n, value]) })}\n`,
    );
    totals.active--;
    totals.done++;
}

/** Le surveillant garde son plan de salle ouvert, relu au rythme des signes de vie. */
async function proctor({ cookie, room }, index) {
    let every = 10_000;
    await sleep((index % 100) * 100);

    while (totals.done < plan.candidates.length) {
        const state = await call('proctor', 'GET', `/proctor/rooms/${room}/state`, cookie).catch(() => null);
        every = 1000 * (state?.json.heartbeat_s ?? every / 1000);
        await sleep(every);
    }
}

const percentile = (sorted, p) =>
    sorted.length === 0 ? null : sorted[Math.min(sorted.length - 1, Math.floor(sorted.length * p))];
const round = (value) => (value === null ? null : Math.round(value * 10) / 10);

function summary(rows) {
    const durations = Float64Array.from(rows, ([, ms]) => ms).sort();

    return {
        count: durations.length,
        p50: round(percentile(durations, 0.5)),
        p95: round(percentile(durations, 0.95)),
        p99: round(percentile(durations, 0.99)),
        max: round(durations.length > 0 ? durations[durations.length - 1] : null),
    };
}

/** Une ligne par tranche de dix secondes : de quoi tracer le débit et les temps de réponse. */
function series() {
    const buckets = [];

    for (const [kind, rows] of Object.entries(samples)) {
        for (const [at, ms] of rows) {
            const bucket = (buckets[Math.floor(at / BUCKET_MS)] ??= { requests: 0, writes: [] });
            bucket.requests++;

            if (kind === 'save') {
                bucket.writes.push([at, ms]);
            }
        }
    }

    return Array.from(buckets, (bucket, index) => {
        const { p50, p95 } = summary(bucket?.writes ?? []);

        return {
            at_s: (index * BUCKET_MS) / 1000,
            per_s: round(((bucket?.requests ?? 0) * 1000) / BUCKET_MS),
            p50,
            p95,
        };
    });
}

const copies = createWriteStream(copiesPath);
const progress = setInterval(() => {
    const recent = samples.save.slice(-2000);
    const requests = Object.values(samples).reduce((sum, rows) => sum + rows.length, 0);
    console.log(
        `${String(Math.round(elapsed() / 1000)).padStart(5)} s   ${totals.active} en cours, ${totals.done} copies remises, ` +
            `${requests} appels, écriture p95 ${summary(recent).p95 ?? '-'} ms`,
    );
}, 10_000);

void Promise.all(plan.proctors.map(proctor));
await Promise.all(plan.candidates.map(candidate));
clearInterval(progress);
await new Promise((resolve) => copies.end(resolve));

const sortedDrifts = Float64Array.from(drifts).sort();
const seconds = elapsed() / 1000;
const requests = Object.values(samples).reduce((sum, rows) => sum + rows.length, 0);
writeFileSync(
    reportPath,
    JSON.stringify({
        duration_s: Math.round(seconds),
        requests,
        per_s: round(requests / seconds),
        calls: Object.fromEntries(Object.entries(samples).map(([kind, rows]) => [kind, summary(rows)])),
        failures,
        cuts: totals.cuts,
        lost_confirmations: totals.lost,
        resent: totals.resent,
        clock_drift_ms: { p95: round(percentile(sortedDrifts, 0.95)), max: round(sortedDrifts.at(-1) ?? null) },
        generator_delay_ms: round(loopDelay.percentile(99) / 1e6),
        series: series(),
    }),
);
process.exit(0);
