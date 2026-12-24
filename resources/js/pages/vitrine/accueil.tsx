import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    Check,
    ChevronDown,
    FileCheck2,
    Flame,
    Smartphone,
    Timer,
    WifiOff,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { lazy, Suspense, useEffect, useRef, useState } from 'react';
import { ApercuApplication } from '@/components/apercu-application';
import { Installation } from '@/components/installation';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { CompteARebours } from '@/components/vitrine/compte-a-rebours';
import { LigneSujet } from '@/components/vitrine/ligne-sujet';
import { annoncerBientot } from '@/lib/bientot';
import type { QuestionEleve } from '@/lib/contenu/questions';
import type { CleMatiere } from '@/lib/matieres';
import { MATIERES } from '@/lib/matieres';
import { cn, formaterGnf } from '@/lib/utils';
import type { CarteSujet, SessionExamen, Tarifs } from '@/lib/vitrine';
import { economie, prixMensuel } from '@/lib/vitrine';
import { login, register } from '@/routes';
import { index as annales } from '@/routes/vitrine/sujets';

/** Le moteur de questions et KaTeX n'arrivent qu'à l'approche de la question. */
const QuestionDemo = lazy(() => import('@/components/vitrine/question-demo'));

/** La photo du héros (`App\Support\ImagesVitrine::photoHeros`). */
type PhotoHeros = {
    src: string;
    /** « …-560.webp 560w, ….webp 1000w », ou null sans petite version. */
    srcset: string | null;
    /** L'attribut `sizes` (ImagesVitrine::TAILLES_PHOTO), avec `srcset`. */
    tailles: string | null;
    largeur: number;
    hauteur: number;
};

/** Emplacements d'image de la vitrine (`App\Support\ImagesVitrine`). */
type Illustrations = Record<'heros' | 'cee' | 'bepc' | 'bac' | 'soir', string>;

/** Les trois examens, avec leurs noms officiels (CLAUDE.md § 5). */
const EXAMENS: {
    nom: string;
    niveau: string;
    detail: string;
    image: keyof Illustrations;
}[] = [
    {
        nom: 'CEE',
        niveau: "Fin de l'école primaire",
        detail: 'Les bases, solides et sans stress, pour entrer au collège.',
        image: 'cee',
    },
    {
        nom: 'BEPC',
        niveau: 'Fin du collège',
        detail: 'Chaque matière, notion par notion, jusqu’au jour de l’épreuve.',
        image: 'bepc',
    },
    {
        nom: 'Baccalauréat unique',
        niveau: 'Séries SM, SE et SS',
        detail: 'Le programme de votre série, et les sujets qui vont avec.',
        image: 'bac',
    },
];

const MATIERES_VITRINE: CleMatiere[] = [
    'maths',
    'physique',
    'chimie',
    'biologie',
    'francais',
    'anglais',
    'histoire',
    'philosophie',
];

/** Ce que la plateforme apporte, sous le héros. */
const PREUVES: { titre: string; texte: string; icone: LucideIcon }[] = [
    {
        titre: 'Sujets corrigés depuis 2010',
        texte: 'Chaque sujet dit sa session, sa série et sa matière.',
        icone: FileCheck2,
    },
    {
        titre: 'Examens blancs chronométrés',
        texte: 'La durée de l’épreuve, la note, le détail des erreurs.',
        icone: Timer,
    },
    {
        titre: 'Hors ligne, économe en données',
        texte: 'Un cours téléchargé se révise sans réseau.',
        icone: WifiOff,
    },
];

/** Ce que montre la question jouable (lot 8). */
const ESSAI: string[] = [
    'Des indices un par un, qui ne retirent rien',
    'Le verdict tout de suite : icône, mot et couleur',
    'Le corrigé pas à pas, à déplier',
];

const ETAPES: { titre: string; texte: string }[] = [
    {
        titre: 'Créez votre compte',
        texte: 'Un prénom, un pseudo et un numéro de téléphone, sans e-mail. Puis votre examen et, au Bac, votre série.',
    },
    {
        titre: 'Révisez un peu chaque soir',
        texte: 'La séance du jour : quinze minutes de questions choisies là où vous êtes le plus faible, et là où ça rapporte le plus.',
    },
    {
        titre: 'Mesurez-vous aux conditions réelles',
        texte: 'Des examens blancs à la durée de l’épreuve. La jauge vous dit, matière par matière, si vous êtes prêt.',
    },
];

/** Les engagements du projet, sous le nom (égalité des chances, PLAN § 1). */
const ENGAGEMENTS: string[] = [
    'Le programme national guinéen, rien d’autre',
    'Des corrigés écrits et relus par des enseignants',
    'Un socle gratuit, pour que chacun ait sa chance',
];

/** Ce qui arrive ensuite (PLAN M10, M11, M14, M15) : annoncé, pas promis à une date. */
const A_VENIR: { titre: string; texte: string }[] = [
    {
        titre: 'Le tuteur N’karamögö',
        texte: 'Une explication plus simple quand une étape du corrigé bloque.',
    },
    {
        titre: 'La culture générale',
        texte: 'La Guinée, l’Afrique et le monde, en questions du jour.',
    },
    {
        titre: 'Les parents et les enseignants',
        texte: 'Suivre la progression, donner des exercices à une classe.',
    },
];

const ATOUTS: { titre: string; texte: string; icone: LucideIcon }[] = [
    {
        titre: 'Des cours courts et clairs',
        texte: 'Une notion à la fois, des exemples tirés de la vie en Guinée, des formules bien écrites.',
        icone: BookOpen,
    },
    {
        titre: 'Des corrigés pas à pas',
        texte: 'Chaque étape se déplie ; une erreur se signale d’un geste.',
        icone: FileCheck2,
    },
    {
        titre: 'Pensé d’abord pour le téléphone',
        texte: 'Léger, rapide, lisible sur un petit écran, même le soir ; à l’aise aussi sur tablette et ordinateur.',
        icone: Smartphone,
    },
    {
        titre: 'Économe en données',
        texte: 'Le poids de chaque téléchargement s’affiche avant de commencer.',
        icone: WifiOff,
    },
];

/**
 * Questions fréquentes : chaque réponse vient de PLAN_NKARAMOGO.md (D4,
 * M16, HORS_LIGNE.md) — rien d'annoncé qui ne soit prévu.
 */
const QUESTIONS: { question: string; reponse: string }[] = [
    {
        question: 'Est-ce gratuit ?',
        reponse:
            'Les cours, une partie des sujets et une matière hors connexion sont gratuits. Les corrigés détaillés de tous les sujets, les examens blancs sans limite et toutes les matières hors connexion font partie de l’abonnement (voir les tarifs).',
    },
    {
        question: 'Faut-il une connexion internet ?',
        reponse:
            'Pour s’inscrire et télécharger, oui. Un cours téléchargé se révise ensuite sans réseau, et les réponses partent toutes seules au retour de la connexion.',
    },
    {
        question: 'Quels examens sont préparés ?',
        reponse:
            'Le CEE, le BEPC et le Baccalauréat unique, séries SM, SE et SS. La filière franco-arabe est prévue.',
    },
    {
        question: 'Comment paiera-t-on l’abonnement ?',
        reponse:
            'Par Orange Money, MTN MoMo, ou avec un code prépayé vendu en librairie et dans les écoles, pour les élèves qui n’ont pas de mobile money.',
    },
];

/**
 * Accueil public (DESIGN.md § 7). Un seul moment fort : l'illustration du
 * héros, le Nimba au crépuscule et le chemin vers le Bac. Autour, tout reste
 * calme : preuves en filets, examens illustrés, le sens du nom et
 * l'engagement, les étapes jusqu'à l'examen, l'application et ce qui arrive
 * ensuite, les questions, un appel final. Les images viennent de
 * `config/vitrine.php` (dessins par défaut, remplaçables) ; la photo du
 * héros, si Maurice la fournit, remplace l'illustration du héros (détourée
 * sur une arche, 2026-11-24). Vouvoiement ;
 * aucun chiffre ni témoignage non sourcé.
 */
type Partenaire = { nom: string; logo: string; url: string | null };

export default function Accueil({
    illustrations,
    photoHeros,
    compteARebours,
    aujourdhui,
    questionDemo,
    sujetsRecents,
    tarifs,
    partenaires,
}: {
    illustrations: Illustrations;
    photoHeros: PhotoHeros | null;
    compteARebours: SessionExamen[];
    /** « 2026-11-07 », jour du serveur. */
    aujourdhui: string;
    questionDemo: QuestionEleve;
    sujetsRecents: CarteSujet[];
    tarifs: Tarifs;
    partenaires: Partenaire[];
}) {
    return (
        <>
            <Head title="Préparer le CEE, le BEPC et le Baccalauréat" />

            {/* Héros */}
            <section className="relative isolate overflow-hidden">
                <div
                    aria-hidden
                    className="absolute inset-0 -z-10 halo-marque dark:opacity-40"
                />
                <div className="mx-auto grid max-w-7xl items-center gap-12 px-4 pt-8 pb-16 sm:px-6 lg:grid-cols-[minmax(0,1.08fr)_minmax(0,1fr)] lg:gap-16 lg:px-8 lg:pt-12 lg:pb-24">
                    <div className="grid justify-items-start gap-7">
                        <h1 className="text-[2.5rem] leading-[1.02] titre-contraste sm:text-[3.5rem] lg:text-[4rem]">
                            Tout pour réussir{' '}
                            <strong>le CEE, le BEPC et le Bac.</strong>
                        </h1>
                        <p className="max-w-[32rem] text-[1.0625rem] leading-relaxed text-ink-600">
                            Cours, sujets corrigés, exercices, examens blancs et
                            suivi de vos progrès, même hors connexion.
                        </p>
                        <div className="flex w-full flex-col gap-2.5 sm:w-auto sm:flex-row">
                            <Button asChild taille="grande">
                                <Link href={register()} prefetch>
                                    Commencer gratuitement
                                </Link>
                            </Button>
                            <Button asChild variant="outline" taille="grande">
                                <Link href={login()} prefetch>
                                    J'ai déjà un compte
                                </Link>
                            </Button>
                        </div>
                        <div className="grid gap-2.5">
                            <p className="text-aide text-ink-500">
                                Examens préparés
                            </p>
                            <ul className="flex flex-wrap gap-1.5">
                                {[
                                    'CEE',
                                    'BEPC',
                                    'Bac SM',
                                    'Bac SE',
                                    'Bac SS',
                                ].map((examen) => (
                                    <li
                                        key={examen}
                                        className="rounded-[7px] border border-contour bg-card/70 px-2.5 py-1 text-aide font-medium text-ink-900"
                                    >
                                        {examen}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>

                    <VisuelHeros
                        illustration={illustrations.heros}
                        photo={photoHeros}
                    />
                </div>
            </section>

            {/* Preuves, en filets */}
            <section
                aria-label="Ce que propose N'karamögö"
                className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8"
            >
                <ul className="grid border-y sm:grid-cols-3 sm:divide-x">
                    {PREUVES.map((preuve) => (
                        <li
                            key={preuve.titre}
                            className="grid grid-cols-[auto_minmax(0,1fr)] gap-3.5 border-b py-6 last:border-b-0 sm:border-b-0 sm:px-6 sm:first:pl-0 sm:last:pr-0"
                        >
                            <preuve.icone
                                aria-hidden
                                className="mt-0.5 size-[1.125rem] text-nimba-600 dark:text-nimba-400"
                            />
                            <span className="grid gap-1">
                                <span className="text-[0.9375rem] font-semibold">
                                    {preuve.titre}
                                </span>
                                <span className="text-aide text-ink-600">
                                    {preuve.texte}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            </section>

            {/* Sous le héros, une frontière <Suspense> par section : React
                hydrate le HTML du serveur section par section, en tranches
                courtes, au lieu d'une seule longue tâche (lot 8, temps de
                blocage mesuré par Lighthouse). */}
            <Suspense fallback={null}>
                {/* La question jouable, sans compte, et le compte à rebours */}
                <section
                    aria-labelledby="titre-essai"
                    className="mx-auto grid max-w-7xl items-start gap-10 px-4 pt-20 rendu-differe sm:px-6 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)] lg:gap-16 lg:px-8 lg:pt-28"
                >
                    <div className="grid content-start gap-8">
                        <EnTeteSection
                            id="titre-essai"
                            titre={
                                <>
                                    Essayez une question,{' '}
                                    <strong>sans compte</strong>
                                </>
                            }
                            texte="Répondez, demandez un indice s’il le faut, puis dépliez le corrigé étape par étape : chaque séance se passe ainsi."
                        />
                        <ul className="grid gap-3">
                            {ESSAI.map((point) => (
                                <li
                                    key={point}
                                    className="flex items-start gap-3 text-[0.9375rem] font-medium"
                                >
                                    <Check
                                        aria-hidden
                                        className="mt-0.5 size-[1.125rem] shrink-0 text-nimba-600 dark:text-nimba-400"
                                    />
                                    {point}
                                </li>
                            ))}
                        </ul>
                        <CompteARebours
                            sessions={compteARebours}
                            maintenant={jourLocal(aujourdhui)}
                        />
                    </div>
                    <EssaiDiffere question={questionDemo} />
                </section>
            </Suspense>

            <Suspense fallback={null}>
                {/* Les examens et les matières */}
                <section
                    aria-labelledby="titre-examens"
                    className="mx-auto grid max-w-7xl gap-10 px-4 py-20 rendu-differe sm:px-6 lg:px-8 lg:py-28"
                >
                    <EnTeteSection
                        id="titre-examens"
                        titre={
                            <>
                                Un parcours pour <strong>chaque examen</strong>
                            </>
                        }
                        texte="Du primaire au Baccalauréat unique : les cours, les sujets et les examens blancs de votre classe, au programme guinéen."
                    />
                    <ul className="grid gap-5 md:grid-cols-3">
                        {EXAMENS.map((examen) => (
                            <li
                                key={examen.nom}
                                className="grid content-start overflow-hidden rounded-carte border bg-card shadow-carte"
                            >
                                <img
                                    src={illustrations[examen.image]}
                                    alt=""
                                    width={360}
                                    height={220}
                                    loading="lazy"
                                    decoding="async"
                                    className="aspect-[18/11] w-full object-cover"
                                />
                                <span className="grid gap-1 border-t p-5 pb-6">
                                    <span className="text-lg font-semibold">
                                        {examen.nom}
                                    </span>
                                    <span className="text-aide font-medium text-nimba-700 dark:text-nimba-300">
                                        {examen.niveau}
                                    </span>
                                    <span className="mt-1.5 text-ink-600">
                                        {examen.detail}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                    <div className="grid gap-3 sm:grid-cols-[auto_minmax(0,1fr)] sm:items-center sm:gap-6">
                        <p className="text-aide text-ink-500">Les matières</p>
                        <ul
                            aria-label="Matières"
                            className="flex flex-wrap gap-2"
                        >
                            {MATIERES_VITRINE.map((cle) => {
                                const matiere = MATIERES[cle];

                                return (
                                    <li
                                        key={cle}
                                        className="flex items-center gap-2 rounded-[8px] border bg-card py-1 pr-3 pl-1 text-aide font-medium"
                                    >
                                        <span
                                            aria-hidden
                                            className={cn(
                                                'flex size-6 items-center justify-center rounded-[6px]',
                                                matiere.tuile,
                                            )}
                                        >
                                            <matiere.icone className="size-3.5" />
                                        </span>
                                        {matiere.nom}
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                    {sujetsRecents.length > 0 && (
                        <div className="grid gap-6 rounded-panneau border bg-card p-5 shadow-carte sm:p-8 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] lg:gap-12">
                            <div className="grid content-start justify-items-start gap-3">
                                <h3 className="text-[1.5rem] leading-tight titre-contraste">
                                    Les sujets, <strong>en accès libre</strong>
                                </h3>
                                <p className="text-ink-600">
                                    L’énoncé de chaque sujet se lit sans compte
                                    ; le corrigé pas à pas attend les inscrits.
                                </p>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="mt-2"
                                >
                                    <Link href={annales()} prefetch>
                                        Tous les sujets
                                        <ArrowRight aria-hidden />
                                    </Link>
                                </Button>
                            </div>
                            <ul aria-label="Derniers sujets publiés">
                                {sujetsRecents.map((sujet) => (
                                    <LigneSujet
                                        key={sujet.slug}
                                        sujet={sujet}
                                    />
                                ))}
                            </ul>
                        </div>
                    )}
                </section>
            </Suspense>

            <Suspense fallback={null}>
                {/* Le nom et l'engagement */}
                <section
                    aria-labelledby="titre-projet"
                    className="mx-auto grid max-w-7xl gap-10 border-t px-4 py-20 rendu-differe sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:gap-16 lg:px-8 lg:py-28"
                >
                    <h2
                        id="titre-projet"
                        className="scroll-mt-28 text-[2rem] leading-[1.05] titre-contraste sm:text-[2.75rem]"
                    >
                        N'karamögö veut dire <strong>« mon maître ».</strong>
                    </h2>
                    <div className="grid content-start gap-7">
                        <p className="max-w-[36rem] text-[1.0625rem] leading-relaxed text-ink-600">
                            Un maître qui explique sans se lasser, disponible le
                            soir, dans la poche. Et G‑Étudie, c'est la Guinée
                            qui étudie : à Conakry comme à Kankan, à Labé ou à
                            Nzérékoré, chaque élève doit avoir les mêmes sujets,
                            les mêmes corrigés et les mêmes chances le jour de
                            l'examen.
                        </p>
                        <ul className="grid gap-3">
                            {ENGAGEMENTS.map((engagement) => (
                                <li
                                    key={engagement}
                                    className="flex items-start gap-3 text-[0.9375rem] font-medium"
                                >
                                    <Check
                                        aria-hidden
                                        className="mt-0.5 size-[1.125rem] shrink-0 text-nimba-600 dark:text-nimba-400"
                                    />
                                    {engagement}
                                </li>
                            ))}
                        </ul>
                    </div>
                </section>
            </Suspense>

            <Suspense fallback={null}>
                {/* De l'inscription au jour de l'examen */}
                <section
                    aria-labelledby="titre-etapes"
                    className="bg-card rendu-differe"
                >
                    <div className="mx-auto grid max-w-7xl items-center gap-12 px-4 py-20 sm:px-6 lg:grid-cols-2 lg:gap-16 lg:px-8 lg:py-28">
                        <img
                            src={illustrations.soir}
                            alt=""
                            width={560}
                            height={460}
                            loading="lazy"
                            decoding="async"
                            className="mx-auto aspect-[28/23] w-full max-w-xl rounded-panneau object-cover lg:max-w-none"
                        />
                        <div className="grid gap-9">
                            <EnTeteSection
                                id="titre-etapes"
                                titre={
                                    <>
                                        De l'inscription{' '}
                                        <strong>au jour de l'examen</strong>
                                    </>
                                }
                            />
                            <ol className="grid">
                                {ETAPES.map((etape, index) => (
                                    <li
                                        key={etape.titre}
                                        className="relative grid grid-cols-[2rem_minmax(0,1fr)] gap-4 pb-7 last:pb-0"
                                    >
                                        {index < ETAPES.length - 1 && (
                                            <span
                                                aria-hidden
                                                className="absolute top-9 bottom-1 left-4 w-px bg-border"
                                            />
                                        )}
                                        <span
                                            aria-hidden
                                            className="flex size-8 items-center justify-center rounded-full border border-contour bg-background text-aide font-semibold text-ink-900 font-data"
                                        >
                                            {index + 1}
                                        </span>
                                        <span className="grid gap-1 pt-1">
                                            <span className="text-[0.9375rem] font-semibold">
                                                {etape.titre}
                                            </span>
                                            <span className="text-ink-600">
                                                {etape.texte}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ol>
                            <figure className="grid gap-2 border-l-2 border-nimba-500 pl-5">
                                <blockquote className="text-[1.25rem] leading-snug titre-contraste">
                                    On corrige une tentative,{' '}
                                    <strong>pas un élève.</strong>
                                </blockquote>
                                <figcaption className="text-aide text-ink-500">
                                    Le principe de nos corrigés
                                </figcaption>
                            </figure>
                        </div>
                    </div>
                </section>
            </Suspense>

            <Suspense fallback={null}>
                {/* L'application */}
                <section
                    aria-labelledby="titre-application"
                    className="mx-auto grid max-w-7xl items-center gap-12 px-4 py-20 rendu-differe sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:gap-16 lg:px-8 lg:py-28"
                >
                    <div className="grid gap-10">
                        <EnTeteSection
                            id="titre-application"
                            titre={
                                <>
                                    Dans la poche,{' '}
                                    <strong>et partout ailleurs</strong>
                                </>
                            }
                            texte="Téléphone, tablette ou ordinateur : une application web qui s'installe en un geste, sans passer par une boutique, et qui reste légère."
                        />
                        <ul className="grid gap-x-8 sm:grid-cols-2">
                            {ATOUTS.map((atout) => (
                                <li
                                    key={atout.titre}
                                    className="grid gap-2 border-t py-5"
                                >
                                    <atout.icone
                                        aria-hidden
                                        className="size-[1.125rem] text-nimba-600 dark:text-nimba-400"
                                    />
                                    <span className="text-[0.9375rem] font-semibold">
                                        {atout.titre}
                                    </span>
                                    <span className="text-aide text-ink-600">
                                        {atout.texte}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <div className="grid gap-3">
                            <p className="text-[0.9375rem] font-semibold">
                                Installer l’application sur cet appareil
                            </p>
                            <Installation vous />
                        </div>
                        <div className="grid gap-1">
                            <p className="text-aide text-ink-500">Et bientôt</p>
                            <ul className="grid">
                                {A_VENIR.map((element) => (
                                    <li
                                        key={element.titre}
                                        className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 gap-y-0.5 border-b py-3.5 last:border-b-0"
                                    >
                                        <span className="text-interface font-semibold">
                                            {element.titre}
                                        </span>
                                        <Badge
                                            variant="nimba"
                                            className="row-span-2 mt-0.5"
                                        >
                                            Bientôt
                                        </Badge>
                                        <span className="text-aide text-ink-600">
                                            {element.texte}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                    <div className="relative isolate overflow-hidden rounded-panneau bg-nimba-500/[0.1] px-6 pt-12 dark:bg-nimba-400/10">
                        <Cercles className="absolute top-1/2 left-1/2 -z-10 size-[44rem] -translate-x-1/2 -translate-y-1/2 text-nimba-500/25 dark:text-nimba-400/20" />
                        <ApercuApplication className="-mb-24 sm:-mb-16" />
                    </div>
                </section>
            </Suspense>

            <Suspense fallback={null}>
                {/* Tarifs (D4) */}
                <Tarification tarifs={tarifs} />

                {/* Partenaires réels seulement : liste vide, section absente */}
                {partenaires.length > 0 && (
                    <section
                        aria-labelledby="titre-partenaires"
                        className="mx-auto grid max-w-7xl gap-6 px-4 pt-20 sm:px-6 lg:px-8 lg:pt-28"
                    >
                        <h2
                            id="titre-partenaires"
                            className="text-aide font-medium text-ink-500"
                        >
                            Ils accompagnent N’karamögö
                        </h2>
                        <ul className="flex flex-wrap items-center gap-x-10 gap-y-6">
                            {partenaires.map((partenaire) => {
                                const logo = (
                                    <img
                                        src={partenaire.logo}
                                        alt={partenaire.nom}
                                        loading="lazy"
                                        decoding="async"
                                        className="h-10 w-auto max-w-[10rem] object-contain opacity-80 grayscale transition hover:opacity-100 hover:grayscale-0"
                                    />
                                );

                                return (
                                    <li key={partenaire.nom}>
                                        {partenaire.url ? (
                                            <a
                                                href={partenaire.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                {logo}
                                            </a>
                                        ) : (
                                            logo
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}
            </Suspense>

            <Suspense fallback={null}>
                {/* Questions fréquentes */}
                <section
                    aria-labelledby="titre-questions"
                    className="mx-auto grid max-w-7xl gap-10 px-4 pb-20 rendu-differe sm:px-6 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] lg:gap-16 lg:px-8 lg:pb-28"
                >
                    <EnTeteSection
                        id="titre-questions"
                        titre={
                            <>
                                Les questions <strong>qu'on nous pose</strong>
                            </>
                        }
                    />
                    <div className="border-t">
                        {QUESTIONS.map((element) => (
                            <details
                                key={element.question}
                                className="group border-b"
                            >
                                <summary className="flex cursor-pointer list-none items-center justify-between gap-4 py-5 text-[0.9375rem] font-semibold outline-none focus-visible:outline-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                                    {element.question}
                                    <ChevronDown
                                        aria-hidden
                                        className="size-4 shrink-0 text-ink-500 transition-transform group-open:rotate-180"
                                    />
                                </summary>
                                <p className="max-w-[40rem] pb-5 text-ink-600">
                                    {element.reponse}
                                </p>
                            </details>
                        ))}
                    </div>
                </section>
            </Suspense>

            <Suspense fallback={null}>
                {/* Appel final */}
                <section className="mx-auto max-w-7xl px-4 pb-20 rendu-differe sm:px-6 lg:px-8 lg:pb-28">
                    <div className="relative isolate grid gap-8 overflow-hidden rounded-panneau surface-encre px-6 py-10 text-white sm:px-10 sm:py-14 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
                        <CouchantEncre className="absolute right-0 bottom-0 -z-10 w-[26rem] max-w-[80%] opacity-90" />
                        <div className="grid content-start justify-items-start gap-6">
                            <h2 className="text-[2rem] leading-[1.08] titre-contraste sm:text-[2.75rem]">
                                Votre première séance{' '}
                                <strong>commence ce soir.</strong>
                            </h2>
                            <p className="max-w-md text-white/75">
                                Créez votre compte en une minute ; la séance du
                                jour vous attend dans votre espace.
                            </p>
                            <div className="flex w-full flex-col gap-2.5 sm:w-auto sm:flex-row">
                                <Button asChild taille="grande">
                                    <Link href={register()} prefetch>
                                        Créer un compte
                                    </Link>
                                </Button>
                                <Button
                                    taille="grande"
                                    variant="ghost"
                                    className="text-white/85 hover:bg-white/10 hover:text-white"
                                    onClick={() =>
                                        annoncerBientot(
                                            "L'espace des parents et des enseignants",
                                        )
                                    }
                                >
                                    Parent ou enseignant ?
                                </Button>
                            </div>
                        </div>
                    </div>
                </section>
            </Suspense>
        </>
    );
}

/**
 * La question jouable, chargée quand le visiteur approche (400 px avant) :
 * l'accueil ne paie pas le moteur de questions ni KaTeX au premier
 * affichage. La place est réservée d'avance (pas de saut de mise en page).
 */
function EssaiDiffere({ question }: { question: QuestionEleve }) {
    const repere = useRef<HTMLDivElement>(null);
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        const element = repere.current;

        if (!element || typeof IntersectionObserver === 'undefined') {
            setVisible(true);

            return;
        }

        const observateur = new IntersectionObserver(
            (entrees) => {
                if (entrees.some((entree) => entree.isIntersecting)) {
                    setVisible(true);
                    observateur.disconnect();
                }
            },
            { rootMargin: '400px 0px' },
        );
        observateur.observe(element);

        return () => observateur.disconnect();
    }, []);

    const attente = (
        <div
            aria-hidden
            className="grid min-h-[26rem] content-start gap-5 rounded-carte border bg-card p-5 shadow-carte"
        >
            <Skeleton className="h-4 w-32" />
            <Skeleton className="h-16 w-full" />
            <div className="grid gap-2">
                {[0, 1, 2, 3].map((n) => (
                    <Skeleton key={n} className="h-12 w-full" />
                ))}
            </div>
        </div>
    );

    return (
        <div ref={repere} className="relative grid gap-3">
            {question.est_exemple && (
                <Badge
                    variant="soleil"
                    className="absolute -top-3 right-4 z-10"
                >
                    Exemple
                </Badge>
            )}
            {visible ? (
                <Suspense fallback={attente}>
                    <QuestionDemo question={question} />
                </Suspense>
            ) : (
                attente
            )}
            <p className="text-aide text-ink-500">
                {question.matiere_nom}, {question.notion.toLowerCase()}. Votre
                réponse reste sur cet appareil.
            </p>
        </div>
    );
}

/**
 * Les tarifs en GNF (D4, `config/vitrine.php`) : le gratuit d'un côté,
 * l'abonnement de l'autre avec ses deux durées. « Choisir » mène à
 * l'inscription ; le paiement se fait ensuite dans « Mon abonnement » (lot 9).
 */
function Tarification({ tarifs }: { tarifs: Tarifs }) {
    const mensuel = tarifs.formules.find((f) => f.mois === 1);

    return (
        <section
            aria-labelledby="titre-tarifs"
            className="border-y bg-card rendu-differe"
        >
            <div className="mx-auto grid max-w-7xl gap-10 px-4 py-20 sm:px-6 lg:px-8 lg:py-28">
                <EnTeteSection
                    id="titre-tarifs"
                    titre={
                        <>
                            Des tarifs <strong>à la portée de chacun</strong>
                        </>
                    }
                    texte="Commencez gratuitement, sans limite de durée. L’abonnement ajoute les corrigés de tous les sujets, les examens blancs et toutes les matières hors connexion."
                />
                <div className="grid gap-5 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
                    <div className="grid content-start gap-5 rounded-panneau border bg-background p-6 sm:p-8">
                        <div className="grid gap-1">
                            <p className="text-[0.9375rem] font-semibold">
                                Gratuit
                            </p>
                            <p className="text-[2.25rem] leading-none font-semibold tracking-tight font-data">
                                {formaterGnf(0)}
                            </p>
                            <p className="text-aide text-ink-500">
                                Pour toujours, sans carte ni paiement.
                            </p>
                        </div>
                        <ListeAvantages avantages={tarifs.gratuit} />
                        <Button asChild variant="outline" className="sm:w-fit">
                            <Link href={register()} prefetch>
                                Commencer gratuitement
                            </Link>
                        </Button>
                    </div>
                    <div className="grid content-start gap-6 rounded-panneau border-2 border-nimba-500 bg-background p-6 sm:p-8">
                        <div className="grid gap-1">
                            <p className="text-[0.9375rem] font-semibold">
                                Abonnement
                            </p>
                            <p className="text-aide text-ink-500">
                                Orange Money, MTN MoMo, ou un code prépayé vendu
                                en librairie et dans les écoles.
                            </p>
                        </div>
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {tarifs.formules.map((formule) => {
                                const reduction = economie(formule, mensuel);
                                const parMois = prixMensuel(formule);

                                return (
                                    <li
                                        key={formule.cle}
                                        className={cn(
                                            'grid content-start gap-3 rounded-carte border p-4',
                                            reduction > 0 &&
                                                'bg-nimba-500/[0.08] dark:bg-nimba-400/10',
                                        )}
                                    >
                                        <span className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="text-interface font-semibold">
                                                {formule.nom}
                                            </span>
                                            {reduction > 0 && (
                                                <Badge variant="nimba">
                                                    {reduction} % d’économie
                                                </Badge>
                                            )}
                                        </span>
                                        <span className="grid gap-0.5">
                                            <span className="text-[1.75rem] leading-none font-semibold tracking-tight font-data">
                                                {formaterGnf(formule.prix_gnf)}
                                            </span>
                                            <span className="text-aide text-ink-600">
                                                {formule.periode}
                                                {parMois && `, soit ${parMois}`}
                                            </span>
                                        </span>
                                        <Button
                                            asChild
                                            variant={
                                                reduction > 0
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            taille="compacte"
                                        >
                                            <Link href={register()} prefetch>
                                                Choisir{' '}
                                                {formule.nom.toLowerCase()}
                                            </Link>
                                        </Button>
                                    </li>
                                );
                            })}
                        </ul>
                        <ListeAvantages avantages={tarifs.abonnement} />
                    </div>
                </div>
            </div>
        </section>
    );
}

function ListeAvantages({ avantages }: { avantages: string[] }) {
    return (
        <ul className="grid gap-2.5">
            {avantages.map((avantage) => (
                <li
                    key={avantage}
                    className="flex items-start gap-2.5 text-interface"
                >
                    <Check
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0 text-nimba-600 dark:text-nimba-400"
                    />
                    {avantage}
                </li>
            ))}
        </ul>
    );
}

/**
 * Le visuel du héros. Avec la photo (`config('vitrine.photo_heros')`) : une
 * élève détourée sur une arche pêche (le Nimba), les cercles du soleil de la
 * marque derrière elle, et trois fiches de l'application qui flottent
 * autour — la recette des références (DESIGN.md § 0.1, « BrightPath »).
 * Sans photo : l'illustration du Nimba au crépuscule, encadrée. Les fiches
 * montrent un élève imaginaire, décrit aux lecteurs d'écran par une phrase.
 */
function VisuelHeros({
    illustration,
    photo,
}: {
    illustration: string;
    photo: PhotoHeros | null;
}) {
    return (
        <figure className="relative mx-auto w-full max-w-[34rem] lg:max-w-none">
            <figcaption className="sr-only">
                {photo
                    ? 'Une élève sourit, son sac sur l’épaule et ses cahiers contre elle ; autour d’elle, sa série de soirs, la séance du jour et sa jauge de préparation.'
                    : 'Le Nimba au crépuscule, et un chemin qui monte vers le sommet ; devant, la séance du jour et la jauge de préparation d’un élève.'}
            </figcaption>

            {photo ? (
                <PhotoDetouree photo={photo} />
            ) : (
                <div className="relative overflow-hidden rounded-panneau bg-nimba-200 ring-1 ring-black/5">
                    <img
                        src={illustration}
                        alt=""
                        width={600}
                        height={700}
                        fetchPriority="high"
                        className="aspect-[5/4] w-full object-cover object-[50%_70%] sm:aspect-[6/7] lg:aspect-square dark:brightness-90"
                    />
                </div>
            )}

            {/* Série : à gauche, à hauteur d'épaule (avec la photo). */}
            {photo && (
                <div
                    aria-hidden
                    className="absolute top-[30%] -left-2 hidden animate-in items-center gap-3 rounded-carte border bg-card py-3 pr-4 pl-3 shadow-flottant duration-700 [animation-delay:350ms] [animation-fill-mode:both] fade-in slide-in-from-bottom-3 sm:flex lg:-left-8"
                >
                    <span className="flex size-9 items-center justify-center rounded-full bg-nimba-500 text-white">
                        <Flame className="size-[1.125rem] fill-current" />
                    </span>
                    <span className="grid">
                        <span className="text-[0.9375rem] leading-tight font-semibold">
                            6 soirs de suite
                        </span>
                        <span className="text-aide text-ink-500">
                            Sa série de révisions
                        </span>
                    </span>
                </div>
            )}

            <div
                aria-hidden
                className={cn(
                    'absolute left-3 grid animate-in gap-3 rounded-carte border bg-card p-4 shadow-flottant duration-700 [animation-delay:250ms] [animation-fill-mode:both] fade-in slide-in-from-bottom-3 sm:-left-6 lg:-left-10',
                    // Avec la photo, sur téléphone : plus étroite et plus
                    // basse, pour ne pas cacher ses mains et ses cahiers.
                    photo
                        ? 'bottom-0 w-56 sm:bottom-[6%] sm:w-64'
                        : '-bottom-6 w-64',
                )}
            >
                <span className="flex items-center gap-3">
                    <span
                        className={cn(
                            'flex size-9 items-center justify-center rounded-[10px]',
                            MATIERES.maths.tuile,
                        )}
                    >
                        <MATIERES.maths.icone className="size-[1.125rem]" />
                    </span>
                    <span className="grid">
                        <span className="text-[0.9375rem] font-semibold">
                            Séance du jour
                        </span>
                        <span className="text-aide text-ink-500">
                            Mathématiques, 15 min
                        </span>
                    </span>
                </span>
                <span className="grid gap-1.5">
                    <span className="flex justify-between text-meta text-ink-500">
                        <span>Questions</span>
                        <span className="font-semibold text-ink-900 font-data">
                            8 / 12
                        </span>
                    </span>
                    <span className="grid h-1.5 grid-cols-12 gap-0.5">
                        {Array.from({ length: 12 }, (_, index) => (
                            <span
                                key={index}
                                className={cn(
                                    'rounded-full',
                                    index < 8
                                        ? 'bg-nimba-500'
                                        : 'bg-craie-100 dark:bg-white/10',
                                )}
                            />
                        ))}
                    </span>
                </span>
            </div>

            <div
                aria-hidden
                className={cn(
                    'absolute -right-2 hidden w-52 animate-in gap-2 rounded-carte border bg-card p-4 shadow-flottant duration-700 [animation-delay:450ms] [animation-fill-mode:both] fade-in slide-in-from-bottom-3 sm:grid lg:-right-6',
                    photo ? 'top-[12%]' : 'top-6',
                )}
            >
                <span className="text-aide text-ink-500">
                    Prêt pour le BEPC
                </span>
                <span className="text-[2rem] leading-none font-semibold tracking-tight font-data">
                    54
                    <span className="ml-0.5 text-lg font-medium text-ink-500">
                        %
                    </span>
                </span>
                <span className="flex h-1.5 gap-0.5">
                    <span className="w-[22%] rounded-full bg-maths-500" />
                    <span className="w-[10%] rounded-full bg-physique-500" />
                    <span className="w-[14%] rounded-full bg-biologie-500" />
                    <span className="w-[8%] rounded-full bg-francais-500" />
                    <span className="flex-1 rounded-full bg-craie-100 dark:bg-white/10" />
                </span>
            </div>
        </figure>
    );
}

/**
 * La photo détourée sur son arche : le bas de la photo (coupée à la taille)
 * et de l'arche se fond dans la page, aucun bord net. Image servie en deux
 * tailles (`srcset`), dimensions connues : rien ne bouge au chargement.
 */
function PhotoDetouree({ photo }: { photo: PhotoHeros }) {
    return (
        <div className="relative isolate aspect-square">
            {/* Le soleil de la marque, derrière son visage. Hors du fondu :
                le masque couperait net ce qui dépasse du cadre. */}
            <Cercles className="absolute top-[-4%] left-[56%] -z-10 w-[84%] -translate-x-1/2 text-nimba-600/25 dark:text-nimba-300/20" />
            <span
                aria-hidden
                className="absolute top-[14%] left-[56%] -z-10 size-[30%] -translate-x-1/2 rounded-full bg-nimba-500/25 blur-2xl dark:bg-nimba-400/20"
            />
            {/* L'arche (le Nimba, en pêche) et la photo, fondues vers le bas. */}
            <div className="absolute inset-0 [mask-image:linear-gradient(to_bottom,black_78%,transparent)]">
                <div
                    aria-hidden
                    className="absolute inset-x-[7%] top-[16%] bottom-0 rounded-t-full bg-nimba-500/[0.16] dark:bg-nimba-400/[0.13]"
                />
                <ImagePhoto photo={photo} />
            </div>
        </div>
    );
}

function ImagePhoto({ photo }: { photo: PhotoHeros }) {
    return (
        <img
            src={photo.src}
            srcSet={photo.srcset ?? undefined}
            sizes={photo.tailles ?? undefined}
            alt=""
            width={photo.largeur || undefined}
            height={photo.hauteur || undefined}
            fetchPriority="high"
            decoding="async"
            className="absolute inset-x-0 bottom-0 mx-auto h-full w-auto max-w-full object-contain object-bottom drop-shadow-[0_18px_30px_color-mix(in_srgb,var(--color-nimba-800)_18%,transparent)]"
        />
    );
}

/** Cercles concentriques, le motif du soleil de l'illustration du héros. */
function Cercles({ className }: { className?: string }) {
    return (
        <svg
            aria-hidden
            viewBox="0 0 400 400"
            fill="none"
            stroke="currentColor"
            strokeWidth="1"
            className={className}
        >
            {[60, 95, 130, 165, 199].map((rayon) => (
                <circle key={rayon} cx="200" cy="200" r={rayon} />
            ))}
        </svg>
    );
}

/**
 * Le soleil qui se couche derrière le Nimba, version de nuit (appel final).
 * Il reste orange dans tous les thèmes ; la montagne suit la marque.
 */
function CouchantEncre({ className }: { className?: string }) {
    return (
        <svg aria-hidden viewBox="0 0 420 260" className={className}>
            <g fill="none" className="stroke-couchant-cercle" strokeWidth="1">
                <circle cx="300" cy="200" r="110" strokeOpacity=".35" />
                <circle cx="300" cy="200" r="150" strokeOpacity=".2" />
                <circle cx="300" cy="200" r="194" strokeOpacity=".1" />
            </g>
            <circle cx="300" cy="200" r="74" className="fill-couchant" />
            <path
                className="fill-crepuscule"
                d="M0 236C60 222 104 228 150 206C192 186 220 200 262 190C300 181 320 160 356 168C384 174 400 190 420 186V260H0Z"
            />
            <path
                className="fill-encre"
                d="M0 250H70C84 250 88 232 102 232H210C226 232 230 248 246 250L420 252V260H0Z"
            />
        </svg>
    );
}

function EnTeteSection({
    titre,
    texte,
    id,
}: {
    titre: React.ReactNode;
    texte?: string;
    id: string;
}) {
    return (
        <div className="grid max-w-2xl content-start gap-4">
            <h2
                id={id}
                className="scroll-mt-28 text-[2rem] leading-[1.05] titre-contraste sm:text-[2.75rem]"
            >
                {titre}
            </h2>
            {texte && (
                <p className="max-w-[36rem] text-[1.0625rem] leading-relaxed text-ink-600">
                    {texte}
                </p>
            )}
        </div>
    );
}

/** « 2026-11-07 » → ce jour-là à minuit, heure du téléphone. */
function jourLocal(date: string): Date {
    const [annee, mois, jour] = date.split('-').map(Number);

    return new Date(annee, mois - 1, jour);
}
