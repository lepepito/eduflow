import type { Page } from '@playwright/test';
import { expect, test } from '@playwright/test';
import { accessibilityDefects, copyReader, signIn, watchErrors } from './support';

const EXAM = 'Examen final : SQL et transactions';
/** La durée de coupure exigée par la recette (§12). */
const CUT_SECONDS = 90;

async function startExam(page: Page): Promise<number> {
    await page.goto('/learn/evaluations');
    await page.getByRole('link', { name: EXAM }).first().click();
    await page.getByLabel("J'ai lu ces consignes").check();
    await page.getByRole('button', { name: "Commencer l'épreuve" }).click();
    await page.waitForURL('**/exam/attempts/**');
    // Le mode sécurisé s'ouvre en plein écran, et la file de réponses fait son premier appel.
    await expect(page.locator('header [role=status]')).toHaveText(/enregistré/i);

    return Number(page.url().split('/').at(-1));
}
const answer = (page: Page, question: number, option: number) =>
    page.locator('main fieldset').nth(question).locator('input').nth(option).check();
const seconds = async (page: Page) => {
    const parts = (await page.getByRole('timer').innerText()).split(':').map(Number);

    return parts.reduce((total, part) => total * 60 + part, 0);
};

test.describe('examen en conditions réelles', () => {
    test('une coupure de 90 secondes ne fait perdre ni réponse ni temps', async ({ browser, request }) => {
        test.setTimeout(240_000);
        const page = await signIn(browser, 'apprenant');
        const errors = watchErrors(page);
        const serverCopy = await copyReader(request, 'apprenant');
        const id = await startExam(page);
        expect(await page.evaluate(() => Boolean(document.fullscreenElement))).toBe(true);
        expect(await accessibilityDefects(page)).toEqual([]);

        await answer(page, 0, 0);
        await answer(page, 1, 1);
        await expect.poll(async () => (await serverCopy(id)).answers.length).toBe(2);
        const before = await serverCopy(id);
        const timerBefore = await seconds(page);
        const startedAt = Date.now();

        await page.context().setOffline(true);
        await answer(page, 2, 0);
        await answer(page, 3, 1);
        await page.locator('main textarea').first().fill('Écrit pendant la coupure.');
        await expect(page.locator('header [role=status]')).toHaveText(
            /Hors ligne depuis .*3 réponses gardées sur cet appareil/,
        );
        await page.waitForTimeout(CUT_SECONDS * 1000 - (Date.now() - startedAt));

        // Rien n'est parti, l'échéance du serveur n'a pas bougé, et la minuterie a continué de tourner.
        expect((await serverCopy(id)).answers).toHaveLength(2);
        await page.context().setOffline(false);
        await expect(page.locator('header [role=status]')).toHaveText(/Enregistré à/);

        const after = await serverCopy(id);
        expect(after.answers).toHaveLength(5);
        expect(after.answers.flatMap(({ value }) => Object.values(value))).toContain('Écrit pendant la coupure.');
        expect(after.deadline_at).toBe(before.deadline_at);
        const left = (Date.parse(after.deadline_at) - Date.parse(after.server_now)) / 1000;
        expect(Math.abs((await seconds(page)) - left)).toBeLessThan(2);
        expect(timerBefore - (await seconds(page))).toBeGreaterThanOrEqual(CUT_SECONDS);

        // Un autre appareil retrouve la copie à l'identique.
        const other = await signIn(browser, 'apprenant');
        await other.goto(`/exam/attempts/${id}`);
        await expect(other.locator('main fieldset input:checked')).toHaveCount(4);
        await expect(other.locator('main textarea').first()).toHaveValue('Écrit pendant la coupure.');
        await other.context().close();
        expect(errors).toEqual([]);
        await page.context().close();
    });

    test('un onglet fermé pendant la coupure ne perd rien non plus', async ({ browser, request }) => {
        const serverCopy = await copyReader(request, 'apprenant');
        const page = await signIn(browser, 'apprenant');
        await page.goto('/learn/evaluations');
        await page.getByRole('link', { name: EXAM }).first().click();
        await page.getByRole('button', { name: /Reprendre/ }).click();
        await page.waitForURL('**/exam/attempts/**');
        const id = Number(page.url().split('/').at(-1));
        await expect(page.locator('header [role=status]')).toHaveText(/enregistré/i);

        const context = page.context();
        await context.setOffline(true);
        await answer(page, 0, 1);
        await expect(page.locator('header [role=status]')).toHaveText(/1 réponse gardée/);
        await page.close({ runBeforeUnload: false });
        const kept = (await serverCopy(id)).answers;

        await context.setOffline(false);
        const reopened = await context.newPage();
        await reopened.goto(`/exam/attempts/${id}`);
        await expect(reopened.locator('main fieldset').first().locator('input').nth(1)).toBeChecked();
        await expect.poll(async () => (await serverCopy(id)).answers).not.toEqual(kept);
        await context.close();
    });

    test('le surveillant voit les incidents, ajoute du temps et ramasse la copie', async ({ browser }) => {
        const proctor = await signIn(browser, 'surveillant');
        const learner = await signIn(browser, 'apprenant');
        await learner.goto('/learn/evaluations');
        await learner.getByRole('link', { name: EXAM }).first().click();
        await learner.getByRole('button', { name: /Reprendre/ }).click();
        await learner.waitForURL('**/exam/attempts/**');

        await proctor.goto('/proctor');
        const seat = proctor.getByRole('button', { name: /Salma Bennani/ }).first();

        const rooms = proctor.getByRole('link', { name: 'Entrer dans la salle' });
        await expect(rooms.first()).toBeVisible();

        for (const room of await rooms.evaluateAll((links) => (links as HTMLAnchorElement[]).map(({ href }) => href))) {
            await proctor.goto(room);

            if (
                await seat.waitFor({ timeout: 2000 }).then(
                    () => true,
                    () => false,
                )
            ) {
                break;
            }
        }

        // Quitter le plein écran se voit en direct dans la salle.
        await learner.evaluate(() => document.exitFullscreen());
        await expect(proctor.locator('.flash-red')).toBeVisible();
        await learner.getByRole('button', { name: 'Passer en plein écran' }).click();

        const before = await seconds(learner);
        await seat.click();
        await proctor.getByRole('button', { name: 'Ajouter du temps', exact: true }).click();
        await proctor.fill('#reason', 'Clavier remplacé');
        await proctor.getByRole('button', { name: 'Ajouter 5 min' }).click();
        await expect(learner.getByText(/vous accorde 5 min/)).toBeVisible();
        expect((await seconds(learner)) - before).toBeGreaterThan(280);

        await proctor.getByRole('button', { name: 'Ramasser la copie' }).click();
        await proctor.fill('#collect-reason', 'Fin de la démonstration');
        await proctor.locator('[role=dialog] button[type=submit]').click();
        await learner.waitForURL('**/learn/attempts/**');
        await proctor.context().close();
        await learner.context().close();
    });
});
