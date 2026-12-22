import { expect, test } from '@playwright/test';
import { accessibilityDefects, signIn, watchErrors } from './support';

const HOMES = {
    visiteur: '/',
    apprenant: '/learn',
    formateur: '/teach',
    surveillant: '/proctor',
    responsable: '/manage',
    admin: '/admin',
};
const DOWNLOADS = /\/(download|export|transcript|invoice|preview)(\/|$)|^\/(media|images|api\/v1)\//;

/** Deux adresses de même forme montrent le même écran : une seule suffit. */
const shape = (path: string) =>
    path
        .split('/')
        .map((segment) => (/\d|-.*-/.test(segment) ? '#' : segment))
        .join('/');

/**
 * Parcourt chaque espace en suivant ses liens, comme le ferait une personne : un nouvel écran est donc
 * contrôlé dès qu'un lien y mène, sans toucher à ce test.
 */
for (const [account, home] of Object.entries(HOMES)) {
    for (const [appearance, theme] of Object.entries({ light: 'clair', dark: 'sombre' })) {
        test(`${account}, thème ${theme} : chaque écran s'ouvre et reste accessible`, async ({ browser }) => {
            test.setTimeout(300_000);
            const page =
                account === 'visiteur' ? await (await browser.newContext()).newPage() : await signIn(browser, account);
            const errors = watchErrors(page);
            await page.addInitScript((value) => localStorage.setItem('appearance', value), appearance);

            const queue = [home];
            const seen = new Set(queue.map(shape));

            for (const path of queue) {
                await page.goto(path, { waitUntil: 'networkidle' });
                await expect(page.locator('html')).toHaveClass(appearance === 'dark' ? /dark/ : /^((?!dark).)*$/);
                expect.soft(await accessibilityDefects(page), path).toEqual([]);

                // Sur un téléphone, rien ne déborde de la largeur de l'écran.
                await page.setViewportSize({ width: 360, height: 740 });
                expect
                    .soft(await page.evaluate(() => document.documentElement.scrollWidth), path)
                    .toBeLessThanOrEqual(360);
                await page.setViewportSize({ width: 1360, height: 900 });

                const links = await page
                    .locator('a[href]')
                    .evaluateAll((anchors) =>
                        (anchors as HTMLAnchorElement[])
                            .filter((anchor) => anchor.origin === location.origin && !anchor.hasAttribute('download'))
                            .map((anchor) => anchor.pathname),
                    );

                for (const link of links) {
                    if (!DOWNLOADS.test(link) && !seen.has(shape(link))) {
                        seen.add(shape(link));
                        queue.push(link);
                    }
                }
            }

            expect(errors).toEqual([]);
            console.log(`${account} : ${queue.length} écrans`);
            await page.context().close();
        });
    }
}
