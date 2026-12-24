<?php

namespace App\Http\Middleware;

use App\Support\Apparence\ThemeActif;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aperçu du brouillon de Console › Apparence (« voir le site avec ce
 * brouillon ») : les pages vues ainsi ne doivent être gardées nulle part —
 * ni par le navigateur, ni par le service worker (`ranger` refuse une
 * réponse `no-store`) — sinon une copie hors ligne garderait les couleurs
 * d'un thème jamais publié.
 */
class ApercuApparence
{
    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        if (ThemeActif::apercuActif()) {
            $reponse->headers->set('Cache-Control', 'no-store, private');
        }

        return $reponse;
    }
}
