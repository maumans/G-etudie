import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { SESSIONS, THEMES, verifierSansDebordement } from './gabarits';

/**
 * Chantier « apparence », lot D — recette des palettes : chaque écran clé
 * dans les cinq palettes autres que la Mandarine (couverte par les autres
 * captures), en clair et en sombre, en 360 et 1366. Contraste vérifié par
 * axe, rien ne déborde, et une capture par cas à relire.
 *
 *   npx playwright test --project=palettes
 *
 * L'écran est ouvert une fois ; la feuille du thème est ensuite remplacée
 * dans `<style id="theme">`, exactement comme lib/theme-diffuse.ts le fait
 * quand un thème est publié. Rien n'est publié ni enregistré en base.
 *
 * Les captures (captures/palettes/) ne servent pas de référence : elles se
 * relisent, l'échec vient d'axe et du débordement.
 */
const ATTENTE = { timeout: 30_000 };

const FEUILLES = JSON.parse(
    execFileSync(
        'php',
        [
            '-r',
            `require 'vendor/autoload.php';
            use App\\Support\\Apparence\\Palettes;
            $feuilles = [];
            foreach (Palettes::cles() as $cle) {
                if ($cle !== Palettes::MANDARINE) { $feuilles[$cle] = Palettes::prete($cle)->feuille(); }
            }
            echo json_encode($feuilles);`,
        ],
        { encoding: 'utf8' },
    ),
) as Record<string, string>;

const LARGEURS = [
    { nom: '360', width: 360, height: 740 },
    { nom: '1366', width: 1366, height: 768 },
] as const;

type Ecran = {
    nom: string;
    adresse: string;
    session?: keyof typeof SESSIONS;
    /** Amène l'écran dans l'état à relire. */
    preparer?: (page: Page) => Promise<void>;
};

const ECRANS: Ecran[] = [
    { nom: 'composants', adresse: '/dev/composants' },
    { nom: 'connexion', adresse: '/login' },
    {
        nom: 'vitrine',
        adresse: '/',
        preparer: async (page) => {
            const essai = page.getByRole('region', { name: 'À vous de jouer' });
            await essai
                .getByRole('radio', { name: /^B\s+5\s000\sGNF$/ })
                .click();
            await essai.getByRole('button', { name: 'Vérifier' }).click();
            await expect(
                essai.getByText('Juste', { exact: false }).first(),
            ).toBeVisible(ATTENTE);
        },
    },
    { nom: 'sujets', adresse: '/sujets' },
    { nom: 'eleve-accueil', adresse: '/eleve', session: 'eleve' },
    { nom: 'eleve-cours', adresse: '/eleve/cours/maths', session: 'eleve' },
    { nom: 'eleve-culture', adresse: '/eleve/culture', session: 'eleve' },
    { nom: 'eleve-groupes', adresse: '/eleve/groupes', session: 'eleve' },
    { nom: 'eleve-abonnement', adresse: '/eleve/abonnement', session: 'eleve' },
    { nom: 'compte-affichage', adresse: '/compte/affichage', session: 'eleve' },
    { nom: 'parent', adresse: '/parent', session: 'parent' },
    { nom: 'enseignant', adresse: '/enseignant', session: 'enseignant' },
    {
        nom: 'etablissement',
        adresse: '/etablissement',
        session: 'etablissement',
    },
    { nom: 'contenu', adresse: '/contenu', session: 'pedagogie' },
    { nom: 'contenu-lecons', adresse: '/contenu/lecons', session: 'pedagogie' },
    { nom: 'console', adresse: '/console', session: 'console' },
    { nom: 'console-impact', adresse: '/console/impact', session: 'console' },
    {
        nom: 'console-journal',
        adresse: '/console/journal',
        session: 'console',
    },
];

async function contrastes(page: Page): Promise<string[]> {
    const { violations } = await new AxeBuilder({ page })
        .withRules(['color-contrast'])
        .analyze();

    return violations.flatMap((violation) =>
        violation.nodes.map((noeud) => {
            const d = noeud.any[0]?.data as {
                contrastRatio: number;
                fgColor: string;
                bgColor: string;
            };

            return `${d.contrastRatio} ${d.fgColor} sur ${d.bgColor} : ${noeud.html.slice(0, 160)}`;
        }),
    );
}

for (const ecran of ECRANS) {
    test.describe(`palettes · ${ecran.nom}`, () => {
        test.use({
            viewport: { width: 1366, height: 768 },
            storageState: ecran.session
                ? SESSIONS[ecran.session]
                : { cookies: [], origins: [] },
            // Les apparitions au défilement cacheraient le bas de la vitrine.
            contextOptions: { reducedMotion: 'reduce' },
        });

        test(`lot D — ${ecran.nom}`, async ({ page }) => {
            test.setTimeout(180_000);
            const reponse = await page.goto(ecran.adresse);
            expect(reponse?.status()).toBe(200);
            await expect(
                page.getByRole('heading', { level: 1 }).first(),
            ).toBeVisible(ATTENTE);
            await page.evaluate(() => document.fonts.ready);
            await ecran.preparer?.(page);
            // Sans transition : axe lirait une couleur en cours de changement.
            // Et tout peint : la vitrine ne dessine pas ses sections hors écran.
            await page.addStyleTag({
                content:
                    '*,*::before,*::after{transition:none!important;animation:none!important}*{content-visibility:visible!important}',
            });

            const defauts: string[] = [];

            for (const theme of THEMES) {
                await page.emulateMedia({
                    colorScheme: theme.schema,
                    reducedMotion: 'reduce',
                });
                await expect(page.locator('html')).toHaveClass(
                    theme.nom === 'sombre' ? /dark/ : /^(?!.*dark)/,
                );

                for (const { nom: largeur, ...taille } of LARGEURS) {
                    await page.setViewportSize(taille);

                    for (const [palette, feuille] of Object.entries(FEUILLES)) {
                        await page.evaluate((css) => {
                            document.getElementById('theme')!.textContent = css;
                        }, feuille);
                        const cas = `${palette} ${largeur} ${theme.nom}`;

                        defauts.push(
                            ...(await contrastes(page)).map(
                                (defaut) => `${cas} — ${defaut}`,
                            ),
                        );
                        await page.screenshot({
                            path: `tests/visuel/captures/palettes/${ecran.nom}-${palette}-${largeur}-${theme.nom}.jpg`,
                            type: 'jpeg',
                            quality: 80,
                            fullPage: true,
                        });
                    }

                    // La mise en page ne dépend pas de la palette.
                    await verifierSansDebordement(page);
                }
            }

            expect(defauts, defauts.join('\n')).toEqual([]);
        });
    });
}
