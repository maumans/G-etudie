# HORS_LIGNE.md — Le mode hors ligne de N'karamögö

> **Partie A** : la spécification — ce qu'on construit, comment, et pourquoi.
> **Partie B** : le suivi d'exécution — ce qui est fait, où ça vit, avec quelle
> preuve. Tenue à jour par Claude Code à la fin de chaque lot.
>
> Convention : `[ ]` à faire · `[~]` en cours · `[x]` fait **et** vérifié (test
> ou exécution). Une case cochée par optimisme rend ce fichier inutile.

---

# PARTIE A — SPÉCIFICATION

## A.1 La règle d'or

> **Un élève qui a téléchargé sa matière peut réviser une soirée entière sans
> réseau, et rien de ce qu'il a fait ne se perd.**

Concrètement :
- une réponse donnée sans réseau compte ; elle part toute seule au retour du
  réseau, **une seule fois** ;
- un examen blanc commencé sans réseau se termine sans réseau, et sa note arrive
  au serveur plus tard ;
- une coupure de courant, une batterie vide, un onglet fermé ou un téléphone
  redémarré **ne font rien perdre** ;
- l'élève ne paie pas deux fois en données le même contenu ;
- l'application ne montre **jamais un écran blanc** et ne laisse **jamais un clic
  sans réponse**.

Deux enjeux, donc : **ne pas perdre une réponse**, et **avoir le contenu sur le
téléphone avant la coupure**.

## A.2 Trois niveaux d'écrans

### Niveau A — on agit hors ligne (file d'opérations)

| Geste | Type d'opération |
|---|---|
| Répondre à une question (indices utilisés compris) | `tentative.enregistrer` |
| Auto-évaluer une question ouverte | `tentative.auto_evaluer` |
| Terminer une séance | `seance.terminer` |
| Terminer un examen blanc (sauvegarde locale continue pendant le passage) | `examen_blanc.terminer` |
| Marquer une leçon « comprise / à revoir », position de lecture | `lecon.progression` |
| Signaler une erreur dans un contenu | `signalement.creer` |
| Réglages d'affichage (thème, taille du texte, mode données) | **local seulement**, jamais synchronisés |

### Niveau B — on consulte hors ligne

| Écran | Source hors ligne |
|---|---|
| Leçons, fiches de révision, exercices, annales, corrigés | **packs** téléchargés (A.5) |
| Accueil (jauge, compte à rebours, séance du jour, trace) | dernière réponse du serveur + gestes en attente (A.10) |
| Progression par matière / notion, historique des examens blancs | copie datée de l'écran (A.3.8) |
| Profil, téléchargements | local |

### Niveau C — en ligne seulement

Inscription, connexion, récupération du mot de passe · paiement, abonnement,
code d'accès · tuteur IA · classements · téléchargement et mise à jour des packs
· liaison parent · changement de mot de passe ou de numéro · groupes et devoirs ·
back-office contenu · console plateforme.

Hors ligne, un lien vers un écran C ouvre un **dialogue** « Cet écran demande une
connexion » et laisse l'élève où il est (A.3.7).

---

## A.3 Le socle technique (lot HL0)

Tout ce qui suit est construit au lot 0, **avant** le premier geste élève, et
réutilisé par tous les lots suivants. Il est décrit ici en entier : c'est la
seule source à suivre.

### A.3.1 Le service worker

**Où il vit.** Le script source est `resources/service-worker/sw.js`. Il est
servi à **`/sw.js`** par un contrôleur Laravel (`ServiceWorkerController`), sur
une route publique (il doit pouvoir s'installer même session expirée ; il ne
contient aucune donnée), avec :
`Content-Type: application/javascript`, `Service-Worker-Allowed: /`,
`Cache-Control: no-cache`.

**Pourquoi pas `vite-plugin-pwa` ni Workbox.** Laravel construit dans
`public/build/` : un service worker émis là ne contrôlerait que `/build/*`, donc
aucune page, et forcer sa sortie à la racine se bat contre
`laravel-vite-plugin`. Un script maison d'environ 300 lignes, lisible d'un bloc,
est préférable pour du code qui s'interpose entre l'application et le réseau.

**Ce que le contrôleur injecte** en tête du script, au moment de le servir :
- `VERSION` : empreinte de `public/build/manifest.json` ;
- `PRECACHE` : la liste de **tous** les fichiers du manifeste Vite, plus les
  polices et les fichiers KaTeX ;
- `PAGES` : la liste blanche des écrans gardés (`config('hors_ligne.pages')`) ;
- `REPLI` : le HTML de la page de repli autonome (A.3.7).

**En développement** (fichier `public/hot` présent) : le contrôleur sert un script
qui **se désinstalle** et vide ses caches. ⚠ Un `public/hot` resté après un
`npm run dev` arrêté fait croire au contrôleur qu'on est en développement :
le vérifier avant toute vérification de build.

**Les caches** :

| Cache | Stratégie | Contenu |
|---|---|---|
| `build-<VERSION>` | précache à l'installation, puis cache d'abord | tous les fichiers du build. **Les trois dernières versions sont gardées** : un onglet ouvert avant un déploiement redemande d'anciens fragments, qui doivent rester servis |
| `pages-u<id utilisateur>` | réseau d'abord (délai 6 s), puis copie | les écrans de la liste blanche, **par utilisateur** ; vidé à la déconnexion |
| `medias-<pack>` | cache d'abord | images et figures des packs, partagées entre les profils du téléphone |
| `polices` | cache d'abord | polices auto-hébergées, KaTeX |

**Les requêtes** :
- **Jamais** mises en cache : toute requête autre que GET, `/sync/*`, `/api/*`,
  les écrans d'authentification, le paiement.
- **Visite d'un écran de la liste blanche** (document HTML ou requête Inertia,
  en-tête `X-Inertia`) : réseau d'abord ; la réponse complète est rangée.
  - Un **rechargement partiel** (en-tête `X-Inertia-Partial-Data`) n'est **jamais**
    rangé tel quel : ses props sont **fusionnées** dans la copie complète du même
    écran, qui garde son heure d'origine. Sans copie complète, rien n'est rangé.
    (Sinon un rechargement partiel remplace la copie entière par deux props, et
    l'écran ne se rouvre plus hors ligne.)
  - Si l'adresse exacte n'a pas de copie mais que le **même écran** avec d'autres
    paramètres en a une, servir celle-là.
  - Quand une **copie est servie** (pas quand elle est rangée), y glisser son
    heure : `props.copie_hors_ligne` pour une réponse Inertia, une balise
    `<meta name="copie-hors-ligne" content="…">` pour un document.
- **Écran hors liste blanche, hors ligne** : document → page de repli `REPLI` ;
  requête Inertia → `Response.error()` (l'application la rattrape, A.3.7).

**La liste blanche** : préfixes d'URL comparés **par segment** (`/lecons` couvre
`/lecons/12`, pas `/lecons-admin`) ; un `$` final borne le préfixe (`/annales$`
= la liste seulement). La **même** fonction existe dans `sw.js` et dans
`lib/hors-ligne/ecrans.js` ; un test Vitest vérifie qu'elles donnent le même
résultat sur une série d'URL.

**Mise à jour du service worker** : la nouvelle version s'installe et précache
en arrière-plan. Elle n'est **activée** (`skipWaiting`) que lorsque la page lui
signale que **la file d'opérations est vide et qu'aucun examen blanc n'est en
cours**. Jamais de rechargement forcé de la page pendant un examen.

**HTTPS est obligatoire** : sans lui, l'enregistrement du service worker échoue.
L'application doit alors fonctionner comme un site normal (sans hors ligne) et
le signaler en console.

### A.3.2 L'application installable

`/manifest.webmanifest`, servi par Laravel aux couleurs du thème publié
(`IconesController`, écart n° 41) (nom « N'karamögö », nom court « N'karamögö »,
`display: standalone`, couleurs du thème `DESIGN.md`), icônes 192, 512, 512
masquable, `apple-touch-icon`. Un bouton « Installer » apparaît quand le
navigateur le permet (`beforeinstallprompt`) ; sur iPhone, une notice explique
« Partager → Sur l'écran d'accueil ».

**Pourquoi c'est vital sur iPhone** : Safari efface le stockage d'un site non
installé après sept jours sans visite — donc les packs et la file d'opérations.

### A.3.3 Jamais d'écran blanc après un déploiement

Deux défauts à prévenir, tous deux silencieux.

**1. Fragment de page supprimé.** Chaque build remplace les fichiers JS
(noms hachés). Un onglet ouvert avant le déploiement demande, au clic suivant,
un fragment qui n'existe plus : l'import échoue, **aucune page n'est posée et
rien ne le signale** — la barre de progression se termine normalement et l'écran
ne change pas. Dans `app.jsx`, la fonction `resolve` des pages Inertia
intercepte l'échec d'import :
- **en ligne** et pas encore tenté (`sessionStorage`) → recharger la page une fois ;
- **hors ligne** → ne pas recharger (le même document redemanderait le même
  fragment absent) : afficher tout de suite l'écran de repli, motif « la nouvelle
  version n'est pas encore sur ce téléphone », et recharger seul à l'événement
  `online` ;
- l'échec persiste après le rechargement → écran de dernier recours, **sans
  layout ni composant du design system** (c'est leur chargement qui échoue), avec
  la cause probable et un bouton « Recharger ».

Le service worker conservant trois versions du build (A.3.1), ce cas devient rare.

**2. Coupure dans la seconde qui suit un déploiement.** Le document de la
nouvelle version est arrivé, son `app.jsx` non, et le service worker n'a pas
encore précaché cette version : **aucun code de l'application ne tourne**, donc
aucun de ses écrans de repli. Le filet doit donc vivre **dans le document**
(`resources/views/app.blade.php`), en script et HTML en ligne, sans aucune
dépendance :
- il écoute les erreurs de chargement **en phase de capture** (elles ne
  remontent pas la hiérarchie) et ne regarde **que** les fichiers dont l'URL
  commence par `location.origin + '/build/'` — hors ligne, les polices ou toute
  ressource tierce échouent sans que l'application soit en cause ;
- il s'ouvre 1,5 s après un tel échec, ou au bout de 12 s si l'application ne
  s'est pas déclarée prête ;
- `app.jsx` pose `window.__nkaramogoPret = true` au démarrage et le referme —
  sans ce signal, impossible de distinguer un démarrage lent d'un code absent ;
- il dit d'abord ce qui compte : « Tes réponses déjà faites sont gardées sur ce
  téléphone », puis « La nouvelle version arrive dès que le réseau revient », et
  **recharge seul** à l'événement `online` ;
- il est caché par un **`style="display:none"` en ligne**, pas par l'attribut
  `hidden` : son propre `display:flex` en ligne l'emporterait sur la feuille du
  navigateur et il serait visible en permanence.

### A.3.4 La base locale (Dexie / IndexedDB)

Base `nkaramogo`, fichier `resources/js/lib/hors-ligne/base.js` :

| Table | Contenu | Partagée entre profils ? |
|---|---|---|
| `operations` | file d'opérations (A.3.5) | non — chaque opération porte son auteur |
| `anomalies` | opérations refusées ou en échec technique répété | non |
| `acquittees` | dernières opérations acceptées (7 jours), pour l'affichage et le débogage | non |
| `packs` | manifestes des packs téléchargés, version, expiration | **oui** |
| `contenus` | éléments des packs (clé `type:id`, version, JSON) | **oui** |
| `progression` | dernière copie serveur de la maîtrise, de la jauge, de la trace | non |
| `seances` | séances pré-calculées et leur avancement | non |
| `examens_blancs` | examen en cours : réponses, temps, état | non |
| `profils` | profils du téléphone : identifiant, prénom, pseudo, empreinte du code local | — |
| `brouillons` | saisies en cours (réponse ouverte en rédaction…) | non |
| `meta` | jeton d'appareil, décalage d'horloge et heure de sa mesure, version | — |

Partager les packs entre profils, c'est **payer une fois** en données pour toute
la fratrie.

### A.3.5 La file d'opérations (côté appareil)

**Identifiants : UUID v7**, générés par `lib/hors-ligne/uuid7.js` — horodatage
en millisecondes sur 48 bits, version 7, compteur **monotone** dans une même
milliseconde (deux gestes rapides restent ordonnés). Jamais de v4 : l'ordre des
UUID est l'ordre des gestes. Le serveur **refuse** tout identifiant qui n'est pas
un v7.

**Une opération** :

```js
{
  uuid,                 // UUID v7, clé d'idempotence
  type,                 // 'tentative.enregistrer', …
  charge,               // données du geste
  auteur_id,            // l'élève qui a fait le geste (profil actif)
  saisi_le,             // ISO 8601, horloge de l'appareil
  priorite,             // 0 = la plus haute
  depend_de,            // uuid d'une opération qui doit passer avant, ou null
  essais,               // nombre d'échecs techniques
  statut,               // 'en_attente' | 'envoi' | 'reporte'
  derniere_erreur
}
```

**Point d'entrée unique** — `lib/hors-ligne/index.js` :

```js
const uuid = await enregistrer({ type, charge, priorite, depend_de });
// option pour un écran en ligne qui veut afficher un refus sur place :
const verdict = await enregistrer({ …, attendreVerdict: 8000 });
```

Écrit dans Dexie **avant** toute tentative d'envoi, puis réveille le moteur.
**Tout geste élève passe par là, en ligne comme hors ligne** : il n'y a pas de
second chemin « en ligne » à maintenir, et un geste ne peut pas se perdre entre
deux.

**Le moteur** — `lib/hors-ligne/moteur.js` :
- **un seul envoi à la fois** ;
- lots de 50 opérations au plus, ordonnées par `[priorite, uuid]` ;
- une opération dont `depend_de` n'est pas encore acquittée n'est pas envoyée ;
- déclencheurs : un enregistrement, l'événement `online`, le retour au premier
  plan (`visibilitychange`), et toutes les 30 s tant que la file n'est pas vide ;
- échec réseau ou 5xx : délai croissant 2 s, 4 s, 8 s… plafonné à 5 min ;
- **419** (jeton CSRF expiré) : appeler `GET /sync/etat` pour obtenir un jeton
  neuf, puis renvoyer ;
- **401** (session expirée) : **pause** sans rien perdre, état « session
  expirée » affiché ; reprise automatique après reconnexion ;
- après 8 échecs techniques sur une même opération : elle passe en
  `anomalies` avec le motif `erreur` (réessayable par l'élève) ;
- événements émis : `acquittee(uuid, resultat)`, `rejetee(uuid, motif)`,
  `etat(enAttente, anomalies, reseau)`. Les écrans s'y abonnent pour confirmer
  ou défaire ce qu'ils avaient affiché d'avance.

**L'horloge** : à chaque contact, le serveur renvoie son heure ; l'appareil
garde `decalage_horloge_ms` et l'heure de cette mesure (`meta`). Chaque lot les
envoie.

### A.3.6 La synchronisation (côté serveur)

**`POST /sync/operations`** (authentifié ; l'autorisation se fait **par
opération**, la route figure donc avec sa raison dans
`AccesParRoleTest::OUVERTES_A_TOUS`) :

```json
// requête
{ "appareil": "<jeton>", "decalage_horloge_ms": -4200, "mesure_le": "…",
  "operations": [ { "uuid": "…", "type": "…", "auteur_id": 12,
                    "saisi_le": "…", "depend_de": null, "charge": { } } ] }
// réponse
{ "heure_serveur": "…",
  "resultats": [ { "uuid": "…", "verdict": "acceptee", "resultat": { } },
                 { "uuid": "…", "verdict": "rejetee",  "motif": "…" } ] }
```

**`GET /sync/etat`** : heure du serveur, jeton CSRF, utilisateur connecté,
versions courantes des packs présents sur l'appareil. Sert aussi de **battement**
de connectivité (≤ 1 Ko, toutes les 20 s quand l'application est visible).

**Table `operations_synchronisees`** : `uuid` (index unique **global**), `type`,
`auteur_id`, `appareil_id`, `saisi_le` (corrigé du décalage), `recu_le`,
`verdict`, `resultat` (JSON), `charge` et `motif` (conservés pour les refus, que
l'équipe peut relire).

**Cinq verdicts** :

| Verdict | Sens | Mémorisé ? |
|---|---|---|
| `acceptee` | exécutée | oui |
| `deja_recue` | même `uuid` déjà traité : renvoyer le verdict d'origine, ne rien rejouer | — |
| `rejetee` | refus métier définitif (`OperationRejetee` avec une phrase lisible par un élève) | oui |
| `reporte` | dépendance pas encore arrivée, ou auteur pas connecté sur cet appareil | **non** |
| `erreur` | exception inattendue | **non** — sera renvoyée |

`reporte` et `erreur` ne sont **jamais** mémorisés : une panne passagère ne doit
pas transformer une réponse en refus définitif.

**Idempotence par la base** : la ligne `operations_synchronisees` est insérée
**en premier**, dans la même transaction que le travail. Un envoi concurrent
identique bute sur l'index unique et reçoit le verdict du premier.

**Exécution en tant que l'auteur** : `SynchroService::enTantQue($auteur, fn)`
fait de l'auteur l'utilisateur courant pendant l'exécution, après avoir vérifié
que ce profil est **rattaché à cet appareil** et que son compte était actif au
moment du geste (`users.desactive_le` postérieur à `saisi_le`, ou nul). Sur un
téléphone partagé, sans cela, tout serait attribué à la personne connectée au
retour du réseau.

**Les deux horloges** : `saisi_le` corrigé = heure de l'appareil + décalage
mesuré. L'horloge est **suspecte** si le décalage n'a jamais été mesuré, s'il
dépasse 10 min, si l'heure corrigée est dans le futur, ou si l'âge de la mesure
est négatif (horloge reculée depuis le dernier contact). L'**âge** d'une saisie
n'est pas un décalage : une réponse de la veille restée en file n'est pas
suspecte.

**Brancher un type d'opération** :
1. Une classe dans `app/Services/HorsLigne/Operations/` qui implémente
   `GestionnaireOperation` :
   ```php
   public function permission(): string;           // la même que la route en ligne
   public function regles(): array;                // la même validation que le FormRequest
   public function executer(ContexteOperation $ctx, array $charge): array; // rend le résultat
   ```
   `ContexteOperation` porte l'auteur, l'appareil, `saisiLe` (corrigé), `recuLe`,
   `decalageSecondes` et `horlogeSuspecte`.
2. `executer()` **appelle le service métier** : jamais de règle métier dans le
   gestionnaire. Si une route en ligne existe pour le même geste, elle appelle la
   même méthode du même service.
3. Refuser = lever `OperationRejetee` (jamais une `RuntimeException`, qui serait
   renvoyée indéfiniment).
4. Un geste **déjà dépassé** (séance déjà terminée, tentative déjà reçue sous un
   autre chemin) est **accepté sans rien rejouer**, pas refusé : un refus
   finirait dans « À corriger », où l'élève ne pourrait que l'abandonner.
5. Inscrire le type dans `RegistreOperations::TYPES`, son libellé dans
   `lib/hors-ligne/libelles.js`.

### A.3.7 Écrans en ligne seulement : jamais de clic mort

Sans précaution, hors ligne, un clic vers un écran non gardé ne fait **rien** :
le service worker rend une erreur réseau, Inertia l'avale, la barre de
progression s'arrête. L'élève reclique.

- La liste blanche (`config('hors_ligne.pages')`) est **partagée** à chaque page
  (prop `hors_ligne_pages`) ; `lib/hors-ligne/ecrans.js` la lit (sans React ni
  Inertia, pour être testable).
- `initialiserGardeNavigation()`, inscrit **avant** la barre de progression :
  - `router.on('before')` : hors ligne, une visite vers un écran indisponible est
    **annulée** et le dialogue `EcranIndisponible` s'ouvre ; un préchargement au
    survol est annulé **en silence** ;
  - sur une visite partie quand même et tombée en erreur réseau : dialogue
    « Cet écran n'a pas encore été ouvert sur ce téléphone », ou, pour une
    écriture, « Cette action demande une connexion — rien n'a été enregistré » ;
    un rechargement partiel de l'écran courant échoue **en silence** (le bandeau
    dit déjà « pas de connexion ») ;
  - un échec réseau fait passer l'indicateur en « hors ligne » **aussitôt**, sans
    attendre le prochain battement.
- On **reste sur l'écran ouvert** (qui peut contenir une séance en cours) : un
  dialogue, pas une navigation vers une page vide.
- Dans la navigation, hors ligne, les écrans indisponibles sont estompés, avec
  une icône de nuage barré et « — demande une connexion » au survol ; toujours
  cliquables (le clic explique).
- `EcranIndisponible.jsx` est monté **une fois à la racine** de l'application,
  pour couvrir tous les habillages.
- Page de repli du service worker (rechargement complet ou adresse tapée) : deux
  messages, « Cet écran demande une connexion » et « Pas encore ouvert sur ce
  téléphone », et un lien vers l'accueil, lui-même gardé.

### A.3.8 Les copies datées

`BandeauCopie.jsx`, sous l'indicateur réseau, lit `props.copie_hors_ligne` :
« Progression au 21:14 — dernière version gardée sur ce téléphone ». Le sujet
dépend de l'écran (`lib/hors-ligne/copies.js`) ; une copie d'hier ou plus ancienne
dit sa date. Au retour du réseau, un écran de **lecture** s'actualise seul,
**une seule fois par retour** (sur un réseau plus lent que le délai de 6 s du
service worker, une actualisation par copie relancerait en boucle) ; un écran de
**saisie** ne bouge jamais. Tant que la copie est affichée en ligne, un bouton
« Actualiser » est offert.

### A.3.9 Ce que voit l'élève

- `useHorsLigne()` : `{ reseau: 'en_ligne' | 'hors_ligne' | 'session_expiree',
  enAttente, anomalies }`. Hors ligne est décidé par l'**échec** d'une requête ou
  du battement, pas par `navigator.onLine` seul (qui ment souvent).
- Pastille dans la barre du haut : « Tout est envoyé » / « 12 réponses à
  envoyer » / « Hors ligne ».
- Bandeau non bloquant hors ligne : « Pas de connexion. Tes réponses sont
  gardées sur le téléphone et partiront toutes seules. » Session expirée :
  « Reconnecte-toi pour envoyer tes 12 réponses — elles sont gardées. »
- Toucher la pastille ouvre la liste « À envoyer » et « À corriger » : un refus
  dit pourquoi, avec « Abandonner » ; une erreur technique propose « Réessayer ».
- **Déconnexion prévenue** : si des opérations attendent, « Tu as 12 réponses
  pas encore envoyées. Elles partiront à ta prochaine connexion sur ce
  téléphone. » avant de confirmer.
- iPhone non installé : bandeau « Installe N'karamögö sur ton écran d'accueil,
  sinon iPhone efface tes téléchargements après quelques jours sans ouverture ».

---

## A.4 Le contenu se télécharge comme des données, pas comme des pages

Garder des **pages** (une copie par écran visité) ne suffit pas ici : 500 sujets,
des centaines de leçons et des milliers de questions feraient autant de pages à
ouvrir une à une avant la coupure.

Le contenu est donc téléchargé **par pack** (A.5), et les écrans de lecture
savent s'afficher **depuis la base locale** :

```
Écran Leçon / Exercice / Annale
   ├─ élément présent dans un pack local ? → afficher depuis Dexie (0 octet réseau)
   └─ sinon → props Inertia (en ligne) ; hors ligne : « Télécharge Maths BEPC pour lire hors ligne »
```

**Conséquence d'architecture, à poser au lot 2** : le composant qui affiche une
leçon, une question ou un corrigé reçoit un **objet de contenu** (blocs JSON) et
ne sait pas d'où il vient. Une seule autorité pour le format des blocs :
`app/Support/BlocsContenu` (PHP) et `lib/contenu/blocs.js` (JS), avec un test qui
vérifie que les deux acceptent et refusent les mêmes exemples.

## A.5 Les packs

**Ce qu'est un pack** : tout le contenu **publié** d'une matière pour un examen,
une série et une filière — `(examen, série|null, filière, matière)`, par exemple
« Maths · BEPC » ou « Physique · Bac SE ». Il contient le référentiel (chapitres,
notions), les leçons, fiches, questions, indices, corrigés, sujets d'annales
structurés, les **séances pré-calculées** (A.10) et la liste des médias.

**Format** :
- un **manifeste** : `{ pack_id, version, genere_le, taille_octets,
  taille_sans_images, expire_le, elements: [{ type, id, version, empreinte }] }` ;
- les éléments en JSON, compressés par le serveur web (gzip ou brotli), découpés
  en **morceaux d'environ 500 Ko** : une coupure ne fait recommencer qu'un morceau ;
- les médias en WebP, largeur maximale 1200 px, rangés dans `medias-<pack>`.

**Téléchargement** :
- toujours **demandé par l'élève**, jamais automatique sur données mobiles ;
- poids affiché **avant** : « Maths · BEPC — 4,2 Mo (1,1 Mo sans images) » ;
- option « sans images » (mode économie de données) : les figures arrivent plus
  tard, ou sur demande ;
- reprise morceau par morceau, progression affichée, jamais depuis zéro ;
- après le premier pack : `navigator.storage.persist()` (stockage persistant) et
  `navigator.storage.estimate()` pour afficher la place restante.

**Mise à jour** :
- à chaque `GET /sync/etat`, le serveur indique la version courante des packs
  présents ;
- mise à jour **différentielle** : seuls les éléments dont l'empreinte a changé
  sont retéléchargés (un corrigé corrigé après un signalement = quelques Ko) ;
- un élément **retiré** est supprimé de l'appareil à la synchro suivante.

**Droits** :
- qui peut télécharger quoi : HL-D3 ;
- un pack d'abonné porte une **date d'expiration** (fin d'abonnement + délai de
  grâce, HL-D4), vérifiée à chaque synchro. Hors ligne, l'appareil la vérifie avec
  sa propre horloge, falsifiable — et on l'accepte. **Aucune protection
  technique ne rend inviolable un contenu téléchargé dans un navigateur.** On
  protège le service (mises à jour, nouveaux packs, tuteur), pas le fichier ;
- un pack ne contient **aucune donnée personnelle**.

## A.6 Les opérations du produit

| Type | Priorité | Service appelé | Règles |
|---|---|---|---|
| `examen_blanc.terminer` | 0 | `ExamenBlancService::terminer` | A.8 ; la note d'examen blanc est ce que l'élève tient le plus à ne pas perdre |
| `tentative.enregistrer` | 1 | `TentativeService::enregistrer` | **le serveur recorrige** contre la **version** de la question vue par l'élève (`version_id` dans la charge) ; met à jour la maîtrise |
| `tentative.auto_evaluer` | 1 | `TentativeService::autoEvaluer` | `depend_de` la tentative |
| `seance.terminer` | 2 | `SeanceService::terminer` | séances propres à chaque profil ; déjà terminée → acceptée sans rien rejouer |
| `lecon.progression` | 3 | `ProgressionService::lecon` | la saisie la plus récente (`saisi_le`) gagne, quel que soit l'ordre de réception |
| `signalement.creer` | 3 | `SignalementService::creer` | limite par jour et par élève |

Deux règles propres au produit :
- **La correction de l'appareil n'est qu'un affichage.** L'appareil corrige pour
  répondre tout de suite ; le serveur recorrige pour la jauge, les points et les
  classements. Un appareil trafiqué ne peut pas s'inventer 20/20.
- **Les points des classements comptent à la réception** (`recu_le`) ; **la série
  de jours compte au jour du geste** (`saisi_le` corrigé). Reculer son horloge
  pour sauver une série n'a pas de gravité ; la reculer pour gonfler un classement
  en aurait.

## A.7 Profils, appareils, session

- **Appareil enregistré automatiquement** à la première connexion : table
  `appareils` (`uuid`, jeton **haché**, libellé déduit du navigateur, premier et
  dernier contact, `revoque_le`) et `appareil_profils` (appareil, utilisateur,
  ajouté le). Le jeton en clair ne vit que dans `meta` sur l'appareil et dans
  le corps des requêtes de synchro. Limites : HL-D8.
- **Plusieurs profils** sur un téléphone (HL-D9), chacun protégé par un **code à
  4 chiffres local** (empreinte salée dans `profils`), pour passer de l'un à
  l'autre sans mot de passe ni réseau.
- La file contient les gestes de **tous** les profils ; la synchro les exécute en
  tant que leur auteur (A.3.6). Un profil dont la session serveur n'est pas
  active voit ses gestes `reporte` jusqu'à sa prochaine connexion — **jamais
  attribués à un autre**.
- **Session longue** sur appareil installé (HL-D10) : l'élève ne retape pas son
  mot de passe chaque soir ; le code local protège l'accès entre frères et sœurs.
- Déconnexion d'un profil : ses données locales sont effacées une fois sa file
  vide ; **les packs restent** (partagés).

## A.8 L'examen blanc hors ligne

- **Lancement** possible hors ligne si le sujet est dans un pack.
- **Sauvegarde continue** : chaque réponse et chaque changement de question sont
  écrits dans `examens_blancs` **à chaque geste**, pas sur un minuteur. Rouvrir
  l'application rouvre l'examen à la question en cours (« Examen repris »).
- **Chronomètre** (HL-D5) : en « conditions réelles », le temps **continue de
  courir** application fermée, comme le jour de l'examen — il est calculé depuis
  l'heure de début, jamais en additionnant des secondes. Une horloge qui recule ou
  saute de plus de 5 min pendant l'examen est **signalée** sur le résultat, pas
  sanctionnée. En « entraînement », la pause est permise.
- **Fin** : correction locale immédiate (affichage), puis `examen_blanc.terminer`
  dans la file. Le résultat est marqué « en attente d'envoi » jusqu'à
  l'acquittement ; la note du serveur fait foi, et un écart est expliqué en une
  phrase.
- La **carte de partage** (image) est générée sur l'appareil : elle marche hors
  ligne et ne consomme rien jusqu'au partage.

## A.9 La correction et les versions de contenu

Un corrigé peut être corrigé après un signalement. Chaque question publiée a une
**version** ; une tentative référence la version vue. Le serveur corrige contre
cette version, et la maîtrise n'est pas recalculée rétroactivement quand une
nouvelle version sort (un élève ne perd pas des points pour l'erreur de
l'équipe). Une question **retirée** n'est plus proposée, ses tentatives restent.

## A.10 Jauge, séance du jour et trace hors ligne

Une règle = une autorité : maîtrise et jauge sont calculées **sur le serveur**
(`MaitriseService`), jamais dupliquées en JavaScript.

- Hors ligne, l'accueil affiche **la dernière jauge du serveur** et, en dessous,
  « 12 réponses pas encore comptées » — l'élève voit que son travail est gardé.
- **Séances pré-calculées** : à chaque synchro, le serveur envoie les **3
  prochaines séances** de chaque matière téléchargée. Hors ligne, l'élève passe à
  la suivante. Aucun algorithme de sélection côté appareil.
- **Trace (série de jours)** : calculée sur l'appareil à partir des tentatives du
  jour, confirmée par le serveur à la synchro.

## A.11 Budgets (exigences testées)

| Mesure | Budget |
|---|---|
| Coquille de l'application, premier chargement (hors polices) | < 500 Ko transférés |
| Une tentative dans la file | < 2 Ko |
| Un lot de 50 tentatives | < 40 Ko compressé |
| Mise à jour d'un pack après correction d'un corrigé | < 20 Ko |
| Pack d'une matière, sans images | objectif < 2 Mo |
| Battement de connectivité | ≤ 1 Ko, toutes les 20 s, seulement application visible |

Un test Playwright mesure le poids transféré de l'accueil et d'une séance
(réseau « 3G lente », processeur ralenti ×4) et échoue au-delà du budget.

## A.12 Décisions à arbitrer

| # | Question | Proposition |
|---|---|---|
| HL-D1 | Périmètre du niveau A | Tableau A.2 |
| HL-D2 | Contenu hors ligne en packs de données plutôt qu'en pages gardées | Oui (A.4) |
| HL-D3 | Qui télécharge quoi | Gratuit : 1 pack au choix ; abonné : tous les packs de son examen et de sa série |
| HL-D4 | Expiration d'un pack d'abonné | Fin d'abonnement + 7 jours, vérifiée à chaque synchro |
| HL-D5 | Chronomètre de l'examen blanc | « Conditions réelles » : le temps court application fermée ; « entraînement » : pause permise |
| HL-D6 | Qui fait foi pour la correction | Le serveur, contre la version vue par l'élève |
| HL-D7 | Jauge hors ligne | Dernière valeur du serveur + nombre de réponses pas encore comptées |
| HL-D8 | Appareils | Enregistrement automatique ; un compte payant sur 2 appareils au plus |
| HL-D9 | Profils par téléphone | 4 au plus, code local à 4 chiffres |
| HL-D10 | Session sur appareil installé | 30 jours glissants ; code local pour changer de profil |
| HL-D11 | Stockage | `storage.persist()` après le premier pack ; installation fortement poussée sur iPhone |
| HL-D12 | Tests côté appareil | Vitest + `fake-indexeddb` |

## A.13 Découpage

**Le hors ligne ajouté après coup oblige à refaire les écrans.** La file
d'opérations est donc utilisée **dès le premier geste élève**, en ligne comme
hors ligne ; les packs viennent ensuite.

| Lot HL | Contenu | Lot de `PLAN_NKARAMOGO.md` |
|---|---|---|
| **HL0** | Socle A.3 complet | Lot 0 |
| **HL1** | Rendu des contenus indépendant de leur source (A.4) | Lot 2 |
| **HL2** | Tentatives et séances par la file, correction serveur, versions (A.6, A.9) | Lot 3 |
| **HL3** | Examen blanc : sauvegarde continue, chronomètre, `examen_blanc.terminer` (A.8) | Lot 5 |
| **HL4** | Jauge, séances pré-calculées, trace (A.10) | Lot 6 |
| **HL5** | Packs : génération, téléchargement par morceaux, médias, différentiel, droits, expiration, écran Téléchargements (A.5) | Lot 7 |
| **HL6** | Profils multiples, code local, session longue (A.7) | Lot 7 |
| **HL7** | Budgets mesurés (A.11) | Lot 7 |
| **HL8** | Terrain sur vrais téléphones (A.15) | Lot 14 |

## A.14 Tests

| # | Test | Bloquant |
|---|---|---|
| 1 | `SynchroIdempotenteTest` — même `uuid` envoyé deux fois, y compris en parallèle : exécuté une fois, verdict `deja_recue` | ✓✓ |
| 2 | `SynchroVerdictsTest` — `reporte` et `erreur` jamais mémorisés ; `OperationRejetee` mémorisée avec sa charge | ✓✓ |
| 3 | `SynchroEnTantQueLAuteurTest` — deux profils sur un appareil, chaque geste attribué au bon élève ; profil non rattaché → `reporte` | ✓✓ |
| 4 | `SynchroUuidV7Test` — un UUID v4 est refusé | ✓ |
| 5 | `HorlogeSuspecteTest` — les quatre cas de A.3.6 ; l'âge d'une saisie n'est pas un décalage | ✓ |
| 6 | `CorrectionServeurTest` — tentative déclarée juste par l'appareil mais fausse : recorrigée ; la version vue fait foi | ✓✓ |
| 7 | `ExamenBlancHorsLigneTest` — note recalculée, horloge suspecte signalée | ✓✓ |
| 8 | `PackDifferentielTest` — après modification d'un corrigé, seul cet élément change d'empreinte | ✓ |
| 9 | `PackDroitsTest` — pas d'abonnement, pas de pack réservé ; pack expiré non mis à jour | ✓ |
| 10 | `ProgressionLeconTest` — la saisie la plus récente gagne quel que soit l'ordre | ✓ |
| 11 | `ServiceWorkerTest` — `/sw.js` servi sans authentification, en-têtes, liste de précache = manifeste Vite, script de désinstallation si `public/hot` | ✓ |
| 12 | `DemarrageInterrompuTest` — le filet est dans le document, caché par un style en ligne, annonce que les réponses sont gardées | ✓ |
| 13 | Vitest — la file survit au redémarrage | ✓✓ |
| 14 | Vitest — ordre `[priorite, uuid]` et `depend_de` | ✓ |
| 15 | Vitest — 401 = pause sans perte ; 419 = jeton rafraîchi puis renvoi | ✓ |
| 16 | Vitest — UUID v7 monotones dans une même milliseconde ; aucun v4 | ✓ |
| 17 | Vitest — règle de la liste blanche identique dans `sw.js` et `ecrans.js` | ✓ |
| 18 | Vitest — garde de navigation : visite annulée, préchargement tu, message selon l'échec | ✓ |
| 19 | Vitest — échec d'import : rechargement une fois en ligne, jamais hors ligne | ✓ |
| 20 | Vitest — examen blanc rouvert à la bonne question après redémarrage | ✓✓ |
| 21 | Vitest — chronomètre calculé depuis l'heure de début | ✓ |
| 22 | Vitest — reprise d'un téléchargement interrompu au morceau suivant | ✓ |
| 23 | Vitest — les packs survivent à la déconnexion d'un profil, pas ses réponses | ✓ |
| 24 | Playwright — séance complète en contexte `offline`, rechargement, retour réseau : un seul envoi | ✓✓ |
| 25 | Playwright — budgets de poids (A.11) | ✓ |

## A.15 Contrôles sur vrai matériel (à reporter dans `A_TESTER.md`)

1. Android d'entrée de gamme : mode avion pendant une séance → rechargement → retour réseau → un seul envoi.
2. Extinction forcée du téléphone pendant un examen blanc → examen repris à la bonne question.
3. Téléchargement d'un pack sur réseau mobile faible, interrompu puis repris.
4. Deux profils sur le même téléphone, réponses hors ligne des deux, synchro → chacun ses réponses.
5. iPhone installé, 7 jours sans ouverture → packs toujours présents.
6. Déploiement pendant que la file n'est pas vide → rien de perdu, nouvelle version activée une fois la file vidée.
7. Coupure du réseau dans la seconde qui suit le chargement d'une page juste après un déploiement → filet de démarrage, puis rechargement seul au retour du réseau.

---

# PARTIE B — SUIVI D'EXÉCUTION

> Rempli par Claude Code. Une ligne par élément livré : le fichier où il vit et
> la preuve (test, capture, vérification).

## B.0 Tableau de bord

| Lot | Intitulé | État | Avancement |
|---|---|---|---|
| — | Arbitrage HL-D1 à HL-D12 | ✅ fait (2026-10-30) | 12 / 12 |
| HL0 | Socle | 🟡 fait, sauf HTTPS et contrôles sur vrai téléphone (étape 6 du lot 0) | 10 / 12 |
| HL1 | Rendu indépendant de la source | ✅ fait (lots 1 et 2) | 2 / 2 |
| HL2 | Tentatives et séances | ✅ fait (lots 2 et 3) : neuf types par la file, auto-évaluation, correction contre la version vue (A.9), séance complète en mode avion (A.14 n° 24) | 4 / 4 |
| — | Lot 4 (sans lot HL) : `signalement.creer`, objet de contenu des annales, liste blanche | ✅ fait (2026-10-31), B.3 « Lot 4 » | 4 / 5 (packs au lot 7) |
| HL3 | Examen blanc | ✅ fait (lot 5, 2026-11-05) : sauvegarde continue, chronomètre depuis l'heure de début, `examen_blanc.terminer`, horloge signalée ; lancement depuis un pack (lot 7) | 4 / 4 |
| HL4 | Jauge, séances pré-calculées, trace | ✅ fait (lot 6, 2026-11-05) : dernière jauge du serveur + réponses pas encore comptées, 3 séances préparées faites hors ligne, trace complétée sur l'appareil ; trois de plus par matière téléchargée (lot 7) | 3 / 3 |
| HL5 | Packs | ✅ fait (lot 7, 2026-11-06), sauf les médias (aucun bloc image encore, écart n° 24) et les vrais téléphones (`A_TESTER.md`) | 7 / 7 |
| HL6 | Profils et session | ✅ fait (lot 7, 2026-11-06) ; contrôles sur vrai téléphone dans `A_TESTER.md` | 4 / 4 |
| HL7 | Budgets | ✅ mesurés (lot 7, 2026-11-06), B.3 « HL7 » | 2 / 2 |
| — | Lot 8 (sans lot HL) : vitrine finale, annales publiques, installation depuis la vitrine, habillages chargés avec leur page, rendu serveur de la vitrine seulement | ✅ fait (2026-11-07), B.3 « Lot 8 » | 5 / 5 |
| — | Lot 9 (sans lot HL) : abonnements — droits d'abonné des packs (HL-D3, HL-D4) en service, variante « libre » des packs, examens blancs gratuits décomptés hors ligne, deux appareils par abonnement (HL-D8), paiement et code en ligne seulement | ✅ fait (2026-11-08), B.3 « Lot 9 » ; vrai paiement et vrais téléphones dans `A_TESTER.md` | 5 / 5 |
| — | Lot 10 (sans lot HL) : tuteur N'karamögö en ligne seulement (niveau C), dialogue hors ligne, rien par la file (écart n° 34), panneau chargé à la demande | ✅ fait (2026-11-12), B.3 « Lot 10 » ; vraie API et vrai téléphone dans `A_TESTER.md` § 7 bis | 4 / 4 |
| — | Lot 11 (sans lot HL) : espaces parent, enseignant, établissement en ligne seulement (niveau C) ; devoir = séance, réponses par la file ; rejoindre un groupe et lier un parent en direct | ✅ fait (2026-11-13), B.3 « Lot 11 » ; vrais téléphones dans `A_TESTER.md` | 4 / 4 |
| — | Lot 12 (sans lot HL) : culture générale (question du jour et quiz préparés dans l'instantané, réponses par la file), ressources externes dans les packs (lien hors ligne → dialogue), fil du groupe en ligne seulement avec brouillon gardé | ✅ fait (2026-11-18), B.3 « Lot 12 » ; vrais téléphones dans `A_TESTER.md` | 5 / 5 |
| — | Lot 13 (sans lot HL) : console plateforme en ligne seulement (niveau C), rien sur l'appareil ; le PDF se télécharge, il ne passe pas par le service worker | ✅ fait (2026-11-20), B.3 « Lot 13 » | 3 / 3 |
| HL8 | Terrain | 🟡 outils de l'essai faits (lot 14, 2026-11-21) : diagnostic lu sur l'appareil, erreurs captées, « Ton avis », tout par la file ; **les 7 contrôles sur vrai matériel restent à faire** (après D11, `TERRAIN.md`) | 0 / 7 |

## B.1 Décisions

- [x] HL-D1 … HL-D12 (A.12) — tranchées par Maurice le 2026-10-30 : toutes les
  propositions retenues, avec ces précisions :
  - **HL-D8** : au lot 0, les appareils sont enregistrés mais pas limités ; la
    limite de 2 appareils d'un compte payant arrive au lot 9, sous forme de
    révocation par l'élève dans « Mon compte », pas de blocage.
  - **HL-D9** : 4 profils locaux ; au lot 7, prévoir une connexion simple sans
    profil local pour les ordinateurs partagés d'une école (sinon la limite les
    bloque).
  - **HL-D10** : 30 jours glissants pour élèves et parents ; **12 h** pour les
    rôles back-office et console. *Appliqué au lot 0, étape 5* :
    `SessionCourtePersonnel` (12 h après la connexion, même en activité ;
    cookie « se souvenir de moi » refusé au personnel). Le code local de
    profil : fait au lot 7 (HL6, B.3).
  - **HL-D12** : Vitest 5 (fourni par Vite+) + `fake-indexeddb`.

## B.2 HL0 — Socle

- [ ] HTTPS vérifié sur l'hébergement de production — attend le domaine et
  l'hébergement (D11). Sans HTTPS, l'inscription du service worker est
  sautée et un message le dit en console (`lib/hors-ligne/index.ts`).
- [x] Service worker servi à `/sw.js`, précache du manifeste Vite, trois
  versions gardées (A.3.1) — `ServiceWorkerController`,
  `resources/service-worker/sw.js`, `config/hors_ligne.php` ; script de
  désinstallation sous `public/hot`. Preuve : `ServiceWorkerTest` (5),
  Playwright `hors-ligne.spec.ts`.
- [x] Caches `pages-u<id>` (copies complètes, fusion des partiels, heure
  glissée) ; polices dans les caches du build (écart n° 10). Preuve :
  Playwright `hors-ligne.spec.ts` (rechargement hors ligne → copie datée).
  La fusion d'un rechargement partiel n'a pas encore d'écran qui en fait
  (props optionnelles au lot 2) : écrite, pas encore exercée.
- [~] Manifeste et icônes ; installation vérifiée sur Android ; notice
  iPhone (A.3.2) — fait : manifeste (servi par Laravel depuis l’écart n° 41), icônes 192, 512,
  512 masquable et `apple-touch-icon` tirées du monogramme provisoire (DA8),
  bouton « Installer » et marche à suivre iPhone dans « Mon compte ›
  Affichage », bandeau iPhone non installé. Reste : installation sur de vrais
  téléphones (`A_TESTER.md`).
- [x] Échec d'import de page rattrapé ; filet de démarrage dans
  `app.blade.php` (A.3.3) — `chargement-page.ts` lit maintenant l'état du
  moteur (croisé avec `navigator.onLine`) ; filet en ligne dans le document,
  refermé par `app.tsx`. Preuve : `DemarrageInterrompuTest`, Vitest 19.
- [x] Base Dexie `nkaramogo` (A.3.4) — `lib/hors-ligne/base.ts`, les onze
  tables déclarées.
- [x] UUID v7 monotone ; refus serveur des autres versions (A.3.5) —
  `lib/hors-ligne/uuid7.ts`, `App\Support\Uuid7`.
- [x] `enregistrer()` et moteur : lots, ordre, `depend_de`, délais, 401/419
  (A.3.5) — `lib/hors-ligne/moteur.ts`, `index.ts` ; `enregistrerEtAttendre`
  pour l'option `attendreVerdict`.
- [x] `POST /sync/operations`, `GET /sync/etat`, `operations_synchronisees`,
  cinq verdicts, `enTantQue`, registre (A.3.6) — `SynchroService`,
  `SynchroController`, `RegistreOperations` (vide au lot 0 ; le type
  `test.noter` des tests s'y inscrit).
- [x] Appareil et `appareil_profils` enregistrés à la connexion (A.7) —
  `AppareilService`, au premier `GET /sync/etat` du profil (écart n° 7).
- [x] Garde de navigation, `EcranIndisponible`, navigation signalée hors
  ligne, page de repli (A.3.7) — `garde-navigation.ts`,
  `components/hors-ligne/ecran-indisponible.tsx`, `LienNavigation`
  (estompé + nuage barré), `resources/views/hors-ligne/repli.blade.php`.
- [x] `useHorsLigne`, pastille, bandeaux, liste « À envoyer / À corriger »,
  déconnexion prévenue, `BandeauCopie` (A.3.8, A.3.9) —
  `components/hors-ligne/pastille-reseau.tsx`, `bandeaux.tsx`,
  `hooks/use-deconnexion.ts`.

## B.3 HL1 à HL8

*(détaillés par Claude Code au début de chaque lot, sur le modèle de B.2)*

### HL1 — Rendu des contenus indépendant de leur source (A.4)

- [x] **Une seule autorité sur le format des blocs**, en PHP et en
  TypeScript — `App\Support\BlocsContenu`, `resources/js/lib/contenu/blocs.ts`.
  Format : le JSON de l'éditeur (TipTap / ProseMirror) réduit à une liste
  fermée de nœuds (paragraphe, titre 2 et 3, listes, gras, italique, saut de
  ligne, formule en ligne, formule centrée, encadré « À retenir / Méthode /
  Exemple résolu / Piège fréquent ») ; 100 Ko au plus, 1 000 caractères par
  formule, 8 niveaux d'imbrication. Composant `ContenuBlocs`
  (`components/contenu/contenu-blocs.tsx`) : reçoit un document, ne sait
  pas d'où il vient, ne charge jamais TipTap. Preuve : `BlocsContenuTest`
  (PHP) et `tests/js/contenu/blocs.test.ts` sur le même
  `tests/fixtures/blocs.json` (29 documents, plus formule trop longue,
  contenu trop lourd ou trop imbriqué, et le résumé) ;
  `contenu-blocs.test.tsx` (rendu, MathML, texte jamais interprété comme du
  HTML) ; `editeur.test.ts` (l'éditeur ne produit que des documents
  valides, même après un collage HTML). *Fait au lot 1* : l'éditeur du
  back-office écrit déjà ce format (écart n° 15).
- [x] Écrans élève (leçon, fiche de révision) qui affichent un contenu
  depuis les props Inertia ou depuis Dexie avec le même `ContenuBlocs` —
  *lot 2*. La page `eleve/lecon` reçoit un **objet de contenu** (`lecon` :
  type, uuid, version, titre, blocs, minutes, `est_exemple`) séparé de son
  contexte de navigation ; `LeconController::contenu()` le fabrique, un
  pack le rangera tel quel. `lib/contenu/source.ts` : `pageLocaleDe()`
  reconnaît les écrans qui savent s'afficher depuis la base locale (la
  leçon), `lirePageLocale()` lit l'élément `lecon:<uuid>` de la table
  `contenus`. Hors ligne, quand la visite échoue (`networkError`), la garde
  de navigation essaie d'abord `afficherLocal` : l'écran s'ouvre par une
  visite côté client (`router.push`, props du pack, `source: 'pack'` →
  « Lue depuis ton téléchargement ») ; sinon le dialogue « pas encore
  ouvert ». La fiche extrait ses « À retenir » sur l'appareil
  (`encadresDe`), d'où qu'elle vienne. Les cours (`/eleve/cours`,
  `/eleve/lecons`, `/eleve/chapitres`, `/eleve/seances`) rejoignent la
  liste blanche : une leçon déjà ouverte se relit d'après sa copie.
  Preuve : Vitest `contenu/source.test.ts` (5 : reconnaissance, lecture,
  garde qui affiche le pack, dialogue sans élément ou base en panne,
  écriture jamais servie localement) ; Pest `EcransCoursTest` (objet de
  contenu, leçon < 50 Ko).
  **Lot 7 (HL5)** : la table `contenus` est remplie par les packs ; le
  chemin « pack » est exercé par `parcours-lot7.spec.ts`.

### HL2 — Tentatives et séances (avancé en partie au lot 2, écart n° 16)

- [x] `tentative.enregistrer` : QCM à une réponse, **recorrigé par le
  serveur** (`TentativeService`, `FormatQuestion::corriger`), même jeu
  d'exemples que la correction d'affichage de l'appareil
  (`tests/fixtures/questions.json`) ; question hors de l'examen, inconnue
  ou hors de la séance → refus avec sa phrase. Preuve : `GestesEleveTest`
  (A.14 n° 6, partiel), `FormatQuestionTest`, Vitest `questions.test.ts`.
- [x] `seance.terminer` : déjà terminée → acceptée sans rien rejouer ;
  séance d'un autre → refus. Séance du jour minimale (`SeanceService`).
- [x] **Les neuf types** par `tentative.enregistrer` (lot 3) : la charge
  porte la réponse dans la forme de son type (`FormatQuestion`, clés
  permises seulement, tailles bornées) ; score de 0 à 100 recalculé par le
  serveur, juste à 100 seulement ; indices utilisés comptés (bornés par la
  question). Même jeu d'exemples que l'appareil
  (`tests/fixtures/questions.json` : 57 corrections, auto-évaluations,
  normalisations, nombres). Preuve : `CorrectionServeurTest`,
  `FormatQuestionTest`, `FormatQuestionValidationTest`, Vitest
  `questions.test.ts`, `exercice-question.test.tsx`.
- [x] **`tentative.auto_evaluer`** (priorité 1, `depend_de` la tentative,
  libellé « Auto-évaluation d'une rédaction ») : une seule fois ; refus
  pour la réponse d'un autre ou une question qui se corrige seule. La
  séance relit aussi les auto-évaluations encore en file. Preuve :
  `AutoEvaluationTest` (3).
- [x] Correction contre la **version vue** (A.9) : une version est figée à
  chaque envoi en relecture (énoncé, données, réponse, indices, corrigé
  ensemble) ; la tentative porte le numéro vu ; une version renvoyée ou
  inventée est refusée ; une nouvelle version ne recorrige rien ; une
  question retirée n'est plus proposée, ses tentatives restent. Preuve :
  `CorrectionServeurTest` (A.14 n° 6).
- [x] L'objet `QuestionEleve` (`App\Support\PresentationQuestion`) : la
  version publiée, éléments mélangés par le serveur (stable par question,
  jamais l'ordre de la réponse) ; le même ira dans les packs (lot 7). La
  leçon embarque ses mini-questions publiées (`lecon.questions`).
- [x] **Séance complète en mode avion** (A.14 n° 24) : Playwright
  `parcours-lot3.spec.ts`.

### `lecon.progression` (A.6, lot 2)

- [x] « Compris / à revoir » et position de lecture, chaque champ daté de
  sa saisie : **la plus récente gagne**, quel que soit l'ordre de
  réception (`ProgressionService`, table `progressions_lecons`). Un geste
  à l'ouverture de la leçon, puis un par palier de lecture (25, 50, 75,
  100 %) : pas une opération par pixel défilé. Preuve : `GestesEleveTest`
  (A.14 n° 10).

  Ce que le lot 1 laisse au lot 2 : les blocs **image**, **tableau** et
  **mini-question** n'existent pas encore dans le format (images : stockage
  et conversion WebP à décider avec les packs ; mini-question : lot 3). Les
  ajouter, c'est les ajouter **aux deux autorités et au jeu d'exemples** en
  même temps.

### Lot 4 (pas de lot HL propre, A.13) — `signalement.creer` et annales

- [x] **`signalement.creer`** (A.6, priorité 3, libellé « Signalement
  d'une erreur ») : `SignalementService::creer` — cible visible de
  l'élève (question, leçon, annale ; `CatalogueEleve`), version vue,
  motif de `MotifSignalement`, message de 500 caractères au plus ;
  **10 par jour** au plus, compté au jour de la saisie ; même `uuid`
  deux fois → un seul signalement. Composant `SignalerErreur`
  (`components/signaler-erreur.tsx`) sous chaque question (séance,
  mini-question, annale), leçon et annale : passe par `enregistrer()`,
  donc part au retour du réseau. Preuve : `SignalementsTest` (8),
  Vitest `signaler-erreur.test.tsx`.
- [x] **Objet de contenu `SujetEleve`** (A.4) : `App\Support\PresentationSujet`
  et `lib/contenu/sujets.ts` — la version publiée de la structure (parties,
  barèmes, consignes) et la version publiée de chaque question
  (`PresentationQuestion`) ; une question retirée n'est pas livrée. La
  fiche `eleve/annale` ne reçoit que lui : le pack du lot 7 le rangera tel
  quel. Preuve : `AnnalesEleveTest`.
- [x] **Liste blanche** : `/eleve/annales` (liste et fiches) et
  `/eleve/signalements$` gardés hors ligne d'après leur copie ; le
  document original est servi sous `/eleve/documents/annales/…`, **hors**
  de la liste blanche (le service worker ne copie pas un PDF de plusieurs
  Mo) ; hors ligne, « Ouvrir le document » ouvre le dialogue « Cet écran
  demande une connexion ». Preuve : `AnnalesEleveTest` (règle de la liste
  blanche appliquée à l'adresse du document).
- [x] Réponses d'entraînement sur une annale : `tentative.enregistrer`
  sans séance, mode `entrainement`, recorrigées contre la version vue
  (inchangé depuis HL2). Preuve : `AnnalesEleveTest`.
- [x] **Les annales dans les packs** (lot 7, HL5) : élément `annale:<uuid>`
  (`sujet` + `duree_epreuve`), ouvert hors ligne depuis le pack, en
  lecture, en entraînement ou en examen (`?mode=`). Preuve : `PacksTest`,
  Vitest `packs.test.ts`, `parcours-lot7.spec.ts`.

### HL3 — Examen blanc (A.8, lot 5)

- [x] **Sauvegarde continue** : `lib/examen-blanc/passage.ts` écrit dans
  la table Dexie `examens_blancs` **à chaque geste** (réponse, changement de
  question), jamais sur un minuteur ; rouvrir l'application rouvre l'examen
  à la question en cours (« Examen repris ») : bandeau « Examen blanc en
  cours » dans tout l'espace élève (`BandeauExamenEnCours`), reprise depuis
  la fiche (`?mode=examen`). Preuve : Vitest `examen-blanc.test.ts` (A.14
  n° 20), Playwright `parcours-lot5.spec.ts` (onglet fermé, repris).
- [x] **Chronomètre** (HL-D5, « conditions réelles ») : temps restant
  calculé depuis l'heure de début (`tempsRestantMs`), jamais additionné ;
  le temps court application fermée ; à la fin du temps, l'examen se
  termine seul, l'heure de fin étant celle de la fin du temps. Preuve :
  Vitest (A.14 n° 21). Mode « entraînement » avec pause : pas au lot 5.
- [x] **Horloge** : recul (> 1 min sous la dernière heure vue) ou saut de
  plus de 5 min pendant que l'écran tourne (écart entre `Date.now()` et
  `performance.now()`) → **signalé** sur le résultat ; côté serveur, aussi
  un examen plus long que sa durée (+ 5 min) ou fini avant d'avoir
  commencé, et l'horloge suspecte de la synchronisation. Jamais sanctionné.
- [x] **Fin** : correction d'affichage immédiate (`noteExamen`, jumelle de
  `NoteExamen`), puis `examen_blanc.terminer` (priorité 0, `uuid` de
  l'examen) ; « en attente d'envoi » jusqu'à l'accusé (table
  `acquittees`) ; la note du serveur fait foi, un écart est expliqué sur le
  résultat. La ligne quitte `examens_blancs` à l'envoi : le service worker
  n'active une nouvelle version que sans examen en cours (A.3.1). Carte de
  partage dessinée sur l'appareil (hors ligne). Preuve :
  `ExamenBlancHorsLigneTest` (A.14 n° 7), Vitest.
- [x] **Lancer un examen hors ligne depuis un pack** (lot 7) : la fiche
  d'annale s'ouvre depuis le pack avec `?mode=examen` (`lib/contenu/source.ts`,
  `completer`). Preuve : Vitest `packs.test.ts` (« les écrans s'affichent
  depuis le pack »).

### HL4 — Jauge, séances pré-calculées, trace (A.10, lot 6)

- [x] **Jauge hors ligne** (HL-D7) : maîtrise et jauge calculées par
  `App\Services\MaitriseService` seulement. `GET /eleve/instantane`
  (`TableauDeBordEleveService::instantane`, `no-store`, jamais copié par
  le service worker) donne la jauge, la série et les séances préparées ;
  l'appareil les range dans la table Dexie `progression`
  (`lib/progression/locale.ts`). L'accueil et « Ma progression »
  affichent **la plus récente** des deux jauges du serveur (page ou
  gardée, `calcule_le`) et « N réponses pas encore comptées » (les
  `tentative.enregistrer` du profil encore en file). L'instantané est relu
  à l'ouverture de ces écrans en ligne et **chaque fois que la file se
  vide** (`rafraichirInstantane`, `lib/hors-ligne/index.ts`). Preuve :
  Vitest `progression.test.ts` (9), Pest `SeancesPrepareesTest`,
  `JaugeScenarioTest` (jauge relue par la route de l'appareil).
- [x] **Séances préparées d'avance** : le serveur en tient toujours
  **trois** (`SeanceService::aVenir`, `seances.jour` vide, `rang` 1 à 3),
  sans question en double ; « Commencer » en ligne ouvre la première — la
  même que l'appareil a gardée. Leurs props sont celles de l'écran
  (`SeanceService::props`), rangées dans `contenus` sous `seance:<uuid>`
  (comme un pack, A.4) : hors ligne, « Commencer » ouvre la suivante non
  terminée (`prochaineSeanceLocale`, `afficherDepuisLaBase`) ; aucun choix
  de questions sur l'appareil. Une réponse comptée **remplace** les
  séances préparées (`remplacee_le`), sans les supprimer : un appareil
  resté hors ligne y répond encore, elles prennent le jour du premier
  geste (`SeanceService::demarrer`). Une séance encore citée par la file
  reste sur l'appareil. Preuve : Pest `SeancesPrepareesTest` (8), Vitest.
- [x] **Trace** : la série est calculée par `MotivationService`, au jour
  du geste (`saisi_le`) ; l'appareil ajoute les jours de ses réponses
  encore en file (« commencé », jour compté, « compte provisoire »), le
  serveur confirme à la synchronisation (`traceAvecLocal`). Preuve :
  Vitest, Pest `MotivationTest` (jour reçu deux jours plus tard).
- [x] **Trois séances par matière téléchargée** (lot 7, lève l'écart
  n° 23) : `GET /eleve/instantane?matieres=maths,…` (les packs présents)
  rend `seances_matieres` ; `SeanceService::aVenir($eleve, $profil,
  $matiere)` les prépare (`seances.matiere_id`) ; hors ligne, « M'entraîner »
  sur la page d'une matière ouvre la sienne (`prochaineSeanceLocale(…,
  slug)`), sinon une séance toutes matières. Preuve : Pest `PacksTest`
  (« trois séances préparées de plus par matière »), Vitest, parcours lot 7.
  Contrôle sur vrai téléphone : `A_TESTER.md`, lot 6 et lot 7.

### HL5 — Packs (A.5, lot 7)

- [x] **Génération** — `App\Services\PackService` (seule autorité sur le
  contenu d'un pack) : pour une épreuve (examen, série, filière, matière),
  la page de la matière (`matiere:<cle du pack>`), chaque leçon publiée
  (`lecon:<uuid>`, objet de contenu + contexte), la fiche de chaque
  chapitre (`fiche:<id>`, qui **cite** ses leçons, écart n° 25) et chaque
  annale publiée (`annale:<uuid>`). Les props viennent des **mêmes
  fonctions** que les routes en ligne (`PresentationCours`, extrait de
  `CoursController` et `LeconController` ; `LeconController::contenu` ;
  `PresentationSujet` ; `AnnaleController::dureeEpreuve`). Composé pour un
  **profil fictif**, jamais pour un élève : aucune donnée personnelle.
  Empreinte par élément (xxh128 du JSON), version = empreinte de la liste,
  morceaux d'environ 500 Ko, poids **compressé** calculé (gzip). Tables
  `packs`, `pack_elements` (JSON brut, renvoyé sans être décodé),
  `packs_eleves`. Regénéré **en file** (`GenererPack`, unique tant qu'il
  attend) à chaque publication, retrait ou correction d'une leçon, d'une
  question ou d'une annale de la matière ; `php artisan packs:generer`
  (déploiement, et chaque nuit à 3 h). Preuve : `PacksTest` (contenu =
  props des écrans, même pack pour deux élèves, morceaux).
- [x] **Téléchargement par morceaux, reprise** — `lib/hors-ligne/packs.ts`
  (`telechargerPack`) : manifeste (`POST …/prendre` la première fois,
  `GET …/manifeste` ensuite), puis les morceaux ; chaque morceau reçu est
  rangé aussitôt dans `contenus` ; ce qui doit venir, ce sont les éléments
  dont l'empreinte locale diffère : une reprise après coupure repart donc
  du morceau suivant. Un pack qui change pendant le téléchargement (409)
  repart du nouveau manifeste sans redemander ce qui est rangé. Preuve :
  Vitest `packs.test.ts` (A.14 n° 22).
- [x] **Différentiel** — moins de la moitié d'un morceau à refaire : les
  éléments un à un (`POST …/elements`), sinon le morceau entier ; un
  élément retiré du manifeste est effacé de l'appareil. Le battement
  (`GET /sync/etat`, en-tête `X-Packs: cle@version,…`) annonce seulement
  les packs qui ont changé ou qui expirent (« Mise à jour disponible ») ;
  la mise à jour reste **demandée par l'élève**. Preuve : Pest `PacksTest`
  (A.14 n° 8 : seule l'annale corrigée change d'empreinte, mise à jour
  < 20 Ko), Vitest.
- [x] **Droits et expiration** (HL-D3, HL-D4) — `App\Support\DroitsPacks`,
  seule autorité : pack hors de son examen → 404 ; gratuit : **un** pack au
  choix (le supprimer libère la place) ; abonné : tous les packs de son
  examen, expiration fin d'abonnement + 7 jours, avancée à chaque
  synchronisation ; expiré → plus de mise à jour (403, phrase pour
  l'élève). Les abonnements arrivent au lot 9 : `SourceAbonnements`
  (`AucunAbonnement` d'ici là). Hors ligne, un pack expiré ne s'affiche
  plus (horloge de l'appareil, acceptée). Preuve : Pest `PacksTest` (A.14
  n° 9 : gratuit, autre examen, abonné puis expiré), Vitest.
- [x] **Écran « Téléchargements »** (`pages/eleve/telechargements.tsx`,
  `/eleve/telechargements`, dans la liste blanche) : un pack par matière,
  contenu et **poids avant** de télécharger, progression, « Reprendre »,
  « Mettre à jour », « Supprimer », place utilisée et libre
  (`storage.estimate()`), `storage.persist()` après le premier pack ;
  invitation « Réviser … sans réseau » sur la page de chaque matière.
  Entrée « Téléchargements » dans la barre latérale et dans « Qui révise ? »
  (mobile). Preuve : `ecrans-lot7.spec.ts`.
- [x] **Lecture depuis le pack** — `lib/contenu/source.ts` : la matière, une
  leçon, une fiche (assemblée), une annale (avec son mode) s'ouvrent hors
  ligne depuis le pack, avec les props mêmes du serveur ; ce qui est
  personnel arrive vide (état de lecture, scores). Une page de l'espace
  élève **jamais copiée** et rechargée hors ligne : le service worker sert
  la coquille d'une autre copie, marquée `<meta name="ecran-local">`, et
  l'application rouvre l'écran depuis la base locale (écart n° 28). Preuve :
  Vitest, `parcours-lot7.spec.ts`.
- [~] **Médias** (`medias-<pack>`, option « sans images ») : le manifeste
  porte `medias` et `taille_sans_images`, mais le format des blocs n'a pas
  encore de bloc image (écart n° 24) : rien à ranger, l'option ne
  s'affiche pas. À brancher avec le premier bloc image.

### HL6 — Profils, code local, session longue (A.7, lot 7)

- [x] **Plusieurs profils par téléphone, code à 4 chiffres** —
  `lib/hors-ligne/profils.ts` : 4 profils au plus (table `profils`), code
  gardé en **empreinte PBKDF2 salée** (100 000 itérations), 5 essais
  libres puis une attente qui double (30 s … 15 min). Écrans :
  « Qui révise ? » (`components/hors-ligne/profils-telephone.tsx`, ouvert
  par la pastille du profil : garder son profil avec un code, changer de
  profil, « Ajouter un profil », Téléchargements, Mon compte) ; la
  connexion propose les profils « Déjà sur ce téléphone ». Preuve : Vitest
  `profils.test.ts`, `ecrans-lot7.spec.ts`.
- [x] **Jeton de profil** — `AppareilService` : un élève rattaché reçoit
  une fois, au battement, un jeton propre au téléphone (empreinte SHA-256
  dans `appareil_profils`), valable **30 jours glissants** (HL-D10), retiré
  à la déconnexion (« Se déconnecter » = quitter le téléphone ;
  « Ajouter un profil » = garder le sien). Jamais pour le personnel, ni sur
  un ordinateur partagé. `POST /appareil/profils/basculer` (sans session,
  `throttle:basculer-profil`, une seule réponse pour tous les refus,
  journal `profil.bascule`) ouvre la session du profil. Hors ligne, le
  profil devient actif sur l'appareil (copies et file du profil) et la
  session suit au retour du réseau (`bascule_en_attente`). Preuve : Pest
  `ProfilsAppareilTest` (14).
- [x] **Réponses de chaque profil, au bon nom** (lève l'écart n° 9) — le
  moteur envoie aussi les gestes des autres profils du téléphone, avec leur
  jeton (`profils: {auteur: jeton}`) ; `SynchroService` les exécute **en
  tant que** leur auteur après avoir vérifié le jeton ; sans jeton valable,
  `reporte`. Preuve : Pest `ProfilsAppareilTest` (A.15 n° 4 côté serveur),
  Vitest `moteur.test.ts`, `parcours-lot7.spec.ts` (deux profils, hors
  ligne, chacun ses réponses).
- [x] **Ordinateur partagé** (HL-D9, précision du 2026-10-30) — case
  « Ordinateur partagé — ne rien garder » à la connexion : session jusqu'à
  la fermeture du navigateur (`OrdinateurPartage`), aucun jeton de profil,
  aucun profil local, aucun pack, aucune copie d'écran (le service worker
  reçoit `garder: false`). « Mon compte › Appareils » : les appareils du
  compte, « Retirer ». Preuve : Pest `ProfilsAppareilTest`.

### HL7 — Budgets (A.11, lot 7)

- [x] **Mesurés par des tests qui échouent au-delà du budget** —
  `tests/visuel/budgets.spec.ts` (3G lente, processeur ×4, réponses
  compressées en gzip comme par le serveur web) : coquille de l'espace
  élève, une tentative, un lot de 50 tentatives, battement ; Pest
  `PacksTest` : mise à jour d'un pack après correction d'un corrigé,
  battement. Mesures : B.4 n° 25.
- [x] **Pack d'une matière sans images < 2 Mo (objectif)** : packs de
  démonstration entre 1 et 4 Ko compressés (contenu fictif, quelques
  leçons) ; à remesurer avec le vrai contenu des matières phares
  (`php artisan packs:generer` affiche chaque poids).

### Lot 8 (pas de lot HL propre, A.13) — pages publiques et démarrage

- [x] **Les pages publiques restent hors de la liste blanche** (niveau C) :
  `/`, `/sujets`, `/sujets/{slug}`, `/sitemap.xml`, `/robots.txt`,
  `/partage/*.png` ne sont ni copiées ni servies hors ligne ; hors ligne,
  un document public reçoit la page de repli (A.3.7). Rien de personnel
  n'y est affiché : les copies par utilisateur (`pages-u<id>`) n'en
  contiennent pas. `config/hors_ligne.php` inchangé.
- [x] **La question jouable de la vitrine ne passe pas par la file** :
  un visiteur n'est pas un élève (écart n° 30). Preuve : Playwright
  `ecrans-lot8.spec.ts`, « la question jouable ne met rien dans la file
  d'opérations » (base locale `operations` vide après « Vérifier »).
- [x] **Installer depuis la vitrine** (A.3.2) : le bouton « Installer
  N'karamögö » (`beforeinstallprompt`), la notice iPhone, ou le menu du
  navigateur — composant `components/installation.tsx`, partagé avec
  « Mon compte › Affichage ». Le service worker s'inscrit dès la vitrine
  (inchangé depuis le lot 0) : un visiteur qui installe a déjà la coquille.
- [x] **Habillages chargés avec leur page** (écart n° 31) : le rattrapage de
  l'échec d'import (A.3.3) couvre aussi l'habillage (`chargerModule`) ; le
  précache du service worker contient leurs fichiers (tout le manifeste
  Vite) : hors ligne, un écran gardé retrouve son habillage. Preuve :
  `hors-ligne.spec.ts`, `parcours-lot3.spec.ts` et `parcours-lot7.spec.ts`
  (mode avion) verts après le changement ; Vitest `chargement-page.test.ts`.
- [x] **Rendu serveur de la vitrine seulement** (écart n° 32, DEVBOOK point
  23) : les pages `vitrine/*` arrivent construites par le serveur ; les
  espaces connectés, servis hors ligne par le service worker, ne passent
  jamais par le processus Node (`Habillages::renduServeur`). Sur une page
  construite par le serveur, les scripts partent après l'affichage ; le
  filet de démarrage (A.3.3) compte alors ses 12 secondes **à partir du
  chargement de la page**, pas de son début. Preuve : Pest
  `RenduServeurTest` (aucun appel pour la connexion et l'espace élève ;
  processus en panne → page construite par le navigateur, scripts non
  différés).

### Lot 9 (pas de lot HL propre, A.13) — abonnements

- [x] **Droits d'abonné des packs en service** (HL-D3, HL-D4) :
  `SourceAbonnements` est désormais `App\Services\AbonnementService`
  (fin de la période en cours) ; `DroitsPacks` n'a pas changé de règle :
  abonné = tous les packs de son examen, expiration fin d'abonnement + 7
  jours, avancée à chaque synchronisation. Preuve : Pest `PacksTest`
  (inchangé, vert), `DroitsAbonneTest`.
- [x] **Variante « libre » des packs** (écart n° 33) : une annale dont le
  corrigé est réservé aux abonnés a deux éléments sous la même clé —
  `complet` et `libre` (`PresentationSujet::sansCorrige` : la bonne réponse
  reste, les étapes partent, `corrige_verrouille` le dit). Chaque variante
  a sa version (`packs.version`, `packs.version_libre`) ; les deux éléments
  d'une annale sont dans le même morceau. Le serveur sert à chacun la
  variante qui lui revient (`DroitsPacks::variante`) ; le battement annonce
  la version de **sa** variante : un élève qui s'abonne voit « Mise à jour
  disponible » et ne retélécharge que les annales concernées. L'écran ne
  sait pas d'où vient l'annale (A.4) : en ligne comme depuis un pack, la
  même carte « Corrigé détaillé avec l'abonnement ». Preuve : Pest
  `DroitsAbonneTest` (« le pack libre n'emporte pas les corrigés
  réservés », manifeste, morceau, 409, battement, différentiel).
- [x] **Examens blancs gratuits décomptés hors ligne** : deux par mois sans
  abonnement. Le serveur envoie avec chaque page élève `droits`
  (`DroitsAbonne::pourAppareil` : abonné, fin, examens reçus ce mois) ; la
  copie hors ligne de la page le garde ; l'appareil y ajoute les examens
  commencés ici et pas encore reçus (table `examens_blancs` et opérations
  `examen_blanc.terminer` en attente, `lib/abonnement.ts`). La limite se
  tient **au lancement** ; le serveur ne refuse **jamais** la note d'un
  examen passé (A.1 : rien ne se perd). Horloge de l'appareil acceptée,
  comme pour l'expiration des packs (A.5). Preuve : Vitest
  `hors-ligne/abonnement.test.ts`, Pest `DroitsAbonneTest`.
- [x] **Deux appareils par abonnement** (HL-D8, « révocation, pas de
  blocage ») : au-delà de deux appareils actifs (contact de moins de 30
  jours), un abonné ne prend ni ne met à jour de **pack d'abonné** ; tout le
  reste marche. « Téléchargements », « Mon abonnement » et « Mon compte ›
  Appareils » le disent et mènent au retrait. Preuve : Pest
  `DroitsAbonneTest` (HL-D8). Vrais téléphones : `A_TESTER.md` § 7.
- [x] **Paiement, abonnement, code : niveau C** (A.2) : `/eleve/abonnement`,
  `/eleve/paiements/…` hors de la liste blanche (`config/hors_ligne.php`
  inchangé) ; hors ligne, la garde de navigation ouvre « Cet écran demande
  une connexion » (A.3.7). Aucun geste de paiement ne passe par la file :
  un paiement se fait en ligne, en direct avec l'opérateur.

### Lot 10 (pas de lot HL propre, A.13) — tuteur N'karamögö

- [x] **Tuteur : niveau C** (A.2) : `/eleve/tuteur` et
  `/eleve/tuteur/…` hors de la liste blanche (`config/hors_ligne.php`
  inchangé) ; hors ligne, la garde de navigation ouvre « Cet écran demande
  une connexion » (A.3.7) — depuis la barre latérale comme depuis la carte
  de l'accueil (lien Inertia). Preuve : liste blanche inchangée, garde
  existante (`hors-ligne.spec.ts`, inchangé, vert).
- [x] **« Explique-moi » et « Je ne comprends pas cette étape » sans clic
  mort** : le bouton vérifie `horsLigneSur()` avant tout et ouvre le même
  dialogue (`ouvrirEcranIndisponible('connexion_requise')`) ; l'élève reste
  sur sa séance, son annale ou sa leçon (A.3.7). Une coupure **pendant**
  la réponse : ce qui est écrit reste, message « La connexion a coupé… » ;
  le serveur finit la réponse et la garde (`ignore_user_abort`), « Mon
  tuteur » la montre au retour. Preuve : Vitest `tuteur/flux.test.ts`
  (réseau absent, flux interrompu) ; vrai téléphone : `A_TESTER.md`
  § 7 bis.
- [x] **Rien par la file d'opérations** (écart n° 34) : une demande au
  tuteur et « Signaler cette réponse » partent en direct, comme un
  paiement (lot 9). La réponse d'une séance, elle, part toujours par la
  file (`tentative.enregistrer`) : le tuteur ne lit que la réponse que
  l'écran lui passe, et ne corrige rien (A.6 : le serveur recorrige).
- [x] **Poids** (A.11, B.6 « fragment commun ») : le panneau du tuteur
  (fil, flux, lecteur des formules du texte) est chargé **au premier
  appui** (`React.lazy`) : la question jouable de la vitrine reste à
  0,35 Ko (elle importe `ExerciceQuestion`) ; la coquille de l'espace élève
  ne change pas (la carte de l'accueil est un lien). Preuve : `npm run
  build` (`feuille-tuteur-*.js` 1,7 Ko, `use-tuteur-*.js` 12,6 Ko à part),
  `budgets.spec.ts`.

### Lot 11 (pas de lot HL propre, A.13) — parents, enseignants, établissements, devoirs

- [x] **Niveau C** (A.2 : « liaison parent · groupes et devoirs ») :
  `/parent/…`, `/enseignant/…`, `/etablissement/…`, `/eleve/groupes`,
  `/compte/parents` et `/console/etablissements/…` hors de la liste
  blanche (`config/hors_ligne.php` inchangé) ; hors ligne, la garde de
  navigation ouvre « Cet écran demande une connexion » (A.3.7), depuis la
  barre latérale comme depuis la carte « Mes devoirs » de l'accueil élève
  (lien Inertia). Preuve : liste blanche inchangée, garde existante
  (`hors-ligne.spec.ts`, inchangé).
- [x] **Un devoir est une séance** (écart n° 35) : « Commencer » (en
  ligne) crée **une fois** la séance du devoir (`seances.devoir_id`,
  unique par élève et devoir) et ouvre `/eleve/seances/{uuid}`, déjà
  gardé ; ses réponses partent par `tentative.enregistrer`, sa fin par
  `seance.terminer` — les mêmes services qu'une séance du jour, le serveur
  recorrige (A.6). Une fois commencé, le devoir se finit en mode avion ;
  rendu après l'échéance : accepté, marqué « en retard ». La séance d'un
  devoir n'est **jamais** la séance du jour (`SeanceService::enCours`,
  séances préparées, « séance faite aujourd'hui » l'excluent). Preuve :
  Pest `Organisation/GroupesEtDevoirsTest` (« un devoir de questions
  publiées ; l'élève le fait comme une séance, par la file »). Vrai
  téléphone : `A_TESTER.md` § 4, lot 11.
- [x] **Rejoindre un groupe, lier un parent, payer pour un enfant :
  en direct** (comme un paiement, lot 9) : ce sont des gestes de compte,
  limités en débit (`throttle:code-groupe`, `throttle:code-liaison`), dont
  la réponse (le groupe existe-t-il ? le code est-il valable ?) n'a de sens
  qu'en ligne. Rien n'entre dans la file d'opérations.
- [x] **Données minimales** : la copie hors ligne de la séance d'un devoir
  porte son titre, le nom du groupe et l'échéance, jamais les autres
  élèves ; un élève ne voit jamais la liste de son groupe (décision 5).

### Lot 12 (pas de lot HL propre, A.13) — culture générale, ressources externes, communauté encadrée

- [x] **Culture générale : niveau A** (A.2) : la question du jour et les
  quiz se répondent par `tentative.enregistrer` (le serveur recorrige),
  la fin d'un quiz par `seance.terminer` — les mêmes services qu'une
  séance. Un quiz est une séance marquée `culture`, **jamais la séance du
  jour** (portée `Seance::duJour()`, qui exclut aussi les devoirs). La
  culture n'entre ni dans la maîtrise ni dans la jauge
  (`MaitriseService::apresTentative`) : une réponse de culture ne périme
  pas les séances préparées. Preuve : Pest `Culture/CultureTest` (« par la
  file : compté une fois, recorrigé, sans toucher à la maîtrise »).
- [x] **Culture générale hors ligne (HL4 étendu)** : l'instantané porte un
  **quiz préparé** (`seances_matieres.culture`, rangé comme les séances
  d'une matière téléchargée : « Lancer un quiz » hors ligne ouvre
  `prochaineSeanceLocale(…, 'culture')`) et la **question du jour d'hier
  à dans cinq jours** (`culture_jours`, table `contenus`, paquet
  `culture`) : hors ligne, la carte prend celle du jour **de l'appareil**
  (`useQuestionDuJour`). L'écran `/eleve/culture` entre dans la liste
  blanche (copie datée, niveau B). Preuve : Pest (« un quiz est préparé
  dans l'instantané », sept jours) ; vrai téléphone : `A_TESTER.md`, lot 12.
- [x] **Ressources externes dans les packs** (A.4 : le rendu ne dépend pas
  de la source) : les ressources vérifiées voyagent dans l'objet de la
  leçon (`LeconController::contenu`) ; vérifier, retirer ou un lien cassé
  regénère le pack de la matière (différentiel : la seule leçon change).
  Hors ligne, toucher un lien ouvre « Cet écran demande une connexion »
  (A.3.7), jamais un clic mort. Preuve : Pest `Ressources/RessourcesTest`
  (« la leçon du pack porte la ressource ») ; ⚠ `packs:generer` au
  déploiement.
- [x] **Fil du groupe : niveau C** (A.2 : « groupes et devoirs ») :
  `/eleve/groupes/{groupe}/fil` et `/enseignant/…/fil` hors de la liste
  blanche ; publier, signaler et modérer partent **en direct** (écart
  n° 36). Hors ligne, « Publier » et « Signaler » ouvrent « Cette action
  demande une connexion » et **le brouillon reste** sur l'appareil
  (`lib/communaute/brouillon.ts`, à chaque frappe, par auteur, groupe et
  question) ; un identifiant par envoi : un double appui ne publie qu'une
  fois. Preuve : Vitest `communaute/lot12.test.ts` ; Pest (« le même envoi
  reçu deux fois ne publie qu'un message »).
- [x] **Poids** (A.11) : la carte « La question du jour » de l'accueil
  montre l'énoncé en texte ; l'ardoise et le lecteur de formules arrivent au
  premier appui (`React.lazy` ; le service worker garde le fragment, donc
  hors ligne aussi). Sans cela la coquille passait à 410 Ko. Preuve :
  `budgets.spec.ts`.
- [x] **Données minimales** : les élèves ne voient que des pseudos (décision
  du 2026-11-18) ; aucun numéro, lien ni e-mail ne passe le filtre
  (`FiltreFil`) ; la carte de partage du quiz porte le prénom seul et
  s'ouvre sans réseau (dessinée sur l'appareil).

### Lot 13 (pas de lot HL propre, A.13) — console plateforme

- [x] **Niveau C** (A.2 : « console plateforme ») : `/console/activite`,
  `/console/contenu`, `/console/revenus`, `/console/impact` (et son
  rapport), `/console/journal`, `/console/personnel` hors de la liste
  blanche (`config/hors_ligne.php` inchangé) ; la console est un espace du
  personnel (session de 12 h), jamais ouvert sur un téléphone d'élève.
  Hors ligne, la garde de navigation ouvre « Cet écran demande une
  connexion » (A.3.7). Preuve : liste blanche inchangée,
  `hors-ligne.spec.ts` inchangé.
- [x] **Le rapport PDF est un téléchargement** (`Content-Disposition:
  attachment`, `Cache-Control: no-store, private`) : le service worker ne
  le garde pas, aucune donnée de la plateforme ne reste dans un cache.
  Preuve : Pest `Console/PlateformeTest` (en-têtes), Playwright
  `ecrans-lot13.spec.ts` (« le bouton télécharge un PDF »).
- [x] **Rien de nouveau sur l'appareil de l'élève** : le relevé de la
  jauge se fait sur le serveur (`jauges:relever`), à partir des maîtrises
  que la file d'opérations a déjà tenues à jour ; une réponse faite hors
  ligne et synchronisée après le dimanche compte au relevé suivant (au
  jour du geste pour l'activité, `series_jours`, A.6). Aucune opération
  ajoutée à la file.

### HL8 — Terrain (A.15, lot 14)

- [x] **Trois opérations de plus** (A.6), branchées comme les autres
  (`RegistreOperations::TYPES`, `libelles.ts`) : `avis.donner`
  (priorité 8, `EspaceEleve`), `diagnostic.envoyer` et `erreurs.signaler`
  (priorité 9, la plus basse : elles ne passent jamais devant une réponse ;
  permission `appareil.diagnostiquer`, élève seulement, écart n° 37).
  Seule autorité : `App\Services\TerrainService`. Un avis garde l'heure
  du geste (`saisiLe`), comme toute opération. Preuve : Pest
  `Terrain/TerrainTest` (17), `GestesEleveTest` (registre).
- [x] **Diagnostic et erreurs ne sont jamais refusés** : un refus
  s'afficherait à l'élève dans « À corriger » pour un geste qu'il n'a pas
  fait. Au-delà des plafonds (10 diagnostics et 30 erreurs nouvelles par
  appareil et par jour), ils sont acceptés et ignorés ; une erreur connue
  compte toujours. Seul un avis peut être refusé, avec sa phrase
  (numéro, lien, mot interdit, 5 par jour). Preuve : `TerrainTest`.
- [x] **« Cet appareil » se lit sur l'appareil** (`lib/terrain/diagnostic.ts`) :
  service worker (actif, en attente, première installation), stockage et
  sa protection (HL-D11), packs, file (en attente, à corriger, dernier
  envoi réussi), décalage d'horloge mesuré (A.3.6), navigateur, mémoire,
  réseau. `/compte/appareils$` entre dans la liste blanche (niveau B) :
  hors ligne, la liste des appareils vient de sa copie et « Cet appareil »
  se remplit quand même (écart n° 38). Le code court est choisi par
  l'appareil, il s'affiche donc sans réseau. Preuve : Vitest
  `terrain.test.ts` (14), captures `lot14/eleve-cet-appareil-*`.
- [x] **Erreurs captées** (`lib/terrain/erreurs.ts`) : `error`,
  `unhandledrejection`, échec d'import d'une page (A.3.3,
  `chargement-page.ts`) et geste passé « À corriger » sur échec
  technique répété (nouvel événement `anomalie` du moteur). Gardées dans
  `meta` (50 au plus, regroupées), écritures l'une après l'autre (deux
  erreurs simultanées s'écrasaient : trouvé par le test), confiées à la
  file dix secondes après la dernière. Rien sans élève connecté. Chemin
  seul, sans domaine ni paramètres ; le serveur masque numéros, adresses
  et jetons. Preuve : `terrain.test.ts`, `TerrainTest`.
- [x] **Console › Terrain** : niveau C (console), hors de la liste
  blanche. Preuve : `config/hors_ligne.php`.
- [ ] **Les 7 contrôles A.15 sur vrai matériel** : dans `A_TESTER.md`
  (§ 4, § 5 et § 7 quater), à dérouler pendant les essais (`TERRAIN.md`),
  après D11.

## B.4 Tests

*(cocher les lignes de A.14 au fur et à mesure)*

- [x] 1 — `SynchroIdempotenteTest` (4) : deux fois, dans un même lot, et
  l'envoi concurrent joué par une seconde connexion MySQL (sa ligne validée
  l'emporte, lecture verrouillante) ; un identifiant réutilisé par un autre
  compte ne révèle rien.
- [x] 2 — `SynchroVerdictsTest` (8) : refus mémorisé avec charge et motif,
  panne et report jamais mémorisés, dépendance refusée, type inconnu, charge
  invalide, permission manquante, appareil inconnu (409), lot > 50.
- [x] 3 — `SynchroEnTantQueLAuteurTest` (4) : deux profils sur un appareil,
  profil non rattaché → `reporte`, compte désactivé avant / après le geste,
  utilisateur courant rendu.
- [x] 4 — v4 refusé, v7 accepté (dans `SynchroVerdictsTest`).
- [x] 5 — `HorlogeTest` : les quatre cas, l'âge d'une saisie n'est pas un
  décalage, heure corrigée rangée.
- [x] 11 — `ServiceWorkerTest` (5), sur un faux manifeste (le test ne dépend
  pas d'un build).
- [x] 12 — `DemarrageInterrompuTest` (3), avec le manifeste de l'application.
- [x] 13 — Vitest : la file survit au redémarrage (`moteur.test.ts`).
- [x] 14 — Vitest : ordre `[priorite, uuid]` et `depend_de`.
- [x] 15 — Vitest : 401 = pause sans perte, reprise à la reconnexion ; 419 =
  jeton rafraîchi puis renvoi.
- [x] 16 — Vitest : UUID v7 monotones (même milliseconde, horloge qui recule).
- [x] 17 — Vitest : la fonction de `sw.js` (extraite entre ses marqueurs) et
  `ecrans.ts` répondent pareil sur 14 adresses, et leur code est identique.
- [x] 18 — Vitest : garde de navigation (`garde-navigation.test.ts`, 7).
- [x] 19 — Vitest : échec d'import, rechargement une fois en ligne, jamais
  hors ligne (`tests/js/chargement-page.test.ts`, lot 0 étape 2).
- [x] 6 — `CorrectionServeurTest` (13) : la version vue fait foi (une
  réponse juste en v1 le reste après la v2), version renvoyée ou
  inventée refusée, question retirée, chaque type recorrigé (score
  partiel compris), réponse mal formée à 0, trop grosse refusée, indices
  bornés, séance livrant la version publiée mélangée.
- [x] 7 — `ExamenBlancHorsLigneTest` (10) : note recalculée par le serveur
  (l'appareil disait 20, le serveur 10), tentatives `examen_blanc`
  recorrigées, même examen deux fois → une note, horloge douteuse signalée
  (trois cas) sans toucher à la note, version jamais publiée, réponse mal
  formée, durée absurde et annale retirée refusées, résultat gardé (404),
  verdict seulement avec la moyenne d'admission.
- [x] 20 — Vitest : examen rouvert à la bonne question, réponses gardées,
  après une nouvelle connexion à la base (`examen-blanc.test.ts`).
- [x] 21 — Vitest : chronomètre calculé depuis l'heure de début (fermée
  45 min → 45 min de moins), fin à la fin du temps.
- [x] 10 — progression : la saisie la plus récente gagne
  (`GestesEleveTest`, 3 tests).
- [x] 24 — séance complète hors ligne (`parcours-lot3.spec.ts`, lot 3) :
  élève neuf (BEPC, 30 min, 15 questions de tous les types), mode avion
  (`context.setOffline`) dès la première question, trois réponses,
  **rechargement** (copie de la séance : reprise à la 4ᵉ question, les
  réponses en file relues), la suite jusqu'au bilan (« gardées sur le
  téléphone »), aucune réponse reçue par le serveur ; retour du réseau →
  chaque tentative reçue **une seule fois**, toutes acceptées, aucun
  doublon. Le contrôle sur vrai téléphone reste dans `A_TESTER.md`
  (`setOffline` ne coupe pas le service worker comme un mode avion).
  Playwright `hors-ligne.spec.ts` rejoue toujours le socle.
- [x] 8 — `PackDifferentielTest` : dans `PacksTest` (« A.14 n° 8 ») —
  seule l'annale corrigée change d'empreinte ; manifeste + éléments
  < 20 Ko compressés.
- [x] 9 — `PackDroitsTest` : dans `PacksTest` (« A.14 n° 9 », trois tests) —
  gratuit, autre examen (404), abonné puis expiré (plus de mise à jour).
- [x] 22 — Vitest `packs.test.ts` : coupure au deuxième morceau, reprise au
  morceau suivant.
- [x] 23 — Vitest `packs.test.ts` : les packs survivent à la déconnexion
  d'un profil, pas ses réponses (gardées tant qu'elles sont en file).
- [x] 25 — `budgets.spec.ts` (2026-11-06, build, 3G lente, processeur
  ×4, gzip 6) : **coquille de l'espace élève 272 Ko** compressés au premier
  chargement (budget 500 Ko ; le précache du service worker suit en
  arrière-plan) ; **une tentative 334 octets** (2 Ko) ; **50 tentatives
  1 Ko** compressé (40 Ko : des gestes de même forme se compressent très
  bien) ; **battement 288 octets** (1 Ko, aussi dans `PacksTest`) ; **mise
  à jour d'un pack** après correction d'un corrigé < 20 Ko (`PacksTest`).
  Les polices ne sont pas comptées (A.11) : servies par le cache du
  navigateur et du service worker.

## B.5 Journal des écarts

*(chaque écart à cette spécification : ce qui a changé, pourquoi, avec la preuve)*

1. **2026-10-30 — Fichiers en TypeScript.** Le projet est en TypeScript (kit
   Laravel + React, décision DA1) : `app.jsx` → `app.tsx`, `lib/hors-ligne/*.js`
   → `*.ts`, `EcranIndisponible.jsx` → `components/ecran-indisponible.tsx`, etc.
   Seul `resources/service-worker/sw.js` reste en JavaScript (servi tel quel
   par `ServiceWorkerController`).
2. **2026-10-30 — Inertia v3.** A.3.3 et A.3.7 ont été écrits pour Inertia v2.
   En v3 : `router.cancel()` devient `router.cancelAll()`, les événements
   `exception` et `invalid` deviennent `networkError` et `httpException`, et le
   plugin `@inertiajs/vite` résout les pages lui-même. Le rattrapage de l'échec
   d'import (A.3.3) passe donc par un `resolve` fourni explicitement à
   `createInertiaApp`. À valider à l'étape 2 du lot 0.
3. **2026-10-30 — Précache des polices.** Les polices (Sora, Lexend) sont
   importées depuis Fontsource par `app.css` : leurs fichiers figurent dans
   `public/build/manifest.json` comme les autres ressources, `PRECACHE` (A.3.1)
   n'a rien d'autre à lire. Fontsource livre aussi des WOFF que les navigateurs
   visés ne demandent jamais : les écarter du précache (`.woff`, `.ttf`), pour
   ne pas faire payer à l'élève des fichiers inutiles. (Corrige la première
   version de cet écart, écrite quand les polices passaient encore par
   l'option `fonts` du plugin et un `fonts-manifest.json`.)
4. **2026-10-30 — Polices de la v2.** Sora et Lexend sont remplacées par
   Geist (variable, une seule police pour toutes les graisses) et Instrument
   Serif italique (`DESIGN.md` § 3). Même mécanisme : fichiers dans le
   manifeste du build, WOFF à écarter du précache — Instrument Serif en
   livre aussi. Poids à précacher pour le français : 51,5 Ko.
5. **2026-10-30 — Polices de la v3.** Geist et Instrument Serif sont
   remplacées par Plus Jakarta Sans variable (une seule police) : 27,3 Ko à
   précacher pour le français. La photo de la vitrine
   (`public/images/vitrine/heros.webp`) n'est pas à précacher : la vitrine
   n'est pas un écran hors ligne.
6. **2026-10-30 — Polices de la v4.** Plus Jakarta Sans est remplacée par
   Bricolage Grotesque variable, fichier `opsz` (graisse + taille optique) :
   **76,9 Ko** à précacher pour le français (budget 120 Ko, `DESIGN.md` § 3).
   Même mécanisme (manifeste du build). Les illustrations de la vitrine
   (`public/images/vitrine/defaut/*.svg`, 17 Ko) ne sont pas à précacher, pour
   la même raison que la photo.

7. **2026-10-30 — Enregistrement de l'appareil au premier contact.** A.7 dit
   « à la première connexion » : la connexion est un formulaire Inertia qui
   ne peut pas rendre de jeton au JavaScript. L'appareil est donc créé au
   premier `GET /sync/etat` d'un profil élève (envoyé dès que l'élève devient
   le profil actif), qui rend son jeton une seule fois. Jeton haché (SHA-256)
   en base, en clair dans `meta` sur l'appareil et dans l'en-tête
   `X-Appareil` du battement.
8. **2026-10-30 — `envoye_le` dans un lot.** A.3.6 juge l'horloge suspecte
   si « l'âge de la mesure est négatif » : il faut deux heures lues sur la
   même horloge. Chaque lot porte aussi `envoye_le` (heure de l'appareil à
   l'envoi) ; `envoye_le` antérieur à `mesure_le` = horloge reculée.
9. **2026-10-30 — Un seul profil connecté par appareil au lot 0.** Le serveur
   n'exécute que les gestes du compte de la session ; ceux d'un autre profil
   du téléphone sont `reporte` jusqu'à sa connexion (A.7, « jamais attribués
   à un autre »). Le moteur n'envoie d'ailleurs que ceux du profil actif. Les
   profils multiples à code local arrivent au lot 7 (HL6).
10. **2026-10-30 — Précache.** Pas de cache `polices` séparé : les polices
    font partie du manifeste du build (écarts n° 3 à 6). À l'installation
    d'une nouvelle version, un fichier identique d'une version précédente est
    recopié, pas retéléchargé, et le précache passe par le cache HTTP (noms
    hachés, donc immuables) : l'élève ne paie que les fichiers qu'il n'a pas.
    Ne sont pas précachées les pages qui ne s'ouvrent qu'en ligne (vitrine,
    connexion, back-office, console, catalogue). Mesure : 59 fichiers,
    1 076 Ko bruts, ≈ 585 Ko compressés, dont 254 Ko de polices KaTeX.
11. **2026-10-30 — Clés des copies.** Les copies d'un écran (document et
    réponse Inertia) sont distinguées par un préfixe de chemin
    (`/__copie-document/eleve`, `/__copie-inertia/eleve`), pas par un
    fragment `#…` : l'API Cache ignore le fragment, et la réponse JSON
    remplaçait la page (vu à l'essai : un rechargement hors ligne affichait
    du JSON brut).
12. **2026-10-30 — Copie servie = hors ligne.** Une page ouverte d'après sa
    copie met le moteur « hors ligne » ; le premier contact réussi marque
    donc le retour du réseau, et l'écran de lecture s'actualise seul (une
    fois). L'actualisation vit dans un écouteur synchrone du moteur
    (`demarrerHorsLigne`), pas dans un effet React, qui pouvait sauter la
    transition. La balise `meta` de la copie est lue une fois puis retirée.
13. **2026-10-30 — Page de repli tenace.** Au retour du réseau, la page de
    repli vérifie qu'il répond (requête `HEAD`, jamais interceptée) avant de
    se recharger, puis réessaie toutes les 15 s : le premier essai, juste à
    l'événement `online`, échoue souvent encore.
14. **2026-10-30 — Pas de service worker sous `npm run dev`.** L'application
    ne l'inscrit pas en développement (`import.meta.env.DEV`) ; `/sw.js`
    reste un script de désinstallation pour un worker resté d'un build.
15. **2026-10-31 — Format des blocs posé au lot 1, pas au lot 2.** A.4
    prévoit `BlocsContenu` « à poser au lot 2 ». L'éditeur du back-office
    (lot 1) écrit les leçons : il fallait fixer le format avant qu'il ne
    produise une seule leçon, sinon le lot 2 aurait dû convertir un format
    déjà en base. Le fichier JS est `lib/contenu/blocs.ts` (TypeScript,
    écart n° 1). Le format reprend les noms de nœuds de TipTap (`paragraph`,
    `heading`, `bulletList`…) plus trois nœuds à nous (`formule`,
    `formuleBloc`, `encadre`) : l'éditeur l'écrit tel quel, sans
    conversion, et `ContenuBlocs` l'affiche sans TipTap (l'élève ne
    télécharge pas l'éditeur : 139 Ko compressés, dans le seul fragment de
    la page d'édition). Le back-office reste un écran **en ligne
    seulement** (niveau C, A.2) : il n'est pas précaché.

16. **2026-10-31 — Premiers gestes élève au lot 2, pas au lot 3.** Le
    critère du lot 2 (« premier exercice en moins de 60 s après
    l'inscription ») demande un exercice : `tentative.enregistrer` (QCM à
    une réponse seulement) et `seance.terminer` sont donc branchés dès ce
    lot, avec la correction du serveur. Ils passent par `enregistrer()`
    comme prévu (A.3.5). Mesuré par Playwright : premier exercice 4 à 7 s
    après la création du compte. Les autres types, les indices et les
    versions de questions restent au lot 3.
17. **2026-10-31 — Limite de débit propre à la synchronisation.** La file
    utilisait `throttle:120,1`, sans nom : Laravel compte alors toutes les
    routes limitées d'un même utilisateur dans un seul compteur. Après une
    séance (une requête par réponse), « Supprimer mon compte » ou
    « Changer de mot de passe » (`throttle:6,1`) répondaient 429. Limiteur
    nommé `synchro` (120 par minute, clé `synchro|<utilisateur>`).
    Preuve : `LimiteSynchroTest`.

18. **2026-10-31 — Indices et corrigé dans la question, versionnés avec
    elle.** PLAN § 6 prévoit des tables `indices` et `corriges`. Au lot 3,
    les indices et les étapes du corrigé sont des colonnes de la question
    et entrent dans chaque version figée : une correction d'indice ou de
    corrigé fait une nouvelle version, et la version vue par l'élève
    reste entière (A.9). Les corrigés de **sujets** d'annales (lot 4)
    auront leur propre place. `questions.version` disparaît : le numéro
    vu est celui de la version publiée (`versions_contenu`).
19. **2026-10-31 — Mélange des éléments par le serveur.** Appariement et
    remise en ordre arrivent mélangés dans l'objet de la question
    (`PresentationQuestion`), d'un ordre stable tiré de l'uuid : aucun
    hasard sur l'appareil, la même présentation en ligne et dans un pack.
20. **2026-10-31 — Lot 4 sans lot HL, mais pas sans hors ligne.** A.13 ne
    prévoit rien pour le lot 4 ; `signalement.creer` (A.6) y est livré,
    avec l'objet de contenu des annales (préparation de HL5) et leurs
    écrans dans la liste blanche. Le document original des annales reste
    **en ligne seulement** (niveau C de fait) : trop lourd pour une copie
    d'écran, il entrera éventuellement dans les packs avec les médias (A.5,
    option « sans images »).
21. **2026-10-31 — Réponses aux signalements lues une fois.** La réponse de
    l'équipe est marquée lue à l'ouverture de « Mes signalements » (une
    écriture sur un GET, pas un geste de l'élève : pas de file). Hors
    ligne, la copie de l'écran montre la dernière réponse connue.
22. **2026-11-05 — L'examen blanc vit sur la fiche de l'annale.** Le
    passage se fait sur `/eleve/annales/{uuid}?mode=examen` (déjà gardée
    hors ligne), en surcouche plein écran, plutôt que sur une page à part :
    une fiche ouverte en ligne suffit pour passer l'examen sans réseau. Le
    serveur ne voit l'examen qu'à la fin (`examen_blanc.terminer`), comme
    le prévoit A.8 ; l'`uuid` de l'examen est celui de l'opération
    (`NouveauGeste.uuid`, ajouté au moteur).

23. **2026-11-05 — Trois séances d'avance, pas « par matière
    téléchargée ».** A.10 prévoit les 3 prochaines séances de chaque
    matière téléchargée ; les packs n'arrivent qu'au lot 7. Au lot 6, le
    serveur prépare trois séances toutes matières confondues (le choix
    alterne déjà les matières) ; le découpage par matière viendra avec les
    packs. L'instantané passe par `GET /eleve/instantane` et non par
    `GET /sync/etat`, qui reste un battement de moins de 1 Ko (A.11).

24. **2026-11-06 — Pas encore de médias dans les packs.** A.5 prévoit les
    médias (WebP, `medias-<pack>`) et l'option « sans images ». Le format
    des blocs n'a pas de bloc image (lot 1, B.3) : le manifeste porte
    `medias: []` et `taille_sans_images = taille_octets`, l'option ne
    s'affiche que si un pack a des images. À brancher avec le premier bloc
    image, aux deux autorités du format (`BlocsContenu`, `blocs.ts`).
25. **2026-11-06 — La fiche cite ses leçons.** L'élément `fiche:<id>` porte
    la liste de ses leçons (`lecons_du_pack`), l'appareil l'assemble à
    l'affichage depuis les éléments `lecon:` : une leçon n'est téléchargée
    qu'une fois, et en corriger une ne change qu'elle (A.14 n° 8).
26. **2026-11-06 — Packs en base, pas en fichiers.** A.5 décrit des
    morceaux « compressés par le serveur web ». Les éléments sont gardés en
    base (`pack_elements.props`, JSON brut renvoyé tel quel), les morceaux
    assemblés à la demande ; le serveur web compresse la réponse
    (`Cache-Control: no-store` : pas de seconde copie dans le cache HTTP).
    Le poids affiché est celui des morceaux **compressés** (gzip 6), ce que
    l'élève paie.
27. **2026-11-06 — Jeton de profil (lève l'écart n° 9).** A.7 ne dit pas
    comment le serveur sait qu'un geste vient bien d'un profil du
    téléphone sans sa session : chaque profil a un **jeton** remis une fois
    au battement, présenté pour changer de profil sans mot de passe et pour
    envoyer ses gestes quand la session est celle d'un autre. Le code à 4
    chiffres reste local (il protège entre frères et sœurs) ; le jeton, lui,
    s'use en 30 jours sans usage et disparaît à la déconnexion.
28. **2026-11-06 — Coquille pour un écran jamais copié.** Une leçon ou une
    séance ouverte depuis le pack n'a pas de copie : rechargée hors ligne,
    elle tombait sur la page de repli. Le service worker sert la copie d'un
    autre écran de l'espace élève (l'accueil d'abord), marquée de l'adresse
    voulue (`<meta name="ecran-local">`) ; l'application l'ouvre depuis la
    base locale, sinon le dialogue « pas encore ouvert ».
29. **2026-11-06 — `offline` du navigateur.** A.3.9 décide « hors ligne »
    par l'échec d'une requête. Juste après une coupure, aucune requête n'a
    encore échoué : « Commencer » partait vers le serveur au lieu d'ouvrir
    la séance gardée. L'événement `offline` (et `navigator.onLine ===
    false`) fait passer l'indicateur hors ligne aussitôt ; il ne sert
    jamais à se croire **en** ligne. Une page lue dans la base locale
    (`source: 'pack'`) ne dit plus rien du réseau, et un retour arrière vers
    une page servie d'après sa copie garde l'heure de cette copie. Effet
    de bord trouvé par `hors-ligne.spec.ts` : le bandeau « Accueil au … »
    ne s'affichait plus après un rechargement hors ligne (il comptait sur le
    rendu provoqué par le passage « hors ligne », désormais antérieur) ;
    l'heure de la copie du document est maintenant observée
    (`useCopieDuDocument`). Et une visite Inertia vers un écran qui n'a
    qu'une copie **de document** (rechargé, adresse tapée) se sert de la
    page rangée dans ce document (`<script data-page>`).

30. **2026-11-07 — Question jouable de la vitrine, sans file.** A.3.5 veut
    que tout geste élève passe par `enregistrer()`. La question de la
    vitrine (lot 8, PLAN M1) est jouée par un **visiteur sans compte** :
    elle est corrigée sur l'appareil pour l'affichage (`ExerciceQuestion`
    sans `envoyer`), rien n'est rangé ni envoyé — il n'y a pas d'auteur à
    qui l'attribuer. Le visiteur le lit sous la question (« Votre réponse
    reste sur cet appareil »).
31. **2026-11-07 — Habillages chargés à la demande.** Les six habillages
    (vitrine, élève, back-office, console, connexion, compte) étaient tous
    dans le paquet de démarrage : la vitrine téléchargeait l'espace élève.
    Ils arrivent maintenant **avec leur page** (`resolve` de
    `createInertiaApp`, `lib/habillages.ts`), préchargés par le document
    (`App\Support\Habillages`, même jeu d'exemples). Le paquet de démarrage
    passe de 91 + 116 Ko à 63 Ko compressés (+ React). Même rattrapage
    qu'une page en cas d'échec d'import (A.3.3).

32. **2026-11-07 — Vitrine construite par le serveur, scripts après
    l'affichage.** Pour tenir le critère Lighthouse du lot 8, la vitrine
    passe par un rendu serveur (Inertia, processus Node) et, quand ce rendu
    a réussi, lance ses scripts une fois la page chargée et peinte
    (`App\Ssr\ScriptsDifferes`). Conséquences pour le hors ligne : le
    service worker s'inscrit depuis la vitrine **après** l'affichage (au
    lieu de dès l'analyse du document) ; le filet de démarrage (A.3.3)
    arme son délai au chargement de la page sur ces pages-là. Rien ne
    change pour les espaces connectés (aucun rendu serveur, scripts
    d'emblée). Processus Node absent : comportement d'avant le lot 8.
33. **2026-11-08 — Variantes d'un pack (lot 9).** A.5 veut un pack
    « identique pour tous » (aucune donnée personnelle). Il le reste —
    aucun élève derrière —, mais il existe en **deux variantes** selon les
    droits (abonné ou non), pour que le pack d'un élève gratuit n'emporte
    pas les corrigés réservés (décision de Maurice du 2026-11-08 : « masquer
    seulement à l'écran se contourne en deux minutes »). Une seule ligne
    `packs`, des éléments `commun` / `complet` / `libre` sous la même clé,
    une version par variante. Coût : la génération compose une annale
    réservée deux fois ; le poids transféré ne change pas.

34. **2026-11-12 — Le tuteur hors de la file d'opérations (lot 10).**
    A.3.5 veut que **tout geste élève** passe par `enregistrer()`. Une
    demande au tuteur n'est pas un geste qu'on peut rejouer plus tard :
    l'élève attend l'explication maintenant, elle coûte un appel à l'API, et
    A.2 range déjà le tuteur au niveau C (« en ligne seulement »). La
    demande part donc en direct (POST, réponse en flux SSE), comme un
    paiement ; « Signaler cette réponse » aussi (la réponse vient d'être
    écrite, en ligne). Ce qui compte pour la progression (la réponse à la
    question) passe toujours par la file. Hors ligne : le dialogue de
    A.3.7, jamais un clic mort.

35. **2026-11-13 — Pas d'opération `devoir.*` (lot 11).** PLAN § 6 prévoit
    une table `rendus_devoirs`. Le rendu d'un devoir est **la séance du
    devoir** (`seances.devoir_id`) : ses réponses et sa fin passent déjà
    par `tentative.enregistrer` et `seance.terminer`, recorrigées par le
    serveur. Une table de rendus et une opération `devoir.rendre`
    auraient fait deux autorités pour le même geste (CLAUDE.md § 3). « Où
    en est chaque élève » se lit sur sa séance (`DevoirService::etats`).

36. **2026-11-18 — Le fil du groupe hors de la file d'opérations (lot 12).**
    A.3.5 veut tout geste élève dans la file. Une publication du fil n'a
    de sens qu'en ligne : le serveur la filtre (mots interdits, numéros,
    liens) et peut la refuser avec une phrase que l'élève doit lire avant
    de reformuler ; publiée plus tard, hors de son contexte, elle
    surprendrait la classe. Elle part donc en direct (comme rejoindre un
    groupe, lot 11) ; ce qui protège la saisie est le **brouillon gardé**
    sur l'appareil. Signaler et modérer aussi. Un défi du groupe, lui, est
    un devoir : ses réponses passent par la file (écart n° 35).

37. **2026-11-21 — Diagnostic et erreurs réservés à l'élève (lot 14).**
    Le plan du lot les prévoyait pour tout compte. Or la file ne tourne
    que pour un élève (A.2 : niveau A ; `definirUtilisateur` ne reçoit
    que lui) : un diagnostic d'enseignant n'aurait jamais d'auteur. La
    permission `appareil.diagnostiquer` va donc à l'élève seul, et « Cet
    appareil » ne s'affiche qu'à lui. Ce sont ses téléphones qu'on essaie.
38. **2026-11-21 — `/compte/appareils` gardé hors ligne (lot 14).** Écran
    « en ligne seulement » jusqu'ici (A.2, niveau C par défaut). Il entre
    dans la liste blanche : c'est sans réseau qu'on a le plus besoin du
    diagnostic. La liste des appareils vient alors de sa copie datée ;
    « Retirer » reste un geste en ligne.

39. **2026-11-21 — `/eleve/annales` devient `/eleve/sujets`.** On dit
    « sujet » (décision de Maurice). La liste blanche suit
    (`'/eleve/sujets'`) ; les copies gardées sous l'ancienne adresse ne
    servent plus, sans dommage : aucun élève n'avait encore l'application
    (pas de domaine, D11). L'ancienne adresse redirige vers la nouvelle
    (301). Le type d'élément de pack reste `annale` (nom interne : un pack
    déjà téléchargé reste lisible).

40. **2026-12-24 — Le service worker ne range plus une réponse `no-store`
    (apparence, lot B).** Pendant « voir le site avec ce brouillon »
    (Console › Apparence), chaque page porte `Cache-Control: no-store` :
    `ranger` (A.3.7) la refuse, pour qu'aucune copie hors ligne ne garde
    un thème non publié. La page de repli est toujours rendue avec le
    thème publié (`ThemeActif::pourTous()`), jamais avec l'aperçu. Un
    thème publié atteint un téléphone : à sa navigation suivante en ligne
    (prop `apparence.version`, feuille `/apparence/theme.css`), et dans la
    page de repli à la mise à jour du service worker ; hors ligne, la page
    garde ses couleurs (DEVBOOK point 39).

41. **2026-12-24 — Manifeste et icônes servis par Laravel (apparence,
    lot C).** Ils suivent le thème publié : plus de fichiers dans
    `public/`. `id` (`/eleve`) et l'adresse du manifeste ne changent pas :
    l'application installée reste la même. L'adresse des icônes porte
    l'empreinte de leurs couleurs (`?v=`), pour qu'Android voie qu'elles
    ont changé ; les anciennes adresses répondent toujours. **Le service
    worker ne change pas** : il n'intercepte ni le manifeste ni les
    icônes, et rien ne s'ajoute au précache. Les cartes de partage
    dessinées sur l'appareil lisent les variables de la page : elles
    suivent le thème hors ligne aussi. L'iPhone garde l'icône de
    l'installation (limite d'iOS) — `A_TESTER.md` § 7 quinquies.

## B.6 Points de vigilance

- **Changement de profil et requêtes concurrentes** (lot 7) : le
  changement régénère la session du serveur ; une requête partie avec
  l'ancien cookie peut revenir avec un cookie vide. Les requêtes de
  l'application (`transportFetch`) attendent la fin du changement, qui
  attend celles en vol (`seule`), et le rechargement d'un écran de lecture
  au retour du réseau passe après. Une navigation lancée par l'élève
  exactement pendant ce changement n'est pas retenue : elle peut mener à la
  connexion (« Déjà sur ce téléphone » rouvre le profil par son code).
  Contrôle sur vrai téléphone : `A_TESTER.md`, lot 7, deux profils.

- **Poids du fragment commun** : React, React DOM et les icônes réunis par
  le découpage de Rolldown (≈ 385 Ko bruts, ≈ 120 Ko compressés). Mesuré au
  lot 7 : la coquille entière pèse 272 Ko compressés (budget 500 Ko). Tout
  nouvel import lourd dans le layout élève se verra dans `budgets.spec.ts`.
- **Appareils du compte de démonstration** : chaque contexte Playwright
  enregistre un appareil pour Aïssatou (des milliers après quelques
  passages). « Appareils » n'en montre que dix ; la limite de deux
  appareils d'un compte payant (HL-D8) arrive au lot 9.
- **Réponses d'un profil choisi hors ligne** : elles partent avec son jeton
  dès le retour du réseau, avant même que la session ait suivi (le
  battement présente le jeton du compte **de la session**, jamais celui du
  profil actif : sinon le serveur en remettait un neuf au mauvais compte —
  trouvé par `parcours-lot7.spec.ts`).
- **Test de concurrence** (`SynchroIdempotenteTest`) : une seconde connexion
  MySQL écrit hors de la transaction du test. Sa ligne est effacée après le
  retour en arrière du test (`beforeApplicationDestroyed`) ; l'effacer avant
  bloquait sur le verrou partagé du test (1205), et la ligne restée en base
  faussait les autres tests.
- **Essais Playwright hors ligne** : `context.setOffline` ne coupe pas le
  service worker de la même façon qu'un vrai mode avion ; le contrôle sur
  téléphone reste dans `A_TESTER.md`.
- **Réponses écrites hors ligne** : une rédaction (question ouverte) peut
  atteindre 4 000 caractères ; c'est la seule tentative qui dépasse le
  budget de 2 Ko par geste (A.11). À mesurer avec les budgets (HL7).
- **Copies des écrans** : gardées par compte (`pages-u<id>`), effacées par
  « Se déconnecter » (message `DECONNEXION`). Une session expirée sans
  déconnexion les laisse sur le téléphone jusqu'à la prochaine déconnexion.
