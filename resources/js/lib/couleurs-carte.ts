/**
 * Les couleurs des cartes de partage dessinées sur canvas (examen blanc,
 * quiz) : un canvas ne lit ni les classes ni `var(--…)`, on lit donc les
 * variables du thème au moment de dessiner (DESIGN.md § 2.6). Rien à
 * télécharger : elles sont dans la page, hors ligne aussi.
 *
 * La carte est la même en clair et en sombre : la crème est lue dans un
 * cadre `.clair`.
 */
export type CouleursCarte = {
    encre: string;
    creme: string;
    marque: string;
    energie: string;
    /** L'or de la culture générale : une couleur de matière, fixe. */
    culture: string;
};

export function couleursCarte(): CouleursCarte {
    const cadre = document.createElement('div');
    cadre.className = 'clair';
    cadre.hidden = true;
    document.body.appendChild(cadre);

    const styles = getComputedStyle(cadre);
    const lire = (nom: string, secours: string) =>
        styles.getPropertyValue(nom).trim() || secours;

    const couleurs = {
        encre: lire('--color-encre', 'black'),
        creme: lire('--craie-50', 'white'),
        marque: lire('--color-nimba-500', 'white'),
        energie: lire('--color-soleil-400', 'white'),
        culture: lire('--color-culture-400', 'white'),
    };

    cadre.remove();

    return couleurs;
}

/**
 * Peint avec une opacité, sans fabriquer de couleur : un vieux navigateur ne
 * lit pas `color-mix()` dans un canvas.
 */
export function avecOpacite(
    c: CanvasRenderingContext2D,
    opacite: number,
    peindre: () => void,
): void {
    const avant = c.globalAlpha;
    c.globalAlpha = opacite;
    peindre();
    c.globalAlpha = avant;
}

/**
 * Un halo rond qui se fond dans `fond` (même couleur que la surface : pas de
 * transparence à écrire). `force` : la part de couleur au centre.
 */
export function peindreHalo(
    c: CanvasRenderingContext2D,
    couleur: string,
    fond: string,
    force: number,
    [x, y, rayon]: [number, number, number],
    taille: number,
): void {
    c.fillStyle = fond;
    c.fillRect(0, 0, taille, taille);

    const halo = c.createRadialGradient(x, y, 40, x, y, rayon);
    halo.addColorStop(0, couleur);
    halo.addColorStop(1, fond);

    avecOpacite(c, force, () => {
        c.fillStyle = halo;
        c.fillRect(0, 0, taille, taille);
    });
}
