import type { router as Routeur } from '@inertiajs/react';

/**
 * Chantier « apparence », lot B : un thème publié depuis Console › Apparence
 * atteint une page **déjà ouverte** à sa navigation suivante, sans
 * rechargement (décision de Maurice, 2026-12-24).
 *
 * Chaque réponse Inertia porte l'empreinte du thème actif
 * (`apparence.version`, quelques octets). Si elle diffère de celle de
 * `<style id="theme">` (posée par app.blade.php), la page demande la
 * nouvelle feuille (`/apparence/theme.css?v=…`, gardée un an par le
 * navigateur) et remplace le contenu du style. Hors ligne ou en échec : on
 * garde les couleurs actuelles, on réessaiera à la navigation suivante.
 */

type Apparence = { version?: string } | undefined;

let enCours: string | null = null;

export async function appliquerVersionTheme(
    version: string | undefined,
    charger: (adresse: string) => Promise<Response> = (adresse) =>
        fetch(adresse, { credentials: 'same-origin' }),
): Promise<boolean> {
    const style = document.getElementById('theme');

    if (!version || !style || style.dataset.version === version) {
        return false;
    }

    if (enCours === version) {
        return false;
    }

    enCours = version;

    try {
        const reponse = await charger(
            `/apparence/theme.css?v=${encodeURIComponent(version)}`,
        );

        if (!reponse.ok) {
            return false;
        }

        style.textContent = await reponse.text();
        style.dataset.version =
            reponse.headers.get('X-Theme-Version') ?? version;

        // Barre du navigateur : la couleur des boutons pleins du thème.
        const principale = getComputedStyle(document.documentElement)
            .getPropertyValue('--color-nimba-600')
            .trim();
        const meta = document.querySelector<HTMLMetaElement>(
            'meta[name="theme-color"]',
        );

        if (meta && principale) {
            meta.content = principale;
        }

        // Icônes de l'onglet : même adresse, nouvelle empreinte.
        const icones = reponse.headers.get('X-Icones-Version');

        if (icones) {
            document
                .querySelectorAll<HTMLLinkElement>(
                    'link[rel="icon"], link[rel="apple-touch-icon"]',
                )
                .forEach((lien) => {
                    const adresse = lien.getAttribute('href') ?? '';
                    lien.setAttribute(
                        'href',
                        `${adresse.split('?')[0]}?v=${encodeURIComponent(icones)}`,
                    );
                });
        }

        return true;
    } catch {
        return false;
    } finally {
        enCours = null;
    }
}

export function brancherDiffusionTheme(router: typeof Routeur): void {
    router.on('navigate', (evenement) => {
        const apparence = evenement.detail.page.props.apparence as Apparence;

        void appliquerVersionTheme(apparence?.version);
    });
}
