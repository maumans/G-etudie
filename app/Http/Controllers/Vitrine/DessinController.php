<?php

namespace App\Http\Controllers\Vitrine;

use App\Http\Controllers\Controller;
use App\Support\Apparence\Dessins;
use App\Support\Apparence\ThemeActif;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Un dessin par défaut de la vitrine aux couleurs du thème (chantier
 * « apparence », lot C). Seule sortie de ce lot qui suit aussi le
 * **brouillon**, pour l'administrateur qui regarde le site avec lui
 * (décision de Maurice, 2026-12-24) : la réponse est alors `no-store`
 * (middleware ApercuApparence).
 */
class DessinController extends Controller
{
    public function __invoke(Request $request, string $nom): Response
    {
        $theme = ThemeActif::courant();

        return response(Dessins::svg($nom, $theme), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => $request->query('v') === Dessins::empreinte($nom, $theme)
                ? 'public, max-age=31536000, immutable'
                : 'no-cache',
        ]);
    }
}
