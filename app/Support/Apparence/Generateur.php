<?php

namespace App\Support\Apparence;

use InvalidArgumentException;

/**
 * Calcule un thème complet à partir de trois choix : une couleur de marque,
 * une couleur d'énergie, une température des neutres (DESIGN.md § 2,
 * « Apparence personnalisable »).
 *
 * La Mandarine sert de gabarit : chaque nuance garde sa **luminosité**
 * OKLCH (la hiérarchie et les contrastes ne bougent pas d'une teinte à
 * l'autre), prend la **teinte** de la couleur choisie (avec les petits
 * décalages de la Mandarine d'une nuance à l'autre) et sa **saturation**
 * en proportion. Puis les règles de Lisibilite corrigent ce qui ne passe
 * pas : une nuance trop claire pour un bouton blanc est assombrie, un
 * accent trop terne en sombre est éclairci, et l'échelle reste ordonnée.
 *
 * Donner au générateur les couleurs d'origine de la Mandarine redonne la
 * Mandarine, à l'œil près (testé).
 */
final class Generateur
{
    /**
     * Neutres : `chaud` = la crème et l'encre d'origine ; `marque` = la même
     * douceur, teintée de la couleur de marque ; `neutre` = presque gris.
     */
    public const TEMPERATURES = ['chaud', 'marque', 'neutre'];

    /** Référence de la marque dans le gabarit : nimba-500, la mandarine vive. */
    private const REFERENCE_MARQUE = 500;

    /** Référence de l'énergie : soleil-400, l'étoile. */
    private const REFERENCE_ENERGIE = 400;

    /** Pas de luminosité d'une correction. */
    private const PAS = 0.004;

    /** Écart minimal de luminosité entre deux nuances voisines. */
    private const ECART_MINIMAL = 0.02;

    public static function theme(string $nom, string $marque, string $energie, string $temperature = 'chaud'): Theme
    {
        if (! in_array($temperature, self::TEMPERATURES, true)) {
            throw new InvalidArgumentException("Température inconnue : « {$temperature} ».");
        }

        $versMarque = self::transposition(Couleur::hex($marque), Palettes::MARQUE_MANDARINE[self::REFERENCE_MARQUE]);
        $versEnergie = self::transposition(Couleur::hex($energie), Palettes::ENERGIE_MANDARINE[self::REFERENCE_ENERGIE]);
        $versNeutre = self::neutre($temperature, Couleur::hex($marque));

        $theme = new Theme(
            $nom,
            array_map($versMarque, Palettes::MARQUE_MANDARINE),
            array_map($versEnergie, Palettes::ENERGIE_MANDARINE),
            array_map($versNeutre, Palettes::CLAIR_MANDARINE),
            array_map($versNeutre, Palettes::SOMBRE_MANDARINE),
            [
                'encre' => $versNeutre(Palettes::DERIVES_MANDARINE['encre']),
                'nuit' => $versNeutre(Palettes::DERIVES_MANDARINE['nuit']),
                'barre-sombre' => $versNeutre(Palettes::DERIVES_MANDARINE['barre-sombre']),
                'crepuscule' => $versMarque(Palettes::DERIVES_MANDARINE['crepuscule']),
                'logo-debut' => $versMarque(Palettes::DERIVES_MANDARINE['logo-debut']),
                'ombre' => $versNeutre(Palettes::DERIVES_MANDARINE['ombre'], 3.0),
            ],
        );

        return self::corriger($theme);
    }

    /**
     * L'énergie qui s'accorde à une marque : l'or de la Mandarine, un peu
     * adouci pour une marque très terne. Aussi pour une marque dorée : l'or,
     * bien plus clair, s'en détache, alors qu'un orange éclairci au niveau
     * d'une étoile vire au saumon, près du « Faux » (lot D, recette de la
     * Safran). Suggestion seulement : la console la laisse modifier.
     */
    public static function energieSuggeree(string $marque): string
    {
        [, $c] = Couleur::hex($marque)->versOklch();
        $or = Palettes::ENERGIE_MANDARINE[self::REFERENCE_ENERGIE];

        if ($c < 0.06) {
            [$lOr, $cOr, $hOr] = Couleur::hex($or)->versOklch();

            return Couleur::oklch($lOr, $cOr * 0.7, $hOr)->versHex();
        }

        return $or;
    }

    /**
     * Fonction qui porte une couleur du gabarit vers la nouvelle teinte :
     * même luminosité, teinte décalée d'autant que la référence, saturation
     * dans la même proportion.
     *
     * @return callable(string): string
     */
    private static function transposition(Couleur $choisie, string $reference): callable
    {
        [, $cChoisie, $hChoisie] = $choisie->versOklch();
        [, $cReference, $hReference] = Couleur::hex($reference)->versOklch();

        $facteur = $cChoisie / $cReference;
        $decalage = $hChoisie - $hReference;

        return function (string $hex) use ($facteur, $decalage): string {
            [$l, $c, $h] = Couleur::hex($hex)->versOklch();

            return Couleur::oklch($l, $c * $facteur, $h + $decalage)->versHex();
        };
    }

    /**
     * Fonction qui porte un neutre du gabarit vers la température choisie.
     * `$force` multiplie la saturation de la version `marque` (l'ombre, par
     * nature plus colorée que la crème).
     *
     * @return callable(string, float=): string
     */
    private static function neutre(string $temperature, Couleur $marque): callable
    {
        [, , $hMarque] = $marque->versOklch();

        return function (string $hex, float $force = 1.0) use ($temperature, $hMarque): string {
            if ($temperature === 'chaud') {
                return $hex;
            }

            [$l, $c, $h] = Couleur::hex($hex)->versOklch();

            return match ($temperature) {
                // Même douceur que la crème (saturation plafonnée : un gris
                // teinté, pas une couleur), teinte de la marque.
                'marque' => Couleur::oklch($l, min($c, 0.016 * $force), $hMarque)->versHex(),
                // Presque gris : un souffle de chaleur pour ne pas paraître
                // bleuté sur un écran froid.
                default => Couleur::oklch($l, $c * 0.25, $h)->versHex(),
            };
        };
    }

    /**
     * Ajuste les nuances que les règles de Lisibilite refusent, en
     * déplaçant leur luminosité seulement, puis remet l'échelle en ordre.
     */
    private static function corriger(Theme $theme): Theme
    {
        $blanc = Couleur::hex('#ffffff');
        $canevas = Couleur::hex($theme->clair['craie-50']);
        $carte = Couleur::hex($theme->clair['card']);
        $canevasFonce = Couleur::hex($theme->clair['craie-100']);
        $carteSombre = Couleur::hex($theme->sombre['card']);
        $nuit = Couleur::hex($theme->derives['nuit']);
        $encre = Couleur::hex($theme->clair['ink-900']);

        $marque = $theme->marque;
        $energie = $theme->energie;

        // Marque vive : une icône blanche dessus.
        $marque[500] = self::assombrir($marque[500], fn (Couleur $c) => $c->contraste($blanc) >= 3.0);
        // Boutons pleins : blanc dessus.
        $marque[600] = self::assombrir($marque[600], fn (Couleur $c) => $c->contraste($blanc) >= 4.5 && $c->contraste($canevas) >= 3.0);
        // Le 700 se lit aussi sur ses propres teintes translucides (badges, pastilles).
        $badge = Couleur::hex($marque[600])->posee(0.12, $canevasFonce);
        $pastille = Couleur::hex($marque[500])->posee(0.15, $canevasFonce);
        $marque[700] = self::assombrir($marque[700], fn (Couleur $c) => $c->contraste($blanc) >= 4.5 && $c->contraste($canevas) >= 4.5 && $c->contraste($carte) >= 4.5 && $c->contraste($badge) >= 4.5 && $c->contraste($pastille) >= 4.5);
        // Accents en sombre : sur la carte sombre, et la nuit posée dessus.
        $marque[400] = self::eclaircir($marque[400], fn (Couleur $c) => $c->contraste($carteSombre) >= 4.5 && $c->contraste($nuit) >= 4.5);
        $marque[300] = self::eclaircir($marque[300], fn (Couleur $c) => $c->contraste($carteSombre) >= 4.5 && $c->contraste($nuit) >= 4.5);
        $marque[100] = self::eclaircir($marque[100], fn (Couleur $c) => $c->contraste($encre) >= 4.5);

        $energie[400] = self::eclaircir($energie[400], fn (Couleur $c) => $c->contraste($encre) >= 4.5);
        $energie[300] = self::eclaircir($energie[300], fn (Couleur $c) => $c->contraste($carteSombre) >= 4.5);
        $energie[700] = self::assombrir($energie[700], fn (Couleur $c) => $c->contraste($carte) >= 4.5);
        $energie[900] = self::assombrir($energie[900], fn (Couleur $c) => $c->contraste(Couleur::hex($energie[400])) >= 4.5);

        return new Theme(
            $theme->nom,
            self::ordonner($marque, [500, 600, 700, 400, 300, 100]),
            self::ordonner($energie, [400, 300, 700, 900]),
            $theme->clair,
            $theme->sombre,
            $theme->derives,
        );
    }

    /** @param callable(Couleur): bool $suffit */
    private static function assombrir(string $hex, callable $suffit): string
    {
        return self::deplacer($hex, -self::PAS, $suffit);
    }

    /** @param callable(Couleur): bool $suffit */
    private static function eclaircir(string $hex, callable $suffit): string
    {
        return self::deplacer($hex, self::PAS, $suffit);
    }

    /** @param callable(Couleur): bool $suffit */
    private static function deplacer(string $hex, float $pas, callable $suffit): string
    {
        $couleur = Couleur::hex($hex);

        if ($suffit($couleur)) {
            return $hex;
        }

        [$l, $c, $h] = $couleur->versOklch();

        while ($l > 0.02 && $l < 0.99) {
            $l += $pas;
            // Jugée arrondie en #rrggbb : c'est elle que l'écran montre.
            $couleur = Couleur::hex(Couleur::oklch($l, $c, $h)->versHex());

            if ($suffit($couleur)) {
                break;
            }
        }

        return $couleur->versHex();
    }

    /**
     * Garde l'échelle décroissante en luminosité, en partant des nuances
     * corrigées (qui ne bougent plus) : une voisine trop proche est poussée
     * vers le clair au-dessus, vers le foncé au-dessous.
     *
     * @param  array<int, string>  $echelle
     * @param  list<int>  $fixes
     * @return array<int, string>
     */
    private static function ordonner(array $echelle, array $fixes): array
    {
        $pas = array_keys($echelle);
        $l = array_map(fn (string $hex) => Couleur::hex($hex)->versOklch()[0], $echelle);

        // Vers le foncé : chaque nuance au moins un écart sous la précédente.
        for ($i = 1; $i < count($pas); $i++) {
            $actuel = $pas[$i];
            $precedent = $pas[$i - 1];

            if (! in_array($actuel, $fixes, true) && $l[$actuel] > $l[$precedent] - self::ECART_MINIMAL) {
                $l[$actuel] = $l[$precedent] - self::ECART_MINIMAL;
            }
        }

        // Vers le clair : chaque nuance au moins un écart au-dessus de la suivante.
        for ($i = count($pas) - 2; $i >= 0; $i--) {
            $actuel = $pas[$i];
            $suivant = $pas[$i + 1];

            if (! in_array($actuel, $fixes, true) && $l[$actuel] < $l[$suivant] + self::ECART_MINIMAL) {
                $l[$actuel] = min(0.985, $l[$suivant] + self::ECART_MINIMAL);
            }
        }

        $resultat = [];

        foreach ($echelle as $nuance => $hex) {
            [$ancienL, $c, $h] = Couleur::hex($hex)->versOklch();
            $resultat[$nuance] = abs($ancienL - $l[$nuance]) < 1e-4 ? $hex : Couleur::oklch($l[$nuance], $c, $h)->versHex();
        }

        return $resultat;
    }
}
