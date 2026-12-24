<?php

use App\Enums\Role;
use App\Models\EntreeJournalAcces;
use App\Models\ThemeApparence;
use App\Models\User;
use App\Services\ApparenceService;
use App\Support\Apparence\Palettes;
use App\Support\Apparence\Reglages;
use App\Support\Apparence\ThemeActif;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;

/*
| Chantier « apparence », lot B : Console › Apparence. Le superadmin seul
| choisit, voit le site avec le brouillon, publie, revient en arrière ; la
| lisibilité est imposée ; chaque publication et restauration est
| journalisée ; un thème publié atteint toutes les pages.
*/

beforeEach(function () {
    $this->admin = User::factory()->avecRole(Role::Superadmin)->create();
});

function choixForet(array $autres = []): array
{
    return [...Reglages::palette('foret')->versTableau(), ...$autres];
}

test('l’écran s’ouvre avec la palette de la configuration et son état calculé', function () {
    $this->actingAs($this->admin)->get('/console/apparence')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('console/apparence')
            ->where('choix.palette', 'mandarine')
            ->where('etat.manques', [])
            ->where('etat.alertes', [])
            ->where('etat.variables.communes.--color-nimba-600', '#d04904')
            ->where('publie.id', null)
            ->where('publie.nom', 'Mandarine')
            ->has('palettes', 6)
            ->where('brouillon', null)
            ->where('historique', []));
});

test('l’aperçu en direct est recalculé par le serveur sur rechargement partiel', function () {
    $version = $this->actingAs($this->admin)->get('/console/apparence')->viewData('page')['version'] ?? '';

    $this->get('/console/apparence?'.http_build_query(choixForet()), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $version,
        'X-Inertia-Partial-Component' => 'console/apparence',
        'X-Inertia-Partial-Data' => 'etat',
    ])->assertOk()
        ->assertJsonPath('props.etat.reglages.palette', 'foret')
        ->assertJsonPath('props.etat.variables.communes.--color-nimba-600', Palettes::prete('foret')->marque[600])
        // Forêt : la marque verte se confond avec le « Juste » des corrections.
        ->assertJsonPath('props.etat.alertes.0.code', 'conflit')
        ->assertJsonMissingPath('props.historique');
});

test('des choix mal formés dans l’adresse ne cassent pas l’écran', function () {
    $this->actingAs($this->admin)->get('/console/apparence?marque=rouge&energie=%23ffc21a')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('choix.palette', 'mandarine'));
});

test('enregistrer, publier : le thème change toutes les pages et le journal le garde', function () {
    $this->actingAs($this->admin)->put('/console/apparence/brouillon', choixForet(['lueurs' => 'marquee', 'barre' => 'teintee']))
        ->assertRedirect();

    $brouillon = ThemeApparence::query()->sole();
    expect($brouillon->statut)->toBe(ThemeApparence::BROUILLON)
        ->and($brouillon->nom)->toBe('Forêt')
        ->and($brouillon->reglages['barre'])->toBe('teintee')
        ->and($brouillon->nuances['marque'][600])->toBe(Palettes::prete('foret')->marque[600]);

    // Le brouillon ne change rien pour personne tant qu'il n'est pas publié.
    $this->get('/')->assertSee('--color-nimba-600:#d04904;', false);

    $this->post('/console/apparence/publier')->assertRedirect();

    expect($brouillon->fresh()->statut)->toBe(ThemeApparence::PUBLIE)
        ->and($brouillon->fresh()->publie_le)->not->toBeNull();
    $foret = Palettes::prete('foret');
    auth()->logout();
    $this->get('/login')->assertOk()
        ->assertSee("--color-nimba-600:{$foret->marque[600]};", false)
        ->assertSee('--lueur-halo:65%;', false)
        ->assertSee("<meta name=\"theme-color\" content=\"{$foret->marque[600]}\">", false);
    // La page de repli du service worker suit le thème publié.
    expect(view('hors-ligne.repli')->render())->toContain($foret->marque[600]);
    // Une page déjà ouverte reçoit la feuille de la nouvelle empreinte.
    $this->get('/apparence/theme.css')->assertOk()
        ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
        ->assertSee("--color-nimba-600:{$foret->marque[600]};", false);

    $entree = EntreeJournalAcces::query()->where('action', 'apparence.publiee')->sole();
    expect($entree->auteur_id)->toBe($this->admin->id)
        ->and($entree->cible_id)->toBe($brouillon->id)
        ->and($entree->details['nom'])->toBe('Forêt');
});

test('publier sans brouillon est refusé', function () {
    $this->actingAs($this->admin)->post('/console/apparence/publier')->assertSessionHasErrors('publication');
    expect(ThemeApparence::query()->count())->toBe(0);
});

test('un thème illisible ne peut pas être publié, quel que soit le chemin', function () {
    // Un brouillon stocké dont le bouton principal porte du blanc sur du jaune pâle.
    $illisible = Palettes::mandarine()->versTableau();
    $illisible['marque'][600] = '#ffe080';
    ThemeApparence::query()->create([
        'statut' => ThemeApparence::BROUILLON,
        'nom' => 'Illisible',
        'reglages' => Reglages::palette('mandarine')->versTableau(),
        'nuances' => $illisible,
    ]);

    $this->actingAs($this->admin)->post('/console/apparence/publier')
        ->assertSessionHasErrors(['publication' => 'Ce thème ne se lit pas partout (2 règles de lisibilité non tenues, dont « Texte blanc sur un bouton principal ») : il ne peut pas être publié.']);

    expect(ThemeApparence::query()->where('statut', ThemeApparence::PUBLIE)->count())->toBe(0)
        ->and(EntreeJournalAcces::query()->where('action', 'apparence.publiee')->count())->toBe(0);
});

test('l’historique garde l’ancien thème et le remet en ligne en un clic', function () {
    $service = app(ApparenceService::class);
    $service->enregistrerBrouillon($this->admin, Reglages::palette('lagune'));
    $lagune = $service->publier($this->admin);
    $service->enregistrerBrouillon($this->admin, Reglages::palette('cacao'));
    $cacao = $service->publier($this->admin);

    expect($lagune->fresh()->statut)->toBe(ThemeApparence::ARCHIVE);
    $this->actingAs($this->admin)->get('/console/apparence')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('publie.nom', 'Cacao')
            ->has('historique', 1)
            ->where('historique.0.nom', 'Lagune'));

    $this->post("/console/apparence/historique/{$lagune->id}/restaurer")->assertRedirect();

    expect($lagune->fresh()->statut)->toBe(ThemeApparence::PUBLIE)
        ->and($cacao->fresh()->statut)->toBe(ThemeApparence::ARCHIVE)
        ->and(ThemeActif::courant()->marque[600])->toBe(Palettes::prete('lagune')->marque[600])
        ->and(EntreeJournalAcces::query()->where('action', 'apparence.restauree')->where('cible_id', $lagune->id)->count())->toBe(1);

    // Le thème en ligne ne se « restaure » pas.
    $this->post("/console/apparence/historique/{$lagune->id}/restaurer")->assertSessionHasErrors('publication');
});

test('le thème publié est gardé en cache et le cache est vidé à la publication', function () {
    $service = app(ApparenceService::class);
    $service->enregistrerBrouillon($this->admin, Reglages::palette('safran'));
    $service->publier($this->admin);

    expect(Cache::has(ThemeActif::CLE_CACHE))->toBeFalse();
    expect(ThemeActif::publie()?->nom)->toBe('Safran')
        ->and(Cache::get(ThemeActif::CLE_CACHE)['nom'])->toBe('Safran');

    $service->enregistrerBrouillon($this->admin, Reglages::palette('tomate'));
    $service->publier($this->admin);

    expect(Cache::has(ThemeActif::CLE_CACHE))->toBeFalse()
        ->and(ThemeActif::publie()?->nom)->toBe('Tomate');
});

test('« voir le site avec ce brouillon » : seul cet administrateur le voit, et rien n’est gardé', function () {
    $this->actingAs($this->admin)->put('/console/apparence/brouillon', choixForet());
    $foret = Palettes::prete('foret');

    $this->post('/console/apparence/apercu')->assertRedirect(url('/'));
    // Depuis l'écran (visite Inertia) : chargement complet de la vitrine.
    $this->post('/console/apparence/apercu', [], ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', url('/'));

    $this->get('/')
        ->assertSee("--color-nimba-600:{$foret->marque[600]};", false)
        ->assertSee('id="apercu-theme"', false)
        ->assertHeader('Cache-Control', 'no-store, private');
    // La copie hors ligne (page de repli) ne prend jamais le brouillon.
    expect(view('hors-ligne.repli')->render())->not->toContain($foret->marque[600]);

    $this->delete('/console/apparence/apercu')->assertRedirect('/console/apparence');
    $this->get('/')->assertSee('--color-nimba-600:#d04904;', false)->assertDontSee('id="apercu-theme"', false);

    // Un autre administrateur (une autre session) voit le thème publié.
    $this->post('/console/apparence/apercu');
    $this->flushSession();
    $autre = User::factory()->avecRole(Role::Superadmin)->create();
    $this->actingAs($autre)->get('/')->assertSee('--color-nimba-600:#d04904;', false)->assertDontSee('id="apercu-theme"', false);
});

test('un compte qui perd la permission ne voit plus le brouillon', function () {
    $this->actingAs($this->admin)->put('/console/apparence/brouillon', choixForet());
    $this->post('/console/apparence/apercu');
    $this->admin->syncRoles([Role::AdminContenu->value]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($this->admin->fresh())->get('/')->assertSee('--color-nimba-600:#d04904;', false);
});

test('seul le superadmin entre dans Console › Apparence', function (Role $role) {
    $compte = User::factory()->avecRole($role)->create();

    $this->actingAs($compte)->get('/console/apparence')->assertForbidden();
    $this->actingAs($compte)->put('/console/apparence/brouillon', choixForet())->assertForbidden();
    $this->actingAs($compte)->post('/console/apparence/publier')->assertForbidden();
    expect(ThemeApparence::query()->count())->toBe(0);
})->with([Role::Eleve, Role::Parent, Role::Enseignant, Role::Redacteur, Role::AdminContenu, Role::GestionnaireEtablissement]);

test('un visiteur est renvoyé à la connexion', function () {
    $this->get('/console/apparence')->assertRedirect(route('login'));
    $this->post('/console/apparence/publier')->assertRedirect(route('login'));
});

test('un thème inconnu de l’historique répond 404', function () {
    $this->actingAs($this->admin)->post('/console/apparence/historique/999/restaurer')->assertNotFound();
});

test('les choix sont validés', function () {
    $this->actingAs($this->admin)->put('/console/apparence/brouillon', [
        'palette' => 'fuchsia', 'marque' => 'rouge', 'energie' => '#ffc21a',
        'temperature' => 'tiede', 'barre' => 'arc-en-ciel', 'lueurs' => 'aveuglantes',
    ])->assertSessionHasErrors(['palette', 'marque', 'temperature', 'barre', 'lueurs']);

    expect(ThemeApparence::query()->count())->toBe(0);
});

test('une couleur libre passe par le générateur et garde ses choix', function () {
    $this->actingAs($this->admin)->put('/console/apparence/brouillon', [
        'palette' => null, 'marque' => '#C0392B', 'energie' => '#ffc21a',
        'temperature' => 'marque', 'barre' => 'encre', 'lueurs' => 'aucune',
    ])->assertRedirect();

    $brouillon = ThemeApparence::query()->sole();
    expect($brouillon->nom)->toBe('Personnalisé')
        ->and($brouillon->reglages['marque'])->toBe('#c0392b')
        ->and($brouillon->reglages['palette'])->toBeNull()
        ->and($brouillon->theme()->lueurs)->toBe('aucune');
});

test('base indisponible : l’application garde la palette de la configuration', function () {
    expect(fn () => app(ApparenceService::class)->publier($this->admin))->toThrow(ValidationException::class);

    Schema::drop('themes_apparence');
    ThemeActif::oublier();

    $this->get('/login')->assertOk()->assertSee('--color-nimba-600:#d04904;', false);
});

test('les props partagées portent l’empreinte et le style de barre', function () {
    app(ApparenceService::class)->enregistrerBrouillon($this->admin, Reglages::palette('mandarine', 'teintee'));
    app(ApparenceService::class)->publier($this->admin);

    $this->actingAs($this->admin)->get('/console')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('apparence.barre', 'teintee')
            ->where('apparence.apercu', false)
            ->where('apparence.version', ThemeActif::courant()->version()));
});
