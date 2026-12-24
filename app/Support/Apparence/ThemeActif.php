<?php

namespace App\Support\Apparence;

/**
 * Le thème que voit l'application : **la** seule réponse à « quelles
 * couleurs ? » (page, rendu serveur de la vitrine, barre du navigateur).
 * Aujourd'hui la palette de `config('apparence.palette')` ; la console
 * (lot B) y ajoutera le thème publié.
 */
final class ThemeActif
{
    private static ?Theme $memoire = null;

    private static ?string $cleEnMemoire = null;

    public static function courant(): Theme
    {
        $cle = (string) config('apparence.palette', Palettes::MANDARINE);

        if (self::$memoire === null || self::$cleEnMemoire !== $cle) {
            self::$memoire = Palettes::prete($cle) ?? Palettes::mandarine();
            self::$cleEnMemoire = $cle;
        }

        return self::$memoire;
    }
}
