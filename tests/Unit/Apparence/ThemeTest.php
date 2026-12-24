<?php

use App\Support\Apparence\Couleur;
use App\Support\Apparence\Generateur;
use App\Support\Apparence\Lisibilite;
use App\Support\Apparence\Palettes;
use App\Support\Apparence\Theme;

/**
 * Le moteur des thèmes (DESIGN.md § 2.6) : calculs de couleur, palettes
 * prêtes, règles de lisibilité, et fidélité de app.css à la Mandarine.
 */

/** Les variables `--nom: #rrggbb;` d'un morceau de CSS. */
function variablesCss(string $css): array
{
    preg_match_all('/--([a-z0-9-]+):\s*(#[0-9a-f]{6})\s*;/i', $css, $trouves, PREG_SET_ORDER);

    return collect($trouves)->mapWithKeys(fn (array $t) => [$t[1] => strtolower($t[2])])->all();
}

function appCss(): string
{
    return (string) file_get_contents(__DIR__.'/../../../resources/css/app.css');
}

test('une couleur passe en OKLCH et revient sans écart', function (string $hex) {
    [$l, $c, $h] = Couleur::hex($hex)->versOklch();

    expect(Couleur::oklch($l, $c, $h)->versHex())->toBe($hex);
})->with(['#d04904', '#ffc21a', '#1e1814', '#ffffff', '#000000', '#0893bd', '#15803d']);

test('le contraste est celui de WCAG 2.1', function () {
    expect(round(Couleur::hex('#d04904')->contraste(Couleur::hex('#ffffff')), 2))->toBe(4.53)
        ->and(round(Couleur::hex('#000')->contraste(Couleur::hex('#fff')), 2))->toBe(21.0)
        ->and(Couleur::hex('#fe8959')->contraste(Couleur::hex('#fe8959')))->toBe(1.0);
});

test('une couleur hors de l\'écran est ramenée dans sRGB, teinte et luminosité gardées', function () {
    $couleur = Couleur::oklch(0.6, 0.5, 145);
    [$l, $c, $h] = $couleur->versOklch();

    expect($l)->toEqualWithDelta(0.6, 0.005)
        ->and($h)->toEqualWithDelta(145, 1.5)
        ->and($c)->toBeLessThan(0.5)
        ->and($couleur->versHex())->toMatch('/^#[0-9a-f]{6}$/');
});

test('une couleur mal écrite est refusée', function (string $hex) {
    Couleur::hex($hex);
})->throws(InvalidArgumentException::class)->with(['rouge', '#12345', '#gggggg', '']);

test('un thème incomplet est refusé', function () {
    $marque = Palettes::MARQUE_MANDARINE;
    unset($marque[950]);

    new Theme('Incomplet', $marque, Palettes::ENERGIE_MANDARINE, Palettes::CLAIR_MANDARINE, Palettes::SOMBRE_MANDARINE, Palettes::DERIVES_MANDARINE);
})->throws(InvalidArgumentException::class);

test('les valeurs par défaut de app.css sont celles de la Mandarine', function () {
    $css = appCss();
    $mandarine = Palettes::mandarine();

    preg_match('/@theme\s*\{([\s\S]*?)\n\}/', $css, $theme);
    preg_match('/@layer base \{\s*:root,\s*\.clair\s*\{([\s\S]*?)\n\s*\}/', $css, $clair);
    preg_match('/\n\s*\.dark\s*\{([\s\S]*?)\n\s*\}/', $css, $sombre);

    $palettes = variablesCss($theme[1]);
    $neutresClairs = variablesCss($clair[1]);
    $neutresSombres = variablesCss($sombre[1]);

    foreach ($mandarine->marque as $pas => $hex) {
        expect($palettes["color-nimba-{$pas}"])->toBe($hex);
    }

    foreach ($mandarine->energie as $pas => $hex) {
        expect($palettes["color-soleil-{$pas}"])->toBe($hex);
    }

    foreach ($mandarine->clair as $nom => $hex) {
        expect($neutresClairs[$nom])->toBe($hex);
    }

    foreach ($mandarine->sombre as $nom => $hex) {
        expect($neutresSombres[$nom])->toBe($hex);
    }

    foreach ($mandarine->derives as $nom => $hex) {
        $nom === 'ombre'
            ? expect($neutresClairs['ombre'])->toBe($hex)
            : expect($palettes["color-{$nom}"])->toBe($hex);
    }
});

test('le CSS d\'un thème pose chaque variable que app.css déclare', function () {
    $css = Palettes::mandarine()->css();

    expect($css)->toStartWith(':root{--color-nimba-50:#fef4f1;')
        ->toContain('--color-soleil-400:#ffc21a;')
        ->toContain('--color-barre-sombre:#16110d;')
        ->toContain('--ombre:#382010;')
        ->toContain(':root,.clair{--craie-50:#fcf7f4;')
        ->toContain('.dark{--craie-50:#110e0b;')
        ->not->toContain('<')
        ->and(strlen($css))->toBeLessThan(1500);
});

test('chaque palette prête tient toutes les règles de lisibilité', function (string $cle) {
    expect(Lisibilite::manques(Palettes::prete($cle)))->toBe([]);
})->with(Palettes::cles());

test('chaque palette prête garde ses échelles ordonnées, du clair au foncé', function (string $cle) {
    $theme = Palettes::prete($cle);

    foreach ([$theme->marque, $theme->energie] as $echelle) {
        $luminosites = array_values(array_map(fn (string $hex) => Couleur::hex($hex)->versOklch()[0], $echelle));

        for ($i = 1; $i < count($luminosites); $i++) {
            expect($luminosites[$i])->toBeLessThan($luminosites[$i - 1]);
        }
    }
})->with(Palettes::cles());

test('le générateur, nourri des couleurs de la Mandarine, redonne la Mandarine', function () {
    $mandarine = Palettes::mandarine();
    $regeneree = Generateur::theme('Mandarine', '#f6641b', '#ffc21a', 'chaud');

    foreach (['marque', 'energie', 'clair', 'sombre', 'derives'] as $partie) {
        foreach ($mandarine->{$partie} as $cle => $hex) {
            expect(Couleur::hex($hex)->ecart(Couleur::hex($regeneree->{$partie}[$cle])))
                ->toBeLessThan(0.01, "{$partie}.{$cle}");
        }
    }
});

test('une couleur trop claire pour un bouton est assombrie jusqu\'à la lisibilité', function () {
    // Un jaune vif : la nuance 600 tirée du gabarit porterait mal le blanc.
    $theme = Generateur::theme('Citron', '#f5e100', '#ff8a4c', 'chaud');

    expect(Couleur::hex($theme->marque[600])->contraste(Couleur::hex('#ffffff')))->toBeGreaterThanOrEqual(4.5)
        ->and(Lisibilite::manques($theme))->toBe([]);
});

test('une couleur translucide se compose avec son fond', function () {
    // 50 % de noir sur blanc : le gris du milieu, comme à l'écran.
    expect(Couleur::hex('#000000')->posee(0.5, Couleur::hex('#ffffff'))->versHex())->toBe('#808080')
        ->and(Couleur::hex('#d04904')->posee(1.0, Couleur::hex('#ffffff'))->versHex())->toBe('#d04904')
        ->and(Lisibilite::couleur(Palettes::mandarine(), 'marque-600/0>clair.card')->versHex())->toBe('#ffffff');
});

test('un badge vert trop pâle sur un fond teinté est refusé, et le générateur l\'assombrit', function () {
    $foret = Palettes::prete('foret');
    // Le 700 d'avant le lot D : 4,35 sur un badge posé sur le canevas foncé.
    $avant = new Theme('Avant', array_replace($foret->marque, [700 => '#33734c']), $foret->energie, $foret->clair, $foret->sombre, $foret->derives);

    expect(array_column(Lisibilite::manques($avant), 'regle'))->toContain('Badge de marque sur un fond teinté')
        ->and(Lisibilite::manques($foret))->toBe([]);
});

test('n\'importe quelle couleur de marque donne un thème lisible et ordonné', function (string $marque) {
    foreach (Generateur::TEMPERATURES as $temperature) {
        $theme = Generateur::theme('Essai', $marque, Generateur::energieSuggeree($marque), $temperature);
        $luminosites = array_values(array_map(fn (string $hex) => Couleur::hex($hex)->versOklch()[0], $theme->marque));

        expect(Lisibilite::manques($theme))->toBe([], "{$marque} {$temperature}");

        for ($i = 1; $i < count($luminosites); $i++) {
            expect($luminosites[$i])->toBeLessThan($luminosites[$i - 1], "{$marque} {$temperature}");
        }
    }
})->with(['#ff0000', '#00ff00', '#0000ff', '#ffff00', '#00ffff', '#ff00ff', '#ffffff', '#000000', '#808080', '#8bc34a', '#0e95a0', '#5d4037']);

test('une couleur trop sombre est éclaircie pour le thème sombre', function () {
    $theme = Generateur::theme('Nuit bleue', '#1d2b6b', '#ffc21a', 'neutre');

    expect(Lisibilite::manques($theme))->toBe([]);
});

test('les neutres suivent la température choisie', function () {
    $chaud = Generateur::theme('A', '#2f8a57', '#ffc21a', 'chaud');
    $marque = Generateur::theme('B', '#2f8a57', '#ffc21a', 'marque');
    $neutre = Generateur::theme('C', '#2f8a57', '#ffc21a', 'neutre');

    [, $cCreme] = Couleur::hex($chaud->clair['craie-50'])->versOklch();
    [, , $hMarque] = Couleur::hex($marque->clair['craie-50'])->versOklch();
    [, $cNeutre] = Couleur::hex($neutre->clair['craie-50'])->versOklch();
    [, , $hVert] = Couleur::hex('#2f8a57')->versOklch();

    expect($chaud->clair)->toBe(Palettes::CLAIR_MANDARINE)
        ->and($hMarque)->toEqualWithDelta($hVert, 8)
        ->and($cNeutre)->toBeLessThan($cCreme / 2);
});

test('une température inconnue est refusée', function () {
    Generateur::theme('X', '#d04904', '#ffc21a', 'glacial');
})->throws(InvalidArgumentException::class);

test('une palette inconnue n\'existe pas', function () {
    expect(Palettes::prete('fuchsia'))->toBeNull();
});

test('l\'énergie d\'une palette prête ne se confond ni avec la marque ni avec le « Faux »', function (string $cle) {
    $theme = Palettes::prete($cle);
    $energie = Couleur::hex($theme->energie[400]);

    // Le saumon de la première Safran était à 0,04 de ce rose.
    expect($energie->ecart(Couleur::hex('#ffb1b1')))->toBeGreaterThan(0.08)
        ->and($energie->ecart(Couleur::hex($theme->marque[500])))->toBeGreaterThan(0.1);
})->with(Palettes::cles());
