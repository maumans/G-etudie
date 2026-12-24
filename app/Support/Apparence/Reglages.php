<?php

namespace App\Support\Apparence;

use InvalidArgumentException;

/**
 * Les choix de Console › Apparence : une palette prête **ou** une couleur
 * de marque libre (avec son énergie et sa température), plus le style de
 * la barre latérale et l'intensité des lueurs. `theme()` en tire le thème
 * complet — c'est le seul chemin d'un choix vers des couleurs.
 *
 * Une palette prête l'emporte sur les trois couleurs envoyées : la
 * Mandarine choisie redonne exactement la Mandarine écrite à la main.
 */
final readonly class Reglages
{
    public function __construct(
        public ?string $palette,
        public string $marque,
        public string $energie,
        public string $temperature,
        public string $barre = 'espace',
        public string $lueurs = 'douce',
    ) {
        if ($palette !== null && ! array_key_exists($palette, Palettes::choix())) {
            throw new InvalidArgumentException("Palette inconnue : « {$palette} ».");
        }

        if (! in_array($temperature, Generateur::TEMPERATURES, true)) {
            throw new InvalidArgumentException("Température inconnue : « {$temperature} ».");
        }

        if (! in_array($barre, Theme::BARRES, true) || ! array_key_exists($lueurs, Theme::LUEURS)) {
            throw new InvalidArgumentException('Barre ou lueurs inconnues.');
        }

        Couleur::hex($marque);
        Couleur::hex($energie);
    }

    /** Les réglages d'une palette prête (ses trois couleurs, habillage d'origine). */
    public static function palette(string $cle, string $barre = 'espace', string $lueurs = 'douce'): self
    {
        $choix = Palettes::choix()[$cle] ?? Palettes::choix()[Palettes::MANDARINE];

        return new self(
            array_key_exists($cle, Palettes::choix()) ? $cle : Palettes::MANDARINE,
            $choix['marque'],
            $choix['energie'],
            $choix['temperature'],
            $barre,
            $lueurs,
        );
    }

    /** @param  array<string, mixed>  $tableau */
    public static function depuisTableau(array $tableau): self
    {
        $palette = $tableau['palette'] ?? null;

        if ($palette !== null && $palette !== '') {
            return self::palette((string) $palette, (string) ($tableau['barre'] ?? 'espace'), (string) ($tableau['lueurs'] ?? 'douce'));
        }

        return new self(
            null,
            strtolower((string) $tableau['marque']),
            strtolower((string) $tableau['energie']),
            (string) ($tableau['temperature'] ?? 'chaud'),
            (string) ($tableau['barre'] ?? 'espace'),
            (string) ($tableau['lueurs'] ?? 'douce'),
        );
    }

    /** @return array{palette: ?string, marque: string, energie: string, temperature: string, barre: string, lueurs: string} */
    public function versTableau(): array
    {
        return [
            'palette' => $this->palette,
            'marque' => $this->marque,
            'energie' => $this->energie,
            'temperature' => $this->temperature,
            'barre' => $this->barre,
            'lueurs' => $this->lueurs,
        ];
    }

    public function nom(): string
    {
        return $this->palette !== null ? Palettes::choix()[$this->palette]['nom'] : 'Personnalisé';
    }

    public function theme(): Theme
    {
        $theme = $this->palette !== null
            ? Palettes::prete($this->palette)
            : Generateur::theme($this->nom(), $this->marque, $this->energie, $this->temperature);

        return ($theme ?? Palettes::mandarine())->habille($this->barre, $this->lueurs, $this->nom());
    }
}
