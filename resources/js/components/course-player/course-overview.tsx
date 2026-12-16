import {
    DIFFICULTY_META,
    lessonsInOrder,
    PLACEMENT_LEVEL,
} from '@/components/course-player/helpers';
import { type PosttestStatus } from '@/components/course-player/sidebar';
import {
    type CourseData,
    type CourseGates,
    type CourseModule,
    type Placement,
} from '@/components/course-player/types';
import { type WorldTheme } from '@/lib/worlds';
import {
    BookOpen,
    CheckCircle2,
    ChevronRight,
    ClipboardCheck,
    Flag,
    Gamepad2,
    GraduationCap,
    Lock,
    Play,
    User,
} from 'lucide-react';
import { useState, type CSSProperties, type ReactNode } from 'react';

interface CourseOverviewProps {
    title: string;
    description: string;
    courseData?: CourseData;
    world: WorldTheme;
    modules: CourseModule[];
    gates: CourseGates;
    isStudent: boolean;
    placement: Placement | null;
    posttest: PosttestStatus | null;
    closedModules: Set<string>;
    completedContents: Set<number>;
    completedGames: Set<number>;
    progress: { done: number; total: number };
    hasStarted: boolean;
    onGetStarted: () => void;
    onOpenModule: (mod: CourseModule) => void;
    onOpenGate: (kind: 'pretest' | 'posttest') => void;
}

/** "Mission 1 — Fault Lab" → ["Mission 1", "Fault Lab"]; other titles stay whole. */
function splitTitle(title: string): [string | null, string] {
    const [eyebrow, ...rest] = title.split(' — ');
    return rest.length > 0 ? [eyebrow, rest.join(' — ')] : [null, title];
}

function moduleProgress(
    mod: CourseModule,
    completedContents: Set<number>,
    completedGames: Set<number>,
) {
    const lessons = lessonsInOrder([mod]);
    const contents = lessons.flatMap((l) => l.contents);
    const games = lessons.flatMap((l) => l.games ?? []);
    const done =
        contents.filter((c) => c.dbId != null && completedContents.has(c.dbId))
            .length +
        games.filter((g) => g.dbId != null && completedGames.has(g.dbId))
            .length;

    return {
        lessons: lessons.length,
        games: games.length,
        done,
        total: contents.length + games.length,
    };
}

function ProgressRing({ percent }: { percent: number }) {
    const radius = 30;
    const circumference = 2 * Math.PI * radius;

    return (
        <div className="relative size-20 shrink-0">
            <svg viewBox="0 0 72 72" className="size-20 -rotate-90">
                <circle
                    cx="36"
                    cy="36"
                    r={radius}
                    fill="none"
                    strokeWidth="7"
                    className="stroke-black/10 dark:stroke-white/10"
                />
                <circle
                    cx="36"
                    cy="36"
                    r={radius}
                    fill="none"
                    strokeWidth="7"
                    strokeLinecap="round"
                    stroke="var(--world-accent)"
                    strokeDasharray={circumference}
                    strokeDashoffset={circumference * (1 - percent / 100)}
                    className="transition-[stroke-dashoffset] duration-700 motion-reduce:transition-none"
                />
            </svg>
            <span className="absolute inset-0 grid place-items-center text-lg font-black text-foreground">
                {percent}%
            </span>
        </div>
    );
}

function Section({
    step,
    title,
    hint,
    children,
}: {
    step: number;
    title: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <section className="relative pl-12">
            <span
                aria-hidden
                className="absolute top-0 left-0 grid size-8 place-items-center rounded-full bg-[var(--world-accent)] text-sm font-black text-white shadow-sm"
            >
                {step}
            </span>
            <div className="mb-3 flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
                <h3 className="text-base font-bold text-foreground">{title}</h3>
                {hint && (
                    <p className="text-xs text-muted-foreground">{hint}</p>
                )}
            </div>
            {children}
        </section>
    );
}

function GateRow({
    kind,
    questions,
    timeLimit,
    status,
    locked,
    onOpen,
}: {
    kind: 'pretest' | 'posttest';
    questions: number;
    timeLimit?: number | null;
    status: ReactNode;
    locked: boolean;
    onOpen: () => void;
}) {
    const Icon = locked ? Lock : kind === 'pretest' ? ClipboardCheck : Flag;

    return (
        <button
            type="button"
            onClick={onOpen}
            disabled={locked}
            className="group flex w-full items-center gap-4 rounded-2xl border border-border bg-card p-4 text-left transition hover:border-[var(--world-accent)] focus-visible:ring-2 focus-visible:ring-[var(--world-accent)] focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-muted/40 disabled:hover:border-border"
        >
            <span
                className={`grid size-11 shrink-0 place-items-center rounded-xl ${locked ? 'bg-muted text-muted-foreground' : 'bg-[var(--world-soft)] text-[var(--world-ink)]'}`}
            >
                <Icon className="size-5" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block font-semibold text-foreground">
                    {kind === 'pretest' ? 'Pre-Test' : 'Post-Test'}
                </span>
                <span className="block text-xs text-muted-foreground">
                    {questions} questions
                    {timeLimit ? ` · ${timeLimit} min` : ''}
                </span>
            </span>
            <span className="shrink-0 text-right text-xs">{status}</span>
            {!locked && (
                <ChevronRight className="size-4 shrink-0 text-muted-foreground transition group-hover:translate-x-0.5" />
            )}
        </button>
    );
}

/**
 * The course landing page: who it is for and how far along you are, then the
 * course laid out as a path, from the Pre-Test through the missions and games
 * to the Post-Test.
 */
export function CourseOverview({
    title,
    description,
    courseData,
    world,
    modules,
    gates,
    isStudent,
    placement,
    posttest,
    closedModules,
    completedContents,
    completedGames,
    progress,
    hasStarted,
    onGetStarted,
    onOpenModule,
    onOpenGate,
}: CourseOverviewProps) {
    const [expanded, setExpanded] = useState(false);
    const WorldIcon = world.icon;
    const learnModules = modules.filter((m) => !m.difficulty);
    const playModules = modules.filter((m) => m.difficulty);
    const lessonCount = lessonsInOrder(modules).length;
    const gameCount = lessonsInOrder(modules).flatMap(
        (l) => l.games ?? [],
    ).length;
    const percent =
        progress.total > 0
            ? Math.round((progress.done / progress.total) * 100)
            : 0;
    const style = {
        '--world-accent': 'var(--primary)',
        '--world-soft': 'var(--accent)',
        '--world-ink': 'var(--accent-foreground)',
        '--course-world': world.accent,
    } as CSSProperties;

    let step = 0;

    const stats = [
        { icon: BookOpen, label: 'Lessons', value: lessonCount },
        { icon: Gamepad2, label: 'Games', value: gameCount },
        {
            icon: ClipboardCheck,
            label: 'Tests',
            value: (gates.pretest ? 1 : 0) + (gates.posttest ? 1 : 0),
        },
    ].filter((s) => s.value > 0);

    return (
        <div
            style={style}
            className="mx-auto w-full max-w-6xl space-y-8 p-4 sm:p-6"
        >
            {/* Hero */}
            <section className="relative overflow-hidden rounded-3xl border border-[var(--world-soft)] bg-[var(--world-soft)]/60 p-6 sm:p-8 dark:border-white/10 dark:bg-white/5">
                <WorldIcon
                    aria-hidden
                    className="pointer-events-none absolute -top-6 -right-6 size-48 text-[var(--course-world)] opacity-[0.07]"
                />
                <div className="relative grid gap-6 lg:grid-cols-[1fr_auto] lg:items-end">
                    <div className="min-w-0 space-y-4">
                        <div className="flex flex-wrap items-center gap-2 text-xs font-semibold">
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-[var(--course-world)] px-2.5 py-1 text-white">
                                <WorldIcon className="size-3.5" />
                                {world.name}
                            </span>
                            {courseData && (
                                <>
                                    <span className="rounded-full bg-white/80 px-2.5 py-1 text-foreground dark:bg-white/10">
                                        {courseData.level}
                                    </span>
                                    <span className="font-mono text-muted-foreground">
                                        {courseData.course_code}
                                    </span>
                                </>
                            )}
                        </div>
                        <h2 className="text-3xl font-black tracking-tight text-foreground sm:text-4xl">
                            {title}
                        </h2>
                        {description && (
                            <div className="max-w-3xl">
                                <p
                                    className={`text-sm leading-relaxed text-foreground/75 ${expanded ? '' : 'line-clamp-3'}`}
                                >
                                    {description}
                                </p>
                                {description.length > 220 && (
                                    <button
                                        type="button"
                                        onClick={() => setExpanded((v) => !v)}
                                        className="mt-1 text-xs font-semibold text-[var(--world-ink)] hover:underline dark:text-foreground"
                                    >
                                        {expanded ? 'Show less' : 'Read more'}
                                    </button>
                                )}
                            </div>
                        )}
                        <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
                            {courseData?.instructor && (
                                <div className="flex items-center gap-2.5">
                                    <span className="grid size-9 place-items-center rounded-full bg-white text-[var(--world-ink)] shadow-sm dark:bg-white/10 dark:text-foreground">
                                        <User className="size-4" />
                                    </span>
                                    <span className="leading-tight">
                                        <span className="block text-sm font-semibold text-foreground">
                                            {courseData.instructor.name}
                                        </span>
                                        <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                            <GraduationCap className="size-3" />
                                            Instructor
                                        </span>
                                    </span>
                                </div>
                            )}
                            <dl className="flex flex-wrap gap-2">
                                {stats.map(({ icon: Icon, label, value }) => (
                                    <div
                                        key={label}
                                        className="flex items-center gap-1.5 rounded-full bg-white/80 px-3 py-1.5 text-xs dark:bg-white/10"
                                    >
                                        <Icon className="size-3.5 text-[var(--world-ink)] dark:text-foreground" />
                                        <dd className="font-bold text-foreground">
                                            {value}
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            {label}
                                        </dt>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    </div>

                    {isStudent && (
                        <div className="flex items-center gap-4 rounded-2xl bg-white/90 p-4 shadow-sm lg:flex-col lg:items-stretch lg:p-5 dark:bg-white/10">
                            <div className="flex items-center gap-3">
                                <ProgressRing percent={percent} />
                                <div className="text-sm">
                                    <p className="font-semibold text-foreground">
                                        {progress.done} of {progress.total}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        lessons and games done
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={onGetStarted}
                                className="ml-auto inline-flex h-12 items-center justify-center gap-2 rounded-xl bg-[var(--world-accent)] px-6 text-base font-bold text-white shadow-[0_3px_0_0_var(--world-ink)] transition hover:brightness-110 focus-visible:ring-2 focus-visible:ring-[var(--world-accent)] focus-visible:ring-offset-2 focus-visible:outline-none active:translate-y-px active:shadow-none lg:ml-0"
                            >
                                <Play className="size-4 fill-current" />
                                {hasStarted ? 'Continue' : 'Get Started'}
                            </button>
                        </div>
                    )}
                </div>
            </section>

            {/* The path */}
            <div className="relative space-y-8 before:absolute before:top-4 before:bottom-4 before:left-4 before:w-0.5 before:-translate-x-1/2 before:bg-border">
                {gates.pretest && (
                    <Section
                        step={++step}
                        title="Start with the Pre-Test"
                        hint="Your score opens the games at your level."
                    >
                        <GateRow
                            kind="pretest"
                            questions={gates.pretest.questions.length}
                            timeLimit={gates.pretest.timeLimit}
                            locked={false}
                            onOpen={() => onOpenGate('pretest')}
                            status={
                                !isStudent ? null : placement?.taken &&
                                  placement.level ? (
                                    <span className="inline-flex items-center gap-1 font-semibold text-emerald-600 dark:text-emerald-400">
                                        <CheckCircle2 className="size-3.5" />
                                        {Math.round(placement.score ?? 0)}% ·{' '}
                                        {PLACEMENT_LEVEL[placement.level]}
                                    </span>
                                ) : (
                                    <span className="rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">
                                        Start here
                                    </span>
                                )
                            }
                        />
                    </Section>
                )}

                {learnModules.length > 0 && (
                    <Section
                        step={++step}
                        title="Learn"
                        hint={`${learnModules.length} ${learnModules.length === 1 ? 'module' : 'modules'} of readings and self-checks`}
                    >
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {learnModules.map((mod) => {
                                const [eyebrow, name] = splitTitle(mod.title);
                                const p = moduleProgress(
                                    mod,
                                    completedContents,
                                    completedGames,
                                );
                                const done = p.total > 0 && p.done === p.total;

                                return (
                                    <button
                                        key={mod.id}
                                        type="button"
                                        onClick={() => onOpenModule(mod)}
                                        className="group flex flex-col gap-3 rounded-2xl border border-border bg-card p-4 text-left transition hover:-translate-y-0.5 hover:border-[var(--world-accent)] hover:shadow-md focus-visible:ring-2 focus-visible:ring-[var(--world-accent)] focus-visible:outline-none motion-reduce:hover:translate-y-0"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                {eyebrow && (
                                                    <p className="text-[11px] font-bold tracking-wide text-[var(--world-ink)] uppercase dark:text-[var(--world-accent)]">
                                                        {eyebrow}
                                                    </p>
                                                )}
                                                <p className="truncate font-semibold text-foreground">
                                                    {name}
                                                </p>
                                            </div>
                                            {done ? (
                                                <CheckCircle2 className="size-5 shrink-0 text-emerald-500" />
                                            ) : (
                                                <ChevronRight className="size-4 shrink-0 text-muted-foreground transition group-hover:translate-x-0.5" />
                                            )}
                                        </div>
                                        <div className="mt-auto space-y-1.5">
                                            <p className="text-xs text-muted-foreground">
                                                {p.lessons}{' '}
                                                {p.lessons === 1
                                                    ? 'lesson'
                                                    : 'lessons'}
                                                {isStudent &&
                                                    p.total > 0 &&
                                                    ` · ${p.done}/${p.total} done`}
                                            </p>
                                            {isStudent && p.total > 0 && (
                                                <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className="h-full rounded-full bg-[var(--world-accent)] transition-[width] duration-500"
                                                        style={{
                                                            width: `${(p.done / p.total) * 100}%`,
                                                        }}
                                                    />
                                                </div>
                                            )}
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </Section>
                )}

                {playModules.length > 0 && (
                    <Section
                        step={++step}
                        title="Play"
                        hint={
                            isStudent && placement && !placement.taken
                                ? 'Take the Pre-Test to open your games.'
                                : 'Hands-on labs, grouped by difficulty.'
                        }
                    >
                        <div className="grid gap-3 sm:grid-cols-3">
                            {playModules.map((mod) => {
                                const meta = DIFFICULTY_META[mod.difficulty!];
                                const locked =
                                    isStudent && closedModules.has(mod.id);
                                const p = moduleProgress(
                                    mod,
                                    completedContents,
                                    completedGames,
                                );

                                return (
                                    <button
                                        key={mod.id}
                                        type="button"
                                        onClick={() => onOpenModule(mod)}
                                        disabled={locked}
                                        className="group flex flex-col gap-3 rounded-2xl border border-border bg-card p-4 text-left transition hover:border-[var(--world-accent)] focus-visible:ring-2 focus-visible:ring-[var(--world-accent)] focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-muted/40 disabled:hover:border-border"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span
                                                className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${meta.className}`}
                                            >
                                                {meta.label}
                                            </span>
                                            {locked ? (
                                                <Lock className="size-4 text-muted-foreground" />
                                            ) : (
                                                <Gamepad2 className="size-4 text-[var(--world-ink)] dark:text-[var(--world-accent)]" />
                                            )}
                                        </div>
                                        <div>
                                            <p
                                                className={`font-semibold ${locked ? 'text-muted-foreground' : 'text-foreground'}`}
                                            >
                                                {mod.title}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {locked
                                                    ? placement?.taken
                                                        ? `For ${PLACEMENT_LEVEL[mod.difficulty!]} level`
                                                        : 'Opens after the Pre-Test'
                                                    : `${p.games} ${p.games === 1 ? 'game' : 'games'}${isStudent ? ` · ${p.done}/${p.total} cleared` : ''}`}
                                            </p>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </Section>
                )}

                {gates.posttest && (
                    <Section
                        step={++step}
                        title="Finish with the Post-Test"
                        hint="See how much you have grown since the Pre-Test."
                    >
                        <GateRow
                            kind="posttest"
                            questions={gates.posttest.questions.length}
                            timeLimit={gates.posttest.timeLimit}
                            locked={isStudent && !!posttest && !posttest.open}
                            onOpen={() => onOpenGate('posttest')}
                            status={
                                !isStudent ||
                                !posttest ? null : posttest.open ? (
                                    <span className="rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                                        Ready
                                    </span>
                                ) : (
                                    <span className="text-muted-foreground">
                                        {[
                                            !posttest.pretestTaken &&
                                                'Pre-Test',
                                            posttest.readingsLeft > 0 &&
                                                `${posttest.readingsLeft} readings`,
                                            posttest.gamesLeft > 0 &&
                                                `${posttest.gamesLeft} games`,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}{' '}
                                        left
                                    </span>
                                )
                            }
                        />
                    </Section>
                )}
            </div>
        </div>
    );
}
