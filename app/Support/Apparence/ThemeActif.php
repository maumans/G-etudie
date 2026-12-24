<?php

namespace App\Support\Apparence;

use App\Enums\Permission;
use App\Models\ThemeApparence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Le thème que voit l'application : **la** seule réponse à « quelles
 * couleurs ? » (page, rendu serveur de la vitrine, barre du navigateur,
 * feuille `/apparence/theme.css`). Dans l'ordre :
 *
 *  1. le **brouillon**, pour le seul administrateur qui a demandé « voir le
 *     site avec ce brouillon » (drapeau de sa session) ;
 *  2. le thème **publié** depuis Console › Apparence (en cache, oublié à
 *     chaque publication) ;
 *  3. la palette de `config('apparence.palette')`, puis la Mandarine.
 *
 * Base indisponible ou table absente (avant la migration) : on passe au 3
 * sans erreur — l'écran de secours doit toujours s'afficher.
 */
final class ThemeActif
{
    public const CLE_CACHE = 'apparence.theme_publie';

    /** Drapeau de session : l'administrateur voit le site avec le brouillon. */
    public const CLE_APERCU = 'apparence.apercu';

    private static ?Theme $memoire = null;

    private static ?string $cleEnMemoire = null;

    /**
     * Mémoire de la requête en cours : la page et ses props partagées lisent le thème deux fois.
     *
     * @var \WeakMap<Request, Theme>|null
     */
    private static ?\WeakMap $parRequete = null;

    public static function courant(): Theme
    {
        $requete = request();
        self::$parRequete ??= new \WeakMap;

        return self::$parRequete[$requete] ??= self::calculer();
    }

    private static function calculer(): Theme
    {
        if (self::apercuActif()) {
            $brouillon = self::brouillon();

            if ($brouillon !== null) {
                return $brouillon;
            }
        }

        return self::pourTous();
    }

    /**
     * Le thème de tout le monde, sans l'aperçu d'un brouillon : pour ce qui
     * est gardé sur l'appareil (page de repli du service worker), qui ne
     * doit jamais porter un thème non publié.
     */
    public static function pourTous(): Theme
    {
        return self::publie() ?? self::parDefaut();
    }

    /** Le thème publié, ou `null` s'il n'y en a pas (ou pas de base). */
    public static function publie(): ?Theme
    {
        try {
            $nuances = Cache::rememberForever(self::CLE_CACHE, fn () => ThemeApparence::query()
                ->where('statut', ThemeApparence::PUBLIE)
                ->orderByDesc('publie_le')->orderByDesc('id')
                ->value('nuances') ?? []);
        } catch (Throwable) {
            return null;
        }

        $nuances = is_string($nuances) ? json_decode($nuances, true) : $nuances;

        return is_array($nuances) && $nuances !== [] ? Theme::depuisTableau($nuances) : null;
    }

    /** La palette de la configuration (avant toute publication). */
    public static function parDefaut(): Theme
    {
        $cle = (string) config('apparence.palette', Palettes::MANDARINE);

        if (self::$memoire === null || self::$cleEnMemoire !== $cle) {
            self::$memoire = Palettes::prete($cle) ?? Palettes::mandarine();
            self::$cleEnMemoire = $cle;
        }

        return self::$memoire;
    }

    /** À appeler après une publication ou une restauration. */
    public static function oublier(): void
    {
        Cache::forget(self::CLE_CACHE);
        self::$parRequete = null;
    }

    /**
     * L'administrateur de cette requête regarde-t-il le site avec le
     * brouillon ? Le drapeau seul ne suffit pas : la permission est
     * revérifiée à chaque requête (un compte qui la perd voit le thème
     * publié).
     */
    public static function apercuActif(): bool
    {
        $requete = request();

        if (! $requete->hasSession() || $requete->session()->get(self::CLE_APERCU) !== true) {
            return false;
        }

        return (bool) $requete->user()?->can(Permission::ConsoleApparence->value);
    }

    private static function brouillon(): ?Theme
    {
        try {
            return ThemeApparence::query()->where('statut', ThemeApparence::BROUILLON)->first()?->theme();
        } catch (Throwable) {
            return null;
        }
    }
}
