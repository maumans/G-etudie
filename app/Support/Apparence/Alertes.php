<?php

namespace App\Support\Apparence;

/**
 * **La** liste des alertes d'un thème (Console › Apparence) : ce qui est
 * permis mais déconseillé. Elles ne bloquent pas la publication — seule la
 * lisibilité (Lisibilite) bloque (décision de Maurice, 2026-12-24).
 *
 *  - `conflit` : la marque se confond avec un verdict (juste, faux,
 *    indice) ou avec une matière ; l'énergie avec un verdict ;
 *  - `orange` : la marque ou l'énergie trop proche de l'orange d'Orange
 *    (#FF7900), qu'un élève prendrait pour l'opérateur ;
 *  - `terne` / `criarde` : la couleur choisie trop grise ou trop vive ;
 *  - `bleu_roi`, `violet_froid`, `gris_bleute` : les interdits de la DA
 *    (DESIGN.md § 0), devenus des alertes.
 *
 * Seuils réglés sur les palettes prêtes : la Mandarine n'en a aucune ;
 * Forêt (vert ≈ « Juste »), Lagune (≈ Physique, Biologie) et Tomate
 * (≈ « Faux ») en ont, à raison (testé).
 */
final class Alertes
{
    /** Écart perçu (OKLab) sous lequel deux couleurs se confondent. */
    public const ECART_CONFLIT = 0.08;

    /** L'énergie est petite (étoiles, points) : seuil plus serré. */
    public const ECART_CONFLIT_ENERGIE = 0.05;

    public const ECART_ORANGE = 0.045;

    public const ORANGE = '#ff7900';

    public const CHROMA_TERNE = 0.07;

    public const CHROMA_CRIARDE = 0.25;

    /**
     * @return list<array{code: string, titre: string, detail: string}>
     */
    public static function pour(Reglages $reglages, Theme $theme): array
    {
        $alertes = [];
        $marque = Couleur::hex($theme->marque[600]);
        $energie = Couleur::hex($theme->energie[400]);

        foreach (CouleursFixes::VERDICTS as $verdict) {
            if ($marque->ecart(Couleur::hex($verdict[600])) < self::ECART_CONFLIT) {
                $alertes[] = self::alerte('conflit', "La marque ressemble {$verdict['designation']} des corrections",
                    'Un bouton ou un lien pourrait se lire comme une correction. Choisis une teinte plus éloignée.');
            }

            if ($energie->ecart(Couleur::hex($verdict[400])) < self::ECART_CONFLIT_ENERGIE) {
                $alertes[] = self::alerte('conflit', "L'énergie ressemble {$verdict['designation']} des corrections",
                    'Les étoiles et les points pourraient se lire comme un verdict.');
            }
        }

        foreach (CouleursFixes::MATIERES as $matiere) {
            if ($marque->ecart(Couleur::hex($matiere[600])) < self::ECART_CONFLIT) {
                $alertes[] = self::alerte('conflit', "La marque ressemble à la couleur de {$matiere['nom']}",
                    'Sur les tableaux de bord, la marque et cette matière se confondront.');
            }
        }

        $orange = Couleur::hex(self::ORANGE);

        foreach (['marque' => $theme->marque[500], 'énergie' => $theme->energie[400]] as $role => $hex) {
            if (Couleur::hex($hex)->ecart($orange) < self::ECART_ORANGE) {
                $alertes[] = self::alerte('orange', "La {$role} est presque l'orange d'Orange",
                    "Un élève pourrait croire à une page de l'opérateur. La Mandarine en est volontairement éloignée.");
            }
        }

        // La couleur choisie, pas les nuances corrigées : c'est elle que
        // l'administrateur règle.
        [, $c, $h] = Couleur::hex($reglages->marque)->versOklch();

        if ($c < self::CHROMA_TERNE && ! ($h >= 200 && $h <= 290)) {
            $alertes[] = self::alerte('terne', 'La marque est terne',
                'Presque grise, elle ne distingue plus les boutons et les liens du texte.');
        } elseif ($c > self::CHROMA_CRIARDE) {
            $alertes[] = self::alerte('criarde', 'La marque est criarde',
                'Très vive, elle fatigue les yeux sur un grand aplat. Une teinte un peu moins saturée suffit.');
        }

        if ($c >= 0.12 && $h >= 250 && $h < 285) {
            $alertes[] = self::alerte('bleu_roi', 'Bleu roi',
                'La DA est chaude : le bleu roi fait « banque » ou « administration », et se confond avec Mathématiques.');
        } elseif ($c >= 0.08 && $h >= 285 && $h < 320) {
            $alertes[] = self::alerte('violet_froid', 'Violet froid',
                'La DA est chaude : un violet froid éteint la crème et la pêche.');
        } elseif ($c < self::CHROMA_TERNE && $h >= 200 && $h <= 290) {
            $alertes[] = self::alerte('gris_bleute', 'Gris bleuté',
                'La DA est chaude : un gris bleuté rend l’écran triste et froid.');
        }

        return $alertes;
    }

    /** @return array{code: string, titre: string, detail: string} */
    private static function alerte(string $code, string $titre, string $detail): array
    {
        return ['code' => $code, 'titre' => $titre, 'detail' => $detail];
    }
}
