import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { SESSIONS, THEMES } from './gabarits';

/**
 * Feuille (DESIGN.md § 11) : la croix ferme, à la souris comme au doigt, et
 * le glissement vers le bas marche toujours. Vrais gestes du navigateur :
 * la panne (l'en-tête capturait le pointeur, la croix ne recevait jamais
 * son clic) ne se voit pas dans un DOM simulé.
 */
async function ouvrir(page: Page): Promise<Locator> {
    await page.goto('/dev/composants');
    await page
        .locator('button[aria-haspopup="dialog"]', {
            hasText: 'Voir le corrigé',
        })
        .first()
        .click();
    const feuille = page.getByRole('dialog');
    await expect(feuille).toBeVisible();
    // Fin de l'animation d'entrée : la croix ne bouge plus.
    await page.waitForTimeout(400);

    return feuille;
}

test.describe('feuille · ordinateur', () => {
    test.use({ viewport: { width: 1366, height: 768 } });

    test('la croix ferme à la souris', async ({ page }) => {
        const feuille = await ouvrir(page);
        await feuille.getByRole('button', { name: 'Fermer' }).click();
        await expect(feuille).toBeHidden();
    });
});

test.describe('feuille · « Tes réponses »', () => {
    test.use({
        viewport: { width: 1366, height: 768 },
        storageState: SESSIONS.eleve,
    });

    test('la fenêtre ouverte par la pastille du réseau se ferme', async ({
        page,
    }) => {
        await page.goto('/eleve');
        await page
            .getByRole('button', { name: /Tout est envoyé/ })
            .first()
            .click();
        const feuille = page.getByRole('dialog', { name: 'Tes réponses' });
        await expect(feuille).toBeVisible();
        await feuille.getByRole('button', { name: 'Fermer' }).click();
        await expect(feuille).toBeHidden();
    });
});

test.describe('feuille · téléphone', () => {
    test.use({
        viewport: { width: 360, height: 740 },
        hasTouch: true,
        isMobile: true,
        colorScheme: THEMES[0].schema,
    });

    test('la croix ferme au doigt', async ({ page }) => {
        const feuille = await ouvrir(page);
        await feuille.getByRole('button', { name: 'Fermer' }).tap();
        await expect(feuille).toBeHidden();
    });

    test('glisser l’en-tête vers le bas ferme, un petit geste non', async ({
        page,
    }) => {
        const feuille = await ouvrir(page);
        const cadre = (await feuille.boundingBox())!;
        const [x, y] = [cadre.x + 60, cadre.y + 24];

        await page.mouse.move(x, y);
        await page.mouse.down();
        await page.mouse.move(x, y + 40, { steps: 4 });
        await page.mouse.up();
        await expect(feuille).toBeVisible();

        await page.mouse.move(x, y);
        await page.mouse.down();
        await page.mouse.move(x, y + 160, { steps: 6 });
        await page.mouse.up();
        await expect(feuille).toBeHidden();
    });
});
