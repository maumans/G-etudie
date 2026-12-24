<?php

namespace App\Support\Apparence;

/**
 * Le monogramme « N' » des icônes (application installée, onglet, iPhone) :
 * la même forme que `resources/js/components/marque.tsx`, aux couleurs d'un
 * thème. Dessiné sur une grille de 40 : le SVG du favicon et les PNG de
 * `IconesService` lisent les mêmes points.
 */
final class Monogramme
{
    /** Changer ce numéro redessine les icônes (nouveau dessin). */
    private const VERSION_DESSIN = 1;

    public const GRILLE = 40;

    /** Arrondi de la tuile. */
    public const RAYON = 11;

    /** @var list<int|float> le « N », point par point (x, y, x, y…) */
    public const LETTRE = [11.5, 28.5, 11.5, 11.5, 14.8, 11.5, 23.4, 23.1, 23.4, 11.5, 26.5, 11.5, 26.5, 28.5, 23.3, 28.5, 14.6, 16.9, 14.6, 28.5];

    /** @var list<int|float> l'apostrophe */
    public const APOSTROPHE = [29, 11.5, 32.4, 11.5, 30.7, 17.5, 28.3, 17.5];

    /**
     * Haut du dégradé, bas du dégradé, apostrophe.
     *
     * @return array{debut: string, fin: string, encre: string}
     */
    public static function couleurs(Theme $theme): array
    {
        return [
            'debut' => $theme->derives['logo-debut'],
            'fin' => $theme->marque[600],
            'encre' => $theme->derives['encre'],
        ];
    }

    /**
     * L'empreinte des icônes : leurs trois couleurs seulement, pas
     * `Theme::version()`. Changer la barre latérale ou les lueurs ne doit
     * pas faire changer l'icône d'une application installée.
     */
    public static function empreinte(Theme $theme): string
    {
        return substr(hash('xxh128', self::VERSION_DESSIN.implode(self::couleurs($theme))), 0, 12);
    }

    public static function svg(Theme $theme): string
    {
        $c = self::couleurs($theme);
        $trace = fn (array $points): string => 'M'.implode('L', array_map(
            fn (array $point) => implode(' ', $point),
            array_chunk($points, 2),
        )).'Z';

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40">'
            .'<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
            ."<stop offset=\"0\" stop-color=\"{$c['debut']}\"/><stop offset=\"1\" stop-color=\"{$c['fin']}\"/>"
            .'</linearGradient></defs>'
            .'<rect width="40" height="40" rx="'.self::RAYON.'" fill="url(#g)"/>'
            .'<path d="'.$trace(self::LETTRE).'" fill="#ffffff"/>'
            .'<path d="'.$trace(self::APOSTROPHE)."\" fill=\"{$c['encre']}\"/>"
            .'</svg>';
    }
}
