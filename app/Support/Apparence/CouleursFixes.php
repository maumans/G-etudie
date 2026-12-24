<?php

namespace App\Support\Apparence;

/**
 * Les couleurs qui ne suivent **pas** le thème (DESIGN.md § 2.3 et § 2.4) :
 * les verdicts (juste, faux, indice) et les matières. Elles portent un sens
 * — un élève lit « vert = juste » et « bleu = maths » — et le thème ne doit
 * pas s'y confondre : Alertes les compare à la marque et à l'énergie.
 *
 * Copie, pour PHP, des valeurs de `resources/css/app.css` (`@theme`) ; un
 * test vérifie qu'elles sont identiques.
 */
final class CouleursFixes
{
    /** Verdicts : la nuance pleine (600) et la nuance vive (400, sombre). */
    public const VERDICTS = [
        'juste' => ['nom' => 'Juste', 'designation' => 'au vert « Juste »', 400 => '#4ade80', 600 => '#15803d'],
        'faux' => ['nom' => 'Faux', 'designation' => 'au rouge « Faux »', 400 => '#fc7184', 600 => '#c41942'],
        'indice' => ['nom' => 'Indice', 'designation' => 'à l’ambre « Indice »', 400 => '#f5a524', 600 => '#8a5a00'],
    ];

    /** Matières : la nuance des barres et traits (500) et des tuiles (600). */
    public const MATIERES = [
        'maths' => ['nom' => 'Mathématiques', 500 => '#667aeb', 600 => '#4e5ecc'],
        'physique' => ['nom' => 'Physique', 500 => '#0893bd', 600 => '#007799'],
        'chimie' => ['nom' => 'Chimie', 500 => '#9f66d7', 600 => '#834bb9'],
        'biologie' => ['nom' => 'Biologie-Géologie', 500 => '#069b90', 600 => '#057d73'],
        'francais' => ['nom' => 'Français', 500 => '#cb549b', 600 => '#ac3780'],
        'anglais' => ['nom' => 'Anglais', 500 => '#3f89d7', 600 => '#216db9'],
        'histoire' => ['nom' => 'Histoire-Géographie', 500 => '#b97505', 600 => '#965e04'],
        'philosophie' => ['nom' => 'Philosophie', 500 => '#b163b8', 600 => '#95489c'],
        'economie' => ['nom' => 'Économie', 500 => '#7687a5', 600 => '#5c6c89'],
        'culture' => ['nom' => 'Culture générale', 500 => '#a58103', 600 => '#866701'],
    ];
}
