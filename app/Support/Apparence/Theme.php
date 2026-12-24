<?php

namespace App\Support\Apparence;

use InvalidArgumentException;

/**
 * Un thème de couleurs complet (DESIGN.md § 2, « Apparence
 * personnalisable ») : la marque (11 nuances), l'énergie (10 nuances), les
 * neutres du thème clair et du thème sombre, et quelques couleurs dérivées.
 * C'est tout ce qui change d'un thème à l'autre ; les couleurs des
 * corrections (juste, faux, indice) et des matières restent fixes : elles
 * portent un sens.
 *
 * `css()` rend les variables que lisent `app.css` et chaque classe
 * Tailwind (`bg-nimba-600` lit `--color-nimba-600`). La page les reçoit du
 * serveur (`resources/views/app.blade.php`), sans couche CSS : elles
 * l'emportent toujours sur les valeurs par défaut de `app.css`, rangées en
 * couche de base.
 */
final readonly class Theme
{
    /** Nuances de la marque (`nimba`, le nom historique : le Nimba est une montagne, pas une couleur). */
    public const PAS_MARQUE = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /** Nuances de l'énergie (`soleil`) : étoiles, points, jour de grâce. */
    public const PAS_ENERGIE = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900];

    /** Neutres, pour le thème clair comme pour le sombre. */
    public const NEUTRES = ['craie-50', 'craie-100', 'card', 'relief', 'border', 'contour', 'ink-900', 'ink-600', 'ink-500', 'ink-400'];

    /**
     * Couleurs dérivées, les mêmes en clair et en sombre :
     *  - `encre` : le noir chaud des panneaux qui restent sombres (surface
     *    encre, cadre du téléphone de la vitrine, apostrophe du logo) ;
     *  - `nuit` : le fond du thème sombre (texte sur un aplat vif en sombre,
     *    voile des dialogues) ;
     *  - `barre-sombre` : la barre latérale de la console ;
     *  - `crepuscule` : la montagne du coucher de soleil (vitrine) ;
     *  - `logo-debut` : le haut du dégradé du logo (le bas est `nimba-600`) ;
     *  - `ombre` : la teinte de toutes les ombres.
     */
    public const DERIVES = ['encre', 'nuit', 'barre-sombre', 'crepuscule', 'logo-debut', 'ombre'];

    /**
     * @param  array<int, string>  $marque  pas => #rrggbb
     * @param  array<int, string>  $energie
     * @param  array<string, string>  $clair  neutre => #rrggbb
     * @param  array<string, string>  $sombre
     * @param  array<string, string>  $derives
     */
    public function __construct(
        public string $nom,
        public array $marque,
        public array $energie,
        public array $clair,
        public array $sombre,
        public array $derives,
    ) {
        foreach ([
            'marque' => [array_keys($marque), self::PAS_MARQUE],
            'energie' => [array_keys($energie), self::PAS_ENERGIE],
            'clair' => [array_keys($clair), self::NEUTRES],
            'sombre' => [array_keys($sombre), self::NEUTRES],
            'derives' => [array_keys($derives), self::DERIVES],
        ] as $partie => [$cles, $attendues]) {
            if ($cles !== $attendues) {
                throw new InvalidArgumentException("Thème « {$nom} » : la partie {$partie} n'a pas les bonnes nuances.");
            }
        }

        foreach ([...$marque, ...$energie, ...$clair, ...$sombre, ...$derives] as $hex) {
            Couleur::hex($hex);
        }
    }

    /**
     * Les variables CSS du thème, sur trois racines comme dans `app.css` :
     * les couleurs communes, les neutres du clair (`:root`, et `.clair`
     * qui force le clair dans un sous-arbre sombre), ceux du sombre.
     */
    public function css(): string
    {
        $communes = [];

        foreach ($this->marque as $pas => $hex) {
            $communes["--color-nimba-{$pas}"] = $hex;
        }

        foreach ($this->energie as $pas => $hex) {
            $communes["--color-soleil-{$pas}"] = $hex;
        }

        foreach ($this->derives as $nom => $hex) {
            $communes[$nom === 'ombre' ? '--ombre' : "--color-{$nom}"] = $hex;
        }

        $neutres = fn (array $valeurs): array => array_combine(
            array_map(fn (string $nom) => "--{$nom}", array_keys($valeurs)),
            array_values($valeurs),
        );

        return self::bloc(':root', $communes)
            .self::bloc(':root,.clair', $neutres($this->clair))
            .self::bloc('.dark', $neutres($this->sombre));
    }

    /** La couleur des boutons pleins (`nimba-600`) : barre du navigateur, icônes. */
    public function principale(): string
    {
        return $this->marque[600];
    }

    /** @param  array<string, string>  $variables */
    private static function bloc(string $selecteur, array $variables): string
    {
        $declarations = '';

        foreach ($variables as $nom => $valeur) {
            $declarations .= "{$nom}:{$valeur};";
        }

        return "{$selecteur}{{$declarations}}";
    }
}
