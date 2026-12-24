<?php

namespace App\Support\Apparence;

use InvalidArgumentException;

/**
 * Les règles de lisibilité qu'un thème doit tenir (WCAG 2.1 AA, DESIGN.md
 * § 10) : chaque paire est un texte réellement posé sur un fond quelque part
 * dans l'application. Texte ≥ 4,5:1 ; grand titre et bordure de contrôle
 * ≥ 3:1. Une seule autorité : le générateur corrige ses nuances avec ces
 * règles, la console (lot B) refusera de publier un thème qui en manque une,
 * et les tests les passent sur chaque palette prête.
 *
 * Les couleurs fixes (verdicts, matières) sont vérifiées par
 * tests/js/contrastes.test.ts ; elles ne dépendent que des neutres, couverts ici.
 */
final class Lisibilite
{
    /**
     * [libellé, texte, fond, minimum]. Une couleur se nomme `marque-600`,
     * `energie-400`, `clair.ink-900`, `sombre.card`, `derive.nuit` ou `blanc`.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: float}>
     */
    public const REGLES = [
        // Thème clair : neutres
        ['Texte principal sur le canevas', 'clair.ink-900', 'clair.craie-50', 4.5],
        ['Texte secondaire sur le canevas', 'clair.ink-600', 'clair.craie-50', 4.5],
        ['Texte secondaire sur un onglet', 'clair.ink-600', 'clair.craie-100', 4.5],
        ['Texte secondaire sur une carte', 'clair.ink-600', 'clair.card', 4.5],
        ["Texte d'aide sur une carte", 'clair.ink-500', 'clair.card', 4.5],
        ["Texte d'aide sur le canevas", 'clair.ink-500', 'clair.craie-50', 4.5],
        ['Bordure de champ sur une carte', 'clair.ink-400', 'clair.card', 3.0],
        // Thème clair : marque
        ['Texte blanc sur un bouton principal', 'blanc', 'marque-600', 4.5],
        ['Texte blanc sur un bouton principal survolé', 'blanc', 'marque-700', 4.5],
        ["Mot coloré d'un grand titre", 'marque-600', 'clair.craie-50', 3.0],
        ['Lien sur le canevas', 'marque-700', 'clair.craie-50', 4.5],
        ['Lien sur une carte', 'marque-700', 'clair.card', 4.5],
        ['Texte encre sur une teinte de marque', 'clair.ink-900', 'marque-100', 4.5],
        // Thème clair : énergie
        ['Texte encre sur une étoile', 'clair.ink-900', 'energie-400', 4.5],
        ["Libellé d'énergie sur une carte", 'energie-700', 'clair.card', 4.5],
        ["Texte foncé sur l'énergie", 'energie-900', 'energie-400', 4.5],
        // Panneaux sombres fixes
        ['Texte clair sur la surface encre', 'sombre.ink-900', 'derive.encre', 4.5],
        ['Texte clair sur la barre latérale sombre', 'sombre.ink-900', 'derive.barre-sombre', 4.5],
        ['Texte secondaire sur la barre latérale sombre', 'sombre.ink-600', 'derive.barre-sombre', 4.5],
        // Thème sombre : neutres
        ['Texte principal sur le canevas (sombre)', 'sombre.ink-900', 'sombre.craie-50', 4.5],
        ['Texte secondaire sur le canevas (sombre)', 'sombre.ink-600', 'sombre.craie-50', 4.5],
        ['Texte secondaire sur un onglet (sombre)', 'sombre.ink-600', 'sombre.craie-100', 4.5],
        ['Texte secondaire sur une carte (sombre)', 'sombre.ink-600', 'sombre.card', 4.5],
        ["Texte d'aide sur une carte (sombre)", 'sombre.ink-500', 'sombre.card', 4.5],
        ['Texte principal sur un menu (sombre)', 'sombre.ink-900', 'sombre.relief', 4.5],
        ['Bordure de champ sur une carte (sombre)', 'sombre.ink-400', 'sombre.card', 3.0],
        // Thème sombre : marque et énergie
        ['Accent sur une carte (sombre)', 'marque-400', 'sombre.card', 4.5],
        ['Accent doux sur une carte (sombre)', 'marque-300', 'sombre.card', 4.5],
        ['Texte sur un bouton principal (sombre)', 'derive.nuit', 'marque-400', 4.5],
        ['Texte sur une pastille choisie (sombre)', 'derive.nuit', 'marque-300', 4.5],
        ["Libellé d'énergie sur une carte (sombre)", 'energie-300', 'sombre.card', 4.5],
    ];

    /**
     * Les règles que le thème ne tient pas.
     *
     * @return list<array{regle: string, texte: string, fond: string, contraste: float, minimum: float}>
     */
    public static function manques(Theme $theme): array
    {
        $manques = [];

        foreach (self::REGLES as [$regle, $texte, $fond, $minimum]) {
            $contraste = self::couleur($theme, $texte)->contraste(self::couleur($theme, $fond));

            if ($contraste < $minimum) {
                $manques[] = [
                    'regle' => $regle,
                    'texte' => $texte,
                    'fond' => $fond,
                    'contraste' => round($contraste, 2),
                    'minimum' => $minimum,
                ];
            }
        }

        return $manques;
    }

    public static function couleur(Theme $theme, string $nom): Couleur
    {
        if ($nom === 'blanc') {
            return Couleur::hex('#ffffff');
        }

        [$partie, $cle] = str_contains($nom, '.') ? explode('.', $nom, 2) : explode('-', $nom, 2);

        $hex = match ($partie) {
            'marque' => $theme->marque[(int) $cle],
            'energie' => $theme->energie[(int) $cle],
            'clair' => $theme->clair[$cle],
            'sombre' => $theme->sombre[$cle],
            'derive' => $theme->derives[$cle],
            default => throw new InvalidArgumentException("Couleur de thème inconnue : « {$nom} »."),
        };

        return Couleur::hex($hex);
    }
}
