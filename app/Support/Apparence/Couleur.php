<?php

namespace App\Support\Apparence;

use InvalidArgumentException;

/**
 * Une couleur, et les calculs dont le thème a besoin (DESIGN.md § 2,
 * « Apparence personnalisable ») : conversions sRGB ⇄ OKLab / OKLCH,
 * ramenée dans le gamut sRGB, contraste WCAG 2.1.
 *
 * OKLCH parce que c'est l'espace où « même luminosité » se voit pareil
 * d'une teinte à l'autre : une échelle tracée en OKLCH garde la même
 * hiérarchie, qu'on parte d'une mandarine, d'un vert ou d'un rouge tomate.
 * Formules de Björn Ottosson (2020).
 */
final readonly class Couleur
{
    private function __construct(
        /** Canaux sRGB, 0 à 1. */
        public float $r,
        public float $g,
        public float $b,
    ) {}

    public static function hex(string $hex): self
    {
        $hex = ltrim(trim($hex), '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (preg_match('/^[0-9a-f]{6}$/i', $hex) !== 1) {
            throw new InvalidArgumentException("Couleur invalide : « {$hex} » (attendu : #rrggbb).");
        }

        return new self(
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        );
    }

    /**
     * La couleur OKLCH donnée, ramenée dans le gamut sRGB en réduisant sa
     * saturation (la luminosité et la teinte sont gardées).
     */
    public static function oklch(float $l, float $c, float $h): self
    {
        $l = max(0.0, min(1.0, $l));
        $c = max(0.0, $c);

        if (self::dansLeGamut($l, $c, $h)) {
            return self::depuisOklchBrut($l, $c, $h);
        }

        // Dichotomie sur la saturation : la plus forte qui tient dans sRGB.
        $bas = 0.0;
        $haut = $c;

        for ($i = 0; $i < 24; $i++) {
            $milieu = ($bas + $haut) / 2;
            self::dansLeGamut($l, $milieu, $h) ? $bas = $milieu : $haut = $milieu;
        }

        return self::depuisOklchBrut($l, $bas, $h);
    }

    /** @return array{0: float, 1: float, 2: float} [L 0–1, C, H en degrés] */
    public function versOklch(): array
    {
        [$l, $a, $b] = $this->versOklab();
        $c = hypot($a, $b);
        $h = $c < 1e-6 ? 0.0 : fmod(rad2deg(atan2($b, $a)) + 360, 360);

        return [$l, $c, $h];
    }

    /** @return array{0: float, 1: float, 2: float} */
    public function versOklab(): array
    {
        $r = self::lineaire($this->r);
        $g = self::lineaire($this->g);
        $b = self::lineaire($this->b);

        $l = 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b;
        $m = 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b;
        $s = 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b;

        $l_ = self::racineCubique($l);
        $m_ = self::racineCubique($m);
        $s_ = self::racineCubique($s);

        return [
            0.2104542553 * $l_ + 0.7936177850 * $m_ - 0.0040720468 * $s_,
            1.9779984951 * $l_ - 2.4285922050 * $m_ + 0.4505937099 * $s_,
            0.0259040371 * $l_ + 0.7827717662 * $m_ - 0.8086757660 * $s_,
        ];
    }

    /** « #d04904 » : six chiffres, minuscules. */
    public function versHex(): string
    {
        return sprintf(
            '#%02x%02x%02x',
            (int) round(max(0, min(1, $this->r)) * 255),
            (int) round(max(0, min(1, $this->g)) * 255),
            (int) round(max(0, min(1, $this->b)) * 255),
        );
    }

    /** Luminance relative (WCAG 2.1). */
    public function luminance(): float
    {
        return 0.2126 * self::lineaire($this->r) + 0.7152 * self::lineaire($this->g) + 0.0722 * self::lineaire($this->b);
    }

    /** Rapport de contraste WCAG avec une autre couleur, de 1 à 21. */
    public function contraste(self $autre): float
    {
        $a = $this->luminance();
        $b = $autre->luminance();

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /** Cette couleur, à `$part` (0 à 1) d'opacité, posée sur un fond : ce que l'écran montre. */
    public function posee(float $part, self $fond): self
    {
        return new self(
            $this->r * $part + $fond->r * (1 - $part),
            $this->g * $part + $fond->g * (1 - $part),
            $this->b * $part + $fond->b * (1 - $part),
        );
    }

    /** Écart perçu (distance OKLab) : sous 0,02, l'œil ne voit pas la différence. */
    public function ecart(self $autre): float
    {
        [$l1, $a1, $b1] = $this->versOklab();
        [$l2, $a2, $b2] = $autre->versOklab();

        return sqrt(($l1 - $l2) ** 2 + ($a1 - $a2) ** 2 + ($b1 - $b2) ** 2);
    }

    private static function dansLeGamut(float $l, float $c, float $h): bool
    {
        [$r, $g, $b] = self::lineaireDepuisOklch($l, $c, $h);
        $marge = 1e-6;

        return $r >= -$marge && $r <= 1 + $marge && $g >= -$marge && $g <= 1 + $marge && $b >= -$marge && $b <= 1 + $marge;
    }

    private static function depuisOklchBrut(float $l, float $c, float $h): self
    {
        [$r, $g, $b] = self::lineaireDepuisOklch($l, $c, $h);

        return new self(self::gamma($r), self::gamma($g), self::gamma($b));
    }

    /** @return array{0: float, 1: float, 2: float} sRGB linéaire */
    private static function lineaireDepuisOklch(float $l, float $c, float $h): array
    {
        $a = $c * cos(deg2rad($h));
        $b = $c * sin(deg2rad($h));

        $l_ = $l + 0.3963377774 * $a + 0.2158037573 * $b;
        $m_ = $l - 0.1055613458 * $a - 0.0638541728 * $b;
        $s_ = $l - 0.0894841775 * $a - 1.2914855480 * $b;

        $l3 = $l_ ** 3;
        $m3 = $m_ ** 3;
        $s3 = $s_ ** 3;

        return [
            4.0767416621 * $l3 - 3.3077115913 * $m3 + 0.2309699292 * $s3,
            -1.2684380046 * $l3 + 2.6097574011 * $m3 - 0.3413193965 * $s3,
            -0.0041960863 * $l3 - 0.7034186147 * $m3 + 1.7076147010 * $s3,
        ];
    }

    private static function lineaire(float $canal): float
    {
        return $canal <= 0.04045 ? $canal / 12.92 : (($canal + 0.055) / 1.055) ** 2.4;
    }

    private static function gamma(float $canal): float
    {
        $canal = max(0.0, min(1.0, $canal));

        return $canal <= 0.0031308 ? 12.92 * $canal : 1.055 * $canal ** (1 / 2.4) - 0.055;
    }

    private static function racineCubique(float $x): float
    {
        return $x < 0 ? -((-$x) ** (1 / 3)) : $x ** (1 / 3);
    }
}
