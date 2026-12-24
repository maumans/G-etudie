<?php

namespace App\Http\Controllers;

use App\Support\Apparence\Monogramme;
use App\Support\Apparence\ThemeActif;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les couleurs du thème actif en feuille CSS (chantier « apparence », lot
 * B). Une page déjà ouverte la demande quand l'empreinte du thème change
 * (prop partagée `apparence.version`, resources/js/lib/theme-diffuse.ts) :
 * un thème publié atteint ainsi un téléphone à sa navigation suivante, sans
 * rechargement. Publique : la vitrine et l'écran de connexion la lisent.
 *
 * Gardée un an quand l'adresse porte la bonne empreinte (`?v=`), puisque
 * la feuille d'une empreinte ne change jamais.
 */
class ThemeCssController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $theme = ThemeActif::courant();
        $version = $theme->version();

        return response($theme->feuille(), 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'X-Theme-Version' => $version,
            // Les icônes de l'onglet suivent aussi (toujours le thème publié).
            'X-Icones-Version' => Monogramme::empreinte(ThemeActif::pourTous()),
            'Cache-Control' => $request->query('v') === $version && ! ThemeActif::apercuActif()
                ? 'public, max-age=31536000, immutable'
                : 'no-cache',
        ]);
    }
}
