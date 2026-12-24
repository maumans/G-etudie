<?php

namespace App\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Models\ThemeApparence;
use App\Services\ApparenceService;
use App\Support\Apparence\Alertes;
use App\Support\Apparence\Generateur;
use App\Support\Apparence\Lisibilite;
use App\Support\Apparence\Palettes;
use App\Support\Apparence\Reglages;
use App\Support\Apparence\Theme;
use App\Support\Apparence\ThemeActif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Console › Apparence (chantier « apparence », lot B ; DESIGN.md § 2.6) :
 * choisir les couleurs du thème (palette prête ou couleur libre), les voir
 * en clair et en sombre, regarder tout le site avec le brouillon, publier,
 * revenir à un thème précédent. Permission `console.apparence`
 * (superadmin seul).
 *
 * L'aperçu en direct passe par cette même page : la page la redemande avec
 * les choix en paramètres (`only: ['etat']`), et **le serveur** calcule
 * le thème, ses manques de lisibilité et ses alertes — une seule autorité.
 */
class ApparenceController extends Controller
{
    public function __construct(private readonly ApparenceService $apparence) {}

    public function index(Request $request): Response
    {
        $brouillon = $this->apparence->brouillon();
        $publie = $this->apparence->publie();
        $demandes = $this->reglagesDemandes($request);
        $choix = $demandes
            ?? $brouillon?->choix()
            ?? $publie?->choix()
            ?? Reglages::palette((string) config('apparence.palette'));

        return Inertia::render('console/apparence', [
            'palettes' => collect(Palettes::choix())->map(function (array $choix, string $cle) {
                $theme = Palettes::prete($cle) ?? Palettes::mandarine();

                return [
                    'cle' => $cle,
                    'nom' => $choix['nom'],
                    'marque' => $choix['marque'],
                    'energie' => $choix['energie'],
                    'temperature' => $choix['temperature'],
                    'nuancier' => [$theme->marque[600], $theme->marque[300], $theme->energie[400], $theme->clair['craie-50'], $theme->derives['encre']],
                ];
            })->values(),
            'choix' => $choix->versTableau(),
            'etat' => fn () => $this->etat($choix),
            'brouillon' => $brouillon ? [
                'nom' => $brouillon->nom,
                'reglages' => $brouillon->reglages,
                'modifie_le' => $brouillon->updated_at->toIso8601String(),
                'auteur' => $brouillon->auteur?->prenom,
                'lisible' => Lisibilite::manques($brouillon->theme()) === [],
            ] : null,
            'publie' => $publie ? $this->resume($publie) : [
                'id' => null,
                'nom' => (Palettes::choix()[(string) config('apparence.palette')] ?? Palettes::choix()[Palettes::MANDARINE])['nom'],
                'publie_le' => null,
                'auteur' => null,
                'nuancier' => $this->nuancier(ThemeActif::parDefaut()),
            ],
            'historique' => ThemeApparence::query()->with('auteur:id,prenom')
                ->where('statut', ThemeApparence::ARCHIVE)
                ->orderByDesc('publie_le')->orderByDesc('id')
                ->limit(12)->get()
                ->map(fn (ThemeApparence $theme) => $this->resume($theme)),
            'apercu_actif' => ThemeActif::apercuActif(),
        ]);
    }

    public function enregistrer(Request $request): RedirectResponse
    {
        $donnees = $request->validate($this->regles());
        $this->apparence->enregistrerBrouillon($request->user(), Reglages::depuisTableau($donnees));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Brouillon enregistré.']);

        return back();
    }

    public function publier(Request $request): RedirectResponse
    {
        $theme = $this->apparence->publier($request->user());
        $request->session()->forget(ThemeActif::CLE_APERCU);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Thème « {$theme->nom} » publié : toute l’application le prend."]);

        return back();
    }

    public function restaurer(Request $request, ThemeApparence $theme): RedirectResponse
    {
        $this->apparence->restaurer($request->user(), $theme);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Thème « {$theme->nom} » remis en ligne."]);

        return back();
    }

    /**
     * « Voir le site avec ce brouillon » : pour cet administrateur seulement.
     * Chargement complet de la vitrine (`Inertia::location`) : les couleurs
     * et le bandeau de l'aperçu sont posés par app.blade.php, qu'une visite
     * Inertia ne recharge pas.
     */
    public function ouvrirApercu(Request $request): SymfonyResponse
    {
        if ($this->apparence->brouillon() === null) {
            return back()->withErrors(['publication' => 'Enregistre d’abord le brouillon pour le voir sur le site.']);
        }

        $request->session()->put(ThemeActif::CLE_APERCU, true);

        return Inertia::location(url('/'));
    }

    public function fermerApercu(Request $request): RedirectResponse
    {
        $request->session()->forget(ThemeActif::CLE_APERCU);

        return redirect()->route('console.apparence.index');
    }

    /** @return array<string, mixed> */
    private function regles(): array
    {
        $couleur = ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];

        return [
            'palette' => ['nullable', 'string', Rule::in(array_keys(Palettes::choix()))],
            'marque' => $couleur,
            'energie' => $couleur,
            'temperature' => ['required', Rule::in(Generateur::TEMPERATURES)],
            'barre' => ['required', Rule::in(Theme::BARRES)],
            'lueurs' => ['required', Rule::in(array_keys(Theme::LUEURS))],
        ];
    }

    /**
     * Les choix envoyés pour l'aperçu en direct, ou `null` (page ouverte
     * sans choix, ou choix mal formés : on montre le brouillon).
     */
    private function reglagesDemandes(Request $request): ?Reglages
    {
        if (! $request->has('marque')) {
            return null;
        }

        $validateur = Validator::make($request->query(), $this->regles());

        return $validateur->fails() ? null : Reglages::depuisTableau($validateur->validated());
    }

    /** @return array<string, mixed> */
    private function etat(Reglages $choix): array
    {
        $theme = $choix->theme();

        return [
            'reglages' => $choix->versTableau(),
            'variables' => $theme->variables(),
            'manques' => Lisibilite::manques($theme),
            'alertes' => Alertes::pour($choix, $theme),
            'energie_suggeree' => Generateur::energieSuggeree($choix->marque),
            'version' => $theme->version(),
        ];
    }

    /** @return array<string, mixed> */
    private function resume(ThemeApparence $theme): array
    {
        return [
            'id' => $theme->id,
            'nom' => $theme->nom,
            'publie_le' => $theme->publie_le?->toIso8601String(),
            'auteur' => $theme->auteur?->prenom,
            'nuancier' => $this->nuancier($theme->theme()),
        ];
    }

    /** @return list<string> */
    private function nuancier(Theme $theme): array
    {
        return [$theme->marque[600], $theme->marque[300], $theme->energie[400], $theme->clair['craie-50'], $theme->derives['encre']];
    }
}
