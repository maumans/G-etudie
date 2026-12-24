<?php

namespace App\Services;

use App\Models\ThemeApparence;
use App\Models\User;
use App\Support\Apparence\Lisibilite;
use App\Support\Apparence\Reglages;
use App\Support\Apparence\ThemeActif;
use App\Support\JournalAcces;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Console › Apparence (chantier « apparence », lot B) : le brouillon
 * partagé, la publication, le retour à un thème précédent. Seule porte
 * d'écriture de `themes_apparence`. Publier et restaurer s'inscrivent au
 * journal des accès et vident le cache de ThemeActif.
 *
 * La lisibilité est **imposée** : un thème qui manque une règle de
 * Lisibilite n'est jamais publié, quel que soit le chemin (le générateur
 * corrige ses nuances, mais un thème stocké est revérifié ici).
 */
class ApparenceService
{
    public function brouillon(): ?ThemeApparence
    {
        return ThemeApparence::query()->where('statut', ThemeApparence::BROUILLON)->first();
    }

    public function publie(): ?ThemeApparence
    {
        return ThemeApparence::query()
            ->where('statut', ThemeApparence::PUBLIE)
            ->orderByDesc('publie_le')->orderByDesc('id')
            ->first();
    }

    /** Enregistre le brouillon (il n'y en a qu'un, partagé par les administrateurs). */
    public function enregistrerBrouillon(User $auteur, Reglages $reglages): ThemeApparence
    {
        $theme = $reglages->theme();
        $brouillon = $this->brouillon() ?? new ThemeApparence(['statut' => ThemeApparence::BROUILLON]);

        $brouillon->fill([
            'nom' => $theme->nom,
            'reglages' => $reglages->versTableau(),
            'nuances' => $theme->versTableau(),
            'auteur_id' => $auteur->id,
        ])->save();

        return $brouillon;
    }

    /**
     * Le brouillon devient le thème de toute l'application ; l'ancien
     * publié passe dans l'historique.
     *
     * @throws ValidationException brouillon absent ou illisible
     */
    public function publier(User $auteur): ThemeApparence
    {
        $brouillon = $this->brouillon();

        if ($brouillon === null) {
            throw ValidationException::withMessages(['publication' => 'Aucun brouillon à publier : enregistre d’abord tes choix.']);
        }

        $this->exigerLisible($brouillon);

        DB::transaction(function () use ($brouillon, $auteur): void {
            $this->archiverLePublie();
            $brouillon->forceFill([
                'statut' => ThemeApparence::PUBLIE,
                'publie_le' => now(),
                'auteur_id' => $auteur->id,
            ])->save();
        });

        $this->diffuser();
        JournalAcces::consigner('apparence.publiee', $brouillon, ['nom' => $brouillon->nom, 'version' => $brouillon->theme()->version()], $auteur);

        return $brouillon;
    }

    /**
     * Revient à un thème de l'historique, en un clic : il redevient le
     * publié, le publié passe dans l'historique.
     *
     * @throws ValidationException thème qui n'est pas dans l'historique, ou illisible
     */
    public function restaurer(User $auteur, ThemeApparence $ancien): ThemeApparence
    {
        if ($ancien->statut !== ThemeApparence::ARCHIVE) {
            throw ValidationException::withMessages(['publication' => 'Seul un thème de l’historique peut être remis en ligne.']);
        }

        $this->exigerLisible($ancien);

        DB::transaction(function () use ($ancien, $auteur): void {
            $this->archiverLePublie();
            $ancien->forceFill([
                'statut' => ThemeApparence::PUBLIE,
                'publie_le' => now(),
                'auteur_id' => $auteur->id,
            ])->save();
        });

        $this->diffuser();
        JournalAcces::consigner('apparence.restauree', $ancien, ['nom' => $ancien->nom, 'version' => $ancien->theme()->version()], $auteur);

        return $ancien;
    }

    /**
     * Le nouveau thème vaut tout de suite ; ses icônes sont dessinées une
     * fois la réponse partie (une à deux secondes de calcul).
     */
    private function diffuser(): void
    {
        ThemeActif::oublier();
        defer(fn () => app(IconesService::class)->preparer(), 'icones-du-theme');
    }

    private function archiverLePublie(): void
    {
        ThemeApparence::query()
            ->where('statut', ThemeApparence::PUBLIE)
            ->update(['statut' => ThemeApparence::ARCHIVE]);
    }

    private function exigerLisible(ThemeApparence $theme): void
    {
        $manques = Lisibilite::manques($theme->theme());

        if ($manques !== []) {
            throw ValidationException::withMessages([
                'publication' => sprintf(
                    'Ce thème ne se lit pas partout (%d règle%s de lisibilité non tenue%s, dont « %s ») : il ne peut pas être publié.',
                    count($manques),
                    count($manques) > 1 ? 's' : '',
                    count($manques) > 1 ? 's' : '',
                    $manques[0]['regle'],
                ),
            ]);
        }
    }
}
