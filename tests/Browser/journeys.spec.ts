import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signIn, watchErrors } from './support';

const COURSE = 'bases-de-donnees-relationnelles';

test('une vidéo reprend à la seconde près (B2)', async ({ browser }) => {
    const page = await signIn(browser, 'apprenant');
    const errors = watchErrors(page);
    await page.goto(`/learn/courses/${COURSE}`);
    await page
        .getByRole('link', { name: /Le modèle entité-association/ })
        .last()
        .click();
    const video = page.locator('video');
    const position = () => video.evaluate((element: HTMLVideoElement) => element.currentTime);
    await expect.poll(position).toBeGreaterThan(0);

    await video.evaluate(async (element: HTMLVideoElement) => {
        element.muted = true;
        await element.play();
    });
    await page.waitForTimeout(3000);
    const saved = page.waitForResponse((response) => response.request().method() !== 'GET' && response.ok());
    await video.evaluate((element: HTMLVideoElement) => element.pause());
    const left = await position();
    await saved;

    await page.reload();
    await expect.poll(async () => Math.abs((await position()) - left)).toBeLessThan(1);
    expect(errors).toEqual([]);
    await page.context().close();
});

test('un formateur verrouille une leçon par « A et (B ou C) », puis publie (A3, A4)', async ({ browser }) => {
    const page = await signIn(browser, 'formateur');
    await page.goto(`/teach/courses/${COURSE}`);
    await page.getByRole('button', { name: 'Modifier le cours' }).click();
    await page.getByRole('button', { name: 'Leçon', exact: true }).last().click();
    await page.getByRole('menuitem', { name: 'Leçon écrite' }).click();
    await page.getByPlaceholder('Titre de la leçon').fill('Optimiser une requête lente');
    await page.getByRole('button', { name: 'Créer et ouvrir' }).click();
    await page.waitForURL('**/lessons/*');
    await page.getByRole('textbox', { name: 'Contenu de la leçon' }).click();
    await page.keyboard.type("Une requête lente se lit d'abord dans son plan.");

    // Quiz SQL réussi, et l'une des deux leçons sur les requêtes.
    await page.getByRole('button', { name: 'Condition' }).first().click();
    await page.getByLabel('Type de condition').first().selectOption('score_at_least');
    await page.getByLabel('Évaluation').first().selectOption({ label: 'Quiz : SQL' });
    await page.locator('fieldset input[type=number]').fill('12');
    await page.getByRole('button', { name: 'Groupe' }).first().click();
    await page.getByLabel('Leçon', { exact: true }).nth(0).selectOption({ label: 'Les jointures' });
    await page.getByLabel('Leçon', { exact: true }).nth(1).selectOption({ label: 'Sous-requêtes et agrégats' });
    await expect(page.locator('[role=status]').first()).toHaveText(/Enregistré/);

    await page.goto(`/teach/courses/${COURSE}`);
    await page.getByRole('button', { name: 'Publier la version 2' }).click();
    await expect(page.getByText('Version publiée')).toBeVisible();
    await page.context().close();

    // Salma n'a pas encore réussi le quiz : la leçon dit pourquoi elle est fermée, et comment l'ouvrir.
    const learner = await signIn(browser, 'apprenant');
    await learner.goto(`/learn/courses/${COURSE}`);
    await learner.getByRole('link', { name: /Optimiser une requête lente/ }).click();
    const lock = learner.locator('article');
    await expect(lock).toContainText('Leçon verrouillée');
    await expect(lock).toContainText('Obtenir au moins 12/20 à « Quiz : SQL »');
    await expect(lock).toContainText(
        /Au moins une de ces conditions.*Terminer « Les jointures ».*Terminer « Sous-requêtes et agrégats »/s,
    );
    await expect(learner.getByText("Une requête lente se lit d'abord dans son plan.")).toHaveCount(0);
    await learner.context().close();
});

test('un certificat est reconnu, sa copie retouchée est démasquée (F1)', async ({ browser }, testInfo) => {
    const page = await signIn(browser, 'apprenant');
    await page.goto('/learn/certificates');
    const download = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Télécharger le PDF' }).first().click();
    const path = testInfo.outputPath('certificat.pdf');
    await (await download).saveAs(path);
    const original = readFileSync(path);
    const forged = Buffer.from(original);
    // Un seul bit change, tout à la fin du fichier.
    forged[original.lastIndexOf('%%EOF') - 40] ^= 1;

    const visitor = await (await browser.newContext()).newPage();
    const check = async (buffer: Buffer) => {
        await visitor.goto('/verify');
        await visitor
            .locator('input[type=file]')
            .setInputFiles({ name: 'certificat.pdf', mimeType: 'application/pdf', buffer });

        return visitor.locator('main');
    };
    await expect(await check(original)).toContainText('Salma Bennani');
    await expect(await check(forged)).toContainText(/modifié|ne correspond pas|inconnu/i);
    await visitor.context().close();
    await page.context().close();
});

test('un recours accepté laisse une trace de la note, avant et après (E4)', async ({ browser }) => {
    const learner = await signIn(browser, 'apprenant');
    await learner.goto('/learn/grades');
    await learner.getByRole('button', { name: 'Contester' }).first().click();
    await learner.fill('#message', 'À la question 7, ma réponse suit la définition du cours. Pouvez-vous la relire ?');
    await learner.getByRole('button', { name: 'Envoyer le recours' }).click();
    await expect(learner.locator('[role=dialog]')).toHaveCount(0);

    const manager = await signIn(browser, 'responsable');
    await manager.goto('/manage/appeals');
    await manager.getByRole('button', { name: 'Accepter et rectifier' }).first().click();
    await manager.fill('#value', '18.5');
    await manager.fill('#response', 'Vous avez raison, ce critère est acquis.');
    await manager.locator('[role=dialog] button[type=submit]').click();
    await expect(manager.locator('[role=dialog]')).toHaveCount(0);

    await learner.reload();
    await expect(learner.locator('main')).toContainText('18,5');
    await expect(learner.locator('main')).toContainText('14,71');
    await manager.context().close();
    await learner.context().close();
});

test('un cours payant ne s’ouvre qu’après un paiement accepté (F2)', async ({ browser }) => {
    const page = await signIn(browser, 'apprenant');
    const buy = async () => {
        await page.goto('/catalog/securite-web-penser-comme-un-attaquant');
        await page.getByText('Acheter ce cours').first().click();
        await page.getByRole('button', { name: /^Payer/ }).click();
        await page.waitForURL('**/pay');
    };

    await buy();
    await page.getByRole('button', { name: 'Refuser le paiement' }).click();
    await page.waitForURL((url) => !url.pathname.endsWith('/pay'));
    await page.goto('/learn/courses');
    await expect(page.getByText('Sécurité web : penser comme un attaquant')).toHaveCount(0);

    await buy();
    await page.getByRole('button', { name: 'Accepter le paiement' }).click();
    await page.waitForURL((url) => !url.pathname.endsWith('/pay'));
    await page.goto('/learn/courses');
    await expect(page.getByText('Sécurité web : penser comme un attaquant').first()).toBeVisible();
    await page.goto('/learn/orders');
    const invoice = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Facture' }).first().click();
    expect((await invoice).suggestedFilename()).toMatch(/\.pdf$/);
    await page.context().close();
});

test('l’établissement choisit l’échelle des notes et le format des dates (§8)', async ({ browser }) => {
    const manager = await signIn(browser, 'responsable');
    const choose = async (scale: string, date: string) => {
        await manager.goto('/manage/settings');
        await manager.getByLabel(scale).check();
        await manager.getByLabel(date).check();
        await manager.getByRole('button', { name: 'Enregistrer les réglages' }).click();
        await expect(manager.getByText('Réglages enregistrés.')).toBeVisible();
    };
    await choose('72,5/100', '09/03/2027');

    const learner = await signIn(browser, 'apprenant');
    await learner.goto('/learn/grades');
    await expect(learner.locator('main')).toContainText('/100');
    await expect(learner.locator('main')).not.toContainText(/\/20(?!\d)/);
    await expect(learner.locator('main')).toContainText(/\d\d\/\d\d\/20\d\d/);
    await learner.context().close();

    await choose('14,5/20', '9 mars 2027');
    await manager.context().close();
});

test('l’interface passe en arabe, de droite à gauche, puis revient au français (§8)', async ({ browser }) => {
    const page = await signIn(browser, 'apprenant');
    await page.goto('/learn/courses');
    await page.getByRole('button', { name: 'Changer de langue' }).click();
    await page.getByRole('menuitemradio', { name: 'العربية' }).click();
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.locator('h1')).not.toHaveText('Mes cours');

    await page.locator('header button:has(.lucide-languages)').click();
    await page.getByRole('menuitemradio', { name: 'Français' }).click();
    await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
    await page.context().close();
});
