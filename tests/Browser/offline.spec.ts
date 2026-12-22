import { expect, test } from '@playwright/test';
import { signIn, watchErrors } from './support';

const COURSE = '/learn/courses/bases-de-donnees-relationnelles';

test('un cours gardé sur l’appareil se lit sans réseau, rechargement compris', async ({ browser }) => {
    const page = await signIn(browser, 'apprenant');
    const errors = watchErrors(page);
    await page.goto(COURSE);
    await page.getByRole('button', { name: 'Garder hors ligne' }).click();
    await expect(page.getByText(/leçons lisibles hors ligne/)).toBeVisible();

    await page.context().setOffline(true);
    await expect(page.getByText('Hors ligne. Les leçons gardées sur cet appareil restent lisibles.')).toBeVisible();

    // En naviguant dans l'interface, puis en rechargeant la page.
    await page
        .getByRole('link', { name: /Les jointures/ })
        .first()
        .click();
    const lesson = page.getByRole('heading', { name: 'Les jointures', level: 1 });
    await expect(lesson).toBeVisible();
    const text = await page.locator('.prose-lesson').innerText();
    expect(text.length).toBeGreaterThan(200);
    await page.reload();
    await expect(lesson).toBeVisible();
    await expect(page.locator('.prose-lesson')).toHaveText(text, { useInnerText: true });

    // Ce qui n'est pas gardé le dit, sans page d'erreur du navigateur.
    await page.getByRole('link', { name: 'Notes' }).first().click();
    await expect(page.getByText("Pas de connexion. Cette page n'est pas gardée sur cet appareil.")).toBeVisible();
    await page.goto('/learn/grades');
    await expect(page.getByRole('heading', { name: 'Vous êtes hors ligne' })).toBeVisible();
    await page.getByRole('link', { name: 'Les jointures' }).click();
    await expect(lesson).toBeVisible();

    await page.context().setOffline(false);
    await expect(page.getByText(/^Hors ligne/)).toHaveCount(0);
    expect(errors).toEqual([]);
    await page.context().close();
});

test('se déconnecter efface les leçons gardées', async ({ browser }) => {
    const page = await signIn(browser, 'apprenant');
    await page.goto(COURSE);
    const lessons = () =>
        page.evaluate(async () => {
            const kept = await (await caches.open('eduflow-pages-v1')).keys();

            return kept.filter(({ url }) => url.includes('/learn/')).length;
        });
    await expect.poll(lessons).toBeGreaterThan(0);

    await page.locator('[data-test=user-menu]').first().click();
    await page.locator('[data-test=logout-button]').click();
    await page.waitForURL((url) => !url.pathname.startsWith('/learn'));
    expect(await lessons()).toBe(0);
    await page.context().close();
});
