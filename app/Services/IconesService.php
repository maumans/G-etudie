<?php

namespace App\Services;

use App\Support\Apparence\Monogramme;
use App\Support\Apparence\Theme;
use App\Support\Apparence\ThemeActif;
use GdImage;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Les icônes de l'application aux couleurs du thème **publié** (chantier
 * « apparence », lot C) : application installée, iPhone, onglet. Dessinées
 * par GD (les téléphones veulent du PNG), rangées sur le disque local par
 * empreinte, redessinées quand leurs couleurs changent. Jamais un
 * brouillon : un téléphone les garde.
 *
 * `preparer()` les dessine d'avance, après une publication ; sinon la
 * première demande le fait. Si le disque refuse l'écriture, l'icône est
 * dessinée et servie quand même.
 */
class IconesService
{
    /** @var array<string, array{taille: positive-int, arrondie: bool, echelle: float}> */
    public const ICONES = [
        'icone-192.png' => ['taille' => 192, 'arrondie' => true, 'echelle' => 1.0],
        'icone-512.png' => ['taille' => 512, 'arrondie' => true, 'echelle' => 1.0],
        // Masquable : fond perdu, dessin réduit dans la zone sûre d'Android.
        'icone-masquable-512.png' => ['taille' => 512, 'arrondie' => false, 'echelle' => 0.78],
        // L'iPhone arrondit lui-même et montre la transparence en noir.
        'apple-touch-icon.png' => ['taille' => 180, 'arrondie' => false, 'echelle' => 1.0],
        'favicon.ico' => ['taille' => 32, 'arrondie' => true, 'echelle' => 1.0],
    ];

    private const DOSSIER = 'icones';

    /** Dessinée plus grande, puis réduite : GD ne lisse pas ses polygones. */
    private const SURECHANTILLON = 3;

    /** Le fichier demandé, aux couleurs du thème publié. */
    public function contenu(string $nom): string
    {
        return $this->lire($nom, ThemeActif::pourTous());
    }

    /** Dessine d'avance toutes les icônes du thème publié, et retire celles des anciens. */
    public function preparer(): void
    {
        $theme = ThemeActif::pourTous();

        foreach (array_keys(self::ICONES) as $nom) {
            $this->lire($nom, $theme);
        }

        $actuel = self::DOSSIER.'/'.Monogramme::empreinte($theme);
        $disque = Storage::disk('local');

        foreach ($disque->directories(self::DOSSIER) as $dossier) {
            if ($dossier !== $actuel) {
                $disque->deleteDirectory($dossier);
            }
        }
    }

    private function lire(string $nom, Theme $theme): string
    {
        if (! array_key_exists($nom, self::ICONES)) {
            throw new InvalidArgumentException("Icône inconnue : « {$nom} ».");
        }

        $disque = Storage::disk('local');
        $chemin = self::DOSSIER.'/'.Monogramme::empreinte($theme)."/{$nom}";
        $garde = $disque->exists($chemin) ? $disque->get($chemin) : null;

        if (is_string($garde) && $garde !== '') {
            return $garde;
        }

        $contenu = $this->dessiner($theme, ...self::ICONES[$nom]);
        $contenu = str_ends_with($nom, '.ico') ? self::ico($contenu, self::ICONES[$nom]['taille']) : $contenu;

        try {
            // Écrite à côté puis renommée : deux demandes en même temps ne
            // laissent jamais lire un fichier à moitié écrit.
            $provisoire = $chemin.'.'.bin2hex(random_bytes(4));

            if ($disque->put($provisoire, $contenu)) {
                $disque->move($provisoire, $chemin);
            }
        } catch (Throwable $erreur) {
            report($erreur);
        }

        return $contenu;
    }

    /** @param  positive-int  $taille */
    private function dessiner(Theme $theme, int $taille, bool $arrondie, float $echelle): string
    {
        $couleurs = array_map(self::canaux(...), Monogramme::couleurs($theme));
        $cote = $taille * self::SURECHANTILLON;
        $pas = $cote / Monogramme::GRILLE;

        $grande = self::toile($cote);
        $degrade = self::degrade($couleurs['debut'], $couleurs['fin']);
        imagecopyresampled($grande, $degrade, 0, 0, 0, 0, $cote, $cote, imagesx($degrade), imagesy($degrade));

        if ($arrondie) {
            self::arrondir($grande, Monogramme::RAYON * $pas, $couleurs['fin']);
        }

        $centre = Monogramme::GRILLE / 2;
        $placer = fn (array $points): array => array_map(
            fn (int|float $v): int => (int) round(($centre + ($v - $centre) * $echelle) * $pas),
            $points,
        );

        imagefilledpolygon($grande, $placer(Monogramme::LETTRE), (int) imagecolorallocate($grande, 255, 255, 255));
        imagefilledpolygon($grande, $placer(Monogramme::APOSTROPHE), (int) imagecolorallocate($grande, ...$couleurs['encre']));

        $image = self::toile($taille);
        imagecopyresampled($image, $grande, 0, 0, 0, 0, $taille, $taille, $cote, $cote);

        ob_start();
        imagepng($image, null, 9);

        return (string) ob_get_clean();
    }

    /** @param  positive-int  $cote */
    private static function toile(int $cote): GdImage
    {
        $image = imagecreatetruecolor($cote, $cote);

        if ($image === false) {
            throw new RuntimeException('GD ne peut pas créer l’icône.');
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    /**
     * Le dégradé en diagonale, petit puis agrandi (même résultat, bien moins
     * de calcul que point par point).
     *
     * @param  array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>}  $debut
     * @param  array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>}  $fin
     */
    private static function degrade(array $debut, array $fin): GdImage
    {
        $cote = 128;
        $image = self::toile($cote);

        for ($rang = 0; $rang <= 2 * ($cote - 1); $rang++) {
            $part = $rang / (2 * ($cote - 1));
            $canal = fn (int $i): int => max(0, min(255, (int) round($debut[$i] + ($fin[$i] - $debut[$i]) * $part)));
            $couleur = (int) imagecolorallocate($image, $canal(0), $canal(1), $canal(2));

            for ($x = max(0, $rang - $cote + 1); $x <= min($rang, $cote - 1); $x++) {
                imagesetpixel($image, $x, $rang - $x, $couleur);
            }
        }

        return $image;
    }

    /**
     * Efface les quatre coins hors de l'arrondi.
     *
     * @param  array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>}  $teinte
     */
    private static function arrondir(GdImage $image, float $rayon, array $teinte): void
    {
        $cote = imagesx($image);
        $vide = (int) imagecolorallocatealpha($image, $teinte[0], $teinte[1], $teinte[2], 127);

        for ($y = 0; $y < $rayon; $y++) {
            $retrait = (int) round($rayon - sqrt($rayon ** 2 - ($rayon - $y - 0.5) ** 2));

            if ($retrait < 1) {
                continue;
            }

            foreach ([$y, $cote - 1 - $y] as $ligne) {
                imageline($image, 0, $ligne, $retrait - 1, $ligne, $vide);
                imageline($image, $cote - $retrait, $ligne, $cote - 1, $ligne, $vide);
            }
        }
    }

    /** Un fichier ICO qui contient un PNG (lu par tous les navigateurs visés). */
    private static function ico(string $png, int $taille): string
    {
        return pack('vvv', 0, 1, 1).pack('CCCCvvVV', $taille, $taille, 0, 0, 1, 32, strlen($png), 22).$png;
    }

    /** @return array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>} */
    private static function canaux(string $hex): array
    {
        $canal = fn (int $rang): int => max(0, min(255, (int) hexdec(substr($hex, 1 + 2 * $rang, 2))));

        return [$canal(0), $canal(1), $canal(2)];
    }
}
