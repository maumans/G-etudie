<?php

use App\Support\Apparence\Palettes;
use Symfony\Component\Finder\Finder;

/**
 * Le thème actif arrive dans chaque page (DESIGN.md § 2.6) : dans le HTML,
 * avant le CSS, et dans les écrans autonomes (filet de démarrage, page de
 * repli du service worker).
 */
test('la page porte les couleurs du thème actif et la barre du navigateur suit', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('<style id="theme" data-version="'.Palettes::mandarine()->version().'">:root{--color-nimba-50:#fef4f1;')
        ->toContain('<meta name="theme-color" content="#d04904">')
        ->toContain('html.dark{background-color:#110e0b}');
});

test('une autre palette change les couleurs de toute la page', function () {
    config(['apparence.palette' => 'foret']);
    $foret = Palettes::prete('foret');

    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)->toContain("--color-nimba-600:{$foret->marque[600]};")
        ->toContain("--craie-50:{$foret->clair['craie-50']};")
        ->toContain("<meta name=\"theme-color\" content=\"{$foret->marque[600]}\">")
        ->not->toContain('--color-nimba-600:#d04904;');
});

test('une palette inconnue revient à la Mandarine', function () {
    config(['apparence.palette' => 'fuchsia']);

    expect($this->get('/')->getContent())->toContain('--color-nimba-600:#d04904;');
});

test('la page de repli du service worker prend les couleurs du thème', function () {
    config(['apparence.palette' => 'tomate']);
    $tomate = Palettes::prete('tomate');

    // La page que ServiceWorkerController copie dans le script (sous
    // `npm run dev`, /sw.js sert un script de retrait, sans page de repli).
    $script = view('hors-ligne.repli')->render();

    expect($script)->toContain($tomate->marque[600])
        ->toContain($tomate->marque[400])
        ->not->toContain('#D04904');
});

/**
 * Garde : aucune couleur de marque écrite en dur dans l'interface. Une
 * couleur passe par un jeton (classe Tailwind, var(--…)), sinon un thème ne
 * la change pas. Exception, avec sa raison : les valeurs de secours de
 * l'écran de chargement, lues seulement si le CSS manque.
 */
test('l\'interface n\'écrit aucune couleur en dur', function () {
    $exceptions = [
        'lib/chargement-page.ts' => 'valeurs de secours derrière var(--…)',
    ];

    $fautifs = [];

    foreach (Finder::create()->in(resource_path('js'))->name(['*.ts', '*.tsx'])->exclude(['routes', 'actions', 'wayfinder'])->files() as $fichier) {
        $chemin = str_replace('\\', '/', $fichier->getRelativePathname());

        if (array_key_exists($chemin, $exceptions)) {
            continue;
        }

        if (preg_match_all('/#[0-9a-f]{6}\b|\brgba?\((?!255[ _,]+255[ _,]+255)/i', $fichier->getContents(), $trouves) > 0) {
            $fautifs[$chemin] = $trouves[0];
        }
    }

    expect($fautifs)->toBe([]);
});

test('le soleil couchant de la vitrine reste orange : aucun thème ne pose sa couleur', function () {
    expect(file_get_contents(resource_path('css/app.css')))->toContain('--color-couchant: #d04904;')
        ->and(file_get_contents(resource_path('js/pages/vitrine/accueil.tsx')))->toContain('className="fill-couchant"');

    foreach (Palettes::cles() as $cle) {
        expect(Palettes::prete($cle)->css())->not->toContain('--color-couchant');
    }
});
