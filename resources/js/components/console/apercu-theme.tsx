import {
    BookOpen,
    Check,
    House,
    Lightbulb,
    Star,
    Target,
    X,
} from 'lucide-react';
import type { CSSProperties } from 'react';
import { JaugePreparation } from '@/components/jauge-preparation';
import { Monogramme } from '@/components/marque';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { FONDS_BARRE, styleBarre } from '@/lib/barre-personnel';
import type { CleMatiere } from '@/lib/matieres';
import { MATIERES } from '@/lib/matieres';
import { cn } from '@/lib/utils';

export type VariablesTheme = {
    communes: Record<string, string>;
    clair: Record<string, string>;
    sombre: Record<string, string>;
};

export type Barre = 'espace' | 'encre' | 'claire' | 'teintee';

/**
 * Les variables d'un thème posées sur un cadre (`style`) : le cadre montre ce
 * thème sans changer celui de la page. En sombre, les rôles déclarés
 * seulement sur `:root, .clair` dans app.css (`--primary`, `--chart-2`)
 * sont repris ici : sinon ils garderaient la marque de la page.
 */
export function styleCadre(
    variables: VariablesTheme,
    mode: 'clair' | 'sombre',
): CSSProperties {
    return {
        ...variables.communes,
        ...variables[mode],
        ...(mode === 'sombre'
            ? {
                  '--primary': 'var(--color-nimba-600)',
                  '--chart-2': 'var(--color-soleil-400)',
              }
            : {}),
    } as CSSProperties;
}

const MATIERES_APERCU: CleMatiere[] = [
    'maths',
    'physique',
    'francais',
    'histoire',
];

/**
 * Aperçu d'un thème (Console › Apparence) : un petit écran composé des
 * pièces que le thème colore — barre latérale du personnel, héros à halo,
 * boutons, jauge, verdicts, étoiles d'énergie, tuiles de matières, panneau
 * de connexion. Composants réels du kit, données de démonstration.
 */
export function ApercuTheme({
    variables,
    mode,
    barre,
}: {
    variables: VariablesTheme;
    mode: 'clair' | 'sombre';
    barre: Barre;
}) {
    // L'aperçu montre la barre de la console (sombre « selon l'espace »).
    const fond = styleBarre(barre, true);

    return (
        <figure
            className={cn(
                'm-0 overflow-hidden rounded-panneau border bg-background text-ink-900 shadow-carte',
                mode === 'sombre' ? 'dark' : 'clair',
            )}
            style={styleCadre(variables, mode)}
            aria-label={`Aperçu en thème ${mode}`}
        >
            <div className="flex min-h-[25rem]">
                <aside
                    aria-hidden
                    className={cn(
                        'hidden w-36 shrink-0 flex-col gap-4 border-r px-2.5 py-3 sm:flex',
                        FONDS_BARRE[fond],
                    )}
                    // Barre encre dans un cadre clair : ses neutres sombres
                    // viennent du thème montré, pas de la page.
                    style={
                        fond === 'encre'
                            ? styleCadre(variables, 'sombre')
                            : undefined
                    }
                >
                    <div className="flex items-center gap-2 px-1">
                        <Monogramme className="size-6" />
                        <span className="text-aide font-semibold">Console</span>
                    </div>
                    <ul className="grid gap-0.5 text-meta">
                        {[
                            { libelle: 'Accueil', icone: House },
                            { libelle: 'Contenu', icone: BookOpen },
                            { libelle: 'Impact', icone: Target },
                        ].map(({ libelle, icone: Icone }, i) => (
                            <li
                                key={libelle}
                                className={cn(
                                    'flex items-center gap-2 rounded-[8px] px-2 py-1.5',
                                    i !== 0
                                        ? 'text-ink-600'
                                        : // Dans le cadre clair (`.clair`), les variantes
                                          // `dark:` ne jouent pas : la barre encre a ses
                                          // classes sombres écrites.
                                          fond === 'encre'
                                          ? 'bg-nimba-400/15 font-medium text-nimba-300'
                                          : 'bg-nimba-500/[0.12] font-medium text-nimba-700 dark:bg-nimba-400/15 dark:text-nimba-300',
                                )}
                            >
                                <Icone className="size-3.5" />
                                {libelle}
                            </li>
                        ))}
                    </ul>
                </aside>

                <div className="grid min-w-0 flex-1 content-start gap-3 fond-ambiance p-3 sm:p-4">
                    <section className="relative overflow-hidden rounded-carte border bg-card halo-marque p-4">
                        <p className="text-meta text-ink-500">Vitrine</p>
                        <p className="mt-1 text-[1.375rem] leading-tight titre-contraste">
                            Réviser le <strong>BEPC</strong> sans réseau
                        </p>
                        <p className="mt-1 text-aide text-ink-600">
                            Cours, sujets corrigés et examens blancs.{' '}
                            <span className="text-lien underline">
                                Voir les sujets
                            </span>
                        </p>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <Button taille="petite" tabIndex={-1}>
                                Commencer
                            </Button>
                            <Button
                                taille="petite"
                                variant="outline"
                                tabIndex={-1}
                            >
                                Se connecter
                            </Button>
                            <Button
                                taille="petite"
                                variant="doux"
                                tabIndex={-1}
                            >
                                Plus tard
                            </Button>
                        </div>
                    </section>

                    <div className="grid gap-3 sm:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]">
                        <div className="rounded-carte border bg-card p-3">
                            <JaugePreparation
                                pourcentage={62}
                                examen="BEPC"
                                segments={[
                                    { cle: 'maths', maitrise: 70 },
                                    { cle: 'francais', maitrise: 55 },
                                    { cle: 'physique', maitrise: 48 },
                                ]}
                                className="mx-auto max-w-40"
                            />
                        </div>
                        <div className="grid content-start gap-2.5 rounded-carte border bg-card p-3">
                            <div className="flex flex-wrap gap-1.5">
                                <Badge variant="juste">
                                    <Check className="size-3" /> Juste
                                </Badge>
                                <Badge variant="faux">
                                    <X className="size-3" /> Pas encore
                                </Badge>
                                <Badge variant="indice">
                                    <Lightbulb className="size-3" /> Indice
                                </Badge>
                            </div>
                            <p className="flex items-center gap-1.5 text-aide text-ink-600">
                                <span className="flex">
                                    {[0, 1, 2].map((i) => (
                                        <Star
                                            key={i}
                                            className="size-4 fill-soleil-400 text-soleil-500"
                                        />
                                    ))}
                                </span>
                                <span className="font-medium text-soleil-700 dark:text-soleil-300">
                                    +30 points
                                </span>
                            </p>
                            <ul className="grid grid-cols-2 gap-1.5">
                                {MATIERES_APERCU.map((cle) => {
                                    const {
                                        nom,
                                        icone: Icone,
                                        tuile,
                                    } = MATIERES[cle];

                                    return (
                                        <li
                                            key={cle}
                                            className="flex min-w-0 items-center gap-1.5 text-meta"
                                        >
                                            <span
                                                className={cn(
                                                    'flex size-6 shrink-0 items-center justify-center rounded-[7px]',
                                                    tuile,
                                                )}
                                            >
                                                <Icone className="size-3.5" />
                                            </span>
                                            <span className="truncate">
                                                {nom}
                                            </span>
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    </div>

                    <section className="rounded-carte surface-marque p-4 text-white">
                        <p className="text-[0.9375rem] font-semibold">
                            Panneau de connexion
                        </p>
                        <p className="mt-0.5 text-aide text-white/85">
                            Ta série continue : 6 jours d’affilée.
                        </p>
                        <div className="mt-3 flex gap-2">
                            <span className="h-8 flex-1 rounded-[8px] bg-white/90" />
                            <Button
                                taille="petite"
                                variant="encre"
                                tabIndex={-1}
                            >
                                Entrer
                            </Button>
                        </div>
                    </section>
                </div>
            </div>
        </figure>
    );
}

/** Une bande de couleurs (palette, thème de l'historique). */
export function Nuancier({
    couleurs,
    className,
}: {
    couleurs: string[];
    className?: string;
}) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex h-6 overflow-hidden rounded-[7px] ring-1 ring-black/10 dark:ring-white/10',
                className,
            )}
        >
            {couleurs.map((couleur, i) => (
                <span
                    key={`${couleur}-${i}`}
                    className="flex-1"
                    style={{ backgroundColor: couleur }}
                />
            ))}
        </span>
    );
}
