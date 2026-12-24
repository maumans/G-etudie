import { Head, router } from '@inertiajs/react';
import {
    CircleCheck,
    Eye,
    History,
    Lightbulb,
    RefreshCw,
    ShieldAlert,
    TriangleAlert,
} from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import type { Barre, VariablesTheme } from '@/components/console/apercu-theme';
import { ApercuTheme, Nuancier } from '@/components/console/apercu-theme';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useConfirmer } from '@/components/ui/confirm-provider';
import { CHAMP_CONTENEUR } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formaterJour } from '@/lib/dates';
import { cn } from '@/lib/utils';
import {
    brouillon as routeBrouillon,
    index,
    publier as routePublier,
    restaurer as routeRestaurer,
} from '@/routes/console/apparence';
import { ouvrir as ouvrirApercu } from '@/routes/console/apparence/apercu';

type Temperature = 'chaud' | 'marque' | 'neutre';
type Lueurs = 'aucune' | 'douce' | 'marquee';

type Reglages = {
    palette: string | null;
    marque: string;
    energie: string;
    temperature: Temperature;
    barre: Barre;
    lueurs: Lueurs;
};

type Palette = {
    cle: string;
    nom: string;
    marque: string;
    energie: string;
    temperature: Temperature;
    nuancier: string[];
};

type Alerte = { code: string; titre: string; detail: string };

type Manque = {
    regle: string;
    contraste: number;
    minimum: number;
};

type Etat = {
    reglages: Reglages;
    variables: VariablesTheme;
    manques: Manque[];
    alertes: Alerte[];
    energie_suggeree: string;
    version: string;
};

type Resume = {
    id: number | null;
    nom: string;
    publie_le: string | null;
    auteur: string | null;
    nuancier: string[];
};

type Props = {
    palettes: Palette[];
    choix: Reglages;
    etat: Etat;
    brouillon: {
        nom: string;
        reglages: Reglages;
        modifie_le: string;
        auteur: string | null;
        lisible: boolean;
    } | null;
    publie: Resume;
    historique: Resume[];
    apercu_actif: boolean;
};

const TEMPERATURES: { valeur: Temperature; libelle: string }[] = [
    { valeur: 'chaud', libelle: 'Crème' },
    { valeur: 'marque', libelle: 'Teintés' },
    { valeur: 'neutre', libelle: 'Gris doux' },
];

const BARRES: { valeur: Barre; libelle: string }[] = [
    { valeur: 'espace', libelle: 'Par espace' },
    { valeur: 'encre', libelle: 'Encre' },
    { valeur: 'claire', libelle: 'Claire' },
    { valeur: 'teintee', libelle: 'Teintée' },
];

const LUEURS: { valeur: Lueurs; libelle: string }[] = [
    { valeur: 'aucune', libelle: 'Aucune' },
    { valeur: 'douce', libelle: 'Douces' },
    { valeur: 'marquee', libelle: 'Marquées' },
];

const HEX = /^#[0-9a-f]{6}$/i;

function memesReglages(a: Reglages, b: Reglages): boolean {
    return (
        a.palette === b.palette &&
        a.marque.toLowerCase() === b.marque.toLowerCase() &&
        a.energie.toLowerCase() === b.energie.toLowerCase() &&
        a.temperature === b.temperature &&
        a.barre === b.barre &&
        a.lueurs === b.lueurs
    );
}

/** Paramètres d'adresse de l'aperçu : la palette vide n'est pas envoyée. */
function requete(r: Reglages): Record<string, string> {
    const { palette, ...reste } = r;

    return palette ? { palette, ...reste } : reste;
}

/**
 * Console › Apparence (chantier « apparence », lot B ; DESIGN.md § 2.6) :
 * les couleurs de toute l'application. À gauche les choix, à droite l'aperçu
 * en clair et en sombre, recalculé **par le serveur** à chaque changement
 * (lisibilité imposée, alertes) ; puis « Voir le site avec ce brouillon »,
 * « Publier » et l'historique, d'où l'on revient en un clic.
 */
export default function Apparence({
    palettes,
    choix: choixInitial,
    etat,
    brouillon,
    publie,
    historique,
    apercu_actif: apercuActif,
}: Props) {
    const confirmer = useConfirmer();
    const [choix, setChoix] = useState<Reglages>(choixInitial);
    const [calcul, setCalcul] = useState<'pret' | 'chargement' | 'echec'>(
        'pret',
    );
    const [envoi, setEnvoi] = useState<null | string>(null);
    const [erreur, setErreur] = useState<string | null>(null);
    const premier = useRef(true);
    const minuterie = useRef<number | undefined>(undefined);
    const marqueValide = HEX.test(choix.marque) && HEX.test(choix.energie);

    function recalculer(reglages: Reglages) {
        // Une réponse 200 sans la prop demandée est un échec (CLAUDE.md § 4) ;
        // une visite remplacée par la suivante n'en est pas un.
        let recue = false;

        router.get(index().url, requete(reglages), {
            only: ['etat'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            // Visite asynchrone : un aperçu en retard n'annule jamais un
            // enregistrement ou une publication lancés entre-temps.
            async: true,
            onStart: () => setCalcul('chargement'),
            onSuccess: (page) => {
                recue = page.props.etat !== undefined;
            },
            onFinish: (visite) =>
                setCalcul(visite.cancelled || recue ? 'pret' : 'echec'),
        });
    }

    // Aperçu en direct : le serveur recalcule 250 ms après le dernier
    // changement (une couleur tirée au curseur en envoie des dizaines).
    useEffect(() => {
        if (premier.current) {
            premier.current = false;

            return;
        }

        if (!marqueValide) {
            return;
        }

        minuterie.current = window.setTimeout(() => recalculer(choix), 250);

        return () => window.clearTimeout(minuterie.current);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [choix]);

    // Une réponse 200 qui ne correspond pas aux choix courants (aperçu en
    // retard) n'est pas un échec : la suivante arrive.
    const aJour = memesReglages(etat.reglages, choix);
    const modifie =
        brouillon === null || !memesReglages(brouillon.reglages, choix);
    const illisible = etat.manques.length > 0;

    function changer(modif: Partial<Reglages>) {
        setChoix((avant) => ({ ...avant, ...modif }));
    }

    function choisirPalette(palette: Palette) {
        changer({
            palette: palette.cle,
            marque: palette.marque,
            energie: palette.energie,
            temperature: palette.temperature,
        });
    }

    function enregistrer(ensuite?: () => void, etiquette = 'enregistrer') {
        // L'action part avec les choix affichés : plus besoin de l'aperçu en attente.
        window.clearTimeout(minuterie.current);
        setErreur(null);
        router.put(routeBrouillon().url, choix, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setEnvoi(etiquette),
            onError: (erreurs) =>
                setErreur(
                    Object.values(erreurs)[0] ??
                        'Le brouillon n’a pas pu être enregistré.',
                ),
            onSuccess: () => ensuite?.(),
            onFinish: () => {
                if (!ensuite) {
                    setEnvoi(null);
                }
            },
        });
    }

    async function publier() {
        if (
            !(await confirmer({
                titre: `Publier ce thème pour tout le monde ?`,
                message:
                    'Toute l’application change de couleurs : vitrine, élèves, parents, établissements, console. Les téléphones le prennent à leur prochaine navigation en ligne. Tu pourras revenir au thème actuel depuis l’historique.',
                action: 'Publier le thème',
            }))
        ) {
            return;
        }

        const envoyer = () =>
            router.post(
                routePublier().url,
                {},
                {
                    preserveScroll: true,
                    onError: (erreurs) =>
                        setErreur(Object.values(erreurs)[0] ?? null),
                    onFinish: () => setEnvoi(null),
                },
            );

        if (modifie) {
            enregistrer(envoyer, 'publier');
        } else {
            setEnvoi('publier');
            envoyer();
        }
    }

    function voirLeSite() {
        const ouvrir = () =>
            router.post(
                ouvrirApercu().url,
                {},
                {
                    onFinish: () => setEnvoi(null),
                },
            );

        if (modifie) {
            enregistrer(ouvrir, 'voir');
        } else {
            setEnvoi('voir');
            ouvrir();
        }
    }

    async function remettre(theme: Resume) {
        if (
            theme.id === null ||
            !(await confirmer({
                titre: `Remettre « ${theme.nom} » en ligne ?`,
                message:
                    'Il remplace le thème actuel pour tout le monde. Le thème actuel passe dans l’historique.',
                action: 'Remettre en ligne',
            }))
        ) {
            return;
        }

        router.post(
            routeRestaurer(theme.id).url,
            {},
            {
                preserveScroll: true,
                onStart: () => setEnvoi(`restaurer-${theme.id}`),
                onError: (erreurs) =>
                    setErreur(Object.values(erreurs)[0] ?? null),
                onFinish: () => setEnvoi(null),
            },
        );
    }

    return (
        <>
            <Head title="Apparence" />
            <div className="grid grid-cols-1 gap-6">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div className="grid gap-1.5">
                        <p className="flex flex-wrap items-center gap-2 text-aide font-medium text-ink-500">
                            <Nuancier
                                couleurs={publie.nuancier}
                                className="h-3.5 w-12 rounded-[5px]"
                            />
                            En ligne : {publie.nom}
                            {publie.publie_le
                                ? `, depuis le ${formaterJour(publie.publie_le)}`
                                : ' (palette d’origine)'}
                        </p>
                        <h1 className="text-titre-ecran titre-contraste">
                            Les couleurs de <strong>l’application</strong>
                        </h1>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            onClick={voirLeSite}
                            disabled={!marqueValide || envoi !== null}
                        >
                            {envoi === 'voir' ? <Spinner /> : <Eye />}
                            Voir le site avec ce brouillon
                        </Button>
                        <Button
                            onClick={publier}
                            disabled={
                                !marqueValide ||
                                illisible ||
                                !aJour ||
                                envoi !== null
                            }
                        >
                            {envoi === 'publier' && <Spinner />}
                            Publier
                        </Button>
                    </div>
                </header>

                {apercuActif && (
                    <p className="rounded-carte border border-nimba-600/30 bg-nimba-500/[0.08] px-4 py-3 text-aide text-ink-900 dark:bg-nimba-400/10">
                        Tu vois tout le site avec le brouillon (toi seul). Le
                        bandeau en bas de chaque page permet d’en sortir.
                    </p>
                )}

                {erreur && (
                    <p
                        role="alert"
                        className="flex items-start gap-2 rounded-carte border border-faux-600/30 bg-faux-600/[0.06] px-4 py-3 text-aide text-faux-700 dark:bg-faux-400/10 dark:text-faux-400"
                    >
                        <ShieldAlert className="mt-0.5 size-4 shrink-0" />
                        {erreur}
                    </p>
                )}

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,23rem)_minmax(0,1fr)]">
                    {/* Les choix */}
                    <section
                        aria-labelledby="titre-choix"
                        className="grid rounded-carte border bg-card shadow-carte"
                    >
                        <div className="flex items-baseline justify-between gap-3 border-b px-5 py-4">
                            <h2
                                id="titre-choix"
                                className="text-[0.9375rem] font-semibold"
                            >
                                Choix
                            </h2>
                            <span className="text-aide text-ink-500">
                                {brouillon === null
                                    ? 'Pas encore de brouillon'
                                    : modifie
                                      ? 'Modifié, non enregistré'
                                      : `Brouillon enregistré${brouillon.auteur ? ` par ${brouillon.auteur}` : ''}`}
                            </span>
                        </div>

                        <Rubrique titre="Palette prête">
                            <div
                                role="radiogroup"
                                aria-label="Palette prête"
                                className="grid grid-cols-3 gap-2"
                            >
                                {palettes.map((p) => {
                                    const actif = choix.palette === p.cle;

                                    return (
                                        <button
                                            key={p.cle}
                                            type="button"
                                            role="radio"
                                            aria-checked={actif}
                                            onClick={() => choisirPalette(p)}
                                            className={cn(
                                                'grid gap-1.5 rounded-controle border p-2 text-left text-aide font-medium transition-colors outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                                                actif
                                                    ? 'border-nimba-600 bg-nimba-600/[0.06] ring-1 ring-nimba-600 dark:border-nimba-300 dark:bg-nimba-300/10 dark:ring-nimba-300'
                                                    : 'border-contour hover:border-ink-400',
                                            )}
                                        >
                                            <Nuancier couleurs={p.nuancier} />
                                            {p.nom}
                                        </button>
                                    );
                                })}
                            </div>
                        </Rubrique>

                        <Rubrique
                            titre="Couleur de marque"
                            aide={
                                choix.palette === null
                                    ? 'Couleur libre : le générateur en tire les 11 nuances et corrige ce qui ne se lirait pas.'
                                    : 'Change-la pour partir de cette palette avec ta propre couleur.'
                            }
                        >
                            <ChampCouleur
                                libelle="Couleur de marque"
                                valeur={choix.marque}
                                onChange={(marque) =>
                                    changer({ marque, palette: null })
                                }
                            />
                        </Rubrique>

                        <Rubrique
                            titre="Couleur d’énergie"
                            aide="Étoiles, points, jour de grâce. Petite et vive, elle répond à la marque."
                        >
                            <div className="grid gap-2">
                                <ChampCouleur
                                    libelle="Couleur d’énergie"
                                    valeur={choix.energie}
                                    onChange={(energie) =>
                                        changer({ energie, palette: null })
                                    }
                                />
                                {etat.energie_suggeree.toLowerCase() !==
                                    choix.energie.toLowerCase() && (
                                    <Button
                                        variant="doux"
                                        taille="petite"
                                        className="justify-self-start"
                                        onClick={() =>
                                            changer({
                                                energie: etat.energie_suggeree,
                                                palette: null,
                                            })
                                        }
                                    >
                                        <span
                                            aria-hidden
                                            className="size-3 rounded-full ring-1 ring-black/10"
                                            style={{
                                                backgroundColor:
                                                    etat.energie_suggeree,
                                            }}
                                        />
                                        Prendre l’énergie qui s’accorde
                                    </Button>
                                )}
                            </div>
                        </Rubrique>

                        <Rubrique titre="Neutres (fonds et textes)">
                            <Segments
                                libelle="Neutres"
                                options={TEMPERATURES}
                                valeur={choix.temperature}
                                onChange={(temperature) =>
                                    changer({ temperature, palette: null })
                                }
                            />
                        </Rubrique>

                        <Rubrique
                            titre="Barre latérale du personnel"
                            aide="Pour tous les espaces du personnel. « Par espace » : sombre dans la console, claire ailleurs."
                        >
                            <Segments
                                libelle="Barre latérale"
                                options={BARRES}
                                valeur={choix.barre}
                                onChange={(barre) => changer({ barre })}
                            />
                        </Rubrique>

                        <Rubrique
                            titre="Lueurs de fond"
                            aide="Halos des héros et du haut des pages. Les surfaces pleines gardent leur relief."
                            dernier
                        >
                            <Segments
                                libelle="Lueurs"
                                options={LUEURS}
                                valeur={choix.lueurs}
                                onChange={(lueurs) => changer({ lueurs })}
                            />
                        </Rubrique>

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t px-5 py-4">
                            <Button
                                variant="outline"
                                taille="compacte"
                                onClick={() => enregistrer()}
                                disabled={
                                    !marqueValide || !modifie || envoi !== null
                                }
                            >
                                {envoi === 'enregistrer' && <Spinner />}
                                Enregistrer le brouillon
                            </Button>
                            {brouillon && (
                                <span className="text-meta text-ink-500">
                                    {formaterJour(brouillon.modifie_le)}
                                </span>
                            )}
                        </div>
                    </section>

                    {/* L'aperçu */}
                    <div className="grid min-w-0 gap-4 lg:sticky lg:top-4">
                        <Verdict
                            etat={etat}
                            calcul={calcul}
                            aJour={aJour}
                            onReessayer={() => recalculer(choix)}
                        />
                        <div className="grid gap-4 2xl:grid-cols-2">
                            <ApercuTheme
                                variables={etat.variables}
                                mode="clair"
                                barre={etat.reglages.barre}
                            />
                            <ApercuTheme
                                variables={etat.variables}
                                mode="sombre"
                                barre={etat.reglages.barre}
                            />
                        </div>
                    </div>
                </div>

                <section
                    aria-labelledby="titre-historique"
                    className="rounded-carte border bg-card shadow-carte"
                >
                    <h2
                        id="titre-historique"
                        className="flex items-center gap-2 border-b px-5 py-4 text-[0.9375rem] font-semibold"
                    >
                        <History className="size-[18px] text-ink-500" />
                        Historique
                    </h2>
                    <ul className="divide-y">
                        <LigneTheme theme={publie} enLigne />
                        {historique.map((theme) => (
                            <LigneTheme
                                key={theme.id}
                                theme={theme}
                                action={
                                    <Button
                                        variant="outline"
                                        taille="petite"
                                        onClick={() => remettre(theme)}
                                        disabled={envoi !== null}
                                    >
                                        {envoi === `restaurer-${theme.id}` ? (
                                            <Spinner />
                                        ) : (
                                            <RefreshCw />
                                        )}
                                        Remettre en ligne
                                    </Button>
                                }
                            />
                        ))}
                    </ul>
                    {historique.length === 0 && (
                        <p className="border-t px-5 py-4 text-aide text-ink-500">
                            Les thèmes remplacés par une publication viendront
                            ici, prêts à être remis en ligne en un clic.
                        </p>
                    )}
                </section>
            </div>
        </>
    );
}

function Rubrique({
    titre,
    aide,
    dernier = false,
    children,
}: {
    titre: string;
    aide?: string;
    dernier?: boolean;
    children: ReactNode;
}) {
    return (
        <div className={cn('grid gap-2.5 px-5 py-4', !dernier && 'border-b')}>
            <div className="grid gap-0.5">
                <h3 className="text-interface font-semibold">{titre}</h3>
                {aide && <p className="text-aide text-ink-500">{aide}</p>}
            </div>
            {children}
        </div>
    );
}

/** Choix d'une option parmi quelques-unes : un groupe radio en segments. */
function Segments<T extends string>({
    libelle,
    options,
    valeur,
    onChange,
}: {
    libelle: string;
    options: { valeur: T; libelle: string }[];
    valeur: T;
    onChange: (valeur: T) => void;
}) {
    return (
        <div
            role="radiogroup"
            aria-label={libelle}
            className="flex rounded-controle bg-craie-100 p-1"
        >
            {options.map((option) => {
                const actif = option.valeur === valeur;

                return (
                    <button
                        key={option.valeur}
                        type="button"
                        role="radio"
                        aria-checked={actif}
                        onClick={() => onChange(option.valeur)}
                        className={cn(
                            'min-h-9 flex-1 rounded-[8px] px-1.5 text-aide font-medium transition-colors outline-none focus-visible:outline-2 focus-visible:outline-ring',
                            actif
                                ? 'bg-relief text-ink-900 shadow-xs ring-1 ring-black/5 dark:ring-white/10'
                                : 'text-ink-600 hover:text-ink-900',
                        )}
                    >
                        {option.libelle}
                    </button>
                );
            })}
        </div>
    );
}

/** Une couleur : nuancier natif et code hexadécimal, liés. */
function ChampCouleur({
    libelle,
    valeur,
    onChange,
}: {
    libelle: string;
    valeur: string;
    onChange: (valeur: string) => void;
}) {
    const id = useId();
    const [texte, setTexte] = useState(valeur);
    const valide = HEX.test(texte);

    useEffect(() => setTexte(valeur), [valeur]);

    return (
        <div
            className={cn(
                CHAMP_CONTENEUR,
                'flex h-10 items-center gap-2 pr-3 pl-1.5',
            )}
        >
            <input
                type="color"
                aria-label={`${libelle} : nuancier`}
                value={valeur}
                onChange={(e) => onChange(e.target.value)}
                className="size-7 shrink-0 cursor-pointer rounded-[7px] border-0 bg-transparent p-0 [&::-moz-color-swatch]:rounded-[7px] [&::-moz-color-swatch]:border-0 [&::-webkit-color-swatch]:rounded-[7px] [&::-webkit-color-swatch]:border-0 [&::-webkit-color-swatch-wrapper]:p-0"
            />
            <input
                id={id}
                aria-label={`${libelle} : code`}
                aria-invalid={!valide}
                value={texte}
                spellCheck={false}
                maxLength={7}
                onChange={(e) => {
                    const brut = e.target.value.trim();
                    const saisie = brut.startsWith('#') ? brut : `#${brut}`;
                    setTexte(saisie);

                    if (HEX.test(saisie)) {
                        onChange(saisie.toLowerCase());
                    }
                }}
                className="min-w-0 flex-1 bg-transparent text-interface text-ink-900 uppercase font-data outline-none"
            />
        </div>
    );
}

function Verdict({
    etat,
    calcul,
    aJour,
    onReessayer,
}: {
    etat: Etat;
    calcul: 'pret' | 'chargement' | 'echec';
    aJour: boolean;
    onReessayer: () => void;
}) {
    const illisible = etat.manques.length > 0;

    return (
        <section
            aria-label="Contrôle du thème"
            aria-live="polite"
            className="grid gap-3 rounded-carte border bg-card p-4 shadow-carte"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                {illisible ? (
                    <Badge variant="faux">
                        <ShieldAlert className="size-3.5" />
                        Illisible : {etat.manques.length} règle
                        {etat.manques.length > 1 ? 's' : ''} non tenue
                        {etat.manques.length > 1 ? 's' : ''}
                    </Badge>
                ) : (
                    <Badge variant="juste">
                        <CircleCheck className="size-3.5" />
                        Lisible partout, en clair et en sombre
                    </Badge>
                )}
                <span className="flex items-center gap-2 text-aide text-ink-500">
                    {calcul === 'chargement' ||
                    (!aJour && calcul !== 'echec') ? (
                        <>
                            <Spinner className="size-3.5" /> Calcul de l’aperçu…
                        </>
                    ) : calcul === 'echec' ? (
                        <>
                            Aperçu non mis à jour.
                            <Button
                                variant="ghost"
                                taille="petite"
                                onClick={onReessayer}
                            >
                                Réessayer
                            </Button>
                        </>
                    ) : (
                        `${etat.alertes.length === 0 ? 'Aucune alerte' : `${etat.alertes.length} alerte${etat.alertes.length > 1 ? 's' : ''}`}`
                    )}
                </span>
            </div>

            {illisible && (
                <ul className="grid gap-1 text-aide text-ink-600">
                    {etat.manques.map((m) => (
                        <li key={m.regle}>
                            {m.regle} :{' '}
                            {m.contraste.toFixed(2).replace('.', ',')} pour{' '}
                            {m.minimum.toFixed(1).replace('.', ',')} attendu
                        </li>
                    ))}
                </ul>
            )}

            {etat.alertes.length > 0 && (
                <ul className="grid gap-2">
                    {etat.alertes.map((alerte) => (
                        <li
                            key={alerte.titre}
                            className="flex items-start gap-2.5 rounded-controle bg-indice-400/[0.14] px-3 py-2.5 dark:bg-indice-400/10"
                        >
                            {alerte.code === 'conflit' ? (
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-indice-700 dark:text-indice-400" />
                            ) : (
                                <Lightbulb className="mt-0.5 size-4 shrink-0 text-indice-700 dark:text-indice-400" />
                            )}
                            <span className="grid gap-0.5">
                                <span className="text-aide font-semibold text-ink-900">
                                    {alerte.titre}
                                </span>
                                <span className="text-aide text-ink-600">
                                    {alerte.detail}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function LigneTheme({
    theme,
    enLigne = false,
    action,
}: {
    theme: Resume;
    enLigne?: boolean;
    action?: ReactNode;
}) {
    return (
        <li className="flex flex-wrap items-center gap-3 px-5 py-3">
            <Nuancier couleurs={theme.nuancier} className="w-20" />
            <div className="grid min-w-0 flex-1 gap-0.5">
                <span className="flex items-center gap-2 text-interface font-semibold">
                    {theme.nom}
                    {enLigne && <Badge variant="juste">En ligne</Badge>}
                </span>
                <span className="text-aide text-ink-500">
                    {theme.publie_le
                        ? `Publié le ${formaterJour(theme.publie_le)}${theme.auteur ? ` par ${theme.auteur}` : ''}`
                        : 'Palette d’origine (réglage du serveur)'}
                </span>
            </div>
            {action}
        </li>
    );
}
