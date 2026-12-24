<?php

namespace App\Support\Apparence;

use InvalidArgumentException;

/**
 * Les dessins par défaut de la vitrine (`public/images/vitrine/defaut/`)
 * aux couleurs d'un thème (chantier « apparence », lot C). Dessinés en
 * Mandarine, ils sont transposés : chaque couleur garde sa **luminosité**
 * OKLCH (les plans et les ombres du papier découpé tiennent) et prend la
 * teinte et la saturation du thème, en proportion. En Mandarine, le dessin
 * sort tel quel.
 *
 * Ne changent jamais (`FIXES`) : ce qui porte un sens (manuels aux couleurs
 * des matières, coche « juste »), les matières naturelles (bois, ardoise)
 * et le soleil du héros, orange dans tous les thèmes (décision de Maurice,
 * 2026-12-24).
 */
final class Dessins
{
    public const DOSSIER = 'images/vitrine/defaut';

    /** @var array<string, list<string>> par dessin, les couleurs qui ne suivent pas le thème */
    public const FIXES = [
        'heros' => ['#ffb585', '#fb7a3a', '#e9580f'], // le soleil
        'cee' => ['#a85a24', '#7a3a12', '#2f2a27', '#c9bfb6', '#f2c99d'], // bois, ardoise, virole, mine
        'bepc' => ['#3e4cac', '#303b88', '#057d73', '#03665e', '#ac3780', '#902969', '#f2c99d'], // manuels, bois
        'bac' => [],
        'soir' => ['#c8713a', '#8f461c', '#7a3a16', '#15803d'], // table, coche « juste »
    ];

    /** Les ors : ils suivent la couleur d'énergie du thème, le reste suit la marque. */
    public const ENERGIE = ['#ffc21a', '#ffd666', '#ffdc7a', '#ffebb3', '#fff7e0'];

    public static function svg(string $nom, Theme $theme): string
    {
        $fixes = self::FIXES[$nom] ?? throw new InvalidArgumentException("Dessin inconnu : « {$nom} ».");
        $origine = Palettes::mandarine();

        return (string) preg_replace_callback('/#[0-9a-f]{6}\b/i', function (array $trouve) use ($fixes, $theme, $origine): string {
            $couleur = strtolower($trouve[0]);

            if (in_array($couleur, $fixes, true)) {
                return $trouve[0];
            }

            return in_array($couleur, self::ENERGIE, true)
                ? self::transposer($couleur, $origine->energie[400], $theme->energie[400])
                : self::transposer($couleur, $origine->marque[600], $theme->marque[600]);
        }, (string) file_get_contents(public_path(self::DOSSIER."/{$nom}.svg")));
    }

    /** L'adresse du dessin, avec l'empreinte de ses couleurs : gardée un an, renouvelée quand le thème change. */
    public static function adresse(string $nom, Theme $theme): string
    {
        return route('apparence.dessin', ['nom' => $nom, 'v' => self::empreinte($nom, $theme)]);
    }

    /** Le dessin lui-même et les deux couleurs qui le transposent. */
    public static function empreinte(string $nom, Theme $theme): string
    {
        return substr(hash('xxh128', hash_file('xxh128', public_path(self::DOSSIER."/{$nom}.svg")).$theme->marque[600].$theme->energie[400]), 0, 12);
    }

    private static function transposer(string $couleur, string $reference, string $cible): string
    {
        if ($reference === $cible) {
            return $couleur;
        }

        [$l, $c, $h] = Couleur::hex($couleur)->versOklch();
        [, $c0, $h0] = Couleur::hex($reference)->versOklch();
        [, $c1, $h1] = Couleur::hex($cible)->versOklch();

        return Couleur::oklch($l, $c * $c1 / $c0, $h + $h1 - $h0)->versHex();
    }
}
