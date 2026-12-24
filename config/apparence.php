<?php

/*
 * Apparence de l'application (DESIGN.md § 2.6).
 *
 * La palette par défaut, tant qu'aucun thème n'est publié depuis la console
 * (Console › Apparence, lot B du chantier). Une clé de
 * App\Support\Apparence\Palettes : mandarine, tomate, safran, foret,
 * lagune, cacao. Une clé inconnue revient à la Mandarine.
 */

return [
    'palette' => env('APPARENCE_PALETTE', 'mandarine'),
];
