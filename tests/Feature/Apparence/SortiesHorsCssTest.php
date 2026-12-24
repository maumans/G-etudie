<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\ApparenceService;
use App\Services\IconesService;
use App\Services\ImagePartageService;
use App\Services\Plateforme\RapportImpact;
use App\Support\Apparence\Couleur;
use App\Support\Apparence\Dessins;
use App\Support\Apparence\Monogramme;
use App\Support\Apparence\Palettes;
use App\Support\Apparence\Reglages;
use App\Support\Apparence\ThemeActif;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

/*
| Chantier « apparence », lot C : ce qui n'est pas du CSS suit le thème
| publié — manifeste, icônes, favicon, images de partage, rapport PDF, QR,
| dessins de la vitrine. Jamais un brouillon, sauf les dessins, pour le seul
| administrateur qui regarde le site avec lui.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->avecRole(Role::Superadmin)->create();
    $this->foret = Palettes::prete('foret');
});

function publierPalette(User $admin, string $cle, string $barre = 'espace'): void
{
    $service = app(ApparenceService::class);
    $service->enregistrerBrouillon($admin, Reglages::palette($cle, $barre));
    $service->publier($admin);
}

/** La couleur d'un point d'un PNG, « #rrggbb », et sa transparence (0 opaque … 127). */
function pointPng(string $png, int $x, int $y): array
{
    $image = imagecreatefromstring($png);
    $c = imagecolorsforindex($image, imagecolorat($image, $x, $y));

    return [sprintf('#%02x%02x%02x', $c['red'], $c['green'], $c['blue']), $c['alpha']];
}

function memeCouleur(string $a, string $b): bool
{
    return Couleur::hex($a)->ecart(Couleur::hex($b)) < 0.02;
}

test('le manifeste prend les couleurs du thème publié, et garde l’identité de l’application', function () {
    $avant = $this->get('/manifest.webmanifest')->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('theme_color', '#d04904')
        ->assertJsonPath('background_color', '#fcf7f4')
        ->assertCookieMissing(config('session.cookie'))
        ->json();

    publierPalette($this->admin, 'foret');

    $apres = $this->get('/manifest.webmanifest')->assertOk()
        ->assertJsonPath('theme_color', $this->foret->marque[600])
        ->assertJsonPath('background_color', $this->foret->clair['craie-50'])
        ->assertJsonPath('id', '/eleve')
        ->json();

    // Android ne reprend une icône que si son adresse change.
    expect($apres['icons'][0]['src'])->not->toBe($avant['icons'][0]['src'])
        ->and($apres['description'])->toContain('sujets corrigés');
});

test('chaque icône est aux bonnes dimensions et aux couleurs du thème publié', function (string $nom, int $taille, bool $coinVide) {
    publierPalette($this->admin, 'foret');
    $adresse = in_array($nom, ['favicon.ico', 'apple-touch-icon.png'], true) ? "/{$nom}" : "/icones/{$nom}";

    $contenu = $this->get($adresse)->assertOk()->getContent();

    if (str_ends_with($nom, '.ico')) {
        expect(substr($contenu, 0, 6))->toBe(pack('vvv', 0, 1, 1));
        $contenu = substr($contenu, 22);
    }

    [$largeur, $hauteur] = getimagesizefromstring($contenu);
    // À mi-hauteur, au bord : le milieu du dégradé côté gauche, sans la lettre.
    [$bas] = pointPng($contenu, $taille - 2, (int) ($taille * 0.7));
    $verts = array_map(hexdec(...), str_split(substr($bas, 1), 2));

    expect([$largeur, $hauteur])->toBe([$taille, $taille])
        ->and(pointPng($contenu, 0, 0)[1] > 100)->toBe($coinVide)
        ->and($verts[1])->toBeGreaterThan($verts[0]) // vert, plus mandarine
        ->and($verts[1])->toBeGreaterThan($verts[2])
        ->and(strlen($contenu))->toBeLessThan(40 * 1024);
})->with([
    ['icone-192.png', 192, true],
    ['icone-512.png', 512, true],
    ['icone-masquable-512.png', 512, false],
    ['apple-touch-icon.png', 180, false],
    ['favicon.ico', 32, true],
]);

test('la lettre est blanche et l’apostrophe à l’encre', function () {
    $png = app(IconesService::class)->contenu('icone-512.png');
    $point = fn (float $x, float $y) => pointPng($png, (int) ($x * 12.8), (int) ($y * 12.8))[0];

    expect($point(13, 20))->toBe('#ffffff')
        ->and(memeCouleur($point(30.3, 13.5), Palettes::mandarine()->derives['encre']))->toBeTrue();
});

test('une icône est gardée sur le disque, et la publication prépare les nouvelles puis retire les anciennes', function () {
    $this->get('/icones/icone-192.png')->assertOk();
    $ancien = 'icones/'.Monogramme::empreinte(Palettes::mandarine());
    Storage::disk('local')->assertExists("{$ancien}/icone-192.png");

    // La porte réelle : le bouton « Publier » de la console (travail différé après la réponse).
    app(ApparenceService::class)->enregistrerBrouillon($this->admin, Reglages::palette('foret'));
    $this->actingAs($this->admin)->post('/console/apparence/publier')->assertRedirect();

    $nouveau = 'icones/'.Monogramme::empreinte($this->foret);
    expect(Storage::disk('local')->directories('icones'))->toBe([$nouveau])
        ->and(collect(Storage::disk('local')->files($nouveau))->map(basename(...))->sort()->values()->all())
        ->toBe(collect(array_keys(IconesService::ICONES))->sort()->values()->all());
});

test('une icône qui ne peut pas être gardée est servie quand même', function () {
    // Un fichier à la place du dossier : toute écriture échoue.
    Storage::disk('local')->put('icones', 'bloqué');

    expect(getimagesizefromstring($this->get('/icones/icone-192.png')->assertOk()->getContent())[0])->toBe(192);
});

test('changer seulement la barre ne change pas l’icône d’une application installée', function () {
    publierPalette($this->admin, 'foret');
    $avant = $this->get('/manifest.webmanifest')->json('icons');

    publierPalette($this->admin, 'foret', 'encre');

    expect($this->get('/manifest.webmanifest')->json('icons'))->toBe($avant);
});

test('l’adresse avec la bonne empreinte se garde un an, une autre un jour ; un nom inconnu est introuvable', function () {
    $v = Monogramme::empreinte(ThemeActif::pourTous());

    expect($this->get("/icones/icone-192.png?v={$v}")->headers->get('Cache-Control'))->toContain('max-age=31536000')
        ->and($this->get('/icones/icone-192.png?v=vieille')->headers->get('Cache-Control'))->toContain('max-age=86400');
    $this->get('/icones/inconnue.png')->assertNotFound();
    $this->get('/icones/..%2F..%2F.env')->assertNotFound();
});

test('le favicon et les liens de la page suivent le thème publié', function () {
    publierPalette($this->admin, 'foret');
    $v = Monogramme::empreinte($this->foret);

    $this->get('/favicon.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml')
        ->assertSee($this->foret->marque[600], false)
        ->assertSee($this->foret->derives['logo-debut'], false);
    $this->get('/login')
        ->assertSee("/favicon.svg?v={$v}", false)
        ->assertSee("/apple-touch-icon.png?v={$v}", false);
    $this->get('/apparence/theme.css')->assertHeader('X-Icones-Version', $v);
});

test('aucun fichier de public/ ne cache une route du lot C', function () {
    foreach (['manifest.webmanifest', 'favicon.ico', 'favicon.svg', 'apple-touch-icon.png', 'icones', 'partage', 'apparence'] as $chemin) {
        expect(file_exists(public_path($chemin)))->toBeFalse($chemin);
    }
});

test('l’image de partage est redessinée aux couleurs du thème publié, à une nouvelle adresse', function () {
    $service = app(ImagePartageService::class);
    $avant = ImagePartageService::empreinte();
    $mandarine = file_get_contents($service->generale());

    publierPalette($this->admin, 'lagune');
    $lagune = Palettes::prete('lagune');
    $apres = file_get_contents($service->generale());

    // Le trait sous le nom, plein, à la couleur vive de la marque.
    expect(memeCouleur(pointPng($mandarine, 100, 143)[0], Palettes::mandarine()->marque[500]))->toBeTrue()
        ->and(memeCouleur(pointPng($apres, 100, 143)[0], $lagune->marque[500]))->toBeTrue()
        ->and(memeCouleur(pointPng($apres, 10, 620)[0], $lagune->derives['encre']))->toBeTrue()
        ->and(ImagePartageService::empreinte())->not->toBe($avant)
        ->and(Storage::disk('local')->files('partage'))->toHaveCount(1);

    $this->get('/')->assertSee('/partage/n-karamogo.png?v='.ImagePartageService::empreinte(), false);
});

test('le rapport d’impact prend les couleurs du thème publié', function () {
    publierPalette($this->admin, 'lagune');
    $lagune = Palettes::prete('lagune');

    $courbe = base64_decode(substr(RapportImpact::courbe([
        ['semaine' => '2026-11-02', 'assidus' => 30.0, 'autres' => 28.0],
        ['semaine' => '2026-11-09', 'assidus' => 40.0, 'autres' => 30.0],
    ], ThemeActif::pourTous()), strlen('data:image/svg+xml;base64,')));

    expect($courbe)->toContain($lagune->marque[500])->toContain($lagune->clair['border'])
        // La feuille n'écrit plus aucune couleur : elle les lit du thème.
        ->and(file_get_contents(resource_path('views/rapports/impact.blade.php')))->not->toMatch('/#[0-9a-f]{6}\b/i')
        ->and(file_get_contents(app_path('Services/Plateforme/RapportImpact.php')))->not->toMatch('/#[0-9a-f]{6}\b/i');

    $this->actingAs($this->admin)->get('/console/impact/rapport?semaines=8')->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('le QR de la double authentification est à l’encre du thème publié, toujours lisible sur blanc', function () {
    publierPalette($this->admin, 'lagune');
    app(EnableTwoFactorAuthentication::class)($this->admin);

    $svg = $this->actingAs($this->admin->fresh())->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('compte.securite.edit'))->assertOk()
        ->viewData('page')['props']['configuration']['qrSvg'];

    expect($svg)->toContain(Palettes::prete('lagune')->derives['encre'])->toContain('#ffffff');

    foreach (Palettes::cles() as $cle) {
        expect(Couleur::hex(Palettes::prete($cle)->derives['encre'])->contraste(Couleur::hex('#ffffff')))->toBeGreaterThan(12.0);
    }
});

test('en Mandarine, chaque dessin sort tel quel ; dans une autre palette, il change sans perdre ses couleurs fixes', function (string $nom) {
    $origine = file_get_contents(public_path(Dessins::DOSSIER."/{$nom}.svg"));
    $foret = Dessins::svg($nom, $this->foret);

    expect(strtolower(Dessins::svg($nom, Palettes::mandarine())))->toBe(strtolower($origine))
        ->and(strtolower($foret))->not->toBe(strtolower($origine))
        ->and(simplexml_load_string($foret))->not->toBeFalse();

    // Chaque couleur déclarée fixe est vraiment dans le dessin, et y reste.
    foreach (Dessins::FIXES[$nom] as $fixe) {
        expect(strtolower($origine))->toContain($fixe)
            ->and(strtolower($foret))->toContain($fixe);
    }
})->with(array_keys(Dessins::FIXES));

test('une couleur transposée garde sa luminosité', function () {
    preg_match_all('/#[0-9a-f]{6}\b/i', file_get_contents(public_path(Dessins::DOSSIER.'/heros.svg')), $avant);
    preg_match_all('/#[0-9a-f]{6}\b/i', Dessins::svg('heros', Palettes::prete('lagune')), $apres);

    foreach ($avant[0] as $i => $couleur) {
        expect(abs(Couleur::hex($couleur)->versOklch()[0] - Couleur::hex($apres[0][$i])->versOklch()[0]))->toBeLessThan(0.01);
    }
});

test('la vitrine annonce les dessins du thème publié ; une adresse inconnue est introuvable', function () {
    publierPalette($this->admin, 'foret');
    $adresse = Dessins::adresse('cee', $this->foret);

    $this->get('/')->assertInertia(fn ($page) => $page->where('illustrations.cee', $adresse));
    expect($this->get($adresse)->assertOk()->headers->get('Cache-Control'))->toContain('immutable');
    $this->get('/apparence/dessins/inconnu.svg')->assertNotFound();
});

test('un brouillon ne sort jamais, sauf les dessins, pour son seul administrateur et sans être gardés', function () {
    app(ApparenceService::class)->enregistrerBrouillon($this->admin, Reglages::palette('foret'));
    $adresse = Dessins::adresse('cee', $this->foret);
    $couleur = $this->foret->marque[600];

    $this->actingAs($this->admin)->withSession([ThemeActif::CLE_APERCU => true]);

    $this->get('/')
        ->assertInertia(fn ($page) => $page->where('illustrations.cee', $adresse))
        ->assertSee('/favicon.svg?v='.Monogramme::empreinte(Palettes::mandarine()), false);
    $dessin = $this->get($adresse)->assertOk();
    expect($dessin->getContent())->toBe(Dessins::svg('cee', $this->foret))
        ->and($dessin->headers->get('Cache-Control'))->toContain('no-store');

    $this->get('/manifest.webmanifest')->assertJsonPath('theme_color', '#d04904');
    $this->get('/favicon.svg')->assertDontSee($couleur, false);
    expect(ImagePartageService::empreinte())->toBe((function () {
        ThemeActif::oublier();

        return ImagePartageService::empreinte();
    })());

    // Un visiteur qui aurait cette adresse voit le thème publié, sans le garder.
    $this->flushSession();
    auth()->logout();
    $visiteur = $this->get($adresse)->assertOk();
    expect(strtolower($visiteur->getContent()))->toBe(strtolower(Dessins::svg('cee', Palettes::mandarine())))
        ->and($visiteur->headers->get('Cache-Control'))->toContain('no-cache');
});
