import { afterEach, describe, expect, it, vi } from 'vitest';
import { avecOpacite, couleursCarte } from '@/lib/couleurs-carte';
import { dessinerCarteCulture } from '@/lib/culture/carte';
import { dessinerCarte } from '@/lib/examen-blanc/carte';

/**
 * Chantier « apparence », lot C : les cartes dessinées sur le téléphone
 * prennent les couleurs du thème de la page, en clair comme en sombre.
 */
// `.clair` porte aussi les couleurs communes : jsdom n'hérite pas des
// variables CSS, un navigateur si.
const THEME = `
    :root, .clair { --color-encre: #101820; --color-nimba-500: #2f8a57; --color-soleil-400: #ffb13b; --color-culture-400: #c69b0e; }
    :root, .clair { --craie-50: #f4faf6; }
    .dark { --craie-50: #0b100d; }
    .dark .clair { --craie-50: #f4faf6; }
`;

function poserTheme(): void {
    document.head.innerHTML = `<style id="theme">${THEME}</style>`;
}

/** Un canvas qui note les couleurs qu'on lui donne. */
function espionner(): string[] {
    const couleurs: string[] = [];
    const contexte = {
        globalAlpha: 1,
        set fillStyle(valeur: unknown) {
            if (typeof valeur === 'string') {
                couleurs.push(valeur);
            }
        },
        fillRect: () => {},
        fillText: () => {},
        measureText: () => ({ width: 100 }),
        createRadialGradient: () => ({
            addColorStop: (_: number, couleur: string) =>
                couleurs.push(couleur),
        }),
    };
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(
        contexte as never,
    );
    vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(
        (rappel) => rappel(new Blob(['x'])),
    );

    return couleurs;
}

afterEach(() => {
    vi.restoreAllMocks();
    document.head.innerHTML = '';
    document.documentElement.className = '';
});

describe('couleurs des cartes de partage', () => {
    it('lit le thème de la page, avec la crème du clair même en sombre', () => {
        poserTheme();
        document.documentElement.className = 'dark';

        expect(couleursCarte()).toEqual({
            encre: '#101820',
            creme: '#f4faf6',
            marque: '#2f8a57',
            energie: '#ffb13b',
            culture: '#c69b0e',
        });
        expect(document.querySelector('.clair')).toBeNull();
    });

    it('la carte d’examen blanc est peinte avec ces couleurs seulement', async () => {
        poserTheme();
        const couleurs = espionner();

        await dessinerCarte({
            prenom: 'Aïcha',
            matiere: 'Mathématiques',
            session: 'BEPC 2024',
            note: 14.5,
            exemple: true,
        });

        expect(new Set(couleurs)).toEqual(
            new Set(['#101820', '#f4faf6', '#2f8a57', '#ffb13b']),
        );
    });

    it('la carte du quiz garde l’or de la culture générale', async () => {
        poserTheme();
        const couleurs = espionner();

        await dessinerCarteCulture({
            prenom: 'Aïcha',
            justes: 4,
            total: 5,
            exemple: false,
        });

        expect(new Set(couleurs)).toEqual(
            new Set(['#101820', '#f4faf6', '#2f8a57', '#c69b0e']),
        );
    });

    it('sans thème lisible, une carte reste possible', () => {
        expect(couleursCarte().encre).toBe('black');
        expect(couleursCarte().creme).toBe('white');
    });

    it('rend l’opacité d’avant', () => {
        const c = { globalAlpha: 1 } as CanvasRenderingContext2D;
        let pendant = 0;
        avecOpacite(c, 0.6, () => {
            pendant = c.globalAlpha;
        });

        expect(pendant).toBe(0.6);
        expect(c.globalAlpha).toBe(1);
    });
});
