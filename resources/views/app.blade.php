<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{--
            Couleurs du thème actif (DESIGN.md § 2.6, App\Support\Apparence) :
            dans le HTML, avant le CSS, pour qu'aucune page ne s'affiche un
            instant dans d'autres couleurs. Hors couche CSS : elles l'emportent
            sur les valeurs par défaut de app.css. Puis le fond du canevas, qui
            vaut avant que le CSS soit chargé. `data-version` : l'empreinte que
            compare resources/js/lib/theme-diffuse.ts quand un thème est publié.
        --}}
        @php($theme = \App\Support\Apparence\ThemeActif::courant())
        <style id="theme" data-version="{{ $theme->version() }}">{!! $theme->feuille() !!}</style>

        <meta name="theme-color" content="{{ $theme->principale() }}">

        {{-- Icônes du thème **publié**, jamais du brouillon : le navigateur et le téléphone les gardent (lot C). --}}
        @php($icones = \App\Support\Apparence\Monogramme::empreinte(\App\Support\Apparence\ThemeActif::apercuActif() ? \App\Support\Apparence\ThemeActif::pourTous() : $theme))
        <link rel="icon" href="/favicon.ico?v={{ $icones }}" sizes="any">
        <link rel="icon" href="/favicon.svg?v={{ $icones }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png?v={{ $icones }}">
        <link rel="manifest" href="/manifest.webmanifest">

        {{--
            L'illustration du héros (le plus grand élément de la vitrine) avant
            les scripts : placée après, elle attend derrière une quarantaine de
            fichiers JavaScript sur un réseau lent (lot 8, Lighthouse).
        --}}
        @php($seo ??= null)
        @foreach ($seo['precharger'] ?? [] as $image)
            <link rel="preload" as="image" href="{{ $image['href'] }}"@if ($image['srcset']) imagesrcset="{{ $image['srcset'] }}" imagesizes="{{ $image['tailles'] }}"@endif fetchpriority="high">
        @endforeach

        @if (\App\Ssr\ScriptsDifferes::actifs($page['component']))
            {{--
                Page construite par le serveur (lot 8, App\Ssr\ScriptsDifferes) :
                ses scripts partent une fois la page chargée et affichée. Le
                filet de démarrage compte ses 12 secondes à partir de là.
            --}}
            @vite('resources/css/app.css')
            {{--
                Les balises en chaîne JSON, pas dans un <template> : le
                lecteur anticipé de Chrome lit le HTML d'un <template> et
                téléchargerait tout de suite les scripts.
            --}}
            <script id="scripts-differes">
                (function () {
                    var balises = @json(\App\Ssr\ScriptsDifferes::balises($page['component']));

                    function lancer() {
                        var modele = document.createElement('template');
                        modele.innerHTML = balises;
                        modele.content.querySelectorAll('link, script').forEach(function (source) {
                            var copie = document.createElement(source.tagName);
                            for (var i = 0; i < source.attributes.length; i++) {
                                copie.setAttribute(source.attributes[i].name, source.attributes[i].value);
                            }
                            document.head.appendChild(copie);
                        });
                    }
                    // Après le chargement **et** une image peinte : le second
                    // requestAnimationFrame ne tire qu'une fois la page affichée.
                    addEventListener('load', function () {
                        requestAnimationFrame(function () { requestAnimationFrame(lancer); });
                    }, { once: true });
                })();
            </script>
        @else
            @viteReactRefresh
            @vite(\App\Support\Habillages::fichiersVite($page['component']))
        @endif
        {{--
            Référencement et partage (lot 8, App\Support\Seo) : dans le HTML du
            serveur, parce que WhatsApp et les moteurs lisent les liens sans
            exécuter le JavaScript.
        --}}
        <meta name="description" content="{{ $seo['description'] ?? \App\Support\Seo::DESCRIPTION }}">
        @if ($seo)
            <meta name="robots" content="{{ $seo['robots'] }}">
            <link rel="canonical" href="{{ $seo['canonique'] }}">
            <meta property="og:site_name" content="{{ config('app.name') }}">
            <meta property="og:locale" content="fr_FR">
            <meta property="og:type" content="{{ $seo['type'] }}">
            <meta property="og:title" content="{{ $seo['titre_partage'] }}">
            <meta property="og:description" content="{{ $seo['description'] }}">
            <meta property="og:url" content="{{ $seo['canonique'] }}">
            <meta property="og:image" content="{{ $seo['image'] }}">
            <meta property="og:image:type" content="image/png">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
            <meta property="og:image:alt" content="{{ $seo['titre_partage'] }}">
            <meta name="twitter:card" content="summary_large_image">
            @foreach ($seo['json_ld'] as $donnees)
                <script type="application/ld+json">{!! json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
            @endforeach
        @endif
        <x-inertia::head>
            <title>{{ $seo['titre'] ?? config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />

        @if (\App\Support\Apparence\ThemeActif::apercuActif())
            {{--
                Console › Apparence, « voir le site avec ce brouillon » : seul
                cet administrateur voit ces couleurs. Hors de l'application
                React, pour paraître sur toutes les pages (vitrine comprise).
            --}}
            <div id="apercu-theme" role="status" style="position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:2147483646;display:flex;align-items:center;gap:12px;max-width:calc(100vw - 24px);padding:8px 8px 8px 16px;border-radius:12px;background:var(--color-encre);color:#fff;font:500 14px/1.3 'Bricolage Grotesque Variable',system-ui,sans-serif;box-shadow:0 12px 32px -8px color-mix(in srgb,var(--ombre) 45%,transparent)">
                <span>Aperçu du brouillon — toi seul le vois</span>
                <a href="{{ route('console.apparence.index') }}" style="color:var(--color-nimba-300);text-decoration:underline;white-space:nowrap">Retour</a>
                <form method="POST" action="{{ route('console.apparence.apercu.fermer') }}" style="margin:0">
                    @csrf
                    @method('DELETE')
                    <button type="submit" style="min-height:36px;padding:0 12px;border:0;border-radius:10px;background:var(--color-nimba-600);color:#fff;font:inherit;cursor:pointer;white-space:nowrap">Quitter l’aperçu</button>
                </form>
            </div>
        @endif

        {{--
            Filet de démarrage (HORS_LIGNE.md A.3.3, défaut 2) : le document est
            arrivé mais pas le code de l'application (coupure juste après un
            déploiement). Rien de l'application ne tourne : ce filet vit donc ici,
            en HTML et script en ligne, sans dépendance. Caché par un style en
            ligne, pas par `hidden` : son propre display:flex l'emporterait.
            Couleurs : les variables du thème, posées plus haut dans ce HTML
            (elles basculent seules en sombre avec la classe .dark).
        --}}
        <div id="filet-demarrage" role="alert" style="display:none;position:fixed;inset:0;z-index:2147483647;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:24px;text-align:center;font:15px/1.5 system-ui,-apple-system,'Segoe UI',sans-serif;background:var(--craie-50);color:var(--ink-900)">
            <p style="margin:0;font-size:20px;font-weight:600;max-width:26rem">Tes réponses déjà faites sont gardées sur ce téléphone.</p>
            <p style="margin:0;max-width:26rem;color:var(--ink-600)">La nouvelle version arrive dès que le réseau revient : la page se rechargera toute seule.</p>
            <button type="button" onclick="location.reload()" style="min-height:44px;padding:0 18px;border:0;border-radius:10px;background:var(--color-nimba-600);color:#fff;font:inherit;font-weight:500;cursor:pointer">Recharger</button>
        </div>
        <script>
            (function () {
                var filet = document.getElementById('filet-demarrage');
                var prefixe = location.origin + '/build/';
                var ouvert = false;

                function ouvrir() {
                    if (ouvert || window.__nkaramogoPret) {
                        return;
                    }
                    ouvert = true;
                    filet.style.display = 'flex';
                    window.addEventListener('online', function () { location.reload(); });
                }

                // Phase de capture : une erreur de chargement ne remonte pas.
                // Seuls les fichiers du build comptent (hors ligne, une police
                // ou une ressource tierce échoue sans que l'application soit
                // en cause).
                window.addEventListener('error', function (evenement) {
                    var cible = evenement.target;
                    var adresse = cible && (cible.src || cible.href);
                    if (typeof adresse === 'string' && adresse.indexOf(prefixe) === 0) {
                        setTimeout(ouvrir, 1500);
                    }
                }, true);

                // Scripts différés (vitrine construite par le serveur) : ils ne
                // partent qu'au chargement de la page, le délai aussi.
                if (document.getElementById('scripts-differes')) {
                    addEventListener('load', function () { setTimeout(ouvrir, 12000); }, { once: true });
                } else {
                    setTimeout(ouvrir, 12000);
                }
            })();
        </script>
    </body>
</html>
