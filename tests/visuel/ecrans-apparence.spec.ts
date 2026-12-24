import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { GABARITS, SESSIONS, THEMES, capturer } from './gabarits';

/**
 * Chantier « apparence », lot B : Console › Apparence (compte 08 Sékou,
 * superadmin). Deux états, sans rien enregistrer : la palette d'origine
 * (Mandarine, aucune alerte), puis Forêt choisie (aperçu recalculé par le
 * serveur, alertes de conflit avec « Juste » et Biologie).
 */

const ATTENTE = { timeout: 30_000 };

type Ecran = { ecran: string; ouvrir: (page: Page) => Promise<void> };

async function ouvrirApparence(page: Page): Promise<void> {
    await page.goto('/console/apparence');
    await expect(
        page.getByRole('heading', { level: 1, name: /couleurs/ }),
    ).toBeVisible(ATTENTE);
}

const ECRANS: Ecran[] = [
    {
        ecran: 'console-apparence',
        ouvrir: async (page) => {
            await ouvrirApparence(page);
            await expect(page.getByText('Aucune alerte')).toBeVisible(ATTENTE);
        },
    },
    {
        ecran: 'console-apparence-foret',
        ouvrir: async (page) => {
            await ouvrirApparence(page);
            await page.getByRole('radio', { name: 'Forêt' }).click();
            await expect(
                page.getByText(
                    'La marque ressemble au vert « Juste » des corrections',
                ),
            ).toBeVisible(ATTENTE);
        },
    },
];

for (const gabarit of GABARITS.filter((g) => g.nom !== '412')) {
    for (const theme of THEMES) {
        test.describe(`apparence · ${gabarit.nom} × ${theme.nom}`, () => {
            test.use({
                viewport: { width: gabarit.largeur, height: gabarit.hauteur },
                colorScheme: theme.schema,
                storageState: SESSIONS.console,
            });

            for (const ecran of ECRANS) {
                test(`apparence — ${ecran.ecran}`, async ({ page }) => {
                    await ecran.ouvrir(page);
                    await page.waitForTimeout(300);

                    if (process.env.REVUE) {
                        await page.screenshot({
                            path: `${process.env.REVUE}/${ecran.ecran}-${gabarit.nom}-${theme.nom}.png`,
                            fullPage: true,
                        });
                    }

                    await capturer(
                        page,
                        'apparence',
                        ecran.ecran,
                        gabarit.nom,
                        theme.nom,
                    );
                });
            }
        });
    }
}
