<?php

use App\Support\Apparence\Alertes;
use App\Support\Apparence\CouleursFixes;
use App\Support\Apparence\Generateur;
use App\Support\Apparence\Lisibilite;
use App\Support\Apparence\Palettes;
use App\Support\Apparence\Reglages;
use App\Support\Apparence\Theme;

/**
 * Console › Apparence (chantier « apparence », lot B) : les réglages, les
 * alertes (une seule autorité, côté PHP) et ce que le thème stocké doit
 * garder.
 */

/** Les codes d'alerte d'une couleur de marque libre (énergie suggérée). */
function alertesDe(string $marque): array
{
    $reglages = new Reglages(null, $marque, Generateur::energieSuggeree($marque), 'chaud');

    return array_column(Alertes::pour($reglages, $reglages->theme()), 'code');
}

test('les couleurs fixes sont celles de app.css', function () {
    $css = (string) file_get_contents(__DIR__.'/../../../resources/css/app.css');

    foreach ([...CouleursFixes::VERDICTS, ...CouleursFixes::MATIERES] as $cle => $nuances) {
        foreach ($nuances as $pas => $hex) {
            if (is_int($pas)) {
                expect($css)->toContain("--color-{$cle}-{$pas}: {$hex};");
            }
        }
    }
});

test('la Mandarine n’a aucune alerte', function () {
    $mandarine = Reglages::palette('mandarine');

    expect(Alertes::pour($mandarine, $mandarine->theme()))->toBe([]);
});

test('une palette prête qui imite un verdict ou une matière est signalée', function (string $palette, string $attendu) {
    $reglages = Reglages::palette($palette);
    $titres = array_column(Alertes::pour($reglages, $reglages->theme()), 'titre');

    expect(implode(' | ', $titres))->toContain($attendu);
})->with([
    'Forêt ≈ Juste' => ['foret', 'au vert « Juste »'],
    'Tomate ≈ Faux' => ['tomate', 'au rouge « Faux »'],
    'Lagune ≈ Physique' => ['lagune', 'Physique'],
    'Safran ≈ Histoire' => ['safran', 'Histoire-Géographie'],
]);

test('les interdits de la DA deviennent des alertes', function (string $marque, string $code) {
    expect(alertesDe($marque))->toContain($code);
})->with([
    'orange d’Orange' => ['#ff7900', 'orange'],
    'bleu roi' => ['#2648d8', 'bleu_roi'],
    'violet froid' => ['#7c3aed', 'violet_froid'],
    'gris bleuté' => ['#6b7a90', 'gris_bleute'],
    'gris terne' => ['#888888', 'terne'],
    'vert fluo criard' => ['#00ff00', 'criarde'],
]);

test('une alerte ne bloque pas : la couleur reste lisible et publiable', function () {
    $reglages = new Reglages(null, '#2648d8', '#ffc21a', 'neutre');

    expect(Lisibilite::manques($reglages->theme()))->toBe([]);
});

test('l’énergie suggérée s’accorde à la marque', function () {
    expect(Generateur::energieSuggeree('#2f8a57'))->toBe(Palettes::ENERGIE_MANDARINE[400])
        // Une marque dorée prend la mandarine (la Safran).
        ->and(Generateur::energieSuggeree('#e09a06'))->toBe(Palettes::MARQUE_MANDARINE[500])
        // Une marque presque grise garde un or adouci.
        ->and(Generateur::energieSuggeree('#777777'))->not->toBe(Palettes::ENERGIE_MANDARINE[400]);
});

test('une palette prête l’emporte sur les couleurs envoyées', function () {
    $reglages = Reglages::depuisTableau(['palette' => 'mandarine', 'marque' => '#123456', 'energie' => '#654321', 'temperature' => 'neutre', 'barre' => 'encre', 'lueurs' => 'aucune']);

    expect($reglages->marque)->toBe('#f6641b')
        ->and($reglages->temperature)->toBe('chaud')
        ->and($reglages->barre)->toBe('encre')
        ->and($reglages->theme()->marque)->toBe(Palettes::MARQUE_MANDARINE);
});

test('un thème stocké se relit même si la base a rangé ses clés autrement', function () {
    $theme = Reglages::palette('lagune', 'teintee', 'marquee')->theme();
    $tableau = json_decode(json_encode($theme->versTableau()), true);
    // MySQL range les clés d'un objet JSON par longueur puis par ordre.
    foreach (['marque', 'energie', 'clair', 'sombre', 'derives'] as $partie) {
        $tableau[$partie] = array_reverse($tableau[$partie], true);
    }

    $relu = Theme::depuisTableau($tableau);

    expect($relu->css())->toBe($theme->css())
        ->and($relu->version())->toBe($theme->version())
        ->and($relu->barre)->toBe('teintee');
});

test('les lueurs règlent les halos, et changent l’empreinte', function () {
    $douce = Palettes::mandarine();
    $aucune = $douce->habille('espace', 'aucune');

    expect($douce->css())->toContain('--lueur-halo:45%;--lueur-halo-soleil:22%;--lueur-ambiance:22%;')
        ->and($aucune->css())->toContain('--lueur-halo:0%;')
        ->and($aucune->version())->not->toBe($douce->version());
});

test('barre, lueurs et température inconnues sont refusées', function (array $arguments) {
    expect(fn () => new Reglages(...$arguments))->toThrow(InvalidArgumentException::class);
})->with([
    [[null, '#f6641b', '#ffc21a', 'tiede']],
    [[null, '#f6641b', '#ffc21a', 'chaud', 'arc-en-ciel']],
    [[null, '#f6641b', '#ffc21a', 'chaud', 'espace', 'aveuglantes']],
    [['fuchsia', '#f6641b', '#ffc21a', 'chaud']],
    [[null, 'rouge', '#ffc21a', 'chaud']],
]);
