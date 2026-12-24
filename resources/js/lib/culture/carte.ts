import { avecOpacite, couleursCarte, peindreHalo } from '@/lib/couleurs-carte';

/**
 * La carte de partage d'un quiz de culture générale (lot 12, « défis entre
 * amis », PLAN M10) : une image dessinée sur l'appareil (hors ligne, rien à
 * télécharger), partagée par le menu du téléphone. **Le prénom seul**,
 * jamais le pseudo, le numéro ni l'établissement (CLAUDE.md § 9) ; le défi
 * se fait hors de l'application, entre amis, sans échange de données.
 *
 * Couleurs du thème, lues au moment de dessiner (`lib/couleurs-carte.ts`) ;
 * l'or de la culture générale, couleur de matière, ne change pas.
 */
export type DonneesCarteCulture = {
    prenom: string;
    justes: number;
    total: number;
    exemple: boolean;
};

export function texteCarteCulture(d: DonneesCarteCulture): string {
    return `${d.prenom} a eu ${d.justes}/${d.total} au quiz de culture générale sur N’karamögö. Et toi, tu fais mieux ?`;
}

export async function dessinerCarteCulture(
    d: DonneesCarteCulture,
): Promise<Blob> {
    const taille = 1080;
    const canvas = document.createElement('canvas');
    canvas.width = taille;
    canvas.height = taille;
    const c = canvas.getContext('2d');

    if (!c) {
        throw new Error('Dessin indisponible sur ce téléphone.');
    }

    const police = getComputedStyle(document.body).fontFamily || 'sans-serif';

    const couleurs = couleursCarte();

    peindreHalo(
        c,
        couleurs.culture,
        couleurs.encre,
        0.5,
        [880, 180, 640],
        taille,
    );

    c.fillStyle = couleurs.creme;
    c.font = `600 44px ${police}`;
    c.fillText('N’karamögö', 96, 140);

    c.font = `400 40px ${police}`;
    avecOpacite(c, 0.7, () => {
        c.fillText('Quiz de culture générale', 96, 330);
        c.fillText('Guinée · Afrique · Monde', 96, 386);
    });

    c.fillStyle = couleurs.creme;
    c.font = `700 260px ${police}`;
    const score = String(d.justes);
    c.fillText(score, 88, 660);
    const largeur = c.measureText(score).width;
    c.fillStyle = couleurs.culture;
    c.font = `600 96px ${police}`;
    c.fillText(`/${d.total}`, 88 + largeur + 18, 660);

    c.fillStyle = couleurs.creme;
    c.font = `500 52px ${police}`;
    c.fillText(`${d.prenom} te défie !`, 96, 820);

    c.font = `600 34px ${police}`;

    if (d.exemple) {
        c.fillStyle = couleurs.energie;
        c.fillText('EXEMPLE — contenu fictif', 96, 960);
    } else {
        c.fillStyle = couleurs.marque;
        c.fillText('Et toi, tu fais mieux ?', 96, 960);
    }

    return new Promise((resoudre, rejeter) =>
        canvas.toBlob(
            (blob) =>
                blob ? resoudre(blob) : rejeter(new Error('Image non créée.')),
            'image/png',
        ),
    );
}

export async function partagerCarteCulture(
    d: DonneesCarteCulture,
): Promise<'partagee' | 'telechargee'> {
    const blob = await dessinerCarteCulture(d);
    const fichier = new File([blob], 'quiz-culture.png', { type: 'image/png' });

    if (navigator.canShare?.({ files: [fichier] })) {
        await navigator.share({ files: [fichier], text: texteCarteCulture(d) });

        return 'partagee';
    }

    const lien = document.createElement('a');
    lien.href = URL.createObjectURL(blob);
    lien.download = 'quiz-culture.png';
    lien.click();
    URL.revokeObjectURL(lien.href);

    return 'telechargee';
}
