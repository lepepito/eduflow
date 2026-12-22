import { fileURLToPath } from 'node:url';
import { defineConfig } from '@playwright/test';

const PORT = 8010;
const url = `http://127.0.0.1:${PORT}`;

/** Une base SQLite à part, reconstruite à chaque lancement : les données de démonstration ne sont pas touchées. */
const env = {
    APP_URL: url,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: fileURLToPath(new URL('database/e2e.sqlite', import.meta.url)),
    QUEUE_CONNECTION: 'sync',
    EDUFLOW_DEMO: 'true',
};

/**
 * Tests de bout en bout, dans un vrai Chrome (§11). `npm run build` doit avoir été lancé.
 * Un seul à la fois : ils partagent la même base, comme des personnes partagent le même établissement.
 */
export default defineConfig({
    testDir: 'tests/Browser',
    outputDir: '.playwright/results',
    reporter: process.env.CI ? [['github'], ['list']] : 'list',
    workers: 1,
    fullyParallel: false,
    timeout: 60_000,
    expect: { timeout: 10_000 },
    use: {
        baseURL: url,
        channel: process.env.PLAYWRIGHT_CHANNEL ?? 'chrome',
        locale: 'fr-FR',
        timezoneId: 'Africa/Casablanca',
        viewport: { width: 1360, height: 900 },
        permissions: ['camera', 'microphone'],
        trace: 'retain-on-failure',
        launchOptions: {
            args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', '--no-sandbox'],
        },
    },
    webServer: [
        {
            command: `php artisan migrate:fresh --seed --force && php artisan serve --port=${PORT} --no-reload`,
            url: `${url}/up`,
            env,
            timeout: 120_000,
            reuseExistingServer: false,
        },
        // Le même port que dans les pages construites. Un Reverb déjà lancé pour le développement convient.
        { command: 'php artisan reverb:start', port: 8090, env, reuseExistingServer: true },
    ],
});
