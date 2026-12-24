<?php

use App\Support\Apparence\Dessins;
use App\Support\Apparence\Palettes;
use App\Support\ImagesVitrine;
use Inertia\Testing\AssertableInertia as Assert;

test('sans photo déposée, la vitrine n\'en annonce aucune', function () {
    config(['vitrine.photo_heros' => 'images/vitrine/absente.webp']);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vitrine/accueil')
            ->where('photoHeros', null));
});

test('une photo déposée dans public/ est livrée à la vitrine, sans petite version', function () {
    // heros-560.webp existe toujours dans public/ : il tient lieu de photo.
    config(['vitrine.photo_heros' => 'images/vitrine/heros-560.webp']);

    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('photoHeros.src', asset('images/vitrine/heros-560.webp'))
            ->where('photoHeros.srcset', null));
});

test('la photo du héros livrée : dimensions réelles et petite version pour les téléphones', function () {
    // La photo du dépôt (public/images/vitrine/heros.webp et heros-560.webp).
    config(['vitrine.photo_heros' => 'images/vitrine/heros.webp']);
    [$largeur, $hauteur] = getimagesize(public_path('images/vitrine/heros.webp'));

    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('photoHeros.src', asset('images/vitrine/heros.webp'))
            ->where('photoHeros.largeur', $largeur)
            ->where('photoHeros.hauteur', $hauteur)
            ->where('photoHeros.srcset', asset('images/vitrine/heros-560.webp').' 560w, '.asset('images/vitrine/heros.webp').' '.$largeur.'w'));

    // Assez légère pour la vitrine (premier écran, données chères).
    expect(filesize(public_path('images/vitrine/heros.webp')))->toBeLessThan(150 * 1024)
        ->and(filesize(public_path('images/vitrine/heros-560.webp')))->toBeLessThan(60 * 1024);
});

test('un chemin vide ou un dossier ne passe pas pour une photo', function (string $chemin) {
    config(['vitrine.photo_heros' => $chemin]);

    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('photoHeros', null));
})->with(['', 'images']);

test('chaque emplacement reçoit son illustration par défaut', function () {
    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('illustrations.heros', Dessins::adresse('heros', Palettes::mandarine()))
            ->where('illustrations.cee', Dessins::adresse('cee', Palettes::mandarine()))
            ->where('illustrations.bepc', Dessins::adresse('bepc', Palettes::mandarine()))
            ->where('illustrations.bac', Dessins::adresse('bac', Palettes::mandarine()))
            ->where('illustrations.soir', Dessins::adresse('soir', Palettes::mandarine())));

    foreach (ImagesVitrine::EMPLACEMENTS as $emplacement) {
        expect(public_path("images/vitrine/defaut/{$emplacement}.svg"))->toBeFile();
    }
});

test('une illustration remplacée est livrée à sa place', function () {
    config(['vitrine.illustrations.bac' => 'images/vitrine/heros-560.webp']);

    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('illustrations.bac', asset('images/vitrine/heros-560.webp'))
            ->where('illustrations.cee', Dessins::adresse('cee', Palettes::mandarine())));
});

test('une illustration introuvable retombe sur le dessin par défaut', function (?string $chemin) {
    config(['vitrine.illustrations.heros' => $chemin]);

    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('illustrations.heros', Dessins::adresse('heros', Palettes::mandarine())));
})->with(['images/vitrine/absente.webp', '', 'images', null]);
