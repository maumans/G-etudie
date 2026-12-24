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
     * Style de la barre latérale du personnel (Console › Apparence) :
     * `espace` = comme à l'origine (sombre dans la console, claire ailleurs) ;
     * `encre` = sombre partout ; `claire` = claire partout ; `teintee` =
     * claire, teintée de la marque.
     */
    public const BARRES = ['espace', 'encre', 'claire', 'teintee'];

    /**
     * Intensité des lueurs de fond (`halo-marque`, `fond-ambiance`) : la part
     * de couleur de chaque dégradé, en %. Les surfaces pleines de la marque
     * gardent leur relief (décision de Maurice, 2026-12-24).
     */
    public const LUEURS = [
        'aucune' => ['halo' => 0, 'halo-soleil' => 0, 'ambiance' => 0],
        'douce' => ['halo' => 45, 'halo-soleil' => 22, 'ambiance' => 22],
        'marquee' => ['halo' => 65, 'halo-soleil' => 34, 'ambiance' => 36],
    ];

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
        public string $barre = 'espace',
        public string $lueurs = 'douce',
    ) {
        if (! in_array($barre, self::BARRES, true)) {
            throw new InvalidArgumentException("Thème « {$nom} » : barre inconnue « {$barre} ».");
        }

        if (! array_key_exists($lueurs, self::LUEURS)) {
            throw new InvalidArgumentException("Thème « {$nom} » : lueurs inconnues « {$lueurs} ».");
        }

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
        $variables = $this->variables();

        return self::bloc(':root', $variables['communes'])
            .self::bloc(':root,.clair', $variables['clair'])
            .self::bloc('.dark', $variables['sombre']);
    }

    /**
     * La feuille posée en tête du HTML (`<style id="theme">`) et servie par
     * `/apparence/theme.css` : les variables, puis le fond du canevas, qui
     * vaut avant que le CSS de l'application soit chargé.
     */
    public function feuille(): string
    {
        return $this->css()
            ."html{background-color:{$this->clair['craie-50']}}html.dark{background-color:{$this->sombre['craie-50']}}";
    }

    /**
     * Les variables CSS par racine : `communes` (marque, énergie, dérivées,
     * lueurs), `clair` et `sombre` (neutres). `css()` les rend en feuille ;
     * l'aperçu de Console › Apparence les pose sur un cadre (`style`), pour
     * montrer un thème sans changer celui de la page.
     *
     * @return array{communes: array<string, string>, clair: array<string, string>, sombre: array<string, string>}
     */
    public function variables(): array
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

        foreach (self::LUEURS[$this->lueurs] as $nom => $part) {
            $communes["--lueur-{$nom}"] = "{$part}%";
        }

        $neutres = fn (array $valeurs): array => array_combine(
            array_map(fn (string $nom) => "--{$nom}", array_keys($valeurs)),
            array_values($valeurs),
        );

        return [
            'communes' => $communes,
            'clair' => $neutres($this->clair),
            'sombre' => $neutres($this->sombre),
        ];
    }

    /** Le même thème, avec un autre style de barre et d'autres lueurs. */
    public function habille(string $barre, string $lueurs, ?string $nom = null): self
    {
        return new self($nom ?? $this->nom, $this->marque, $this->energie, $this->clair, $this->sombre, $this->derives, $barre, $lueurs);
    }

    /**
     * Le thème en tableau (stockage d'un thème publié : ses nuances sont
     * figées, une amélioration du générateur ne change pas un thème en
     * ligne).
     *
     * @return array{nom: string, marque: array<int, string>, energie: array<int, string>, clair: array<string, string>, sombre: array<string, string>, derives: array<string, string>, barre: string, lueurs: string}
     */
    public function versTableau(): array
    {
        return [
            'nom' => $this->nom,
            'marque' => $this->marque,
            'energie' => $this->energie,
            'clair' => $this->clair,
            'sombre' => $this->sombre,
            'derives' => $this->derives,
            'barre' => $this->barre,
            'lueurs' => $this->lueurs,
        ];
    }

    /** @param  array<string, mixed>  $tableau */
    public static function depuisTableau(array $tableau): self
    {
        // Remis dans l'ordre des constantes : JSON rend les clés numériques
        // en chaînes, et MySQL range les clés d'un objet JSON à sa façon.
        $ordonner = fn (array $partie, array $cles): array => array_combine(
            $cles,
            array_map(fn (int|string $cle) => $partie[$cle] ?? $partie[(string) $cle] ?? throw new InvalidArgumentException("Thème stocké incomplet : nuance « {$cle} » absente."), $cles),
        );

        return new self(
            (string) $tableau['nom'],
            $ordonner($tableau['marque'], self::PAS_MARQUE),
            $ordonner($tableau['energie'], self::PAS_ENERGIE),
            $ordonner($tableau['clair'], self::NEUTRES),
            $ordonner($tableau['sombre'], self::NEUTRES),
            $ordonner($tableau['derives'], self::DERIVES),
            (string) ($tableau['barre'] ?? 'espace'),
            (string) ($tableau['lueurs'] ?? 'douce'),
        );
    }

    /** Empreinte du rendu : change dès qu'une couleur ou un réglage change. */
    public function version(): string
    {
        return substr(hash('xxh128', $this->feuille()), 0, 12);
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
