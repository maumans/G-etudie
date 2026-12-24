/**
 * Fond de la barre latérale selon le style choisi dans Console › Apparence
 * (prop partagée `apparence.barre`) : `espace` = sombre dans la console,
 * claire ailleurs (l'origine) ; `encre`, `claire`, `teintee` = partout pareil.
 */
export const FONDS_BARRE = {
    encre: 'dark bg-barre-sombre text-ink-900',
    claire: 'bg-background',
    teintee:
        'bg-[color-mix(in_srgb,var(--color-nimba-300)_16%,var(--background))]',
} as const;

export function styleBarre(
    barre: 'espace' | keyof typeof FONDS_BARRE | undefined,
    sombre: boolean,
): keyof typeof FONDS_BARRE {
    if (!barre || barre === 'espace') {
        return sombre ? 'encre' : 'claire';
    }

    return barre;
}
