<?php

namespace App\Support\Apparence;

/**
 * Les palettes prêtes. **Mandarine** est le thème d'origine, écrit nuance
 * par nuance : ce sont aussi les valeurs par défaut de `resources/css/app.css`
 * (un test vérifie qu'elles sont identiques) et le gabarit dont le
 * générateur tire ses échelles. Les autres palettes sont calculées par le
 * générateur à partir de trois choix : une couleur de marque, une couleur
 * d'énergie, une température des neutres.
 */
final class Palettes
{
    public const MANDARINE = 'mandarine';

    public const MARQUE_MANDARINE = [
        50 => '#fef4f1', 100 => '#feeae2', 200 => '#ffd3c3', 300 => '#feb295', 400 => '#fe8959',
        500 => '#f6641b', 600 => '#d04904', 700 => '#a63d02', 800 => '#8a3301', 900 => '#702905', 950 => '#481803',
    ];

    public const ENERGIE_MANDARINE = [
        50 => '#fff8e5', 100 => '#fff0c7', 200 => '#ffe399', 300 => '#ffd666', 400 => '#ffc21a',
        500 => '#e3a80d', 600 => '#886602', 700 => '#705303', 800 => '#584101', 900 => '#423002',
    ];

    public const CLAIR_MANDARINE = [
        'craie-50' => '#fcf7f4', 'craie-100' => '#f5efea', 'card' => '#ffffff', 'relief' => '#ffffff',
        'border' => '#ece5df', 'contour' => '#ddd4ce',
        'ink-900' => '#1e1814', 'ink-600' => '#655c55', 'ink-500' => '#766d66', 'ink-400' => '#988f87',
    ];

    public const SOMBRE_MANDARINE = [
        'craie-50' => '#110e0b', 'craie-100' => '#241f1c', 'card' => '#1a1613', 'relief' => '#2b2521',
        'border' => '#302a26', 'contour' => '#3f3934',
        'ink-900' => '#f8f4f1', 'ink-600' => '#b3ada8', 'ink-500' => '#9b948e', 'ink-400' => '#7b736c',
    ];

    public const DERIVES_MANDARINE = [
        'encre' => '#1e1814', 'nuit' => '#110e0b', 'barre-sombre' => '#16110d',
        'crepuscule' => '#3a1d12', 'logo-debut' => '#ff8a4c', 'ombre' => '#382010',
    ];

    /**
     * Les palettes calculées : couleur de marque, couleur d'énergie,
     * température des neutres (Generateur::TEMPERATURES). Leurs nuances
     * passent toutes les règles de lisibilité (Generateur, testé) ; leur
     * rendu est relu par tests/visuel/recette-palettes.spec.ts.
     *
     * @var array<string, array{nom: string, marque: string, energie: string, temperature: string}>
     */
    public const CALCULEES = [
        'tomate' => ['nom' => 'Tomate', 'marque' => '#e5432d', 'energie' => '#ffc21a', 'temperature' => 'chaud'],
        'safran' => ['nom' => 'Safran', 'marque' => '#e09a06', 'energie' => '#ffc21a', 'temperature' => 'chaud'],
        'foret' => ['nom' => 'Forêt', 'marque' => '#2f8a57', 'energie' => '#ffc21a', 'temperature' => 'marque'],
        'lagune' => ['nom' => 'Lagune', 'marque' => '#0e95a0', 'energie' => '#ffb13b', 'temperature' => 'neutre'],
        'cacao' => ['nom' => 'Cacao', 'marque' => '#9a5b34', 'energie' => '#e9b44c', 'temperature' => 'chaud'],
    ];

    public static function mandarine(): Theme
    {
        return new Theme(
            'Mandarine',
            self::MARQUE_MANDARINE,
            self::ENERGIE_MANDARINE,
            self::CLAIR_MANDARINE,
            self::SOMBRE_MANDARINE,
            self::DERIVES_MANDARINE,
        );
    }

    /** Une palette prête, par sa clé ; `null` si elle n'existe pas. */
    public static function prete(string $cle): ?Theme
    {
        if ($cle === self::MANDARINE) {
            return self::mandarine();
        }

        $palette = self::CALCULEES[$cle] ?? null;

        return $palette === null
            ? null
            : Generateur::theme($palette['nom'], $palette['marque'], $palette['energie'], $palette['temperature']);
    }

    /**
     * Les trois choix de chaque palette prête, Mandarine comprise (ses
     * couleurs de référence : nimba-500 et soleil-400), pour la console.
     *
     * @return array<string, array{nom: string, marque: string, energie: string, temperature: string}>
     */
    public static function choix(): array
    {
        return [
            self::MANDARINE => ['nom' => 'Mandarine', 'marque' => self::MARQUE_MANDARINE[500], 'energie' => self::ENERGIE_MANDARINE[400], 'temperature' => 'chaud'],
            ...self::CALCULEES,
        ];
    }

    /** @return list<string> */
    public static function cles(): array
    {
        return [self::MANDARINE, ...array_keys(self::CALCULEES)];
    }
}
