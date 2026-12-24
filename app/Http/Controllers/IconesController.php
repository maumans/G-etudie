<?php

namespace App\Http\Controllers;

use App\Services\IconesService;
use App\Support\Apparence\Monogramme;
use App\Support\Apparence\ThemeActif;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Le manifeste de l'application installable et ses icônes, aux couleurs du
 * thème **publié** (chantier « apparence », lot C ; HORS_LIGNE.md A.3.2).
 * Publics et sans session : le navigateur demande le manifeste sans
 * cookies, chaque visite créerait une session pour rien.
 *
 * ⚠ Aucun fichier de même nom dans `public/` : le serveur web le
 * servirait à la place (`try_files $uri`).
 */
class IconesController extends Controller
{
    public function manifeste(): JsonResponse
    {
        $theme = ThemeActif::pourTous();
        // L'empreinte dans l'adresse : Android ne reprend une icône que si son adresse change.
        $version = Monogramme::empreinte($theme);
        $icone = fn (string $nom, int $taille, string $usage): array => [
            'src' => "/icones/{$nom}?v={$version}",
            'sizes' => "{$taille}x{$taille}",
            'type' => 'image/png',
            'purpose' => $usage,
        ];

        return response()->json([
            'name' => 'N\'karamögö',
            'short_name' => 'N\'karamögö',
            'description' => 'Cours, sujets corrigés, exercices et examens blancs pour réussir le CEE, le BEPC et le Bac, même hors connexion.',
            'lang' => 'fr',
            // Ne jamais changer : c'est l'identité de l'application installée.
            'id' => '/eleve',
            'start_url' => '/eleve',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => $theme->clair['craie-50'],
            'theme_color' => $theme->principale(),
            'icons' => [
                $icone('icone-192.png', 192, 'any'),
                $icone('icone-512.png', 512, 'any'),
                $icone('icone-masquable-512.png', 512, 'maskable'),
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function icone(Request $request, IconesService $icones, string $nom): Response
    {
        return $this->image($request, $icones->contenu($nom), str_ends_with($nom, '.ico') ? 'image/x-icon' : 'image/png');
    }

    public function favicon(Request $request): Response
    {
        return $this->image($request, Monogramme::svg(ThemeActif::pourTous()), 'image/svg+xml');
    }

    /** Un an quand l'adresse porte la bonne empreinte ; un jour sinon (adresse sans empreinte). */
    private function image(Request $request, string $contenu, string $type): Response
    {
        return response($contenu, 200, [
            'Content-Type' => $type,
            'Cache-Control' => $request->query('v') === Monogramme::empreinte(ThemeActif::pourTous())
                ? 'public, max-age=31536000, immutable'
                : 'public, max-age=86400',
        ]);
    }
}
