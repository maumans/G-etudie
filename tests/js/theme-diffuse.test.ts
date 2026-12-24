import { beforeEach, describe, expect, it, vi } from 'vitest';
import { FONDS_BARRE, styleBarre } from '@/lib/barre-personnel';
import { appliquerVersionTheme } from '@/lib/theme-diffuse';

/**
 * Chantier « apparence », lot B : un thème publié atteint une page déjà
 * ouverte à sa navigation suivante ; hors ligne, la page garde ses couleurs.
 */
describe('diffusion du thème publié', () => {
    beforeEach(() => {
        document.head.innerHTML =
            '<style id="theme" data-version="ancienne">:root{--color-nimba-600:red}</style><meta name="theme-color" content="red">';
    });

    const feuille = (texte: string, version: string) =>
        vi.fn(
            async () =>
                new Response(texte, {
                    status: 200,
                    headers: { 'X-Theme-Version': version },
                }),
        );

    it('remplace la feuille quand l’empreinte change', async () => {
        const charger = feuille(':root{--color-nimba-600:green}', 'nouvelle');

        expect(await appliquerVersionTheme('nouvelle', charger)).toBe(true);
        expect(charger).toHaveBeenCalledWith('/apparence/theme.css?v=nouvelle');

        const style = document.getElementById('theme')!;
        expect(style.textContent).toContain('green');
        expect(style.dataset.version).toBe('nouvelle');
    });

    it('change aussi l’adresse des icônes de l’onglet', async () => {
        document.head.insertAdjacentHTML(
            'beforeend',
            '<link rel="icon" href="/favicon.svg?v=avant"><link rel="manifest" href="/manifest.webmanifest">',
        );
        const charger = vi.fn(
            async () =>
                new Response('', { headers: { 'X-Icones-Version': 'apres' } }),
        );

        await appliquerVersionTheme('nouvelle', charger);

        expect(
            document.querySelector('link[rel="icon"]')!.getAttribute('href'),
        ).toBe('/favicon.svg?v=apres');
        expect(
            document
                .querySelector('link[rel="manifest"]')!
                .getAttribute('href'),
        ).toBe('/manifest.webmanifest');
    });

    it('ne fait rien quand l’empreinte est la même ou absente', async () => {
        const charger = feuille('', 'ancienne');

        expect(await appliquerVersionTheme('ancienne', charger)).toBe(false);
        expect(await appliquerVersionTheme(undefined, charger)).toBe(false);
        expect(charger).not.toHaveBeenCalled();
    });

    it('hors ligne ou en échec, garde les couleurs actuelles', async () => {
        const horsLigne = vi.fn(async () => {
            throw new TypeError('Failed to fetch');
        });
        const erreur = vi.fn(async () => new Response('', { status: 500 }));

        expect(await appliquerVersionTheme('nouvelle', horsLigne)).toBe(false);
        expect(await appliquerVersionTheme('nouvelle', erreur)).toBe(false);
        expect(document.getElementById('theme')!.textContent).toContain('red');
        expect(document.getElementById('theme')!.dataset.version).toBe(
            'ancienne',
        );
    });
});

describe('style de la barre du personnel', () => {
    it('« selon l’espace » : sombre dans la console, claire ailleurs', () => {
        expect(styleBarre('espace', true)).toBe('encre');
        expect(styleBarre('espace', false)).toBe('claire');
        expect(styleBarre(undefined, true)).toBe('encre');
    });

    it('un style choisi vaut pour tous les espaces', () => {
        expect(styleBarre('teintee', true)).toBe('teintee');
        expect(styleBarre('claire', true)).toBe('claire');
        expect(styleBarre('encre', false)).toBe('encre');
        expect(FONDS_BARRE.encre).toContain('dark');
    });
});
