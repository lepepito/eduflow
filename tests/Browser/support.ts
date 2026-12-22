import AxeBuilder from '@axe-core/playwright';
import type { APIRequestContext, Browser, BrowserContext, Page } from '@playwright/test';

type Session = Awaited<ReturnType<BrowserContext['storageState']>>;
const sessions = new Map<string, Session>();

/** Ouvre un navigateur neuf, déjà connecté : la session de chaque compte n'est demandée qu'une fois. */
export async function signIn(browser: Browser, account: string): Promise<Page> {
    const page = await (await browser.newContext({ storageState: sessions.get(account) })).newPage();

    if (!sessions.has(account)) {
        await page.goto('/login');
        await page.fill('#email', `${account}@eduflow.test`);
        await page.fill('#password', 'password');
        await page.click('[data-test=login-button]');
        await page.waitForURL((url) => url.pathname !== '/login');
        sessions.set(account, await page.context().storageState());
    }

    return page;
}

/** Les défauts d'accessibilité de l'écran affiché, aux niveaux A et AA de WCAG 2.1. */
export async function accessibilityDefects(page: Page): Promise<string[]> {
    const { violations } = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
        .analyze();

    return violations.flatMap(({ id, nodes }) => nodes.map(({ target }) => `${id} : ${target.join(' ')}`));
}

/** Relève ce qui ne devrait jamais arriver : erreurs JavaScript et réponses en erreur. */
export function watchErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('response', (response) => {
        if (response.status() >= 400) {
            errors.push(`${response.status()} ${response.url()}`);
        }
    });

    return errors;
}

export type ServerCopy = {
    status: string;
    deadline_at: string;
    server_now: string;
    answers: { question_id: number; value: Record<string, unknown> }[];
};

/** Lit une copie telle que le serveur la connaît, par l'API : le navigateur du candidat n'est jamais cru sur parole. */
export async function copyReader(request: APIRequestContext, account: string) {
    const token = await request.post('/api/v1/auth/token', {
        data: { email: `${account}@eduflow.test`, password: 'password', device: 'tests' },
    });
    const { access_token } = (await token.json()).data;

    return async (id: number): Promise<ServerCopy> => {
        const response = await request.get(`/api/v1/attempts/${id}`, {
            headers: { Authorization: `Bearer ${access_token}` },
        });

        return (await response.json()).data;
    };
}
